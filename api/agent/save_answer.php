<?php
/**
 * Agent – save (or update) one questionnaire answer.
 *
 * POST JSON: token, service_id, question_id, selected_option_id, answer_text, score
 * Idempotent: re-sending the same answer simply updates it.
 */

ini_set('display_errors', 0);
header('Content-Type: application/json');

require_once "../../config/db.php";
require_once "../helpers/agent_auth.php";

$data = json_decode(file_get_contents("php://input"), true) ?: [];

$agent = requireAgentToken($db, $data['token'] ?? null);

$serviceId = (int) ($data['service_id'] ?? 0);
$questionId = (int) ($data['question_id'] ?? 0);

if ($serviceId <= 0 || $questionId <= 0) {
    echo json_encode(["status" => false, "message" => "Missing required fields", "error_code" => "VALIDATION"]);
    exit;
}

requireAgentService($db, $agent, $serviceId);

$selectedOptionId = isset($data['selected_option_id']) && is_numeric($data['selected_option_id']) ? (int) $data['selected_option_id'] : null;
$answerText = isset($data['answer_text']) ? (string) $data['answer_text'] : null;
$score = is_numeric($data['score'] ?? null) ? (float) $data['score'] : 0;

try {
    $db->prepare("
        INSERT INTO rating_questionnaire_answers
            (service_id, question_id, selected_option_id, answer_text, score)
        VALUES (?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            selected_option_id = VALUES(selected_option_id),
            answer_text = VALUES(answer_text),
            score = VALUES(score)
    ")->execute([$serviceId, $questionId, $selectedOptionId, $answerText, $score]);

    echo json_encode(["status" => true, "message" => "Answer saved successfully"]);
} catch (Throwable $e) {
    error_log('[save_answer] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(["status" => false, "message" => "Could not save the answer. It will be retried.", "error_code" => "SERVER_ERROR"]);
}
