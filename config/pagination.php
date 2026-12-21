<?php
/**
 * Shared pagination for all admin dashboards (loaded by config/db.php).
 *
 * Server side (preferred):
 *     $pager = paginate($totalRows);                 // reads ?page=
 *     ... "LIMIT {$pager['limit']} OFFSET {$pager['offset']}"
 *     echo pagination_links($pager);
 *
 * Already-loaded arrays (small lists):
 *     [$rows, $pager] = paginate_array($rows);
 *     echo pagination_links($pager);
 *
 * Several lists on one page: give each its own query parameter,
 * e.g. paginate($total, 10, 'hpage').
 */

if (!defined('PAGINATION_PER_PAGE')) {
    define('PAGINATION_PER_PAGE', 10);
}

if (!function_exists('paginate')) {
    function paginate(int $total, int $perPage = PAGINATION_PER_PAGE, string $param = 'page'): array
    {
        $perPage = max(1, $perPage);
        $total = max(0, $total);
        $pages = max(1, (int) ceil($total / $perPage));

        $page = filter_var($_GET[$param] ?? 1, FILTER_VALIDATE_INT, ['options' => ['default' => 1]]);
        $page = min(max(1, $page), $pages);

        return [
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
            'limit' => $perPage,
            'offset' => ($page - 1) * $perPage,
            'param' => $param,
        ];
    }
}

if (!function_exists('paginate_array')) {
    /** @return array{0: array, 1: array} the rows of the current page and the pager */
    function paginate_array(array $rows, int $perPage = PAGINATION_PER_PAGE, string $param = 'page'): array
    {
        $pager = paginate(count($rows), $perPage, $param);
        return [array_slice($rows, $pager['offset'], $pager['limit']), $pager];
    }
}

if (!function_exists('paginate_query')) {
    /**
     * Runs a SELECT (without LIMIT) for the current page only.
     * Every selected column needs a unique name (alias duplicates such as two "id"s),
     * because the query is wrapped in a COUNT(*) sub-select.
     *
     *     [$rows, $pager] = paginate_query($db, "SELECT ... ORDER BY id DESC", $params);
     *
     * @return array{0: array, 1: array} the rows of the current page and the pager
     */
    function paginate_query(PDO $db, string $sql, array $params = [], int $perPage = PAGINATION_PER_PAGE, string $param = 'page'): array
    {
        $count = $db->prepare("SELECT COUNT(*) FROM ($sql) AS paginated_rows");
        $count->execute($params);
        $pager = paginate((int) $count->fetchColumn(), $perPage, $param);

        $stmt = $db->prepare($sql . " LIMIT {$pager['limit']} OFFSET {$pager['offset']}");
        $stmt->execute($params);

        return [$stmt->fetchAll(PDO::FETCH_ASSOC), $pager];
    }
}

if (!function_exists('pagination_tab_script')) {
    /**
     * For pages with Bootstrap tabs: re-opens the tab named in the URL hash
     * after a page link is followed (pagination_links($pager, 'tab-id')).
     * Printed once per request.
     */
    function pagination_tab_script(): string
    {
        static $printed = false;
        if ($printed) {
            return '';
        }
        $printed = true;

        return "<script>document.addEventListener('DOMContentLoaded',function(){"
            . "var h=window.location.hash;if(!h||!window.bootstrap)return;"
            . "var t=document.querySelector('[data-bs-toggle=\"tab\"][data-bs-target=\"'+h+'\"],[data-bs-toggle=\"tab\"][href=\"'+h+'\"]');"
            . "if(t)bootstrap.Tab.getOrCreateInstance(t).show();});</script>";
    }
}

if (!function_exists('pagination_url')) {
    function pagination_url(array $pager, int $page): string
    {
        $query = array_merge($_GET, [$pager['param'] => $page]);
        return '?' . http_build_query($query);
    }
}

if (!function_exists('pagination_links')) {
    /**
     * Pager: "Showing x–y of z" + Prev, page numbers (with … gaps), Next.
     * When everything fits on one page only an empty marker is printed, so
     * assets/js/table-tools.js still knows the table is paginated on the server.
     *
     * $style: 'bootstrap' (admin dashboards) or 'tailwind' (business-owner pages).
     */
    function pagination_links(array $pager, string $anchor = '', string $style = 'bootstrap'): string
    {
        if ($pager['pages'] <= 1) {
            return '<nav data-pager="server" hidden></nav>';
        }

        $page = $pager['page'];
        $pages = $pager['pages'];
        $hash = $anchor !== '' ? '#' . rawurlencode($anchor) : '';

        // First, last, and two either side of the current page.
        $numbers = array_unique(array_filter(
            [1, $pages, $page - 2, $page - 1, $page, $page + 1, $page + 2],
            fn($n) => $n >= 1 && $n <= $pages
        ));
        sort($numbers);

        // Each item: [label, target page or null when not clickable, is current, aria-label]
        $items = [['&laquo;', $page > 1 ? $page - 1 : null, false, 'Previous']];
        $previous = 0;
        foreach ($numbers as $n) {
            if ($n - $previous > 1) {
                $items[] = ['&hellip;', null, false, ''];
            }
            $items[] = [(string) $n, $n, $n === $page, ''];
            $previous = $n;
        }
        $items[] = ['&raquo;', $page < $pages ? $page + 1 : null, false, 'Next'];

        $from = $pager['offset'] + 1;
        $to = min($pager['offset'] + $pager['limit'], $pager['total']);
        $summary = 'Showing ' . $from . '&ndash;' . $to . ' of ' . $pager['total'];

        $links = '';
        foreach ($items as [$label, $target, $current, $aria]) {
            $href = $target !== null && !$current
                ? htmlspecialchars(pagination_url($pager, $target) . $hash, ENT_QUOTES, 'UTF-8')
                : null;
            $ariaAttr = $aria !== '' ? ' aria-label="' . $aria . '"' : '';

            if ($style === 'tailwind') {
                $class = $current
                    ? 'bg-primary text-white'
                    : ($href === null ? 'bg-gray-100 dark:bg-gray-800 opacity-50' : 'bg-gray-200 dark:bg-gray-700');
                $links .= $href !== null
                    ? '<a class="px-3 py-1 rounded-lg ' . $class . '" href="' . $href . '"' . $ariaAttr . '>' . $label . '</a>'
                    : '<span class="px-3 py-1 rounded-lg ' . $class . '"' . ($current ? ' aria-current="page"' : '') . '>' . $label . '</span>';
                continue;
            }

            $state = $current ? ' active' : ($href === null ? ' disabled' : '');
            $links .= '<li class="page-item' . $state . '"' . ($current ? ' aria-current="page"' : '') . '>'
                . ($href !== null
                    ? '<a class="page-link" href="' . $href . '"' . $ariaAttr . '>' . $label . '</a>'
                    : '<span class="page-link">' . $label . '</span>')
                . '</li>';
        }

        if ($style === 'tailwind') {
            return '<nav class="flex flex-wrap justify-between items-center gap-2 p-6 border-t border-black/10" aria-label="Pagination" data-pager="server">'
                . '<span class="text-sm text-gray-500">' . $summary . '</span>'
                . '<div class="flex flex-wrap items-center gap-2">' . $links . '</div>'
                . '</nav>';
        }

        return '<nav class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3" aria-label="Pagination" data-pager="server">'
            . '<small class="text-muted">' . $summary . '</small>'
            . '<ul class="pagination pagination-sm mb-0">' . $links . '</ul>'
            . '</nav>';
    }
}
