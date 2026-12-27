<?php
/**
 * Agent – save (or update) one questionnaire answer.
 *
 * POST JSON: token, service_id, question_id, and one of:
 *   selected_option_id (single choice), selected_option_ids (multi choice / facility),
 *   answer_text (text). score is optional – the server scores choice answers itself.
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
    echo json_encode(["status" => false, "message" => "Please fill in all required fields.", "error_code" => "VALIDATION"]);
    exit;
}

requireAgentService($db, $agent, $serviceId);

$selectedOptionId = isset($data['selected_option_id']) && is_numeric($data['selected_option_id']) ? (int) $data['selected_option_id'] : null;
$answerText = isset($data['answer_text']) ? (string) $data['answer_text'] : null;
$score = is_numeric($data['score'] ?? null) ? (float) $data['score'] : 0;

// Multi choice / facility: keep every ticked option, not just one.
$multiIds = null;
if (isset($data['selected_option_ids']) && is_array($data['selected_option_ids'])) {
    $multiIds = array_values(array_unique(array_filter(
        array_map('intval', $data['selected_option_ids']),
        fn($id) => $id > 0
    )));
}

try {
    $typeStmt = $db->prepare("SELECT question_type FROM rating_questionnaire_questions WHERE id = ? LIMIT 1");
    $typeStmt->execute([$questionId]);
    $questionType = (string) $typeStmt->fetchColumn();

    if ($multiIds !== null) {
        $score = questionnaire_multi_score($db, $questionId, $questionType, $multiIds);
        $selectedOptionId = $multiIds[0] ?? null;
    } elseif ($selectedOptionId !== null && $questionType !== 'facility') {
        // Trust the option's own score over what the phone sent.
        $optStmt = $db->prepare("SELECT score FROM rating_questionnaire_options WHERE id = ? AND question_id = ? LIMIT 1");
        $optStmt->execute([$selectedOptionId, $questionId]);
        $optScore = $optStmt->fetchColumn();
        if ($optScore !== false && is_numeric($optScore)) {
            $score = (float) $optScore;
        }
    }

    $multiJson = $multiIds !== null ? json_encode($multiIds) : null;

    // Update the existing answer (works with or without the unique key);
    // insert only when there is none.
    $find = $db->prepare("SELECT id FROM rating_questionnaire_answers WHERE service_id = ? AND question_id = ? ORDER BY id DESC LIMIT 1");
    $find->execute([$serviceId, $questionId]);
    $answerId = $find->fetchColumn();

    if ($answerId) {
        $db->prepare("
            UPDATE rating_questionnaire_answers
            SET selected_option_id = ?, selected_option_ids = ?, answer_text = ?, score = ?
            WHERE id = ?
        ")->execute([$selectedOptionId, $multiJson, $answerText, $score, $answerId]);

        // Remove stray copies left by the old "insert" behaviour.
        $db->prepare("DELETE FROM rating_questionnaire_answers WHERE service_id = ? AND question_id = ? AND id <> ?")
            ->execute([$serviceId, $questionId, $answerId]);
    } else {
        $db->prepare("
            INSERT INTO rating_questionnaire_answers
                (service_id, question_id, selected_option_id, selected_option_ids, answer_text, score)
            VALUES (?, ?, ?, ?, ?, ?)
        ")->execute([$serviceId, $questionId, $selectedOptionId, $multiJson, $answerText, $score]);
    }

    echo json_encode(["status" => true, "message" => "Answer saved successfully"]);
} catch (Throwable $e) {
    error_log('[save_answer] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(["status" => false, "message" => "Could not save the answer. It will be retried.", "error_code" => "SERVER_ERROR"]);
}

/**
 * Score for a multi-choice / facility answer: the scores of the ticked options
 * added up, capped at 5 (the top star category). The app uses the same rule offline.
 */
function questionnaire_multi_score(PDO $db, int $questionId, string $type, array $ids): float
{
    if (!$ids) {
        return 0;
    }
    $in = implode(',', array_fill(0, count($ids), '?'));
    if ($type === 'facility') {
        $stmt = $db->prepare("SELECT COALESCE(SUM(score_if_available), 0) FROM rating_questionnaire_facility_map WHERE question_id = ? AND facility_id IN ($in)");
    } else {
        $stmt = $db->prepare("SELECT COALESCE(SUM(score), 0) FROM rating_questionnaire_options WHERE question_id = ? AND id IN ($in)");
    }
    $stmt->execute(array_merge([$questionId], $ids));
    return min(5.0, (float) $stmt->fetchColumn());
}
