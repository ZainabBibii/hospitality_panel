<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

$stateId = (int)($_GET['state'] ?? 0);

if (!$stateId) {
    die("Invalid state");
}

$state = $db->prepare("SELECT name FROM states WHERE id=?");
$state->execute([$stateId]);
$stateName = $state->fetchColumn();

$lgas = $db->prepare("
    SELECT 
        l.name AS lga_name,
        s.name AS state_name
    FROM lgas l
    JOIN states s ON s.id = l.state_id
    WHERE l.state_id = ?
    ORDER BY l.name
");
$lgas->execute([$stateId]);

header("Content-Type: text/csv");
header("Content-Disposition: attachment; filename=\"lgas_{$stateName}.csv\"");

$output = fopen("php://output", "w");
fputcsv($output, ["State", "LGA Name"]);

while ($row = $lgas->fetch(PDO::FETCH_ASSOC)) {
    fputcsv($output, [$row['state_name'], $row['lga_name']]);
}

fclose($output);
exit;
