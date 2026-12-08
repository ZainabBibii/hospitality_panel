<?php

/*
|--------------------------------------------------------------------------
| EDRIC - CREATE INDIVIDUAL TAXPAYER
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
define('EDRIC_ENDPOINT', '/' . ltrim(abssin_config($db)['endpoints']['individual'], '/'));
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
    'indv_title',
    'first_name',
    'middle_name',
    'surname',
    'birth_date',
    'email',
    'gender',
    'occupation',
    'nationality',
    'state_of_origin',
    'state_of_residence',
    'marital_status',
    'house_no',
    'street',
    'city',
    'lga_of_origin',
    'lga_of_residence',
    'phone_number',
    'photo',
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
| GET MERCHANT KEY FROM DATABASE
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
| BUILD EDRIC REQUEST
|--------------------------------------------------------------------------
*/

$payload = [
    'merchant_key' => $merchantKey,

    'indv_title' =>
        trim((string) $input['indv_title']),

    'first_name' =>
        trim((string) $input['first_name']),

    'middle_name' =>
        trim((string) $input['middle_name']),

    'surname' =>
        trim((string) $input['surname']),

    'birth_date' =>
        trim((string) $input['birth_date']),

    'email' =>
        trim((string) $input['email']),

    'gender' =>
        trim((string) $input['gender']),

    'occupation' =>
        trim((string) $input['occupation']),

    'nin' =>
        trim((string) ($input['nin'] ?? '')),

    'nationality' =>
        trim((string) $input['nationality']),

    'state_of_origin' =>
        trim((string) $input['state_of_origin']),

    'state_of_residence' =>
        trim((string) $input['state_of_residence']),

    'marital_status' =>
        trim((string) $input['marital_status']),

    'house_no' =>
        trim((string) $input['house_no']),

    'street' =>
        trim((string) $input['street']),

    'city' =>
        trim((string) $input['city']),

    'lga_of_origin' =>
        trim((string) $input['lga_of_origin']),

    'lga_of_residence' =>
        trim((string) $input['lga_of_residence']),

    'phone_number' =>
        trim((string) $input['phone_number']),

    'photo' =>
        trim((string) $input['photo']),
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
| CHECK SUCCESS
|--------------------------------------------------------------------------
*/

$success =
    (string) ($data['response_code'] ?? '') === '00';

$abssin =
    trim((string) ($data['ABSSIN'] ?? ''));

if (!$success || $abssin === '') {

    jsonResponse(
        false,
        $data['response_message'] ??
            'Individual taxpayer creation failed.',
        [
            'edric_response' => $data,
        ],
        200
    );
}

/*
|--------------------------------------------------------------------------
| STORE COMPLETE CUSTOMER DATA
|--------------------------------------------------------------------------
|
| We store both:
|
| 1. ABSSIN/customer information
| 2. Original submitted registration data
|
|--------------------------------------------------------------------------
*/

try {

    /*
     * Store the normalized customer record.
     *
     * If you already have a dedicated taxpayer table,
     * this can additionally be inserted there.
     */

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
        ':customerId' => $abssin,

        ':name' =>
            trim(
                $input['first_name'] .
                ' ' .
                $input['middle_name'] .
                ' ' .
                $input['surname']
            ),

        ':phone' =>
            $input['phone_number'],

        ':email' =>
            $input['email'],

        ':statusCode' =>
            $data['response_code'] ?? '00',

        ':message' =>
            $data['response_message'] ??
                'Profile Creation Successful',
    ]);

    /*
     |--------------------------------------------------------------------------
     | STORE COMPLETE INDIVIDUAL APPLICATION
     |--------------------------------------------------------------------------
     |
     | This requires a dedicated table.
     |
     */

    $stmt = $db->prepare(
        "
        INSERT INTO edric_individual_taxpayers
        (
            abssin,
            indv_title,
            first_name,
            middle_name,
            surname,
            birth_date,
            email,
            gender,
            occupation,
            nin,
            nationality,
            state_of_origin,
            state_of_residence,
            marital_status,
            house_no,
            street,
            city,
            lga_of_origin,
            lga_of_residence,
            phone_number,
            photo,
            response_code,
            response_message,
            created_at,
            updated_at
        )
        VALUES
        (
            :abssin,
            :indv_title,
            :first_name,
            :middle_name,
            :surname,
            :birth_date,
            :email,
            :gender,
            :occupation,
            :nin,
            :nationality,
            :state_of_origin,
            :state_of_residence,
            :marital_status,
            :house_no,
            :street,
            :city,
            :lga_of_origin,
            :lga_of_residence,
            :phone_number,
            :photo,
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

        ':indv_title' =>
            $input['indv_title'],

        ':first_name' =>
            $input['first_name'],

        ':middle_name' =>
            $input['middle_name'],

        ':surname' =>
            $input['surname'],

        ':birth_date' =>
            $input['birth_date'],

        ':email' =>
            $input['email'],

        ':gender' =>
            $input['gender'],

        ':occupation' =>
            $input['occupation'],

        ':nin' =>
            $input['nin'] ?? '',

        ':nationality' =>
            $input['nationality'],

        ':state_of_origin' =>
            $input['state_of_origin'],

        ':state_of_residence' =>
            $input['state_of_residence'],

        ':marital_status' =>
            $input['marital_status'],

        ':house_no' =>
            $input['house_no'],

        ':street' =>
            $input['street'],

        ':city' =>
            $input['city'],

        ':lga_of_origin' =>
            $input['lga_of_origin'],

        ':lga_of_residence' =>
            $input['lga_of_residence'],

        ':phone_number' =>
            $input['phone_number'],

        ':photo' =>
            $input['photo'],

        ':response_code' =>
            $data['response_code'],

        ':response_message' =>
            $data['response_message'] ?? null,
    ]);

} catch (Throwable $e) {

    error_log(
        '[EDRIC CREATE INDIVIDUAL DB] ' .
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
    'Individual taxpayer created successfully.',
    [
        'ABSSIN' => $abssin,

        'response_code' =>
            $data['response_code'] ?? '00',

        'response_message' =>
            $data['response_message'] ??
            'Profile Creation Successful',

        'customer' => [
            'customerId' => $abssin,

            'name' =>
                trim(
                    $input['first_name'] .
                    ' ' .
                    $input['middle_name'] .
                    ' ' .
                    $input['surname']
                ),

            'phone' =>
                $input['phone_number'],

            'email' =>
                $input['email'],
        ],
    ]
);