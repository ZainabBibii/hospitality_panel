<?php
/*
|--------------------------------------------------------------------------
| AUTH
|--------------------------------------------------------------------------
|
| This endpoint performs a privileged write operation (syncing external
| data into the database), so it must be gated the same way the admin
| page is. Session must already be authenticated as Super Admin.
|
*/
require_once __DIR__ . '/../config/auth.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (
    !isset($_SESSION['role']) ||
    (int) $_SESSION['role'] !== ROLE_SUPERADMIN
) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => false,
        'message' => 'You are not authorized to perform this action.',
        'error_type' => 'unauthorized',
        'error_code' => 'EDRIC_UNAUTHORIZED'
    ], JSON_PRETTY_PRINT);
    exit;
}

/*
|--------------------------------------------------------------------------
| DATABASE
|--------------------------------------------------------------------------
|
| config/db.php exposes the shared connection as $db (PDO instance) -
| this must match whatever variable name db.php actually sets.
|
*/
require_once __DIR__ . '/../config/db.php';

/*
|--------------------------------------------------------------------------
| CONFIGURATION
|--------------------------------------------------------------------------
*/
require_once __DIR__ . '/../config/abssin.php';

// Connection settings are managed in Super Admin → ABSSIN Integration.
define('EDRIC_BASE_URL', abssin_config($db)['base_url']);
define('EDRIC_TIMEOUT', abssin_config($db)['timeout']);
const EDRIC_MAX_RETRIES = 3;

/*
|--------------------------------------------------------------------------
| JSON RESPONSE HEADER
|--------------------------------------------------------------------------
*/
header('Content-Type: application/json; charset=utf-8');

/*
|--------------------------------------------------------------------------
| PHP ERROR HANDLER
|--------------------------------------------------------------------------
|
| Convert PHP warnings/notices into exceptions so the API always returns
| JSON instead of unexpected HTML.
|
*/
set_error_handler(function (int $severity, string $message, string $file, int $line) {
    // Respect @-suppressed errors.
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

/*
|--------------------------------------------------------------------------
| JSON RESPONSE HELPER
|--------------------------------------------------------------------------
*/
function edricJsonResponse(
    bool $success,
    string $message,
    array $extra = [],
    int $httpCode = 200
): void {
    http_response_code($httpCode);
    $response = array_merge(
        [
            'success' => $success,
            'message' => $message
        ],
        $extra
    );
    echo json_encode(
        $response,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
    );
    exit;
}

/*
|--------------------------------------------------------------------------
| GLOBAL EXCEPTION HANDLER
|--------------------------------------------------------------------------
|
| Defined after edricJsonResponse() exists, and registered afterwards too,
| so it can always call it safely.
|
*/
set_exception_handler(function (Throwable $e) {
    error_log(
        '[EDRIC API SYNC UNCAUGHT] ' . $e->getMessage() .
        ' | File: ' . $e->getFile() .
        ' | Line: ' . $e->getLine()
    );

    edricJsonResponse(
        false,
        $e->getMessage(),
        [
            'error_type' => 'uncaught_exception',
            'error_code' => 'EDRIC_UNCAUGHT_EXCEPTION',
            'exception' => get_class($e),
            'file' => $e->getFile(),
            'line' => $e->getLine()
        ],
        500
    );
});

/*
|--------------------------------------------------------------------------
| DATABASE CHECK
|--------------------------------------------------------------------------
*/
if (!isset($db) || !($db instanceof PDO)) {
    edricJsonResponse(
        false,
        'Database connection ($db) was not found.',
        [
            'error_type' => 'database_connection',
            'error_code' => 'EDRIC_DB_CONNECTION'
        ],
        500
    );
}

try {
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (Throwable $e) {
    edricJsonResponse(
        false,
        $e->getMessage(),
        [
            'error_type' => 'database_configuration',
            'error_code' => 'EDRIC_DB_CONFIG',
            'exception' => get_class($e),
            'file' => $e->getFile(),
            'line' => $e->getLine()
        ],
        500
    );
}

/*
|--------------------------------------------------------------------------
| LOAD MERCHANT KEY FROM DATABASE
|--------------------------------------------------------------------------
|
| api_keys:
|   provider = edric_tech
|   status   = 1
|   api_key  = Edric Merchant Key
|
*/
function getEdricMerchantKey(PDO $db): string
{
    try {
        $stmt = $db->prepare("
            SELECT api_key, status
            FROM api_keys
            WHERE provider = :provider
            LIMIT 1
        ");
        $stmt->execute([':provider' => 'edric_tech']);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            throw new RuntimeException(
                'Edric Tech API configuration was not found in api_keys.'
            );
        }

        if ((int) ($row['status'] ?? 0) !== 1) {
            throw new RuntimeException(
                'Edric Tech API configuration exists but is disabled.'
            );
        }

        $merchantKey = trim((string) ($row['api_key'] ?? ''));

        if ($merchantKey === '') {
            throw new RuntimeException(
                'Edric Tech Merchant Key is empty in api_keys.'
            );
        }

        return $merchantKey;
    } catch (PDOException $e) {
        throw new RuntimeException(
            'Database error while loading Edric Tech Merchant Key: ' . $e->getMessage(),
            0,
            $e
        );
    }
}

/*
|--------------------------------------------------------------------------
| MASK MERCHANT KEY
|--------------------------------------------------------------------------
*/
function maskMerchantKey(string $key): string
{
    $length = strlen($key);
    if ($length <= 4) {
        return '****';
    }
    return str_repeat('*', $length - 4) . substr($key, -4);
}

/*
|--------------------------------------------------------------------------
| EDRIC API REQUEST
|--------------------------------------------------------------------------
*/
function edricApiRequest(
    string $method,
    string $endpoint,
    string $merchantKey,
    ?array $payload = null
): array {
    $url = rtrim(EDRIC_BASE_URL, '/') . '/' . ltrim($endpoint, '/');
    $lastError = null;
    $lastHttpCode = 0;

    for ($attempt = 1; $attempt <= EDRIC_MAX_RETRIES; $attempt++) {
        $curl = curl_init();

        if ($curl === false) {
            return [
                'success' => false,
                'http_code' => 0,
                'error_type' => 'curl_initialization',
                'error_code' => 'EDRIC_CURL_INIT',
                'error' => 'Unable to initialize cURL.',
                'data' => null,
                'url' => $url
            ];
        }

        $headers = [
            ...abssin_auth_header_lines(),
            'Accept: application/json',
            'Content-Type: application/json',
            'merchant-key: ' . $merchantKey
        ];

        $options = [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => EDRIC_TIMEOUT,
            CURLOPT_TIMEOUT => EDRIC_TIMEOUT,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2
        ];

        if ($payload !== null) {
            $jsonPayload = json_encode(
                $payload,
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            );

            if ($jsonPayload === false) {
                curl_close($curl);
                return [
                    'success' => false,
                    'http_code' => 0,
                    'error_type' => 'payload_encoding',
                    'error_code' => 'EDRIC_JSON_ENCODE',
                    'error' => json_last_error_msg(),
                    'data' => null,
                    'url' => $url
                ];
            }

            $options[CURLOPT_POSTFIELDS] = $jsonPayload;
        }

        curl_setopt_array($curl, $options);

        $rawResponse = curl_exec($curl);
        $curlError = curl_error($curl);
        $curlErrno = curl_errno($curl);
        $httpCode = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $contentType = curl_getinfo($curl, CURLINFO_CONTENT_TYPE);
        $totalTime = curl_getinfo($curl, CURLINFO_TOTAL_TIME);
        curl_close($curl);

        $lastHttpCode = $httpCode;

        /*
        | cURL-level error (network failure, DNS, timeout, SSL, etc.)
        */
        if ($rawResponse === false || $curlError !== '') {
            $lastError = $curlError !== '' ? $curlError : 'Unknown cURL error.';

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
                'url' => $url,
                'content_type' => $contentType,
                'response_time' => $totalTime,
                'attempts' => $attempt
            ];
        }

        /*
        | Empty response
        */
        if ($rawResponse === null || trim($rawResponse) === '') {
            return [
                'success' => false,
                'http_code' => $httpCode,
                'error_type' => 'empty_response',
                'error_code' => 'EDRIC_EMPTY_RESPONSE',
                'error' => 'Edric API returned an empty response.',
                'data' => null,
                'raw_response' => '',
                'url' => $url,
                'content_type' => $contentType,
                'response_time' => $totalTime,
                'attempts' => $attempt
            ];
        }

        /*
        | HTTP error - do NOT overwrite the API's raw error.
        */
        if ($httpCode < 200 || $httpCode >= 300) {
            $decodedError = json_decode($rawResponse, true);
            $apiMessage = null;

            if (is_array($decodedError)) {
                $apiMessage =
                    $decodedError['response_message']
                    ?? $decodedError['message']
                    ?? $decodedError['error']
                    ?? null;
            }

            return [
                'success' => false,
                'http_code' => $httpCode,
                'error_type' => 'http_error',
                'error_code' => 'EDRIC_HTTP_' . $httpCode,
                'error' => $apiMessage ?? "Edric API returned HTTP {$httpCode}.",
                'data' => is_array($decodedError) ? $decodedError : null,
                'raw_response' => $rawResponse,
                'url' => $url,
                'content_type' => $contentType,
                'response_time' => $totalTime,
                'attempts' => $attempt
            ];
        }

        /*
        | JSON decode
        */
        $data = json_decode($rawResponse, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return [
                'success' => false,
                'http_code' => $httpCode,
                'error_type' => 'invalid_json',
                'error_code' => 'EDRIC_INVALID_JSON',
                'error' => 'Edric API returned invalid JSON.',
                'json_error' => json_last_error_msg(),
                'data' => null,
                'raw_response' => $rawResponse,
                'url' => $url,
                'content_type' => $contentType,
                'response_time' => $totalTime,
                'attempts' => $attempt
            ];
        }

        /*
        | Success
        */
        return [
            'success' => true,
            'http_code' => $httpCode,
            'error_type' => null,
            'error_code' => null,
            'error' => null,
            'data' => $data,
            'raw_response' => $rawResponse,
            'url' => $url,
            'content_type' => $contentType,
            'response_time' => $totalTime,
            'attempts' => $attempt
        ];
    }

    return [
        'success' => false,
        'http_code' => $lastHttpCode,
        'error_type' => 'request_failed',
        'error_code' => 'EDRIC_REQUEST_FAILED',
        'error' => $lastError ?? 'Edric API request failed.',
        'data' => null,
        'url' => $url
    ];
}

/*
|--------------------------------------------------------------------------
| SYNC SECTORS
|--------------------------------------------------------------------------
*/
function syncEdricSectors(PDO $db, string $merchantKey): array
{
    $api = edricApiRequest('GET', '/sectors', $merchantKey);

    if (!$api['success']) {
        return [
            'success' => false,
            'count' => 0,
            'message' => $api['error'],
            'error_type' => $api['error_type'],
            'error_code' => $api['error_code'],
            'http_code' => $api['http_code'],
            'api_response' => $api['data'],
            'raw_response' => $api['raw_response'] ?? null,
            'url' => $api['url'] ?? null
        ];
    }

    $response = $api['data'];

    if (!is_array($response) || !isset($response['data']) || !is_array($response['data'])) {
        return [
            'success' => false,
            'count' => 0,
            'message' => 'Invalid sectors response format.',
            'error_type' => 'invalid_api_format',
            'error_code' => 'EDRIC_SECTORS_FORMAT',
            'response' => $response
        ];
    }

    $stmt = $db->prepare("
        INSERT INTO edric_api_sectors (id, sector_name)
        VALUES (:id, :sector_name)
        ON DUPLICATE KEY UPDATE
            sector_name = VALUES(sector_name)
    ");

    $count = 0;

    foreach ($response['data'] as $sector) {
        if (!isset($sector['id'])) {
            continue;
        }

        $stmt->execute([
            ':id' => (int) $sector['id'],
            ':sector_name' => $sector['sector_name'] ?? null
        ]);

        $count++;
    }

    return [
        'success' => true,
        'count' => $count,
        'message' => 'Sectors synchronized successfully.'
    ];
}

/*
|--------------------------------------------------------------------------
| SYNC STATES
|--------------------------------------------------------------------------
*/
function syncEdricStates(PDO $db, string $merchantKey): array
{
    $api = edricApiRequest('GET', '/location/states', $merchantKey);

    if (!$api['success']) {
        return [
            'success' => false,
            'count' => 0,
            'states' => [],
            'message' => $api['error'],
            'error_type' => $api['error_type'],
            'error_code' => $api['error_code'],
            'http_code' => $api['http_code'],
            'api_response' => $api['data'],
            'raw_response' => $api['raw_response'] ?? null,
            'url' => $api['url'] ?? null
        ];
    }

    $response = $api['data'];

    if (!is_array($response) || !isset($response['data']) || !is_array($response['data'])) {
        return [
            'success' => false,
            'count' => 0,
            'states' => [],
            'message' => 'Invalid states response format.',
            'error_type' => 'invalid_api_format',
            'error_code' => 'EDRIC_STATES_FORMAT',
            'response' => $response
        ];
    }

    $stmt = $db->prepare("
        INSERT INTO edric_api_states (idstates, jtb_idstates, state)
        VALUES (:idstates, :jtb_idstates, :state)
        ON DUPLICATE KEY UPDATE
            jtb_idstates = VALUES(jtb_idstates),
            state = VALUES(state)
    ");

    $count = 0;
    $states = [];

    foreach ($response['data'] as $state) {
        if (!isset($state['idstates'])) {
            continue;
        }

        $stateId = (int) $state['idstates'];

        $stmt->execute([
            ':idstates' => $stateId,
            ':jtb_idstates' => isset($state['jtb_idstates'])
                ? (int) $state['jtb_idstates']
                : null,
            ':state' => $state['state'] ?? null
        ]);

        $states[] = $state;
        $count++;
    }

    return [
        'success' => true,
        'count' => $count,
        'states' => $states,
        'message' => 'States synchronized successfully.'
    ];
}

/*
|--------------------------------------------------------------------------
| SYNC LGAS FOR A SINGLE STATE
|--------------------------------------------------------------------------
*/
function syncEdricLGAsForState(PDO $db, string $merchantKey, int $stateId): array
{
    $endpoint = '/location/states/lga?stateId=' . urlencode((string) $stateId);
    $api = edricApiRequest('GET', $endpoint, $merchantKey);

    if (!$api['success']) {
        return [
            'success' => false,
            'state_id' => $stateId,
            'count' => 0,
            'message' => $api['error'],
            'error_type' => $api['error_type'],
            'error_code' => $api['error_code'],
            'http_code' => $api['http_code'],
            'api_response' => $api['data'],
            'raw_response' => $api['raw_response'] ?? null,
            'url' => $api['url'] ?? null
        ];
    }

    $response = $api['data'];

    if (!is_array($response) || !isset($response['data']) || !is_array($response['data'])) {
        return [
            'success' => false,
            'state_id' => $stateId,
            'count' => 0,
            'message' => 'Invalid LGA response format.',
            'error_type' => 'invalid_api_format',
            'error_code' => 'EDRIC_LGA_FORMAT',
            'response' => $response
        ];
    }

    $stmt = $db->prepare("
        INSERT INTO edric_api_lgas (idlga, jtb_states, state, name)
        VALUES (:idlga, :jtb_states, :state, :name)
        ON DUPLICATE KEY UPDATE
            jtb_states = VALUES(jtb_states),
            state = VALUES(state),
            name = VALUES(name)
    ");

    $count = 0;

    foreach ($response['data'] as $lga) {
        if (!isset($lga['idlga'])) {
            continue;
        }

        $stmt->execute([
            ':idlga' => (int) $lga['idlga'],
            ':jtb_states' => isset($lga['jtb_states'])
                ? (int) $lga['jtb_states']
                : null,
            ':state' => isset($lga['state'])
                ? (int) $lga['state']
                : null,
            ':name' => $lga['name'] ?? null
        ]);

        $count++;
    }

    return [
        'success' => true,
        'state_id' => $stateId,
        'count' => $count,
        'message' => 'LGAs synchronized successfully.'
    ];
}

/*
|--------------------------------------------------------------------------
| SYNC ALL LGAS
|--------------------------------------------------------------------------
*/
function syncAllEdricLGAs(PDO $db, string $merchantKey, array $states): array
{
    $totalLGAs = 0;
    $successfulStates = 0;
    $failedStates = 0;
    $details = [];

    foreach ($states as $state) {
        if (!isset($state['idstates'])) {
            continue;
        }

        $stateId = (int) $state['idstates'];
        $stateName = $state['state'] ?? null;

        $result = syncEdricLGAsForState($db, $merchantKey, $stateId);

        if ($result['success']) {
            $successfulStates++;
            $totalLGAs += $result['count'];
        } else {
            $failedStates++;
        }

        $details[] = [
            'state_id' => $stateId,
            'state' => $stateName,
            'success' => $result['success'],
            'lga_count' => $result['count'],
            'message' => $result['message'],
            'error_type' => $result['error_type'] ?? null,
            'error_code' => $result['error_code'] ?? null,
            'http_code' => $result['http_code'] ?? null,
            'api_response' => $result['api_response'] ?? null,
            'raw_response' => $result['raw_response'] ?? null
        ];

        // Be polite to the upstream API between requests.
        usleep(100000);
    }

    return [
        'total_lgas' => $totalLGAs,
        'successful_states' => $successfulStates,
        'failed_states' => $failedStates,
        'details' => $details
    ];
}

/*
|--------------------------------------------------------------------------
| MAIN SYNCHRONIZATION
|--------------------------------------------------------------------------
*/
try {
    $merchantKey = getEdricMerchantKey($db);
    $maskedMerchantKey = maskMerchantKey($merchantKey);

    $db->beginTransaction();

    /*
    | 1. Sectors
    */
    $sectorResult = syncEdricSectors($db, $merchantKey);

    if (!$sectorResult['success']) {
        throw new RuntimeException($sectorResult['message']);
    }

    /*
    | 2. States
    */
    $stateResult = syncEdricStates($db, $merchantKey);

    if (!$stateResult['success']) {
        throw new RuntimeException($stateResult['message']);
    }

    /*
    | 3. LGAs (per state)
    */
    $lgaResult = syncAllEdricLGAs($db, $merchantKey, $stateResult['states']);

    // Do not hide LGA errors.
    if ($lgaResult['failed_states'] > 0) {
        throw new RuntimeException(
            'LGA synchronization failed for ' . $lgaResult['failed_states'] . ' state(s).'
        );
    }

    $db->commit();

    edricJsonResponse(
        true,
        'Edric API data synchronization completed successfully.',
        [
            'source' => [
                'provider' => 'Edric Tech Solution',
                'environment' => 'Sandbox',
                'base_url' => EDRIC_BASE_URL,
                'merchant_key' => $maskedMerchantKey,
                'merchant_key_source' => 'api_keys'
            ],
            'status' => 'up_to_date',
            'synchronized' => [
                'sectors' => $sectorResult['count'],
                'states' => $stateResult['count'],
                'lgas' => $lgaResult['total_lgas']
            ],
            'lga_sync' => [
                'successful_states' => $lgaResult['successful_states'],
                'failed_states' => $lgaResult['failed_states'],
                'details' => $lgaResult['details']
            ],
            'synced_at' => date('Y-m-d H:i:s')
        ],
        200
    );
} catch (Throwable $e) {
    if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
        try {
            $db->rollBack();
        } catch (Throwable $rollbackError) {
            // Do not replace the original error.
        }
    }

    error_log(
        '[EDRIC API SYNC ERROR] ' . $e->getMessage() .
        ' | File: ' . $e->getFile() .
        ' | Line: ' . $e->getLine()
    );

    edricJsonResponse(
        false,
        $e->getMessage(),
        [
            'error_type' => 'synchronization_error',
            'error_code' => 'EDRIC_SYNC_ERROR',
            'error' => $e->getMessage(),
            'exception' => get_class($e),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'source' => [
                'provider' => 'Edric Tech Solution',
                'environment' => 'Sandbox',
                'base_url' => EDRIC_BASE_URL
            ]
        ],
        500
    );
}