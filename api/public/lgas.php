<?php
require_once "../../config/db.php";
require_once "../helpers/response.php";

$state_id = $_GET['state_id'] ?? null;

if ($state_id) {
    $stmt = $db->prepare("
        SELECT id, name 
        FROM lgas 
        WHERE state_id = :state_id
        ORDER BY name ASC
    ");
    $stmt->execute(['state_id' => $state_id]);
} else {
    // No state selected → return ALL LGAs
    $stmt = $db->prepare("
        SELECT id, name 
        FROM lgas
        ORDER BY name ASC
    ");
    $stmt->execute();
}

$lgas = $stmt->fetchAll(PDO::FETCH_ASSOC);
jsonResponse(true, "LGAs fetched", $lgas);