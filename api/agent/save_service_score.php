<?php
require_once "../../config/db.php";
require_once "../helpers/response.php";

$data = json_decode(file_get_contents("php://input"), true);

$serviceId = $data['service_id'] ?? null;
$ruleId = $data['rule_id'] ?? null;
$score = $data['score'] ?? null;

if (!$serviceId || !$ruleId || $score === null) {
    jsonResponse(false, "Invalid data");
    exit;
}

// Insert or update
$stmt = $db->prepare("
    INSERT INTO service_scores (service_id, rule_id, score)
    VALUES (?, ?, ?)
    ON DUPLICATE KEY UPDATE score = VALUES(score)
");

$stmt->execute([$serviceId, $ruleId, $score]);

jsonResponse(true, "Saved");