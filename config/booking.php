<?php
/**
 * DisNaija – room availability, pricing and booking helpers.
 *
 * Availability = room units (total_rooms) minus units held by overlapping bookings.
 * A booking holds units when it is confirmed / checked in, or when it is a
 * pending (unpaid) booking created within the last `booking_hold_minutes`.
 */

require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/visibility.php';

/** Validates Y-m-d dates; returns [checkIn, checkOut, nights] or throws. */
function booking_parse_dates(?string $checkIn, ?string $checkOut): array
{
    $in = DateTime::createFromFormat('!Y-m-d', (string) $checkIn);
    $out = DateTime::createFromFormat('!Y-m-d', (string) $checkOut);

    if (!$in || !$out || $in->format('Y-m-d') !== $checkIn || $out->format('Y-m-d') !== $checkOut) {
        throw new InvalidArgumentException('Dates must use the format YYYY-MM-DD.');
    }

    $today = new DateTime('today');
    if ($in < $today) {
        throw new InvalidArgumentException('Check-in date cannot be in the past.');
    }

    $nights = (int) $in->diff($out)->format('%r%a');
    if ($nights < 1) {
        throw new InvalidArgumentException('Check-out must be at least one day after check-in.');
    }
    if ($nights > 90) {
        throw new InvalidArgumentException('Bookings are limited to 90 nights.');
    }

    return [$in->format('Y-m-d'), $out->format('Y-m-d'), $nights];
}

/** Units of a room type already held between two dates. */
function booking_units_held(PDO $db, int $roomId, string $checkIn, string $checkOut, ?int $excludeBookingId = null): int
{
    $holdMinutes = max(5, (int) app_setting_get($db, 'booking_hold_minutes', 30));

    $sql = "
        SELECT COALESCE(SUM(COALESCE(b.rooms_booked, 1)), 0)
        FROM bookings b
        WHERE b.room_category_id = :room
          AND b.check_in < :check_out
          AND b.check_out > :check_in
          AND (
                b.booking_status IN ('confirmed', 'checked_in')
             OR (b.booking_status = 'pending' AND b.payment_status = 'pending'
                 AND b.created_at >= (NOW() - INTERVAL $holdMinutes MINUTE))
          )
    ";
    $params = ['room' => $roomId, 'check_in' => $checkIn, 'check_out' => $checkOut];

    if ($excludeBookingId) {
        $sql .= " AND b.id <> :exclude";
        $params['exclude'] = $excludeBookingId;
    }

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

/** Available units for a room row (needs id and total_rooms). */
function booking_units_available(PDO $db, array $room, string $checkIn, string $checkOut): int
{
    $total = max(0, (int) ($room['total_rooms'] ?? 0));
    if ($total === 0) {
        // total_rooms not configured: treat the room type as a single bookable unit.
        $total = 1;
    }
    return max(0, $total - booking_units_held($db, (int) $room['id'], $checkIn, $checkOut));
}

/** Loads a bookable room together with its (publicly visible) service. */
function booking_load_room(PDO $db, int $serviceId, int $roomId): ?array
{
    $stmt = $db->prepare("
        SELECT r.*, s.owner_id, s.category_id, s.business_name, s.state_id
        FROM service_room_categories r
        JOIN services s ON s.id = r.service_id
        WHERE r.id = :room
          AND r.service_id = :service
          AND " . active_room_condition('r') . "
          AND " . public_service_condition('s') . "
        LIMIT 1
    ");
    $stmt->execute(['room' => $roomId, 'service' => $serviceId]);
    $room = $stmt->fetch(PDO::FETCH_ASSOC);
    return $room ?: null;
}

/**
 * Server-side price calculation – the amount the gateway charges always comes from here.
 * Returns subtotal, tax, total, commission figures.
 */
function booking_quote(PDO $db, array $room, int $nights, int $rooms = 1): array
{
    $rate = round((float) $room['price'], 2);
    $subtotal = round($rate * $nights * $rooms, 2);

    $taxPercent = max(0, (float) app_setting_get($db, 'booking_tax_percent', 0));
    $tax = round($subtotal * $taxPercent / 100, 2);
    $total = round($subtotal + $tax, 2);

    $stmt = $db->prepare("
        SELECT percentage FROM commission_settings
        WHERE category_id = ? AND is_active = 1
        ORDER BY is_default DESC, id DESC
        LIMIT 1
    ");
    try {
        $stmt->execute([(int) $room['category_id']]);
        $commission = $stmt->fetchColumn();
    } catch (PDOException $e) {
        $commission = false;
    }
    $commission = $commission !== false && $commission !== null ? (float) $commission : 10.0;

    $adminCharge = round($subtotal * $commission / 100, 2);

    return [
        'rate' => $rate,
        'nights' => $nights,
        'rooms' => $rooms,
        'subtotal' => $subtotal,
        'tax_percent' => $taxPercent,
        'tax' => $tax,
        'total' => $total,
        'commission_percent' => $commission,
        'admin_charge' => $adminCharge,
        'net_amount' => round($subtotal - $adminCharge, 2),
    ];
}

/** Unique, human-friendly booking reference. */
function booking_new_reference(PDO $db): string
{
    for ($i = 0; $i < 5; $i++) {
        $reference = 'BK' . date('ymd') . strtoupper(bin2hex(random_bytes(3)));
        $stmt = $db->prepare("SELECT COUNT(*) FROM bookings WHERE booking_reference = ?");
        $stmt->execute([$reference]);
        if ((int) $stmt->fetchColumn() === 0) {
            return $reference;
        }
    }
    return 'BK' . date('ymdHis') . strtoupper(bin2hex(random_bytes(2)));
}

/** Authenticates a mobile-app user by API token. Returns the user row or null. */
function api_user_from_token(PDO $db, ?string $token): ?array
{
    $token = trim((string) $token);
    if ($token === '') {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if (stripos($header, 'Bearer ') === 0) {
            $token = trim(substr($header, 7));
        }
    }
    if ($token === '') {
        return null;
    }

    $stmt = $db->prepare("
        SELECT id, full_name, email, phone, role, status
        FROM users
        WHERE api_token = ? AND (token_expiry IS NULL OR token_expiry > NOW()) AND status = 1
        LIMIT 1
    ");
    $stmt->execute([$token]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    return $user ?: null;
}
