<?php
require_once "../../config/db.php";
require_once "../../config/auth.php";

requireRole(ROLE_SUPERADMIN);

header("Content-Type: application/json");

try {

    /* ===============================
       INPUT
    ================================= */
    $owners = json_decode($_POST['owners'] ?? '[]', true);
    $method = strtolower($_POST['method'] ?? 'flutterwave');
    $date   = $_POST['payout_date'] ?? date('Y-m-d');
    $notes  = $_POST['notes'] ?? 'Bulk payout';

    if (empty($owners)) {
        throw new Exception("No owners selected");
    }

    /* ===============================
       GET GATEWAY
    ================================= */
    $gatewayStmt = $db->prepare("
        SELECT * FROM payment_gateways 
        WHERE LOWER(gateway) = ? AND status = 'active'
        LIMIT 1
    ");
    $gatewayStmt->execute([$method]);
    $gateway = $gatewayStmt->fetch(PDO::FETCH_ASSOC);

    if (!$gateway) {
        throw new Exception("Payment gateway not configured");
    }

    /* ===============================
       INIT
    ================================= */
    $results = [];
    $successCount = 0;
    $failCount = 0;

    $db->beginTransaction();

    foreach ($owners as $owner_id) {

        try {

            /* ===============================
               GET OWNER
            ================================= */
            $userStmt = $db->prepare("
                SELECT full_name 
                FROM users 
                WHERE id = ?
            ");
            $userStmt->execute([$owner_id]);
            $user = $userStmt->fetch(PDO::FETCH_ASSOC);

            if (!$user) {
                throw new Exception("Owner not found");
            }

            /* ===============================
               GET BANK ACCOUNT
            ================================= */
            $bankStmt = $db->prepare("
                SELECT * FROM owner_bank_accounts
                WHERE owner_id = ?
                LIMIT 1
            ");
            $bankStmt->execute([$owner_id]);
            $bank = $bankStmt->fetch(PDO::FETCH_ASSOC);

            if (!$bank) {
                throw new Exception("Bank account not found");
            }

            if (empty($bank['bank_code'])) {
                throw new Exception("Bank code missing");
            }

            /* ===============================
               CALCULATE BALANCE
            ================================= */
            $stmt = $db->prepare("
                SELECT COALESCE(SUM(commission_amount),0)
                FROM commission_logs
                WHERE owner_id = ?
            ");
            $stmt->execute([$owner_id]);
            $totalCommission = (float)$stmt->fetchColumn();

            $stmt = $db->prepare("
                SELECT COALESCE(SUM(amount),0)
                FROM payouts
                WHERE owner_id = ?
            ");
            $stmt->execute([$owner_id]);
            $totalPaid = (float)$stmt->fetchColumn();

            $balance = max(0, $totalCommission - $totalPaid);

            if ($balance <= 0) {
                $results[] = [
                    "owner_id" => $owner_id,
                    "status" => "skipped",
                    "message" => "No pending payout"
                ];
                continue;
            }

            $reference = "BULK_" . $owner_id . "_" . time();

            /* ===============================
               FLUTTERWAVE TRANSFER
            ================================= */
            if ($method === "flutterwave") {

                $payload = [
                    "account_bank"   => $bank['bank_code'],
                    "account_number" => $bank['account_number'],
                    "amount"         => $balance,
                    "currency"       => "NGN",
                    "narration"      => "Bulk commission payout",
                    "reference"      => $reference
                ];

                $ch = curl_init("https://api.flutterwave.com/v3/transfers");

                curl_setopt_array($ch, [
                    CURLOPT_POST => true,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_POSTFIELDS => json_encode($payload),
                    CURLOPT_HTTPHEADER => [
                        "Authorization: Bearer " . $gateway['secret_key'],
                        "Content-Type: application/json"
                    ]
                ]);

                $responseRaw = curl_exec($ch);

                if (curl_errno($ch)) {
                    throw new Exception("Flutterwave connection failed");
                }

                $response = json_decode($responseRaw, true);

                if (!isset($response['status']) || $response['status'] !== "success") {
                    throw new Exception("Flutterwave transfer failed");
                }

            }

            /* ===============================
               BLOCK STRIPE (IMPORTANT)
            ================================= */
            elseif ($method === "stripe") {
                throw new Exception("Stripe cannot be used for payouts");
            }

            else {
                throw new Exception("Unsupported gateway");
            }

            /* ===============================
               SAVE PAYOUT
            ================================= */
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
                $notes,
                $reference
            ]);

            $successCount++;

            $results[] = [
                "owner_id" => $owner_id,
                "status" => "success",
                "amount" => $balance,
                "reference" => $reference
            ];

        } catch (Exception $innerError) {

            $failCount++;

            $results[] = [
                "owner_id" => $owner_id,
                "status" => "failed",
                "message" => $innerError->getMessage()
            ];
        }
    }

    $db->commit();

    echo json_encode([
        "status" => "completed",
        "success" => $successCount,
        "failed" => $failCount,
        "results" => $results
    ]);

} catch (Exception $e) {

    if ($db->inTransaction()) {
        $db->rollBack();
    }

    echo json_encode([
        "status" => "error",
        "message" => $e->getMessage()
    ]);
}