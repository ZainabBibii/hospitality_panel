<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

$stmt = $db->query("
    SELECT s.name AS state, l.name AS lga
    FROM lgas l
    JOIN states s ON s.id = l.state_id
    ORDER BY s.name, l.name
");

header("Content-Type: text/csv");
header("Content-Disposition: attachment; filename=all_lgas.csv");

$out = fopen("php://output", "w");
fputcsv($out, ["State", "LGA"]);

while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    fputcsv($out, [$row['state'], $row['lga']]);
}

fclose($out);
exit;
