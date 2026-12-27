<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once "../../vendor/autoload.php";
require_once "../../config/db.php";
require_once "../helpers/response.php";

header("Content-Type: application/json");

// ===============================
// 1️⃣ Get session_id
// ===============================
$session_id = $_GET['session_id'] ?? null;

if (!$session_id) {
    jsonResponse(false, "The payment could not be confirmed. Please try again.");
}

// ===============================
// 2️⃣ Fetch Stripe secret key from DB
// ===============================
$stmt = $db->prepare("
    SELECT secret_key 
    FROM payment_gateways 
    WHERE LOWER(gateway)='stripe' 
    AND status='active'
");
$stmt->execute();
$config = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$config) {
    jsonResponse(false, "This payment method is not available right now. Please choose another one.");
}

$secretKey = $config['secret_key'];

// ===============================
// 3️⃣ Set Stripe API Key
// ===============================
\Stripe\Stripe::setApiKey($secretKey);

// ===============================
// 4️⃣ Retrieve Session
// ===============================
try {
    $session = \Stripe\Checkout\Session::retrieve($session_id);

    if ($session->payment_status === 'paid') {

        // OPTIONAL: Save to DB here (booking, payment log, etc.)

        jsonResponse(true, "Payment verified", [
            "amount_total" => $session->amount_total / 100,
            "currency" => $session->currency,
            "customer_email" => $session->customer_details->email ?? null,
            "reference" => $session->metadata->reference ?? null
        ]);

    } else {
        jsonResponse(false, "The payment was not completed. No money was taken.");
    }

} catch (Exception $e) {
    jsonResponse(false, "The card payment could not be started. Please try another payment method.", $e->getMessage());
}