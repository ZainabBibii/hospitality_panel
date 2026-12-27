<?php
/**
 * Start a room booking payment.
 *
 * POST JSON:
 *   token, gateway, service_id, room_category_id, check_in (Y-m-d), check_out (Y-m-d),
 *   guests, rooms (optional, default 1), guest_name (optional)
 *
 * The server prices the stay, checks availability, holds the room with a pending
 * booking and returns the gateway checkout URL. The amount is never taken from the app.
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

if (empty($data['service_id']) || empty($data['room_category_id'])) {
    // Older app builds sent only an amount; those payments could never be verified.
    jsonResponse(false, "Please update the DisNaija app to the latest version to book rooms.", null, 426);
}

$user = api_user_from_token($db, $data['token'] ?? null);
if (!$user) {
    jsonResponse(false, "Please log in again to continue your booking.", null, 401);
}

$gateway = strtolower(trim((string) ($data['gateway'] ?? '')));
$serviceId = (int) $data['service_id'];
$roomId = (int) $data['room_category_id'];
$guests = max(1, (int) ($data['guests'] ?? 1));
$roomsWanted = max(1, min(10, (int) ($data['rooms'] ?? 1)));
$guestName = mb_substr(trim((string) ($data['guest_name'] ?? $user['full_name'])), 0, 150);

try {
    [$checkIn, $checkOut, $nights] = booking_parse_dates($data['check_in'] ?? null, $data['check_out'] ?? null);
} catch (InvalidArgumentException $e) {
    jsonResponse(false, $e->getMessage(), null, 422);
}

$room = booking_load_room($db, $serviceId, $roomId);
if (!$room) {
    jsonResponse(false, "This room is no longer available for booking.", null, 404);
}

$maxGuests = (int) $room['max_guests'];
if ($maxGuests > 0 && $guests > $maxGuests * $roomsWanted) {
    jsonResponse(false, "This room type allows up to {$maxGuests} guest(s) per room. Add another room or choose a larger room type.", null, 422);
}

if (!filter_var($user['email'], FILTER_VALIDATE_EMAIL)) {
    jsonResponse(false, "Add a valid e-mail address to your profile before paying.", null, 422);
}

try {
    $db->beginTransaction();

    // Lock the room row so two guests cannot take the last unit at the same time.
    $db->prepare("SELECT id FROM service_room_categories WHERE id = ? FOR UPDATE")->execute([$roomId]);

    $available = booking_units_available($db, $room, $checkIn, $checkOut);
    if ($available < $roomsWanted) {
        $db->rollBack();
        jsonResponse(false, $available > 0
            ? "Only {$available} room(s) of this type are available for these dates."
            : "This room type is fully booked for the selected dates. Please choose other dates or another room.", null, 409);
    }

    $quote = booking_quote($db, $room, $nights, $roomsWanted);
    $reference = booking_new_reference($db);

    $db->prepare("
        INSERT INTO bookings (
            booking_reference, service_id, room_category_id, owner_id, user_id,
            check_in, check_out, guests, subtotal, tax_amount, total_amount,
            commission_percent, admin_charge, net_amount,
            payment_status, booking_status, payment_gateway, guest_name, rooms_booked, nights, created_at
        ) VALUES (?,?,?,?,?, ?,?,?,?,?,?, ?,?,?, 'pending','pending', ?,?,?,?, NOW())
    ")->execute([
        $reference, $serviceId, $roomId, $room['owner_id'], $user['id'],
        $checkIn, $checkOut, $guests, $quote['subtotal'], $quote['tax'], $quote['total'],
        $quote['commission_percent'], $quote['admin_charge'], $quote['net_amount'],
        $gateway, $guestName, $roomsWanted, $nights,
    ]);
    $bookingId = (int) $db->lastInsertId();

    $db->commit();
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    error_log('[create_payment] booking: ' . $e->getMessage());
    jsonResponse(false, "Could not reserve the room. Please try again.", null, 500);
}

try {
    $checkout = gateway_initialize($db, $gateway, [
        'booking_reference' => $reference,
        'total_amount' => $quote['total'],
    ], $user['email'], site_base_url());

    $db->prepare("UPDATE bookings SET payment_reference = ? WHERE id = ?")
        ->execute([$checkout['gateway_reference'], $bookingId]);
} catch (Throwable $e) {
    // Release the hold straight away
    $db->prepare("UPDATE bookings SET booking_status = 'cancelled', payment_status = 'failed' WHERE id = ?")->execute([$bookingId]);
    error_log('[create_payment] gateway: ' . $e->getMessage());
    jsonResponse(false, $e instanceof RuntimeException ? $e->getMessage() : "The payment could not be started.", null, 502);
}

jsonResponse(true, "Checkout created", [
    "url" => $checkout['url'],
    "checkout_url" => $checkout['url'],
    "booking_reference" => $reference,
    "amount" => $quote['total'],
    "quote" => $quote,
    "check_in" => $checkIn,
    "check_out" => $checkOut,
    "hold_minutes" => (int) app_setting_get($db, 'booking_hold_minutes', 30),
]);
