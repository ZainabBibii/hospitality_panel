<?php

/*
|--------------------------------------------------------------------------
| EDRIC - CREATE NON-INDIVIDUAL TAXPAYER
|--------------------------------------------------------------------------
*/

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/db.php';

require_once __DIR__ . '/../config/abssin.php';

// Postponed until the live API is configured in Super Admin → ABSSIN Integration.
if (!abssin_is_active($db)) {
    abssin_disabled_response();
}

define('EDRIC_BASE_URL', abssin_config($db)['base_url']);
define('EDRIC_ENDPOINT', '/' . ltrim(abssin_config($db)['endpoints']['non_individual'], '/'));
define('EDRIC_TIMEOUT', abssin_config($db)['timeout']);

header(
    'Content-Type: application/json; charset=utf-8'
);

function jsonResponse(
    bool $success,
    string $message,
    array $extra = [],
    int $code = 200
): void {

    http_response_code($code);

    echo json_encode(
        array_merge(
            [
                'success' => $success,
                'message' => $message,
            ],
            $extra
        ),
        JSON_UNESCAPED_SLASHES |
        JSON_UNESCAPED_UNICODE
    );

    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(
        false,
        'Only POST requests are allowed.',
        [],
        405
    );
}

if (!isset($db) || !($db instanceof PDO)) {
    jsonResponse(
        false,
        'Database connection failed.',
        [],
        500
    );
}

$db->setAttribute(
    PDO::ATTR_ERRMODE,
    PDO::ERRMODE_EXCEPTION
);

$input = json_decode(
    file_get_contents('php://input'),
    true
);

if (!is_array($input)) {
    jsonResponse(
        false,
        'Invalid JSON request.',
        [],
        400
    );
}

$token = trim(
    (string) ($input['token'] ?? '')
);

if ($token === '') {
    jsonResponse(
        false,
        'You must be logged in.',
        [],
        401
    );
}

/*
|--------------------------------------------------------------------------
| REQUIRED FIELDS
|--------------------------------------------------------------------------
*/

$requiredFields = [
    'coy_name',
    'rcno',
    'category',
    'e_mail',
    'city',
    'type_of_organisation',
    'sector',
    'phone_no',
    'house_no',
    'street',
    'lga',
    'state',
    'tax_office',
    'cdn_category_id',
];

foreach ($requiredFields as $field) {

    if (
        !isset($input[$field]) ||
        trim((string) $input[$field]) === ''
    ) {
        jsonResponse(
            false,
            "The field {$field} is required.",
            [
                'field' => $field,
            ],
            422
        );
    }
}

/*
|--------------------------------------------------------------------------
| MERCHANT KEY
|--------------------------------------------------------------------------
*/

$stmt = $db->prepare(
    "
    SELECT `api_key`
    FROM `api_keys`
    WHERE `provider` = 'edric_tech'
      AND `status` = 1
    LIMIT 1
    "
);

$stmt->execute();

$apiKeyRow =
    $stmt->fetch(PDO::FETCH_ASSOC);

if (!$apiKeyRow) {
    jsonResponse(
        false,
        'Edric merchant key is not configured.',
        [],
        500
    );
}

$merchantKey =
    trim((string) $apiKeyRow['api_key']);

if ($merchantKey === '') {
    jsonResponse(
        false,
        'Edric merchant key is empty.',
        [],
        500
    );
}

/*
|--------------------------------------------------------------------------
| PAYLOAD
|--------------------------------------------------------------------------
*/

$payload = [
    'merchant_key' =>
        $merchantKey,

    'coy_name' =>
        trim((string) $input['coy_name']),

    'companytin' =>
        trim((string) ($input['companytin'] ?? '')),

    'rcno' =>
        trim((string) $input['rcno']),

    'category' =>
        trim((string) $input['category']),

    'e_mail' =>
        trim((string) $input['e_mail']),

    'city' =>
        trim((string) $input['city']),

    'type_of_organisation' =>
        trim(
            (string)
                $input['type_of_organisation']
        ),

    'sector' =>
        trim((string) $input['sector']),

    'phone_no' =>
        trim((string) $input['phone_no']),

    'house_no' =>
        trim((string) $input['house_no']),

    'street' =>
        trim((string) $input['street']),

    'lga' =>
        trim((string) $input['lga']),

    'state' =>
        trim((string) $input['state']),

    'tax_office' =>
        trim((string) $input['tax_office']),

    'cdn_category_id' =>
        (int) $input['cdn_category_id'],
];

/*
|--------------------------------------------------------------------------
| CALL EDRIC
|--------------------------------------------------------------------------
*/

$curl = curl_init();

curl_setopt_array(
    $curl,
    [
        CURLOPT_URL =>
            rtrim(
                EDRIC_BASE_URL,
                '/'
            ) . EDRIC_ENDPOINT,

        CURLOPT_RETURNTRANSFER => true,

        CURLOPT_POST => true,

        CURLOPT_CONNECTTIMEOUT =>
            EDRIC_TIMEOUT,

        CURLOPT_TIMEOUT =>
            EDRIC_TIMEOUT,

        CURLOPT_HTTPHEADER => [
            ...abssin_auth_header_lines(),
            'Accept: application/json',
            'Content-Type: application/json',
        ],

        CURLOPT_POSTFIELDS =>
            json_encode(
                $payload,
                JSON_UNESCAPED_SLASHES |
                JSON_UNESCAPED_UNICODE
            ),

        CURLOPT_SSL_VERIFYPEER => true,

        CURLOPT_SSL_VERIFYHOST => 2,
    ]
);

$response = curl_exec($curl);

$curlError = curl_error($curl);

$httpCode =
    (int) curl_getinfo(
        $curl,
        CURLINFO_HTTP_CODE
    );

curl_close($curl);

if ($response === false) {

    jsonResponse(
        false,
        'Unable to connect to Edric.',
        [
            'error' => $curlError,
        ],
        502
    );
}

$data = json_decode(
    $response,
    true
);

if (!is_array($data)) {

    jsonResponse(
        false,
        'Edric returned an invalid response.',
        [
            'http_code' => $httpCode,
        ],
        502
    );
}

/*
|--------------------------------------------------------------------------
| SUCCESS
|--------------------------------------------------------------------------
*/

$success =
    (string) ($data['response_code'] ?? '') === '00';

$abssin =
    trim(
        (string)
            ($data['ABSSIN'] ?? '')
    );

if (!$success || $abssin === '') {

    jsonResponse(
        false,
        $data['response_message'] ??
            'Non-individual taxpayer creation failed.',
        [
            'edric_response' => $data,
        ],
        200
    );
}

/*
|--------------------------------------------------------------------------
| STORE NORMALIZED CUSTOMER
|--------------------------------------------------------------------------
*/

try {

    $stmt = $db->prepare(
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
            1,
            :statusCode,
            :message,
            NOW(),
            NOW()
        )
        ON DUPLICATE KEY UPDATE
            name = VALUES(name),
            phone = VALUES(phone),
            email = VALUES(email),
            status = VALUES(status),
            statusCode = VALUES(statusCode),
            message = VALUES(message),
            updated_at = NOW()
        "
    );

    $stmt->execute([
        ':customerId' =>
            $abssin,

        ':name' =>
            $input['coy_name'],

        ':phone' =>
            $input['phone_no'],

        ':email' =>
            $input['e_mail'],

        ':statusCode' =>
            $data['response_code'] ?? '00',

        ':message' =>
            $data['response_message'] ??
            'Profile Creation Successful',
    ]);

    /*
    |--------------------------------------------------------------------------
    | STORE COMPLETE COMPANY APPLICATION
    |--------------------------------------------------------------------------
    */

    $stmt = $db->prepare(
        "
        INSERT INTO edric_non_individual_taxpayers
        (
            abssin,
            coy_name,
            companytin,
            rcno,
            category,
            e_mail,
            city,
            type_of_organisation,
            sector,
            phone_no,
            house_no,
            street,
            lga,
            state,
            tax_office,
            cdn_category_id,
            response_code,
            response_message,
            created_at,
            updated_at
        )
        VALUES
        (
            :abssin,
            :coy_name,
            :companytin,
            :rcno,
            :category,
            :e_mail,
            :city,
            :type_of_organisation,
            :sector,
            :phone_no,
            :house_no,
            :street,
            :lga,
            :state,
            :tax_office,
            :cdn_category_id,
            :response_code,
            :response_message,
            NOW(),
            NOW()
        )
        "
    );

    $stmt->execute([
        ':abssin' =>
            $abssin,

        ':coy_name' =>
            $input['coy_name'],

        ':companytin' =>
            $input['companytin'] ?? '',

        ':rcno' =>
            $input['rcno'],

        ':category' =>
            $input['category'],

        ':e_mail' =>
            $input['e_mail'],

        ':city' =>
            $input['city'],

        ':type_of_organisation' =>
            $input['type_of_organisation'],

        ':sector' =>
            $input['sector'],

        ':phone_no' =>
            $input['phone_no'],

        ':house_no' =>
            $input['house_no'],

        ':street' =>
            $input['street'],

        ':lga' =>
            $input['lga'],

        ':state' =>
            $input['state'],

        ':tax_office' =>
            $input['tax_office'],

        ':cdn_category_id' =>
            (int) $input['cdn_category_id'],

        ':response_code' =>
            $data['response_code'],

        ':response_message' =>
            $data['response_message'] ?? null,
    ]);

} catch (Throwable $e) {

    error_log(
        '[EDRIC CREATE NON-INDIVIDUAL DB] ' .
        $e->getMessage()
    );

    jsonResponse(
        false,
        'ABSSIN was created but could not be saved locally.',
        [],
        500
    );
}

/*
|--------------------------------------------------------------------------
| SUCCESS
|--------------------------------------------------------------------------
*/

jsonResponse(
    true,
    'Non-individual taxpayer created successfully.',
    [
        'ABSSIN' =>
            $abssin,

        'response_code' =>
            $data['response_code'] ?? '00',

        'response_message' =>
            $data['response_message'] ??
            'Profile Creation Successful',

        'customer' => [
            'customerId' =>
                $abssin,

            'name' =>
                $input['coy_name'],

            'phone' =>
                $input['phone_no'],

            'email' =>
                $input['e_mail'],
        ],
    ]
);