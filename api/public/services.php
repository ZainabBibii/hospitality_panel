<?php
/**
 * Public – hospitality services listing (paginated).
 *
 * GET  search, state, lga, rating, category, page (default 1), per_page (default 10, max 50)
 *
 * Response: { status, message, data: [ ...services ], meta: { page, per_page, total, total_pages, has_more } }
 * `data` stays a plain list so older app versions keep working.
 */

ini_set('display_errors', 0);

require_once "../../config/db.php";
require_once "../../config/visibility.php";

header("Content-Type: application/json");

$where = ["(" . public_service_condition('s') . ")"];
$params = [];

$search = trim((string) ($_GET['search'] ?? ''));
if ($search !== '') {
    $where[] = "(s.business_name LIKE :search OR s.address LIKE :search2)";
    $params['search'] = "%$search%";
    $params['search2'] = "%$search%";
}

foreach (['state' => 's.state_id', 'lga' => 's.lga_id', 'category' => 's.category_id'] as $param => $column) {
    if (isset($_GET[$param]) && ctype_digit((string) $_GET[$param])) {
        $where[] = "$column = :$param";
        $params[$param] = (int) $_GET[$param];
    }
}

// Star filter: "3" matches 3.0–3.9
if (isset($_GET['rating']) && is_numeric($_GET['rating'])) {
    $where[] = "FLOOR(COALESCE(s.rating, 0)) = :rating";
    $params['rating'] = (int) $_GET['rating'];
}

$whereSql = "WHERE " . implode(" AND ", $where);

[$page, $perPage, $offset] = pagination_params(10, 50);

try {
    $countStmt = $db->prepare("SELECT COUNT(*) FROM services s $whereSql");
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();

    $stmt = $db->prepare("
        SELECT
            s.*,
            st.name AS state_name,
            l.name  AS lga_name,
            c.name  AS category_name,
            " . first_image_select('s') . ",
            " . room_summary_select('s') . "
        FROM services s
        LEFT JOIN states st            ON s.state_id = st.id
        LEFT JOIN lgas l               ON s.lga_id = l.id
        LEFT JOIN service_categories c ON s.category_id = c.id
        $whereSql
        ORDER BY s.rating DESC, s.created_at DESC
        LIMIT :limit OFFSET :offset
    ");

    foreach ($params as $key => $value) {
        $stmt->bindValue(":$key", $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $services = array_map('public_service_row', $stmt->fetchAll(PDO::FETCH_ASSOC));

    echo json_encode([
        "status" => true,
        "message" => "Services fetched successfully",
        "data" => $services,
        "meta" => pagination_meta($page, $perPage, $total),
    ]);
} catch (Throwable $e) {
    error_log('[public/services] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(["status" => false, "message" => "Could not load services", "data" => [], "meta" => pagination_meta($page, $perPage, 0)]);
}
