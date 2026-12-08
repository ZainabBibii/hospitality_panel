<?php
/**
 * Super Admin – permanently delete a hospitality service and its dependent records.
 * POST only (the list page submits a form with a confirmation prompt).
 */
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: all-services.php");
    exit;
}

$id = (int) ($_POST['id'] ?? 0);

$stmt = $db->prepare("SELECT id, business_name FROM services WHERE id = ?");
$stmt->execute([$id]);
$service = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$service) {
    $_SESSION['error'] = "Service not found.";
    header("Location: all-services.php");
    exit;
}

$paidBookings = 0;
try {
    $check = $db->prepare("SELECT COUNT(*) FROM bookings WHERE service_id = ? AND payment_status = 'paid'");
    $check->execute([$id]);
    $paidBookings = (int) $check->fetchColumn();
} catch (PDOException $e) {
}

if ($paidBookings > 0) {
    $_SESSION['error'] = "“{$service['business_name']}” has {$paidBookings} paid booking(s) and cannot be deleted. Suspend it instead.";
    header("Location: all-services.php");
    exit;
}

try {
    $db->beginTransaction();

    $dependent = [
        "DELETE rf FROM room_facilities rf JOIN service_room_categories r ON r.id = rf.room_id WHERE r.service_id = ?",
        "DELETE ri FROM room_images ri JOIN service_room_categories r ON r.id = ri.room_id WHERE r.service_id = ?",
        "DELETE FROM service_room_categories WHERE service_id = ?",
        "DELETE FROM service_images WHERE service_id = ?",
        "DELETE FROM service_facilities WHERE service_id = ?",
        "DELETE FROM service_dynamic_values WHERE service_id = ?",
        "DELETE FROM service_dynamic_answers WHERE service_id = ?",
        "DELETE FROM rating_questionnaire_answers WHERE service_id = ?",
        "DELETE FROM service_views WHERE service_id = ?",
        "DELETE FROM bookings WHERE service_id = ? AND payment_status <> 'paid'",
    ];

    foreach ($dependent as $sql) {
        try {
            $db->prepare($sql)->execute([$id]);
        } catch (PDOException $e) {
            // Table not present on this install – skip.
        }
    }

    $db->prepare("DELETE FROM services WHERE id = ?")->execute([$id]);
    $db->commit();

    $_SESSION['success'] = "“{$service['business_name']}” was deleted.";
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    error_log('[service-delete] ' . $e->getMessage());
    $_SESSION['error'] = "The service could not be deleted. It may be referenced by other records – suspend it instead.";
}

header("Location: all-services.php");
exit;
