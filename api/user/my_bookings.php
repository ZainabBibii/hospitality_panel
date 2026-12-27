<?php
/**
 * Bookings made by the logged-in app user (newest first, paginated).
 *
 * POST/GET: token (or Authorization: Bearer), page (default 1), per_page (default 20, max 50)
 */
require_once "../../config/db.php";
require_once "../../config/booking.php";
require_once "../../config/visibility.php";
require_once "../helpers/response.php";

$data = json_decode(file_get_contents("php://input"), true);
if (!is_array($data)) {
    $data = [];
}
$data += $_POST + $_GET;

$user = api_user_from_token($db, $data['token'] ?? null);
if (!$user) {
    jsonResponse(false, "Your session has expired. Please log in again.", null, 401);
}

$page    = max(1, (int) ($data['page'] ?? 1));
$perPage = min(50, max(1, (int) ($data['per_page'] ?? 20)));
$offset  = ($page - 1) * $perPage;

try {
    $countStmt = $db->prepare("SELECT COUNT(*) FROM bookings WHERE user_id = ?");
    $countStmt->execute([$user['id']]);
    $total = (int) $countStmt->fetchColumn();

    $stmt = $db->prepare("
        SELECT
            b.id, b.booking_reference, b.service_id, b.room_category_id,
            b.check_in, b.check_out, b.guests, b.rooms_booked, b.nights,
            b.total_amount, b.payment_status, b.booking_status, b.payment_gateway,
            b.guest_name, b.created_at, b.paid_at,
            s.business_name,
            r.room_name,
            st.name AS state_name,
            l.name  AS lga_name,
            " . first_image_select('s') . "
        FROM bookings b
        LEFT JOIN services s                ON s.id = b.service_id
        LEFT JOIN service_room_categories r ON r.id = b.room_category_id
        LEFT JOIN states st                 ON st.id = s.state_id
        LEFT JOIN lgas l                    ON l.id = s.lga_id
        WHERE b.user_id = :uid
        ORDER BY b.created_at DESC, b.id DESC
        LIMIT $perPage OFFSET $offset
    ");
    $stmt->execute(['uid' => $user['id']]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('[my_bookings] ' . $e->getMessage());
    jsonResponse(false, "Your bookings could not be loaded. Please try again.", null, 500);
}

jsonResponse(true, "Bookings loaded", [
    'bookings'    => $rows,
    'page'        => $page,
    'per_page'    => $perPage,
    'total'       => $total,
    'total_pages' => (int) max(1, ceil($total / $perPage)),
]);
