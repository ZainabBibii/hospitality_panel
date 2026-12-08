<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

$id = (int)($_GET['id'] ?? 0);

if (!$id) {
    $_SESSION['error'] = "Invalid service.";
    header("Location: all-services.php");
    exit;
}

/* Check service exists */
$stmt = $db->prepare("SELECT id, status FROM services WHERE id = ?");
$stmt->execute([$id]);
$service = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$service) {
    $_SESSION['error'] = "Service not found.";
    header("Location: all-services.php");
    exit;
}

/* Suspend service */
$update = $db->prepare("
    UPDATE services
    SET status = 'suspended',
        updated_at = NOW()
    WHERE id = ?
");
$update->execute([$id]);

$_SESSION['success'] = "Service suspended successfully.";
header("Location: all-services.php");
exit;
