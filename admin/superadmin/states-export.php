<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

/* ===============================
   FETCH STATES DATA
================================ */
$stmt = $db->prepare("
    SELECT 
        s.name AS state_name,
        IF(s.status = 1, 'Active', 'Inactive') AS status,
        COALESCE(
            (SELECT full_name FROM users WHERE state_id = s.id AND role = 2 LIMIT 1),
            'Unassigned'
        ) AS admin_name,
        (SELECT COUNT(*) FROM lgas WHERE state_id = s.id) AS lga_count,
        (SELECT COUNT(*) FROM users WHERE state_id = s.id) AS users_count,
        (SELECT COUNT(*) FROM users WHERE state_id = s.id AND role = 3) AS agents_count
    FROM states s
    ORDER BY s.name ASC
");
$stmt->execute();
$states = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ===============================
   CSV HEADERS
================================ */
$filename = "states_export_" . date("Y-m-d_H-i-s") . ".csv";

header("Content-Type: text/csv; charset=utf-8");
header("Content-Disposition: attachment; filename=\"$filename\"");
header("Pragma: no-cache");
header("Expires: 0");

/* ===============================
   OUTPUT CSV
================================ */
$output = fopen("php://output", "w");

/* Column headers */
fputcsv($output, [
    "State Name",
    "Status",
    "Admin",
    "Total LGAs",
    "Total Users",
    "Total Agents"
]);

/* Data rows */
foreach ($states as $row) {
    fputcsv($output, [
        $row['state_name'],
        $row['status'],
        $row['admin_name'],
        $row['lga_count'],
        $row['users_count'],
        $row['agents_count']
    ]);
}

fclose($output);
exit;
