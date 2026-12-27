<?php
/**
 * Public – room types, rates and availability for a business.
 *
 * POST JSON (or GET): service_id, check_in (optional Y-m-d), check_out (optional Y-m-d)
 *
 * Returns active rooms of a publicly visible business. Each room carries:
 *   price, max_guests, total_rooms, available_rooms (for the requested dates,
 *   default tonight), is_available, room_image (leading-slash path, for older apps),
 *   room_image_url / image_urls (absolute), images (leading-slash paths), facilities.
 */

ini_set('display_errors', 0);

require_once "../../config/db.php";
require_once "../../config/booking.php";
require_once "../helpers/response.php";

$input = json_decode(file_get_contents("php://input"), true);
if (!is_array($input)) {
    $input = $_GET;
}

$serviceId = (int) ($input['service_id'] ?? 0);
if ($serviceId <= 0) {
    jsonResponse(false, "This business could not be identified. Please go back and try again.", [], 422);
}

// Dates for availability (default: tonight)
$checkIn = $input['check_in'] ?? date('Y-m-d');
$checkOut = $input['check_out'] ?? date('Y-m-d', strtotime($checkIn . ' +1 day'));
try {
    [$checkIn, $checkOut, $nights] = booking_parse_dates($checkIn, $checkOut);
} catch (InvalidArgumentException $e) {
    jsonResponse(false, $e->getMessage(), [], 422);
}

try {
    $agent = request_agent($db, is_array($input ?? null) ? $input : []);
    if ($agent) {
        // The registering agent may preview rooms before approval.
        $visible = $db->prepare("SELECT id FROM services s WHERE s.id = ? AND ((" . public_service_condition('s') . ") OR s.agent_id = ?)");
        $visible->execute([$serviceId, (int) $agent['id']]);
    } else {
        $visible = $db->prepare("SELECT id FROM services s WHERE s.id = ? AND " . public_service_condition('s'));
        $visible->execute([$serviceId]);
    }
    if (!$visible->fetchColumn()) {
        jsonResponse(false, "This business is not available for booking", [], 404);
    }

    $stmt = $db->prepare("
        SELECT r.id, r.service_id, r.room_name, r.price, r.description, r.room_image,
               r.max_guests, r.total_rooms
        FROM service_room_categories r
        WHERE r.service_id = :service_id
          AND " . active_room_condition('r') . "
        ORDER BY r.price ASC, r.id ASC
    ");
    $stmt->execute(['service_id' => $serviceId]);
    $rooms = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $imageStmt = $db->prepare("SELECT image_path FROM room_images WHERE room_id = ? ORDER BY id ASC");
    $facilityStmt = $db->prepare("
        SELECT f.id, f.name, f.icon
        FROM room_facilities rf
        JOIN facilities f ON f.id = rf.facility_id
        WHERE rf.room_id = ? AND f.status = 1
    ");

    foreach ($rooms as &$room) {
        $images = [];
        try {
            $imageStmt->execute([$room['id']]);
            $images = array_values(array_filter(array_map('public_asset_path', $imageStmt->fetchAll(PDO::FETCH_COLUMN))));
        } catch (PDOException $e) {
        }

        $facilities = [];
        try {
            $facilityStmt->execute([$room['id']]);
            $facilities = array_map(fn($f) => cast_fields($f, ['id']), $facilityStmt->fetchAll(PDO::FETCH_ASSOC));
        } catch (PDOException $e) {
        }

        $mainImage = public_asset_path($room['room_image']) ?? ($images[0] ?? null);
        $available = booking_units_available($db, $room, $checkIn, $checkOut);

        $room = cast_fields($room, ['id', 'service_id', 'max_guests', 'total_rooms'], ['price']);
        $room['room_image'] = $mainImage;
        $room['room_image_url'] = public_asset_url($mainImage);
        $room['images'] = $images;
        $room['image_urls'] = array_map('public_asset_url', $images);
        $room['facilities'] = $facilities;
        $room['available_rooms'] = $available;
        $room['is_available'] = $available > 0;
        $room['check_in'] = $checkIn;
        $room['check_out'] = $checkOut;
        $room['nights'] = $nights;
    }
    unset($room);

    jsonResponse(true, "Room categories fetched", $rooms);
} catch (Throwable $e) {
    error_log('[get_room_categories] ' . $e->getMessage());
    jsonResponse(false, "Could not load rooms", [], 500);
}
