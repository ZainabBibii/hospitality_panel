<?php
/**
 * Verify a room booking payment with the gateway and confirm the booking.
 *
 * POST JSON: token, booking_reference
 *
 * Response data.state: "confirmed" | "pending" | "failed"
 */

ini_set('display_errors', 0);
header("Content-Type: application/json");

require_once "../../config/db.php";
require_once "../../config/booking.php";
require_once "../../config/payment_gateways.php";
require_once "../helpers/response.php";

$data = json_decode(file_get_contents("php://input"), true);
if (!is_array($data)) {
    jsonResponse(false, "The request could not be processed. Please update the app and try again.");
}

if (empty($data['booking_reference'])) {
    // Older app builds created a "paid" booking here without any payment check.
    jsonResponse(false, "Please update the DisNaija app to the latest version to complete bookings.", null, 426);
}

$user = api_user_from_token($db, $data['token'] ?? null);
if (!$user) {
    jsonResponse(false, "Please log in again.", null, 401);
}

$stmt = $db->prepare("
    SELECT b.*, s.business_name, s.category_id, r.room_name
    FROM bookings b
    JOIN services s ON s.id = b.service_id
    LEFT JOIN service_room_categories r ON r.id = b.room_category_id
    WHERE b.booking_reference = ? AND b.user_id = ?
    LIMIT 1
");
$stmt->execute([trim((string) $data['booking_reference']), $user['id']]);
$booking = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$booking) {
    jsonResponse(false, "Booking not found.", null, 404);
}

$summary = function (array $b, string $state) {
    return [
        "state" => $state,
        "booking_reference" => $b['booking_reference'],
        "business_name" => $b['business_name'],
        "room_name" => $b['room_name'],
        "check_in" => $b['check_in'],
        "check_out" => $b['check_out'],
        "guests" => (int) $b['guests'],
        "rooms" => (int) ($b['rooms_booked'] ?? 1),
        "nights" => (int) ($b['nights'] ?? 0),
        "total_amount" => (float) $b['total_amount'],
        "payment_status" => $b['payment_status'],
        "booking_status" => $b['booking_status'],
    ];
};

if ($booking['payment_status'] === 'paid') {
    jsonResponse(true, "Booking confirmed", $summary($booking, 'confirmed'));
}

if ($booking['booking_status'] === 'cancelled') {
    jsonResponse(false, "This booking was cancelled.", $summary($booking, 'failed'), 409);
}

try {
    $result = gateway_verify($db, $booking);
} catch (Throwable $e) {
    error_log('[verify_payment] ' . $e->getMessage());
    jsonResponse(false, "We could not reach the payment provider. Your booking is saved – pull to refresh in a moment.", $summary($booking, 'pending'), 502);
}

if ($result === 'failed') {
    $db->prepare("UPDATE bookings SET payment_status = 'failed', booking_status = 'cancelled' WHERE id = ? AND payment_status <> 'paid'")
        ->execute([$booking['id']]);
    $booking['payment_status'] = 'failed';
    $booking['booking_status'] = 'cancelled';
    jsonResponse(false, "The payment was not completed. No money was taken for this booking.", $summary($booking, 'failed'));
}

if ($result === 'pending') {
    jsonResponse(true, "Payment received – awaiting confirmation. You will be notified once it is confirmed.", $summary($booking, 'pending'));
}

/* ---------- paid: confirm booking + commission log (idempotent) ---------- */
try {
    $db->beginTransaction();

    $update = $db->prepare("
        UPDATE bookings
        SET payment_status = 'paid', booking_status = 'confirmed', paid_at = NOW()
        WHERE id = ? AND payment_status <> 'paid'
    ");
    $update->execute([$booking['id']]);

    if ($update->rowCount() > 0) {
        $exists = $db->prepare("SELECT COUNT(*) FROM commission_logs WHERE booking_id = ?");
        $exists->execute([$booking['id']]);
        if ((int) $exists->fetchColumn() === 0) {
            $db->prepare("
                INSERT INTO commission_logs
                    (booking_id, service_id, category_id, owner_id, total_amount, commission_percent, commission_amount, net_amount, created_at)
                VALUES (?,?,?,?,?,?,?,?, NOW())
            ")->execute([
                $booking['id'], $booking['service_id'], $booking['category_id'], $booking['owner_id'],
                $booking['subtotal'], $booking['commission_percent'], $booking['admin_charge'], $booking['net_amount'],
            ]);
        }
    }

    $db->commit();
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    error_log('[verify_payment] confirm: ' . $e->getMessage());
    jsonResponse(false, "Payment verified but the booking could not be updated. Please contact support with reference " . $booking['booking_reference'] . ".", $summary($booking, 'pending'), 500);
}

$booking['payment_status'] = 'paid';
$booking['booking_status'] = 'confirmed';

jsonResponse(true, "Booking confirmed", $summary($booking, 'confirmed'));
