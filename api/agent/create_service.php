<?php

ob_start();

header("Content-Type: application/json");

ini_set('display_errors', 0);
error_reporting(E_ALL);

require_once "../../config/db.php";
require_once "../helpers/response.php";
require_once "../helpers/mailer.php";

/* =========================================================
   SAFE JSON RESPONSE
========================================================= */

function safeResponse($status, $message, $data = null, $errorCode = null, $httpCode = 200)
{
    if (ob_get_length()) {
        ob_clean();
    }

    http_response_code($httpCode);

    $payload = [
        "status" => $status,
        "message" => $message,
        "data" => $data
    ];

    if ($errorCode !== null) {
        $payload["error_code"] = $errorCode;
    }

    echo json_encode($payload);

    exit;
}

/**
 * Sends the JSON response to the app immediately and keeps the script running
 * for slow follow-up work (e-mail). Prevents app time-outs that previously caused
 * duplicate submissions and "Sync Failed".
 */
function respondAndContinue(array $payload)
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    ignore_user_abort(true);

    $body = json_encode($payload);

    header("Content-Type: application/json");
    header("Connection: close");
    header("Content-Length: " . strlen($body));

    echo $body;

    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    } else {
        flush();
    }
}

/* =========================================================
   GENERATE INVOICE NUMBER
========================================================= */

function generateInvoiceNumber(
    PDO $db,
    int $stateId,
    int $lgaId,
    int $categoryId
) {

    $stateCode = "ST";
    $lgaCode = "LG";
    $categoryCode = "SERVICE";

    /* ===============================
       STATE CODE
    =============================== */

    try {

        $stmt = $db->prepare("
            SELECT name
            FROM states
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([
            $stateId
        ]);

        $state = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($state && !empty($state['name'])) {

            $clean = strtoupper(
                preg_replace(
                    '/[^A-Za-z]/',
                    '',
                    $state['name']
                )
            );

            $stateCode = substr($clean, 0, 2);
        }

    } catch (Exception $e) {
    }

    /* ===============================
       LGA CODE
    =============================== */

    try {

        $stmt = $db->prepare("
            SELECT name
            FROM lgas
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([
            $lgaId
        ]);

        $lga = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($lga && !empty($lga['name'])) {

            $clean = strtoupper(
                preg_replace(
                    '/[^A-Za-z]/',
                    '',
                    $lga['name']
                )
            );

            $lgaCode = substr($clean, 0, 2);
        }

    } catch (Exception $e) {
    }

    /* ===============================
       CATEGORY CODE
    =============================== */

    try {

        $stmt = $db->prepare("
            SELECT name
            FROM service_categories
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([
            $categoryId
        ]);

        $category = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($category && !empty($category['name'])) {

            $clean = strtoupper(
                preg_replace(
                    '/[^A-Za-z]/',
                    '',
                    $category['name']
                )
            );

            $categoryCode = substr($clean, 0, 6);
        }

    } catch (Exception $e) {
    }

    $date = date("Ymd");

    $random = str_pad(
        rand(1, 99999),
        5,
        "0",
        STR_PAD_LEFT
    );

    return "{$stateCode}/{$lgaCode}/{$categoryCode}/{$date}/{$random}";
}

/* =========================================================
   READ JSON INPUT
========================================================= */

$raw = file_get_contents("php://input");

$data = json_decode($raw, true);

if (!$data || !is_array($data)) {
    safeResponse(false, "Invalid JSON input");
}

/* =========================================================
   TOKEN VALIDATION
========================================================= */

$token = trim($data['token'] ?? '');

if ($token === '') {
    safeResponse(false, "Token required");
}

try {

    $stmt = $db->prepare("
        SELECT id, full_name, role
        FROM users
        WHERE api_token = :token
        AND token_expiry > NOW()
        LIMIT 1
    ");

    $stmt->execute([
        'token' => $token
    ]);

    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        safeResponse(false, "Your session has expired. Please log in again to sync.", null, "AUTH_EXPIRED", 401);
    }

    if ((int)$user['role'] !== 3) {
        safeResponse(false, "Only field agents can register businesses.", null, "FORBIDDEN", 403);
    }

    $agentId = (int)$user['id'];

} catch (PDOException $e) {

    safeResponse(false, "Authentication failed", null, "AUTH_FAILED", 500);
}

/* =========================================================
   REQUIRED FIELDS
========================================================= */

$businessName = trim($data['business_name'] ?? '');
$address      = trim($data['address'] ?? '');
$categoryId   = (int)($data['category_id'] ?? 0);
$stateId      = (int)($data['state_id'] ?? 0);
$lgaId        = (int)($data['lga_id'] ?? 0);
$email        = trim($data['email'] ?? '');
$contactName  = trim($data['contact_person'] ?? '');
$phone        = trim($data['phone'] ?? '');

/* =========================================================
   OPTIONAL FIELDS
========================================================= */

$rooms  = isset($data['rooms']) && is_numeric($data['rooms']) ? (int)$data['rooms'] : null;
$floors = isset($data['floors']) && is_numeric($data['floors']) ? (int)$data['floors'] : null;

$description = trim((string)($data['description'] ?? ''));

$latitude  = isset($data['latitude'])  && is_numeric($data['latitude'])  ? (float)$data['latitude']  : null;
$longitude = isset($data['longitude']) && is_numeric($data['longitude']) ? (float)$data['longitude'] : null;

if ($latitude !== null && (abs($latitude) > 90 || abs($longitude ?? 0) > 180)) {
    $latitude = $longitude = null;
}

$dynamicFields = $data['dynamic_fields'] ?? [];

/* =========================================================
   VALIDATION
========================================================= */

if (
    $businessName === '' ||
    $address === '' ||
    $categoryId <= 0 ||
    $stateId <= 0 ||
    $lgaId <= 0 ||
    $email === '' ||
    $phone === '' ||
    $contactName === ''
) {
    safeResponse(false, "Missing required fields", null, "VALIDATION");
}

/* =========================================================
   START TRANSACTION
========================================================= */

try {

    $db->beginTransaction();

    /* =====================================================
       IDEMPOTENCY / DUPLICATE BUSINESS
       If this agent already created the same business at the same
       location (e.g. the app timed out and retried), return the
       existing record instead of failing. This was a major cause of
       "Sync Failed" and of offline answers/images being discarded.
    ===================================================== */

    $stmt = $db->prepare("
        SELECT id, owner_id, agent_id, invoice_number
        FROM services
        WHERE business_name = ?
        AND state_id = ?
        AND lga_id = ?
        LIMIT 1
    ");

    $stmt->execute([
        $businessName,
        $stateId,
        $lgaId
    ]);

    $existing = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($existing) {

        $db->rollBack();

        if ((int)$existing['agent_id'] === $agentId) {
            safeResponse(
                true,
                "Service already registered",
                [
                    "service_id" => (int)$existing['id'],
                    "owner_id" => (int)$existing['owner_id'],
                    "invoice_number" => $existing['invoice_number'],
                    "already_exists" => true
                ]
            );
        }

        safeResponse(
            false,
            "This business already exists in selected location",
            null,
            "DUPLICATE_BUSINESS",
            409
        );
    }

    /* =====================================================
       BUSINESS OWNER ACCOUNT
       Re-use an existing owner account (same e-mail) so one
       operator can own several facilities.
    ===================================================== */

    $stmt = $db->prepare("
        SELECT id, role
        FROM users
        WHERE email = ?
        LIMIT 1
    ");

    $stmt->execute([
        $email
    ]);

    $existingUser = $stmt->fetch(PDO::FETCH_ASSOC);

    $isNewOwner = !$existingUser;

    if ($existingUser && (int)$existingUser['role'] !== 4) {

        $db->rollBack();

        safeResponse(
            false,
            "This e-mail address belongs to another type of account. Use the business owner's own e-mail.",
            null,
            "EMAIL_IN_USE",
            409
        );
    }

    $username = null;
    $passwordPlain = null;

    if ($isNewOwner) {

        /* ---------- username ---------- */

        $usernameBase = strtolower(
            preg_replace('/[^a-zA-Z0-9]/', '', $businessName)
        ) ?: 'owner';

        $username = substr($usernameBase, 0, 20) . random_int(100, 999);

        /* ---------- password ---------- */

        $passwordPlain = substr(
            str_shuffle("abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789"),
            0,
            10
        );

        $passwordHash = password_hash(
            $passwordPlain,
            PASSWORD_BCRYPT
        );

        $stmt = $db->prepare("
            INSERT INTO users
            (
                full_name,
                email,
                phone,
                username,
                password,
                role,
                state_id,
                lga_id,
                status,
                approved,
                created_at,
                updated_at
            )
            VALUES
            (
                ?,
                ?,
                ?,
                ?,
                ?,
                4,
                ?,
                ?,
                1,
                0,
                NOW(),
                NOW()
            )
        ");

        $stmt->execute([
            $contactName,
            $email,
            $phone,
            $username,
            $passwordHash,
            $stateId,
            $lgaId
        ]);

        $ownerId = (int)$db->lastInsertId();

    } else {

        $ownerId = (int)$existingUser['id'];
    }

    /* =====================================================
       GENERATE INVOICE
    ===================================================== */

    $invoiceNumber = generateInvoiceNumber(
        $db,
        $stateId,
        $lgaId,
        $categoryId
    );

    /* =====================================================
       CREATE SERVICE
    ===================================================== */

    $stmt = $db->prepare("
        INSERT INTO services
        (
            business_name,
            owner_id,
            agent_id,
            category_id,
            state_id,
            lga_id,
            address,
            invoice_number,
            status,
            payment_status,
            questionnaire_completed,
            rating_source,
            number_of_rooms,
            number_of_floors,
            description,
            latitude,
            longitude,
            is_public,
            created_at,
            updated_at
        )
        VALUES
        (
            :business_name,
            :owner_id,
            :agent_id,
            :category_id,
            :state_id,
            :lga_id,
            :address,
            :invoice_number,
            'pending',
            'pending',
            0,
            'auto',
            :rooms,
            :floors,
            :description,
            :latitude,
            :longitude,
            1,
            NOW(),
            NOW()
        )
    ");

    $stmt->execute([
        'business_name'  => $businessName,
        'owner_id'       => $ownerId,
        'agent_id'       => $agentId,
        'category_id'    => $categoryId,
        'state_id'       => $stateId,
        'lga_id'         => $lgaId,
        'address'        => $address,
        'invoice_number' => $invoiceNumber,
        'rooms'          => $rooms,
        'floors'         => $floors,
        'description'    => $description,
        'latitude'       => $latitude,
        'longitude'      => $longitude,
    ]);

    $serviceId = (int)$db->lastInsertId();

    /* =====================================================
       SAVE DYNAMIC FIELDS
    ===================================================== */

    if (
        is_array($dynamicFields) &&
        !empty($dynamicFields)
    ) {

        foreach ($dynamicFields as $field) {

            $fieldId = (int)($field['field_id'] ?? 0);

            $fieldKey = trim(
                $field['field_key'] ?? ''
            );

            $fieldValue = trim(
                (string)($field['field_value'] ?? '')
            );

            if (
                $fieldId <= 0 ||
                $fieldKey === ''
            ) {
                continue;
            }

            $stmt = $db->prepare("
                INSERT INTO service_dynamic_values
                (
                    service_id,
                    field_id,
                    field_key,
                    field_value,
                    created_at
                )
                VALUES
                (
                    ?, ?, ?, ?, NOW()
                )
            ");

            $stmt->execute([
                $serviceId,
                $fieldId,
                $fieldKey,
                $fieldValue
            ]);

            /* =============================================
               AUTO UPDATE MAIN SERVICES TABLE
            ============================================= */

            if ($fieldKey === "number_of_rooms") {

                $update = $db->prepare("
                    UPDATE services
                    SET number_of_rooms = ?
                    WHERE id = ?
                ");

                $update->execute([
                    $fieldValue,
                    $serviceId
                ]);
            }

            if ($fieldKey === "number_of_floors") {

                $update = $db->prepare("
                    UPDATE services
                    SET number_of_floors = ?
                    WHERE id = ?
                ");

                $update->execute([
                    $fieldValue,
                    $serviceId
                ]);
            }
        }
    }

    /* =====================================================
       COMMIT
    ===================================================== */

    $db->commit();

} catch (PDOException $e) {

    if ($db->inTransaction()) {
        $db->rollBack();
    }

    if ($e->getCode() == 23000) {

        safeResponse(
            false,
            "Duplicate entry detected",
            null,
            "DUPLICATE",
            409
        );
    }

    error_log("[create_service] " . $e->getMessage());

    safeResponse(
        false,
        "Service creation failed. Please try again.",
        null,
        "SERVER_ERROR",
        500
    );
}

/* =========================================================
   SUCCESS RESPONSE (sent before the e-mail so the app never times out)
========================================================= */

respondAndContinue([
    "status" => true,
    "message" => "Service created successfully",
    "data" => [
        "service_id" => $serviceId,
        "owner_id" => $ownerId,
        "username" => $username,
        "invoice_number" => $invoiceNumber,
        "new_owner_account" => $isNewOwner
    ]
]);

/* =========================================================
   SEND LOGIN EMAIL (new owner accounts only)
========================================================= */

if ($isNewOwner) {
    try {
        sendLoginCredentialsMail(
            $email,
            $contactName,
            $username,
            $passwordPlain,
            $businessName
        );
    } catch (Throwable $e) {
        error_log("[create_service] credentials e-mail failed: " . $e->getMessage());
    }
}

exit;
