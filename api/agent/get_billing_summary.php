<?php
require_once "../../config/db.php";
require_once "../helpers/response.php";
require_once "../helpers/agent_auth.php";

header("Content-Type: application/json");

$data = json_decode(file_get_contents("php://input"), true);

$service_id = isset($data['service_id']) ? (int)$data['service_id'] : 0;

if ($service_id <= 0) {
    jsonResponse(false, "This business could not be identified. Please go back and try again.");
    exit;
}

// Only the agent who registered this business may see / create its invoice.
$agent = requireAgentToken($db, $data['token'] ?? null);
requireAgentService($db, $agent, $service_id);

/* ===============================
   FETCH SERVICE DATA
================================= */
$stmt = $db->prepare("
    SELECT 
        s.id,
        s.business_name,
        s.rating,
        s.submitted_at,
        s.created_at,
        s.invoice_number,
        st.name AS state_name,
        l.name AS lga_name,
        c.name AS category_name
    FROM services s
    LEFT JOIN states st ON st.id = s.state_id
    LEFT JOIN lgas l ON l.id = s.lga_id
    LEFT JOIN service_categories c ON c.id = s.category_id
    WHERE s.id = ?
    LIMIT 1
");

$stmt->execute([$service_id]);
$service = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$service) {
    jsonResponse(false, "This business could not be found. It may have been removed.");
    exit;
}

if (!$service['rating']) {
    jsonResponse(false, "The bill will be ready once the rating questions have been submitted.");
    exit;
}

/* ===============================
   CALCULATE RATE
================================= */
$rating = (float)$service['rating'];
$star   = round($rating);

$stmt = $db->prepare("
    SELECT COALESCE(NULLIF(price, 0), fee_amount, 0) AS price, description
    FROM standard_rate_chart
    WHERE star_category = ?
    LIMIT 1
");

$stmt->execute([$star]);
$chart = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$chart) {
    jsonResponse(false, "The fee for this rating has not been set up yet. Please contact your administrator.");
    exit;
}

$amount = (float)$chart['price'];

/* ===============================
   GENERATE OR FETCH INVOICE NUMBER
================================= */
$invoiceNumber = $service['invoice_number'];

if (!$invoiceNumber) {

    // STATE CODE
    $stateCode = strtoupper(substr($service['state_name'], 0, 2));

    // LGA CODE
    $lgaClean = preg_replace('/[^A-Za-z]/', '', $service['lga_name']);
    $lgaCode  = strtoupper(substr($lgaClean, 0, 2));

    // CATEGORY CODE
    $categoryCode = strtoupper(str_replace(" ", "", $service['category_name']));

    // DATE
    $datePart = date("Ymd");

    // DAILY COUNT
    $stmt = $db->prepare("
        SELECT COUNT(*) 
        FROM services 
        WHERE DATE(created_at) = CURDATE()
    ");
    $stmt->execute();
    $count = (int)$stmt->fetchColumn();

    $sequence = str_pad($count + 1, 5, "0", STR_PAD_LEFT);

    $invoiceNumber = "{$stateCode}/{$lgaCode}/{$categoryCode}/{$datePart}/{$sequence}";

    // SAVE TO DB (IMPORTANT)
    $update = $db->prepare("
        UPDATE services 
        SET invoice_number = ? 
        WHERE id = ?
    ");
    $update->execute([$invoiceNumber, $service_id]);
}

/* ===============================
   DATES
================================= */
$issueDate = $service['submitted_at']
    ? date("d M Y", strtotime($service['submitted_at']))
    : date("d M Y");

$dueDate = date("d M Y", strtotime("+7 days"));

/* ===============================
   RESPONSE
================================= */
jsonResponse(true, "Billing summary fetched successfully", [
    "reference_id" => $invoiceNumber,
    "hotel_name"     => $service['business_name'],
    "rating"         => $rating,
    "star_category"  => $star,
    "amount"         => number_format($amount, 2),
    "raw_amount"     => $amount,
    "issue_date"     => $issueDate,
    "due_date"       => $dueDate,
    "description"    => $chart['description']
]);