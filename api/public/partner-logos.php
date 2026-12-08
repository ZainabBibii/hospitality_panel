<?php
/**
 * Public – partner logos managed from Super Admin → Partner Logos.
 *
 * GET ?placement=app_login|app_home|web_login   (optional, default: all visible)
 */

require_once "../../config/db.php";
require_once "../../config/visibility.php";
require_once "../helpers/response.php";

$placementColumns = [
    'app_login' => 'show_app_login',
    'app_home' => 'show_app_home',
    'web_login' => 'show_web_login',
];

$placement = $_GET['placement'] ?? '';
$where = "is_active = 1";
if (isset($placementColumns[$placement])) {
    $where .= " AND " . $placementColumns[$placement] . " = 1";
}

try {
    $rows = $db->query("
        SELECT id, name, image_path, link_url, sort_order
        FROM partner_logos
        WHERE $where
        ORDER BY sort_order ASC, id ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $rows = [];
}

$logos = array_map(fn($r) => [
    'id' => (int) $r['id'],
    'name' => $r['name'],
    'image_url' => public_asset_url($r['image_path']),
    'link_url' => $r['link_url'],
    'sort_order' => (int) $r['sort_order'],
], $rows);

header('Cache-Control: public, max-age=300');
jsonResponse(true, "Partner logos fetched", $logos);
