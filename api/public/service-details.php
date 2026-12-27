<?php
/**
 * Public – full details of a publicly visible business.
 *
 * GET id, user_id (optional, for view tracking)
 */

ini_set('display_errors', 0);

require_once "../../config/db.php";
require_once "../../config/booking.php";
require_once "../helpers/response.php";

if (!isset($_GET['id']) || !ctype_digit((string) $_GET['id'])) {
    jsonResponse(false, "This business could not be identified. Please go back and try again.", [], 422);
}

$serviceId = (int) $_GET['id'];
$userId = isset($_GET['user_id']) && ctype_digit((string) $_GET['user_id']) ? (int) $_GET['user_id'] : null;

$agent = request_agent($db);

try {
    // Public businesses for everyone; the registering agent also sees theirs
    // before approval (preview).
    $visibility = public_service_condition('s');
    $visibilityParams = [$serviceId];
    if ($agent) {
        $visibility = "(($visibility) OR s.agent_id = ?)";
        $visibilityParams[] = (int) $agent['id'];
    }

    $stmt = $db->prepare("
        SELECT
            s.*,
            st.name AS state_name,
            l.name  AS lga_name,
            sc.name AS category_name,
            u.full_name     AS owner_name,
            u.phone         AS owner_phone,
            u.profile_image AS owner_image
        FROM services s
        LEFT JOIN states st             ON s.state_id = st.id
        LEFT JOIN lgas l                ON s.lga_id = l.id
        LEFT JOIN service_categories sc ON s.category_id = sc.id
        LEFT JOIN users u               ON s.owner_id = u.id
        WHERE s.id = ?
          AND $visibility
        LIMIT 1
    ");
    $stmt->execute($visibilityParams);
    $service = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$service) {
        jsonResponse(false, "This business is not available right now.", [], 404);
    }

    // Approval and payment state, only for the agent who registered it.
    $agentView = null;
    if ($agent && (int) $service['agent_id'] === (int) $agent['id']) {
        $agentView = [
            'status' => $service['status'],
            'payment_status' => $service['payment_status'] ?? null,
            'registration_fee' => isset($service['registration_fee']) ? (float) $service['registration_fee'] : null,
            'invoice_number' => $service['invoice_number'] ?? null,
            'is_public' => in_array($service['status'], PUBLIC_SERVICE_STATUSES, true),
            'submitted_at' => $service['submitted_at'] ?? null,
        ];
    }

    $service = public_service_row($service);
    $service['owner_image'] = public_asset_url($service['owner_image'] ?? null);

    /* ---------- view tracking (1 per IP per day; not for agent previews) ---------- */
    try {
        if ($agentView) {
            throw new PDOException('agent preview');
        }
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $check = $db->prepare("SELECT id FROM service_views WHERE service_id = ? AND ip_address = ? AND DATE(viewed_at) = CURDATE() LIMIT 1");
        $check->execute([$serviceId, $ip]);
        if (!$check->fetch()) {
            $db->prepare("INSERT INTO service_views (service_id, user_id, ip_address, user_agent) VALUES (?, ?, ?, ?)")
                ->execute([$serviceId, $userId, $ip, substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255)]);
        }
        $count = $db->prepare("SELECT COUNT(*) FROM service_views WHERE service_id = ?");
        $count->execute([$serviceId]);
        $totalViews = (int) $count->fetchColumn();
    } catch (PDOException $e) {
        $totalViews = 0;
    }

    /* ---------- images ---------- */
    $imageStmt = $db->prepare("SELECT image_path FROM service_images WHERE service_id = ? ORDER BY sort_order ASC, id ASC");
    $imageStmt->execute([$serviceId]);
    $images = array_values(array_filter(array_map('public_asset_url', $imageStmt->fetchAll(PDO::FETCH_COLUMN))));

    /* ---------- facilities ---------- */
    $facilityStmt = $db->prepare("
        SELECT f.name, f.icon
        FROM service_facilities sf
        JOIN facilities f ON sf.facility_id = f.id
        WHERE sf.service_id = ? AND f.status = 1
    ");
    $facilityStmt->execute([$serviceId]);
    $facilities = $facilityStmt->fetchAll(PDO::FETCH_ASSOC);

    /* ---------- reviews ---------- */
    $reviews = [];
    try {
        $reviewStmt = $db->prepare("
            SELECT sr.rating, sr.review, sr.created_at, u.full_name
            FROM service_reviews sr
            LEFT JOIN users u ON u.id = sr.user_id
            WHERE sr.service_id = ?
            ORDER BY sr.created_at DESC
            LIMIT 50
        ");
        $reviewStmt->execute([$serviceId]);
        $reviews = array_map(fn($r) => cast_fields($r, [], ['rating']), $reviewStmt->fetchAll(PDO::FETCH_ASSOC));
    } catch (PDOException $e) {
        try {
            $reviewStmt = $db->prepare("SELECT rating, review, created_at FROM service_reviews WHERE service_id = ? ORDER BY created_at DESC LIMIT 50");
            $reviewStmt->execute([$serviceId]);
            $reviews = $reviewStmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $reviews = [];
        }
    }

    /* ---------- room summary (tonight) ---------- */
    $today = date('Y-m-d');
    $tomorrow = date('Y-m-d', strtotime('+1 day'));
    $roomStmt = $db->prepare("
        SELECT r.id, r.room_name, r.price, r.max_guests, r.total_rooms
        FROM service_room_categories r
        WHERE r.service_id = ? AND " . active_room_condition('r') . "
        ORDER BY r.price ASC
    ");
    $roomStmt->execute([$serviceId]);
    $rooms = [];
    foreach ($roomStmt->fetchAll(PDO::FETCH_ASSOC) as $room) {
        $available = booking_units_available($db, $room, $today, $tomorrow);
        $room = cast_fields($room, ['id', 'max_guests', 'total_rooms'], ['price']);
        $room['available_rooms'] = $available;
        $room['is_available'] = $available > 0;
        $rooms[] = $room;
    }

    jsonResponse(true, "Service details fetched", [
        "service" => $service,
        "images" => $images,
        "facilities" => $facilities,
        "reviews" => $reviews,
        "rooms" => $rooms,
        "total_views" => $totalViews,
        "agent_view" => $agentView,
    ]);
} catch (Throwable $e) {
    error_log('[public/service-details] ' . $e->getMessage());
    jsonResponse(false, "Something went wrong on our side. Please try again in a few minutes.", [], 500);
}
