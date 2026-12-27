<?php
require_once "../../config/db.php";
require_once "../helpers/response.php";

$serviceId = $_GET['service_id'] ?? null;

if (!$serviceId) {
    jsonResponse(false, "This business could not be identified. Please go back and try again.");
    exit;
}

// Get service info
$stmt = $db->prepare("SELECT category_id, state_id FROM services WHERE id = ?");
$stmt->execute([$serviceId]);
$service = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$service) {
    jsonResponse(false, "This business could not be found. It may have been removed.");
    exit;
}

// Fetch dynamic rules
$stmt = $db->prepare("
    SELECT id, title, max_score, weight
    FROM classification_rules
    WHERE category_id = ?
    AND (state_id = ? OR state_id IS NULL)
    AND status = 1
");

$stmt->execute([
    $service['category_id'],
    $service['state_id']
]);

$rules = $stmt->fetchAll(PDO::FETCH_ASSOC);

jsonResponse(true, "Rules fetched", $rules);