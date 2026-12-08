<?php
/**
 * DisNaija – single source of truth for "what end users can see".
 *
 * A business is visible to the public when it has been approved (or onboarded)
 * and has not been explicitly hidden (is_public = 0). Rooms are bookable when
 * they are active – the owner portal stores 1/0, the agent portal stores
 * 'active'/'inactive', so both are accepted.
 */

require_once __DIR__ . '/config.php';

const PUBLIC_SERVICE_STATUSES = ['approved', 'onboarded'];

/** SQL condition for publicly visible services. $alias is the services table alias. */
function public_service_condition(string $alias = 's'): string
{
    $statuses = "'" . implode("','", PUBLIC_SERVICE_STATUSES) . "'";
    return "{$alias}.status IN ({$statuses}) AND COALESCE({$alias}.is_public, 1) = 1";
}

/** SQL condition for active (bookable) rooms. $alias is the service_room_categories alias. */
function active_room_condition(string $alias = 'r'): string
{
    return "CAST({$alias}.status AS CHAR) IN ('1', 'active')";
}

/** Site base URL without trailing slash, e.g. https://dis-naija.com */
function site_base_url(): string
{
    return rtrim(defined('BASE_URL') ? BASE_URL : 'https://dis-naija.com/', '/');
}

/** Turns a stored relative path ("uploads/x.jpg" or "/uploads/x.jpg") into an absolute URL. */
function public_asset_url(?string $path): ?string
{
    $path = trim((string) $path);
    if ($path === '') {
        return null;
    }
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }
    return site_base_url() . '/' . ltrim($path, '/');
}

/** Normalises a stored relative path to a leading-slash form ("/uploads/x.jpg"). */
function public_asset_path(?string $path): ?string
{
    $path = trim((string) $path);
    if ($path === '') {
        return null;
    }
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }
    return '/' . ltrim($path, '/');
}

/** Reads and clamps pagination parameters from the query string. */
function pagination_params(int $defaultPerPage = 10, int $maxPerPage = 50): array
{
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $perPage = (int) ($_GET['per_page'] ?? $defaultPerPage);
    $perPage = max(1, min($maxPerPage, $perPage));

    return [$page, $perPage, ($page - 1) * $perPage];
}

/** Builds pagination metadata for API responses. */
function pagination_meta(int $page, int $perPage, int $total): array
{
    $totalPages = $perPage > 0 ? (int) ceil($total / $perPage) : 0;

    return [
        'page' => $page,
        'per_page' => $perPage,
        'total' => $total,
        'total_pages' => $totalPages,
        'has_more' => $page < $totalPages,
    ];
}

/**
 * Renders Bootstrap pagination links that keep the current query string.
 * $param is the query parameter that carries the page number.
 */
function render_pagination(int $page, int $totalPages, string $param = 'page'): string
{
    if ($totalPages <= 1) {
        return '';
    }

    $link = function (int $p) use ($param): string {
        $query = array_merge($_GET, [$param => $p]);
        return '?' . htmlspecialchars(http_build_query($query), ENT_QUOTES, 'UTF-8');
    };

    $html = '<nav aria-label="Pagination"><ul class="pagination pagination-sm justify-content-end mb-0">';

    $html .= '<li class="page-item ' . ($page <= 1 ? 'disabled' : '') . '">'
        . '<a class="page-link" href="' . $link(max(1, $page - 1)) . '">&laquo; Prev</a></li>';

    // Compact window: 1 … (p-2 … p+2) … last
    $window = 2;
    $last = 0;
    for ($i = 1; $i <= $totalPages; $i++) {
        $inWindow = $i === 1 || $i === $totalPages || ($i >= $page - $window && $i <= $page + $window);
        if (!$inWindow) {
            continue;
        }
        if ($last && $i - $last > 1) {
            $html .= '<li class="page-item disabled"><span class="page-link">&hellip;</span></li>';
        }
        $html .= '<li class="page-item ' . ($i === $page ? 'active' : '') . '">'
            . '<a class="page-link" href="' . $link($i) . '">' . $i . '</a></li>';
        $last = $i;
    }

    $html .= '<li class="page-item ' . ($page >= $totalPages ? 'disabled' : '') . '">'
        . '<a class="page-link" href="' . $link(min($totalPages, $page + 1)) . '">Next &raquo;</a></li>';

    $html .= '</ul></nav>';

    return $html;
}

/* =====================================================
   API ROW NORMALISATION
   PDO returns every column as a string; the mobile app expects real
   numbers (e.g. `int serviceId`). Cast the fields the app relies on.
===================================================== */

function cast_fields(array $row, array $ints = [], array $floats = []): array
{
    foreach ($ints as $key) {
        if (array_key_exists($key, $row) && $row[$key] !== null && $row[$key] !== '') {
            $row[$key] = (int) $row[$key];
        }
    }
    foreach ($floats as $key) {
        if (array_key_exists($key, $row) && $row[$key] !== null && $row[$key] !== '') {
            $row[$key] = (float) $row[$key];
        }
    }
    return $row;
}

/** Shapes a services row for public API output (no internal fields). */
function public_service_row(array $row): array
{
    $hidden = ['duplicate_hash', 'owner_id', 'agent_id', 'registration_fee', 'payment_status', 'next_payment_date',
        'invoice_number', 'certificate_path', 'certificate_issued_at', 'rating_source', 'questionnaire_completed',
        'submitted_at', 'is_public'];
    foreach ($hidden as $key) {
        unset($row[$key]);
    }

    $row = cast_fields(
        $row,
        ['id', 'category_id', 'state_id', 'lga_id', 'review_count', 'number_of_rooms', 'number_of_floors', 'room_types', 'rooms_available'],
        ['rating', 'latitude', 'longitude', 'distance', 'min_price', 'max_price']
    );

    if (array_key_exists('company_logo', $row)) {
        $row['company_logo'] = public_asset_url($row['company_logo']);
    }
    if (array_key_exists('service_images', $row)) {
        $row['service_images'] = public_asset_url($row['service_images']);
    }

    return $row;
}

/** SQL fragments that summarise a service's active rooms (used in listings). */
function room_summary_select(string $alias = 's'): string
{
    $active = active_room_condition('r');
    return "
        (SELECT COUNT(*) FROM service_room_categories r WHERE r.service_id = {$alias}.id AND {$active}) AS room_types,
        (SELECT MIN(r.price) FROM service_room_categories r WHERE r.service_id = {$alias}.id AND {$active}) AS min_price,
        (SELECT MAX(r.price) FROM service_room_categories r WHERE r.service_id = {$alias}.id AND {$active}) AS max_price
    ";
}

/** First image of a service as a relative path. */
function first_image_select(string $alias = 's'): string
{
    return "(
        SELECT si.image_path FROM service_images si
        WHERE si.service_id = {$alias}.id
        ORDER BY si.sort_order ASC, si.id ASC
        LIMIT 1
    ) AS service_images";
}
