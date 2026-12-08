<?php

/*
|--------------------------------------------------------------------------
| EDRIC / ABSSIN - VALIDATE CUSTOMER
|--------------------------------------------------------------------------
|
| Flow:
|
| Flutter
|    ↓
| This API
|    ↓
| Check if ABSSIN is enabled for state
|    ↓
| Call Edric validate-customer
|    ↓
| If valid
|    ↓
| Store/update customer in DB
|    ↓
| Read saved customer from DB
|    ↓
| Return saved customer to Flutter
|
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';

require_once __DIR__ . '/../config/abssin.php';

// Connection settings are managed in Super Admin → ABSSIN Integration.
define('EDRIC_BASE_URL', abssin_config($db)['base_url']);
define('EDRIC_VALIDATE_ENDPOINT', '/' . ltrim(abssin_config($db)['endpoints']['validate'], '/'));

define('EDRIC_TIMEOUT', abssin_config($db)['timeout']);
const EDRIC_MAX_RETRIES = 3;

header('Content-Type: application/json; charset=utf-8');

/*
|--------------------------------------------------------------------------
| JSON RESPONSE
|--------------------------------------------------------------------------
*/

function edricCustomerJsonResponse(
    bool $success,
    string $message,
    array $extra = [],
    int $httpCode = 200
): void {
    http_response_code($httpCode);

    echo json_encode(
        array_merge(
            [
                'success' => $success,
                'message' => $message,
            ],
            $extra
        ),
        JSON_PRETTY_PRINT |
        JSON_UNESCAPED_SLASHES |
        JSON_UNESCAPED_UNICODE
    );

    exit;
}

/*
|--------------------------------------------------------------------------
| ERROR HANDLER
|--------------------------------------------------------------------------
*/

set_error_handler(
    function (
        int $severity,
        string $message,
        string $file,
        int $line
    ) {
        if (!(error_reporting() & $severity)) {
            return false;
        }

        throw new ErrorException(
            $message,
            0,
            $severity,
            $file,
            $line
        );
    }
);

/*
|--------------------------------------------------------------------------
| EXCEPTION HANDLER
|--------------------------------------------------------------------------
*/

set_exception_handler(
    function (Throwable $e) {
        error_log(
            '[EDRIC CUSTOMER VALIDATION] ' .
            $e->getMessage() .
            ' | File: ' .
            $e->getFile() .
            ' | Line: ' .
            $e->getLine()
        );

        edricCustomerJsonResponse(
            false,
            $e->getMessage(),
            [
                'error_type' => 'uncaught_exception',
                'error_code' => 'EDRIC_VALIDATE_UNCAUGHT_EXCEPTION',
            ],
            500
        );
    }
);

/*
|--------------------------------------------------------------------------
| METHOD CHECK
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    edricCustomerJsonResponse(
        false,
        'This endpoint only accepts POST requests.',
        [
            'error_type' => 'method_not_allowed',
            'error_code' => 'EDRIC_METHOD_NOT_ALLOWED',
        ],
        405
    );
}

/*
|--------------------------------------------------------------------------
| DATABASE CHECK
|--------------------------------------------------------------------------
*/

if (!isset($db) || !($db instanceof PDO)) {
    edricCustomerJsonResponse(
        false,
        'Database connection was not found.',
        [
            'error_type' => 'database_connection',
            'error_code' => 'EDRIC_DB_CONNECTION',
        ],
        500
    );
}

$db->setAttribute(
    PDO::ATTR_ERRMODE,
    PDO::ERRMODE_EXCEPTION
);

/*
|--------------------------------------------------------------------------
| READ REQUEST
|--------------------------------------------------------------------------
*/

$rawBody = file_get_contents('php://input');

$input = json_decode(
    (string) $rawBody,
    true
);

if (!is_array($input)) {
    edricCustomerJsonResponse(
        false,
        'Invalid JSON request body.',
        [
            'error_type' => 'invalid_request',
            'error_code' => 'EDRIC_INVALID_BODY',
        ],
        400
    );
}

$token = isset($input['token'])
    ? trim((string) $input['token'])
    : '';

$customerId = isset($input['customerId'])
    ? trim((string) $input['customerId'])
    : '';

$stateId = isset($input['state_id'])
    ? (int) $input['state_id']
    : null;

/*
|--------------------------------------------------------------------------
| INPUT VALIDATION
|--------------------------------------------------------------------------
*/

if ($token === '') {
    edricCustomerJsonResponse(
        false,
        'You must be logged in to validate a customer.',
        [
            'error_type' => 'unauthorized',
            'error_code' => 'EDRIC_UNAUTHORIZED',
        ],
        401
    );
}

if ($customerId === '') {
    edricCustomerJsonResponse(
        false,
        'ABSSIN / Customer ID is required.',
        [
            'error_type' => 'validation_error',
            'error_code' => 'EDRIC_MISSING_CUSTOMER_ID',
        ],
        422
    );
}

/*
|--------------------------------------------------------------------------
| DETERMINE IF ABSSIN IS REQUIRED
|--------------------------------------------------------------------------
*/

$abssinRequired = false;

if ($stateId !== null && $stateId > 0) {
    try {
        $stmt = $db->prepare(
            "
            SELECT enabled
            FROM edric_api_enabled_states
            WHERE state_id = :state_id
            LIMIT 1
            "
        );

        $stmt->execute([
            ':state_id' => $stateId,
        ]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        $abssinRequired =
            $row !== false &&
            (int) $row['enabled'] === 1;

    } catch (Throwable $e) {

        error_log(
            '[EDRIC CUSTOMER VALIDATION] ' .
            'State lookup failed: ' .
            $e->getMessage()
        );

        /*
         * Fail safe:
         * If we cannot determine state configuration,
         * don't block the normal service flow.
         */
        $abssinRequired = false;
    }
}

/*
|--------------------------------------------------------------------------
| ABSSIN NOT REQUIRED
|--------------------------------------------------------------------------
*/

// Integration switched off globally (postponed) → never required.
$abssinRequired = $abssinRequired && abssin_is_active($db);

if (!$abssinRequired) {
    edricCustomerJsonResponse(
        true,
        'ABSSIN validation is not required for this state.',
        [
            'abssin_required' => false,
            'validated' => false,
            'customer' => null,
        ],
        200
    );
}

/*
|--------------------------------------------------------------------------
| CALL EDRIC API
|--------------------------------------------------------------------------
*/

function edricValidateCustomerRequest(
    string $customerId
): array {

    $url =
        rtrim(EDRIC_BASE_URL, '/') .
        EDRIC_VALIDATE_ENDPOINT;

    $lastError = null;
    $lastHttp = 0;

    for (
        $attempt = 1;
        $attempt <= EDRIC_MAX_RETRIES;
        $attempt++
    ) {

        $curl = curl_init();

        if ($curl === false) {
            return [
                'success' => false,
                'http_code' => 0,
                'error_type' => 'curl_initialization',
                'error_code' => 'EDRIC_CURL_INIT',
                'error' => 'Unable to initialize cURL.',
                'data' => null,
            ];
        }

        curl_setopt_array(
            $curl,
            [
                CURLOPT_URL => $url,

                CURLOPT_RETURNTRANSFER => true,

                CURLOPT_FOLLOWLOCATION => true,

                CURLOPT_CONNECTTIMEOUT => EDRIC_TIMEOUT,

                CURLOPT_TIMEOUT => EDRIC_TIMEOUT,

                CURLOPT_CUSTOMREQUEST => 'POST',

                CURLOPT_HTTPHEADER => [
                    ...abssin_auth_header_lines(),
                    'Accept: application/json',
                    'Content-Type: application/json',
                ],

                CURLOPT_POSTFIELDS => json_encode(
                    [
                        'customerId' => $customerId,
                    ],
                    JSON_UNESCAPED_SLASHES |
                    JSON_UNESCAPED_UNICODE
                ),

                CURLOPT_SSL_VERIFYPEER => true,

                CURLOPT_SSL_VERIFYHOST => 2,
            ]
        );

        $rawResponse = curl_exec($curl);

        $curlError = curl_error($curl);

        $curlErrno = curl_errno($curl);

        $httpCode = (int) curl_getinfo(
            $curl,
            CURLINFO_HTTP_CODE
        );

        curl_close($curl);

        $lastHttp = $httpCode;

        /*
        |--------------------------------------------------------------------------
        | CURL ERROR
        |--------------------------------------------------------------------------
        */

        if (
            $rawResponse === false ||
            $curlError !== ''
        ) {

            $lastError =
                $curlError !== ''
                    ? $curlError
                    : 'Unknown cURL error.';

            if ($attempt < EDRIC_MAX_RETRIES) {
                sleep($attempt);
                continue;
            }

            return [
                'success' => false,
                'http_code' => $httpCode,
                'error_type' => 'curl_request',
                'error_code' => 'EDRIC_CURL_' . $curlErrno,
                'error' => $lastError,
                'data' => null,
            ];
        }

        /*
        |--------------------------------------------------------------------------
        | EMPTY RESPONSE
        |--------------------------------------------------------------------------
        */

        if (trim((string) $rawResponse) === '') {
            return [
                'success' => false,
                'http_code' => $httpCode,
                'error_type' => 'empty_response',
                'error_code' => 'EDRIC_EMPTY_RESPONSE',
                'error' => 'Edric API returned an empty response.',
                'data' => null,
            ];
        }

        /*
        |--------------------------------------------------------------------------
        | JSON
        |--------------------------------------------------------------------------
        */

        $data = json_decode(
            $rawResponse,
            true
        );

        if (json_last_error() !== JSON_ERROR_NONE) {
            return [
                'success' => false,
                'http_code' => $httpCode,
                'error_type' => 'invalid_json',
                'error_code' => 'EDRIC_INVALID_JSON',
                'error' => 'Edric API returned invalid JSON.',
                'data' => null,
                'raw_response' => $rawResponse,
            ];
        }

        /*
         * Edric may return HTTP 200 with status=false
         * when customer is invalid.
         *
         * Therefore return the response as-is.
         */

        return [
            'success' => true,
            'http_code' => $httpCode,
            'data' => $data,
        ];
    }

    return [
        'success' => false,
        'http_code' => $lastHttp,
        'error_type' => 'request_failed',
        'error_code' => 'EDRIC_REQUEST_FAILED',
        'error' => $lastError ??
            'Edric API request failed.',
        'data' => null,
    ];
}

/*
|--------------------------------------------------------------------------
| RUN EDRIC VALIDATION
|--------------------------------------------------------------------------
*/

$edricResult =
    edricValidateCustomerRequest($customerId);

if (!$edricResult['success']) {

    edricCustomerJsonResponse(
        false,
        $edricResult['error'] ??
            'ABSSIN verification failed.',
        [
            'abssin_required' => true,
            'validated' => false,
            'customer' => null,

            'error_type' =>
                $edricResult['error_type'] ??
                'unknown',

            'error_code' =>
                $edricResult['error_code'] ??
                'EDRIC_UNKNOWN',

            'http_code' =>
                $edricResult['http_code'] ??
                0,
        ],
        502
    );
}

$edricData = $edricResult['data'];

/*
|--------------------------------------------------------------------------
| CHECK EDRIC RESPONSE
|--------------------------------------------------------------------------
|
| Expected:
|
| {
|   "status": true,
|   "statusCode": "00",
|   "message": "Valid",
|   "customer": {
|       "customerId": "...",
|       "name": "...",
|       "phone": "...",
|       "email": "..."
|   }
| }
|
|--------------------------------------------------------------------------
*/

$isValid =
    is_array($edricData) &&
    ($edricData['status'] ?? false) === true;

$customer =
    (
        $isValid &&
        isset($edricData['customer']) &&
        is_array($edricData['customer'])
    )
        ? $edricData['customer']
        : null;

/*
|--------------------------------------------------------------------------
| INVALID CUSTOMER
|--------------------------------------------------------------------------
*/

if (!$isValid || $customer === null) {

    edricCustomerJsonResponse(
        false,

        is_array($edricData) &&
        !empty($edricData['message'])

            ? (string) $edricData['message']

            : 'Customer / ABSSIN number could not be validated.',

        [
            'abssin_required' => true,

            'validated' => false,

            'customer' => null,

            'api_response' => $edricData,
        ],

        200
    );
}

/*
|--------------------------------------------------------------------------
| EXTRACT CUSTOMER DATA
|--------------------------------------------------------------------------
*/

$savedCustomerId =
    trim(
        (string) (
            $customer['customerId'] ??
            $customerId
        )
    );

$name =
    isset($customer['name'])
        ? trim((string) $customer['name'])
        : null;

$phone =
    isset($customer['phone'])
        ? trim((string) $customer['phone'])
        : null;

$email =
    isset($customer['email'])
        ? trim((string) $customer['email'])
        : null;

$status =
    isset($edricData['status'])
        ? (int) ((bool) $edricData['status'])
        : 1;

$statusCode =
    isset($edricData['statusCode'])
        ? (string) $edricData['statusCode']
        : null;

$message =
    isset($edricData['message'])
        ? (string) $edricData['message']
        : 'Valid';

/*
|--------------------------------------------------------------------------
| STORE / UPDATE CUSTOMER
|--------------------------------------------------------------------------
|
| IMPORTANT:
|
| This matches your actual table:
|
| customerId
| name
| phone
| email
| status
| statusCode
| message
| created_at
| updated_at
|
|--------------------------------------------------------------------------
*/

try {

    /*
    |--------------------------------------------------------------------------
    | CHECK IF CUSTOMER ALREADY EXISTS
    |--------------------------------------------------------------------------
    */

    $checkStmt = $db->prepare(
        "
        SELECT *
        FROM edric_api_validated_customers
        WHERE customerId = :customerId
        LIMIT 1
        "
    );

    $checkStmt->execute([
        ':customerId' => $savedCustomerId,
    ]);

    $existingCustomer =
        $checkStmt->fetch(PDO::FETCH_ASSOC);

    /*
    |--------------------------------------------------------------------------
    | UPDATE EXISTING CUSTOMER
    |--------------------------------------------------------------------------
    */

    if ($existingCustomer !== false) {

        $updateStmt = $db->prepare(
            "
            UPDATE edric_api_validated_customers
            SET
                name = :name,
                phone = :phone,
                email = :email,
                status = :status,
                statusCode = :statusCode,
                message = :message,
                updated_at = NOW()
            WHERE customerId = :customerId
            "
        );

        $updateStmt->execute([
            ':customerId' => $savedCustomerId,
            ':name' => $name,
            ':phone' => $phone,
            ':email' => $email,
            ':status' => $status,
            ':statusCode' => $statusCode,
            ':message' => $message,
        ]);

    } else {

        /*
        |--------------------------------------------------------------------------
        | INSERT NEW CUSTOMER
        |--------------------------------------------------------------------------
        */

        $insertStmt = $db->prepare(
            "
            INSERT INTO edric_api_validated_customers
            (
                customerId,
                name,
                phone,
                email,
                status,
                statusCode,
                message,
                created_at,
                updated_at
            )
            VALUES
            (
                :customerId,
                :name,
                :phone,
                :email,
                :status,
                :statusCode,
                :message,
                NOW(),
                NOW()
            )
            "
        );

        $insertStmt->execute([
            ':customerId' => $savedCustomerId,
            ':name' => $name,
            ':phone' => $phone,
            ':email' => $email,
            ':status' => $status,
            ':statusCode' => $statusCode,
            ':message' => $message,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | READ THE SAVED RECORD BACK FROM DATABASE
    |--------------------------------------------------------------------------
    |
    | This means Flutter receives the actual stored DB record,
    | not just the raw Edric response.
    |
    |--------------------------------------------------------------------------
    */

    $savedStmt = $db->prepare(
        "
        SELECT
            customerId,
            name,
            phone,
            email,
            status,
            statusCode,
            message,
            created_at,
            updated_at
        FROM edric_api_validated_customers
        WHERE customerId = :customerId
        LIMIT 1
        "
    );

    $savedStmt->execute([
        ':customerId' => $savedCustomerId,
    ]);

    $savedCustomer =
        $savedStmt->fetch(PDO::FETCH_ASSOC);

    /*
    |--------------------------------------------------------------------------
    | DATABASE SAVE FAILED
    |--------------------------------------------------------------------------
    */

    if ($savedCustomer === false) {

        edricCustomerJsonResponse(
            false,
            'Customer was validated but could not be retrieved from the database.',
            [
                'abssin_required' => true,
                'validated' => false,
                'customer' => null,
            ],
            500
        );
    }

    /*
    |--------------------------------------------------------------------------
    | SUCCESS
    |--------------------------------------------------------------------------
    */

    edricCustomerJsonResponse(
        true,

        'Customer validated and saved successfully.',

        [
            'abssin_required' => true,

            'validated' => true,

            /*
             * This is the actual record from DB.
             */
            'customer' => [
                'customerId' =>
                    $savedCustomer['customerId'],

                'name' =>
                    $savedCustomer['name'],

                'phone' =>
                    $savedCustomer['phone'],

                'email' =>
                    $savedCustomer['email'],

                'status' =>
                    $savedCustomer['status'],

                'statusCode' =>
                    $savedCustomer['statusCode'],

                'message' =>
                    $savedCustomer['message'],

                'created_at' =>
                    $savedCustomer['created_at'],

                'updated_at' =>
                    $savedCustomer['updated_at'],
            ],
        ],

        200
    );

} catch (Throwable $e) {

    error_log(
        '[EDRIC CUSTOMER DB SAVE] ' .
        $e->getMessage()
    );

    edricCustomerJsonResponse(
        false,
        'Customer was validated but could not be saved to the database.',
        [
            'error_type' => 'database_save_error',
            'error_code' => 'EDRIC_CUSTOMER_DB_SAVE',
        ],
        500
    );
}