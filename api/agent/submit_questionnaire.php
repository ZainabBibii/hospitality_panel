<?php
ini_set('display_errors', 0);
ob_start();

require_once "../../config/db.php";
require_once "../../vendor/tcpdf/tcpdf.php";
require_once "../helpers/mailer.php";
require_once "../helpers/agent_auth.php";

header("Content-Type: application/json");
// ===============================
// 1️⃣ Validate Input
// ===============================
$data = json_decode(file_get_contents("php://input"), true);
$service_id = isset($data['service_id']) ? (int)$data['service_id'] : 0;

$agent = requireAgentToken($db, $data['token'] ?? null);

if ($service_id <= 0) {
    echo json_encode([
        "status" => false,
        "message" => "Valid Service ID required"
    ]);
    exit;
}

// ===============================
// 2️⃣ Get Service Info
// ===============================
$stmt = $db->prepare("
    SELECT 
        s.id,
        s.business_name,
        s.invoice_number,
        s.category_id,
        owner.email AS owner_email,
        agent.email AS agent_email
    FROM services s
    LEFT JOIN users owner ON s.owner_id = owner.id
    LEFT JOIN users agent ON s.agent_id = agent.id
    WHERE s.id = ?
");
$stmt->execute([$service_id]);
$service = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$service) {
    echo json_encode([
        "status" => false,
        "message" => "This business could not be found. It may have been removed.",
        "error_code" => "SERVICE_NOT_FOUND"
    ]);
    exit;
}

$owned = requireAgentService($db, $agent, $service_id);

/* Already submitted (e.g. the app retried after a time-out) → succeed without
   logging the rating twice or re-sending the invoice. */
if ((int)($owned['questionnaire_completed'] ?? 0) === 1 && ($owned['status'] ?? '') !== 'pending') {
    echo json_encode([
        "status" => true,
        "message" => "Questionnaire already submitted",
        "rating" => $owned['rating'],
        "star_category" => round((float)$owned['rating']),
        "invoice_number" => $owned['invoice_number'],
        "already_submitted" => true
    ]);
    exit;
}


if (empty($service['owner_email']) && empty($service['agent_email'])) {
    echo json_encode([
        "status" => false,
        "message" => "No email found for owner or agent"
    ]);
    exit;
}

// ===============================
// 3️⃣ Count Total Questions
// ===============================
$stmt = $db->prepare("
    SELECT COUNT(*) FROM rating_questionnaire_questions
    WHERE status = 1
    AND section_id IN (
        SELECT id FROM rating_questionnaire_sections
        WHERE service_category_id = ?
    )
");
$stmt->execute([$service['category_id']]);
$totalQ = $stmt->fetchColumn();

// ===============================
// 4️⃣ Count Answered Questions
// ===============================
$stmt = $db->prepare("
    SELECT COUNT(DISTINCT a.question_id)
    FROM rating_questionnaire_answers a
    INNER JOIN rating_questionnaire_questions q ON q.id = a.question_id AND q.status = 1
    INNER JOIN rating_questionnaire_sections s ON s.id = q.section_id AND s.service_category_id = ?
    WHERE a.service_id = ?
");
$stmt->execute([$service['category_id'], $service_id]);
$totalAns = $stmt->fetchColumn();

if ($totalQ != $totalAns) {
    echo json_encode([
        "status" => false,
        "message" => "Incomplete questionnaire ($totalAns of $totalQ answered). Remaining answers are still syncing.",
        "error_code" => "INCOMPLETE"
    ]);
    exit;
}

// ===============================
// 5️⃣ Calculate Rating
// ===============================
$stmt = $db->prepare("
    SELECT ROUND(AVG(score),1)
    FROM rating_questionnaire_answers
    WHERE service_id = ?
");
$stmt->execute([$service_id]);
$rating = $stmt->fetchColumn();

if ($rating === false || $rating === null) {
    echo json_encode([
        "status" => false,
        "message" => "Unable to calculate rating"
    ]);
    exit;
}

// ===============================
// 6️⃣ Get Pricing
// ===============================
$star = round($rating);

$stmt = $db->prepare("
    SELECT COALESCE(NULLIF(price, 0), fee_amount, 0) AS price, description
    FROM standard_rate_chart
    WHERE star_category = ?
");
$stmt->execute([$star]);
$rateChart = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$rateChart) {
    echo json_encode([
        "status" => false,
        "message" => "The fee for this rating has not been set up yet. Please contact your administrator."
    ]);
    exit;
}

$amount = $rateChart['price'];
$description = $rateChart['description'];

// ===============================
// 7️⃣ Update Service
// ===============================
$stmt = $db->prepare("
    UPDATE services
    SET rating = ?, 
        questionnaire_completed = 1,
        status = 'submitted',
        submitted_at = NOW()
    WHERE id = ?
");
$stmt->execute([$rating, $service_id]);

// ===============================
// 8️⃣ Log Rating
// ===============================
$db->prepare("
    INSERT INTO rating_history_logs
    (service_id, rating, source)
    VALUES (?, ?, 'auto')
")->execute([$service_id, $rating]);

// ===============================
// 9️⃣ Respond first (PDF + e-mail can be slow)
// ===============================
$responseBody = json_encode([
    "status" => true,
    "message" => "Questionnaire submitted successfully",
    "rating" => $rating,
    "star_category" => $star,
    "invoice_number" => $service['invoice_number']
]);

while (ob_get_level() > 0) {
    ob_end_clean();
}
ignore_user_abort(true);
header("Connection: close");
header("Content-Length: " . strlen($responseBody));
echo $responseBody;
if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
} else {
    flush();
}

try {
    // ===============================
    // 🔟 Generate PDF invoice
    // ===============================
    $invoiceNumber = $service['invoice_number']; // ✅ FROM DB ONLY
    $issueDate = date("d-m-Y");
    $dueDate = date("d-m-Y", strtotime("+7 days"));

    $pdf = new TCPDF();
    $pdf->SetCreator("Hotel Rating Authority");
    $pdf->SetAuthor("Hotel Rating Authority");
    $pdf->SetTitle("Billing Invoice");
    $pdf->SetMargins(15, 20, 15);
    $pdf->AddPage();

    $html = '
    <h2>HOTEL APPLICATION BILLING INVOICE</h2>
    <hr>

    <table cellpadding="6">
    <tr><td><b>Invoice No:</b></td><td>' . $invoiceNumber . '</td></tr>
    <tr><td><b>Hotel Name:</b></td><td>' . $service['business_name'] . '</td></tr>
    <tr><td><b>Rating:</b></td><td>' . $rating . ' ★</td></tr>
    <tr><td><b>Category:</b></td><td>' . $star . ' Star</td></tr>
    <tr><td><b>Issue Date:</b></td><td>' . $issueDate . '</td></tr>
    <tr><td><b>Due Date:</b></td><td>' . $dueDate . '</td></tr>
    </table>

    <br>

    <table cellpadding="6" width="100%" border="1">
    <tr>
    <td width="70%">' . $description . '</td>
    <td width="30%" align="right">₦' . number_format($amount, 2) . '</td>
    </tr>
    </table>
    ';

    $pdf->writeHTML($html, true, false, true, false, '');

    $invoiceDir = __DIR__ . "/../../invoices/";
    if (!is_dir($invoiceDir)) {
        mkdir($invoiceDir, 0777, true);
    }

    $pdfPath = $invoiceDir . "invoice_" . $service_id . ".pdf";
    $pdf->Output($pdfPath, 'F');

    // ===============================
    // 11️⃣ Send Email
    // ===============================
    sendBillingMail(
        $service_id, // ✅ IMPORTANT CHANGE
        $service['owner_email'],
        $service['agent_email'],
        $service['business_name'],
        $rating,
        $star,
        $amount,
        $dueDate,
        $pdfPath
    );

} catch (Throwable $e) {
    error_log("[submit_questionnaire] invoice/e-mail failed for service $service_id: " . $e->getMessage());
}

exit;
