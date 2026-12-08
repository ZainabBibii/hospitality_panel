<?php

ob_start();

header("Content-Type: application/json");

ini_set('display_errors', 0);
error_reporting(E_ALL);

require_once __DIR__ . "/../../config/db.php";

/* =========================================================
   SAFE JSON RESPONSE
========================================================= */

function safeResponse(
    bool $status,
    string $message,
    $data = null,
    int $statusCode = 200
) {

    http_response_code($statusCode);

    if (ob_get_length()) {
        ob_clean();
    }

    echo json_encode([
        "status" => $status,
        "message" => $message,
        "data" => $data
    ]);

    exit;
}

/* =========================================================
   READ JSON INPUT
========================================================= */

$raw = file_get_contents("php://input");

if (!$raw) {

    safeResponse(
        false,
        "Empty request body",
        null,
        400
    );
}

$data = json_decode($raw, true);

if (
    json_last_error() !== JSON_ERROR_NONE ||
    !is_array($data)
) {

    safeResponse(
        false,
        "Invalid JSON input",
        [
            "json_error" => json_last_error_msg()
        ],
        400
    );
}

/* =========================================================
   AUTH (agent token)
========================================================= */

require_once __DIR__ . "/../helpers/agent_auth.php";

$agent = requireAgentToken($db, $data['token'] ?? null);

/* =========================================================
   REQUEST VALUES
========================================================= */

$serviceId = (int)($data['service_id'] ?? 0);

if ($serviceId > 0) {
    requireAgentService($db, $agent, $serviceId);
}

$fieldId = (int)($data['field_id'] ?? 0);

$optionId = !empty($data['option_id'])
    ? (int)$data['option_id']
    : null;

$fieldKey = trim(
    $data['field_key'] ?? ''
);

$answerText = trim(
    $data['answer_text']
        ?? $data['answer_value']
        ?? $data['field_value']
        ?? ''
);

$answerValue = trim(
    $data['answer_value']
        ?? $data['field_value']
        ?? $answerText
);

/* =========================================================
   VALIDATION
========================================================= */

if ($serviceId <= 0) {

    safeResponse(
        false,
        "Invalid service ID",
        null,
        400
    );
}

if ($fieldKey === '') {

    safeResponse(
        false,
        "Field key is required",
        null,
        400
    );
}

/* =========================================================
   VALIDATE SERVICE
========================================================= */

try {

    $stmt = $db->prepare("
        SELECT id
        FROM services
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([
        $serviceId
    ]);

    $service = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$service) {

        safeResponse(
            false,
            "Service not found",
            null,
            404
        );
    }

} catch (PDOException $e) {

    safeResponse(
        false,
        "Failed to validate service",
        [
            "error" => $e->getMessage()
        ],
        500
    );
}

/* =========================================================
   AUTO DETECT FIELD ID
========================================================= */

try {

    if ($fieldId <= 0) {

        $stmt = $db->prepare("
            SELECT id
            FROM service_form_fields
            WHERE field_key = ?
            LIMIT 1
        ");

        $stmt->execute([
            $fieldKey
        ]);

        $field = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$field) {

            safeResponse(
                false,
                "Field not found",
                null,
                404
            );
        }

        $fieldId = (int)$field['id'];
    }

} catch (PDOException $e) {

    safeResponse(
        false,
        "Failed to fetch field",
        [
            "error" => $e->getMessage()
        ],
        500
    );
}

/* =========================================================
   VALIDATE FIELD
========================================================= */

try {

    $stmt = $db->prepare("
        SELECT id
        FROM service_form_fields
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([
        $fieldId
    ]);

    $field = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$field) {

        safeResponse(
            false,
            "Invalid field",
            null,
            404
        );
    }

} catch (PDOException $e) {

    safeResponse(
        false,
        "Field validation failed",
        [
            "error" => $e->getMessage()
        ],
        500
    );
}

/* =========================================================
   VALIDATE OPTION
========================================================= */

if ($optionId !== null) {

    try {

        $stmt = $db->prepare("
            SELECT id
            FROM service_form_field_options
            WHERE id = ?
            AND field_id = ?
            LIMIT 1
        ");

        $stmt->execute([
            $optionId,
            $fieldId
        ]);

        $option = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$option) {

            safeResponse(
                false,
                "Invalid option selected",
                null,
                404
            );
        }

    } catch (PDOException $e) {

        safeResponse(
            false,
            "Option validation failed",
            [
                "error" => $e->getMessage()
            ],
            500
        );
    }
}

/* =========================================================
   SAVE DYNAMIC FIELD
========================================================= */

try {

    $db->beginTransaction();

    /* =====================================================
       CHECK EXISTING
    ===================================================== */

    $stmt = $db->prepare("
        SELECT id
        FROM service_dynamic_answers
        WHERE service_id = ?
        AND field_id = ?
        LIMIT 1
    ");

    $stmt->execute([
        $serviceId,
        $fieldId
    ]);

    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    /* =====================================================
       UPDATE
    ===================================================== */

    if ($existing) {

        $stmt = $db->prepare("
            UPDATE service_dynamic_answers
            SET
                option_id = :option_id,
                field_key = :field_key,
                answer_text = :answer_text,
                answer_value = :answer_value,
                updated_at = NOW()
            WHERE id = :id
        ");

        $stmt->execute([
            'option_id' => $optionId,
            'field_key' => $fieldKey,
            'answer_text' => $answerText,
            'answer_value' => $answerValue,
            'id' => $existing['id']
        ]);

        $savedId = (int)$existing['id'];

    } else {

        /* =================================================
           INSERT
        ================================================= */

        $stmt = $db->prepare("
            INSERT INTO service_dynamic_answers
            (
                service_id,
                field_id,
                option_id,
                field_key,
                answer_text,
                answer_value,
                created_at,
                updated_at
            )
            VALUES
            (
                :service_id,
                :field_id,
                :option_id,
                :field_key,
                :answer_text,
                :answer_value,
                NOW(),
                NOW()
            )
        ");

        $stmt->execute([
            'service_id' => $serviceId,
            'field_id' => $fieldId,
            'option_id' => $optionId,
            'field_key' => $fieldKey,
            'answer_text' => $answerText,
            'answer_value' => $answerValue
        ]);

        $savedId = (int)$db->lastInsertId();
    }

    /* =====================================================
       FETCH SAVED RECORD
    ===================================================== */

    $stmt = $db->prepare("
        SELECT *
        FROM service_dynamic_answers
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([
        $savedId
    ]);

    $savedAnswer = $stmt->fetch(PDO::FETCH_ASSOC);

    $db->commit();

    safeResponse(
        true,
        "Dynamic field saved successfully",
        [
            "saved_answer" => $savedAnswer
        ]
    );

} catch (PDOException $e) {

    if ($db->inTransaction()) {
        $db->rollBack();
    }

    safeResponse(
        false,
        "Failed to save dynamic field",
        [
            "error" => $e->getMessage(),
            "code" => $e->getCode()
        ],
        500
    );
}