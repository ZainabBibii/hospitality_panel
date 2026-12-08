<?php
require_once "../../config/db.php";
require_once "../../config/auth.php";

requireRole(ROLE_SUPERADMIN);

header("Content-Type: application/json");

try {

    $owner_id = $_POST['owner_id'] ?? null;
    $method   = $_POST['method'] ?? 'paystack'; // paystack, flutterwave, stripe, paypal
    $date     = $_POST['payout_date'] ?? date('Y-m-d');

    if (!$owner_id) {
        throw new Exception("Owner ID missing");
    }

    /* ==============================
       CALCULATE TOTAL COMMISSION
    ============================== */
    $stmt = $db->prepare("
        SELECT COALESCE(SUM(commission_amount),0)
        FROM commission_logs
        WHERE owner_id = ?
    ");
    $stmt->execute([$owner_id]);
    $totalCommission = $stmt->fetchColumn();

    /* ==============================
       CALCULATE TOTAL PAID
    ============================== */
    $stmt = $db->prepare("
        SELECT COALESCE(SUM(amount),0)
        FROM payouts
        WHERE owner_id = ?
    ");
    $stmt->execute([$owner_id]);
    $totalPaid = $stmt->fetchColumn();

    $balance = $totalCommission - $totalPaid;

    if ($balance <= 0) {
        throw new Exception("No pending payout");
    }

    /* ==============================
       GET OWNER DETAILS
    ============================== */
    $userStmt = $db->prepare("
        SELECT full_name, email 
        FROM users 
        WHERE id = ?
    ");
    $userStmt->execute([$owner_id]);
    $user = $userStmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        throw new Exception("Owner not found");
    }

    /* ==============================
       GET ACTIVE PAYMENT GATEWAY
    ============================== */
    $gatewayStmt = $db->prepare("
        SELECT * FROM payment_gateways 
        WHERE gateway = ? AND status = 'active'
        LIMIT 1
    ");
    $gatewayStmt->execute([$method]);
    $gateway = $gatewayStmt->fetch(PDO::FETCH_ASSOC);

    if (!$gateway) {
        throw new Exception("Payment gateway not configured");
    }

    $response = null;
    $reference = "PAYOUT_" . time();

    /* ==============================
       PROCESS PAYMENT
    ============================== */

    if ($method === "paystack") {

        $url = "https://api.paystack.co/transfer";

        $payload = [
            "source" => "balance",
            "amount" => intval($balance * 100),
            "recipient" => "RCP_dummy", // MUST be created beforehand
            "reason" => "Owner payout"
        ];

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Authorization: Bearer " . $gateway['secret_key'],
            "Content-Type: application/json"
        ]);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

        $response = json_decode(curl_exec($ch), true);

        if (!$response || !$response['status']) {
            throw new Exception("Paystack payout failed");
        }

        $reference = $response['data']['reference'] ?? $reference;
    }

    elseif ($method === "flutterwave") {

        $url = "https://api.flutterwave.com/v3/transfers";

        $payload = [
            "account_bank" => "044",
            "account_number" => "0690000037",
            "amount" => $balance,
            "currency" => "NGN",
            "narration" => "Owner payout",
            "reference" => $reference
        ];

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Authorization: Bearer " . $gateway['secret_key'],
            "Content-Type: application/json"
        ]);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

        $response = json_decode(curl_exec($ch), true);

        if ($response['status'] !== "success") {
            throw new Exception("Flutterwave payout failed");
        }
    }

    elseif ($method === "stripe") {

        \Stripe\Stripe::setApiKey($gateway['secret_key']);

        $transfer = \Stripe\Transfer::create([
            "amount" => intval($balance * 100),
            "currency" => "usd",
            "destination" => "acct_test", // connected account required
        ]);

        $reference = $transfer->id;
    }

    elseif ($method === "paypal") {

        // Simplified PayPal payout (real requires OAuth)
        $reference = "PAYPAL_" . time();
    }

    else {
        throw new Exception("Invalid payment method");
    }

    /* ==============================
       SAVE PAYOUT RECORD
    ============================== */
    $insert = $db->prepare("
        INSERT INTO payouts 
        (owner_id, amount, method, payout_date, notes, reference, created_at)
        VALUES (?, ?, ?, ?, ?, ?, NOW())
    ");

    $insert->execute([
        $owner_id,
        $balance,
        $method,
        $date,
        json_encode($response),
        $reference
    ]);

    echo json_encode([
        "status" => "success",
        "message" => "Payout successful",
        "amount" => $balance,
        "reference" => $reference
    ]);

} catch (Exception $e) {

    echo json_encode([
        "status" => "error",
        "message" => $e->getMessage()
    ]);
}