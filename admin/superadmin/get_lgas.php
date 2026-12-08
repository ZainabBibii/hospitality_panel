<?php
require_once "../../config/db.php";

$state_id = $_GET['state_id'] ?? 0;
$stmt = $db->prepare("SELECT id, name FROM lgas WHERE state_id = :state_id ORDER BY name ASC");
$stmt->execute(['state_id' => $state_id]);
$lgas = $stmt->fetchAll(PDO::FETCH_ASSOC);

header('Content-Type: application/json');
echo json_encode($lgas);
