<?php

error_reporting(E_ALL);
ini_set('display_errors', 0);

require_once "../../config/db.php";

header("Content-Type: application/json");

/* =========================================
   READ INPUT
========================================= */

$input = json_decode(
    file_get_contents("php://input"),
    true
);

$service_id = $input['service_id'] ?? null;
$category_id = $input['category_id'] ?? null;

/* =========================================
   VALIDATION
========================================= */

if (!$service_id && !$category_id) {
    echo json_encode([
        "status" => false,
        "message" => "service_id or category_id required"
    ]);
    exit;
}

/* =========================================
   SERVICE MODE
========================================= */

$service_status = null;

if ($service_id) {

    $stmt = $db->prepare("
        SELECT category_id, status
        FROM services
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([
        $service_id
    ]);

    $service = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$service) {
        echo json_encode([
            "status" => false,
            "message" => "This business could not be found. It may have been removed."
        ]);
        exit;
    }

    $category_id = $service['category_id'];
    $service_status = $service['status'];
}

/* =========================================
   GET SECTIONS
========================================= */

$sectionsStmt = $db->prepare("
    SELECT *
    FROM rating_questionnaire_sections
    WHERE service_category_id = ?
    ORDER BY sort_order ASC
");

$sectionsStmt->execute([
    $category_id
]);

$sections = $sectionsStmt->fetchAll(PDO::FETCH_ASSOC);

$response = [];

/* =========================================
   LOOP SECTIONS
========================================= */

foreach ($sections as $section) {

    /* =====================================
       QUESTIONS
    ===================================== */

    $questionsStmt = $db->prepare("
        SELECT *
        FROM rating_questionnaire_questions
        WHERE section_id = ?
        AND status = 1
        ORDER BY sort_order ASC
    ");

    $questionsStmt->execute([
        $section['id']
    ]);

    $questions = $questionsStmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($questions as &$q) {

        $options = [];

        /* =====================================
           FACILITY TYPE
        ===================================== */

        if ($q['question_type'] === 'facility') {

            $facilityStmt = $db->prepare("
                SELECT
                    f.id,
                    f.name AS option_text,
                    m.score_if_available AS score
                FROM rating_questionnaire_facility_map m
                INNER JOIN facilities f
                    ON f.id = m.facility_id
                WHERE m.question_id = ?
                AND f.status = 1
                ORDER BY f.name ASC
            ");

            $facilityStmt->execute([
                $q['id']
            ]);

            $options = $facilityStmt->fetchAll(PDO::FETCH_ASSOC);
        }

        /* =====================================
           NORMAL OPTIONS
        ===================================== */

        else {

            $optStmt = $db->prepare("
                SELECT
                    id,
                    option_text,
                    score
                FROM rating_questionnaire_options
                WHERE question_id = ?
                AND status = 1
                ORDER BY sort_order ASC, id ASC
            ");

            $optStmt->execute([
                $q['id']
            ]);

            $options = $optStmt->fetchAll(PDO::FETCH_ASSOC);
        }

        $q['options'] = $options;

        /* =====================================
           SAVED ANSWERS
           ONLY IF SERVICE EXISTS
        ===================================== */

        $q['saved_answer'] = null;

        if ($service_id) {

            $ansStmt = $db->prepare("
                SELECT *
                FROM rating_questionnaire_answers
                WHERE service_id = ?
                AND question_id = ?
                ORDER BY id DESC
                LIMIT 1
            ");

            $ansStmt->execute([
                $service_id,
                $q['id']
            ]);

            $answer = $ansStmt->fetch(PDO::FETCH_ASSOC);

            if ($answer) {
                $saved = [
                    'selected_option_id' => $answer['selected_option_id'] !== null ? (int) $answer['selected_option_id'] : null,
                    'answer_text' => $answer['answer_text'],
                ];
                if (in_array($q['question_type'], ['facility', 'multi_choice'], true)) {
                    // Every ticked option (older answers only stored one).
                    $ids = json_decode((string) ($answer['selected_option_ids'] ?? ''), true);
                    if (!is_array($ids)) {
                        $ids = $answer['selected_option_id'] !== null ? [(int) $answer['selected_option_id']] : [];
                    }
                    $saved['selected_option_ids'] = array_values(array_map('intval', $ids));
                }
                $q['saved_answer'] = $saved;
            }
        }
    }

    $section['questions'] = $questions;

    $response[] = $section;
}

/* =========================================
   FINAL RESPONSE
========================================= */

echo json_encode([
    "status" => true,
    "data" => [
        "category_id" => $category_id,
        "service_status" => $service_status,
        "sections" => $response
    ]
]);