<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

header("Content-Type: application/json");

/* ===============================
   ERROR HANDLING
================================ */
error_reporting(E_ALL);
ini_set('display_errors', 0);

try {

    /* ===============================
       INPUT VALIDATION
    ================================= */
    $ownerId  = (int)($_POST['owner_id'] ?? 0);
    $amount   = (float)($_POST['amount'] ?? 0);
    $gatewayId = (int)($_POST['gateway_id'] ?? 0);
    $date     = $_POST['payout_date'] ?? date('Y-m-d');

    if (!$ownerId || !$amount || !$gatewayId) {
        echo json_encode([
            "status" => "error",
            "message" => "Invalid request data"
        ]);
        exit;
    }

    /* ===============================
       GET GATEWAY
    ================================= */
    $stmt = $db->prepare("
        SELECT *
        FROM payment_gateways
        WHERE id = ? AND status = 'active'
        LIMIT 1
    ");
    $stmt->execute([$gatewayId]);
    $gateway = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$gateway) {
        echo json_encode([
            "status" => "error",
            "message" => "Payment gateway not configured"
        ]);
        exit;
    }

    $gatewayName = strtolower(trim($gateway['gateway']));

    /* ===============================
       GET OWNER BANK ACCOUNT
    ================================= */
    $stmt = $db->prepare("
        SELECT *
        FROM owner_bank_accounts
        WHERE owner_id = ?
        LIMIT 1
    ");
    $stmt->execute([$ownerId]);
    $bank = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$bank) {
        echo json_encode([
            "status" => "error",
            "message" => "Owner bank account not found"
        ]);
        exit;
    }

    /* ===============================
       REQUIRE BANK CODE
    ================================= */
    if (empty($bank['bank_code'])) {
        echo json_encode([
            "status" => "error",
            "message" => "Bank code missing for this owner"
        ]);
        exit;
    }

    /* ===============================
       FLUTTERWAVE TRANSFER (REAL PAYOUT)
    ================================= */
    if ($gatewayName === "flutterwave") {

        $reference = "payout_" . time();

        $transferData = [
            "account_bank"   => $bank['bank_code'], // MUST BE CODE
            "account_number" => $bank['account_number'],
            "amount"         => $amount,
            "narration"      => "Commission payout",
            "currency"       => "NGN",
            "reference"      => $reference,
            "callback_url"   => "https://dis-naija.com/admin/superadmin/payout-success.php"
        ];

        $ch = curl_init();

        curl_setopt_array($ch, [
            CURLOPT_URL => "https://api.flutterwave.com/v3/transfers",
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POSTFIELDS => json_encode($transferData),
            CURLOPT_HTTPHEADER => [
                "Authorization: Bearer " . $gateway['secret_key'],
                "Content-Type: application/json"
            ]
        ]);

        $response = curl_exec($ch);

        if (curl_errno($ch)) {
            throw new Exception("Flutterwave connection failed");
        }

        $result = json_decode($response, true);

        /* ===============================
           SUCCESS
        ================================= */
        if (isset($result['status']) && $result['status'] === "success") {

            // SAVE PAYOUT
            $stmt = $db->prepare("
                INSERT INTO payouts (owner_id, amount, method, payout_date, reference)
                VALUES (?, ?, 'flutterwave', ?, ?)
            ");
            $stmt->execute([$ownerId, $amount, $date, $reference]);

            echo json_encode([
                "status" => "success",
                "message" => "Payout sent successfully"
            ]);
        } else {

            echo json_encode([
                "status" => "error",
                "message" => "Transfer failed",
                "debug" => $result
            ]);
        }

    }

    /* ===============================
       STRIPE (NOT FOR PAYOUT)
    ================================= */
    elseif ($gatewayName === "stripe") {

        echo json_encode([
            "status" => "error",
            "message" => "Stripe cannot be used for payouts. Use Flutterwave or Paystack."
        ]);
    }

    /* ===============================
       PAYSTACK TRANSFER (OPTIONAL)
    ================================= */
    elseif ($gatewayName === "paystack") {

        echo json_encode([
            "status" => "error",
            "message" => "Paystack payout not implemented yet"
        ]);
    }

    else {
        echo json_encode([
            "status" => "error",
            "message" => "Unsupported payment gateway"
        ]);
    }

} catch (Throwable $e) {

    echo json_encode([
        "status" => "error",
        "message" => $e->getMessage()
    ]);
}