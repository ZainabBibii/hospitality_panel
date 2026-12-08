<?php
require_once "../../config/auth.php";
requireRole(ROLE_STATEADMIN);
require_once "../../config/db.php";

$stateId = $_SESSION['state_id'] ?? null;
if (!$stateId) {
    exit;
}

/* =========================
|  FILTERS (same as page)
========================= */

$search = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status'] ?? '';
$lgaFilter = $_GET['lga'] ?? '';

$where = [];
$where[] = "u.role = 3";
$where[] = "u.state_id = {$stateId}";

if ($search !== '') {
    $searchEscaped = $db->quote("%{$search}%");
    $where[] = "(u.full_name LIKE $searchEscaped 
              OR u.email LIKE $searchEscaped 
              OR u.phone LIKE $searchEscaped)";
}

if ($statusFilter !== '') {
    $where[] = "u.status = " . (int)$statusFilter;
}

if ($lgaFilter !== '') {
    $where[] = "u.lga_id = " . (int)$lgaFilter;
}

$whereSQL = implode(' AND ', $where);

/* =========================
|  FETCH DATA
========================= */

$stmt = $db->query("
    SELECT 
        u.full_name,
        u.email,
        u.phone,
        l.name AS lga,
        u.status,
        COUNT(s.id) AS businesses,
        ROUND(AVG(s.rating),1) AS avg_rating
    FROM users u
    LEFT JOIN lgas l ON l.id = u.lga_id
    LEFT JOIN services s ON s.agent_id = u.id
    WHERE $whereSQL
    GROUP BY u.id
    ORDER BY u.full_name
");

$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================
|  EXPORT HEADERS
========================= */

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=agents_export_' . date('Y-m-d') . '.csv');

$output = fopen('php://output', 'w');

/* CSV HEADER */
fputcsv($output, [
    'Agent Name',
    'Email',
    'Phone',
    'LGA',
    'Status',
    'Businesses Classified',
    'Average Rating'
]);

/* CSV DATA */
foreach ($rows as $row) {
    fputcsv($output, [
        $row['full_name'],
        $row['email'],
        $row['phone'],
        $row['lga'],
        $row['status'] ? 'Active' : 'Inactive',
        $row['businesses'],
        $row['avg_rating']
    ]);
}

fclose($output);
exit;
