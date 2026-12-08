<?php

require_once "../../../config/auth.php";
requireRole(ROLE_OWNER);

require_once "../../../config/db.php";

$ownerId = $_SESSION['user_id'];

$roomId = (int)($_GET['id'] ?? 0);
$serviceId = (int)($_GET['service_id'] ?? 0);

if (!$roomId || !$serviceId) {
    die("Invalid Request");
}

/* ===============================
   VERIFY OWNER
================================ */

$stmt = $db->prepare("
SELECT

    r.id

FROM service_room_categories r

JOIN services s
ON s.id = r.service_id

WHERE r.id=? 
AND s.owner_id=?
");

$stmt->execute([
    $roomId,
    $ownerId
]);

$room = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$room) {
    die("Unauthorized");
}

/* ===============================
   DELETE ROOM IMAGES
================================ */

$imageStmt = $db->prepare("
SELECT *
FROM room_images
WHERE room_id=?
");

$imageStmt->execute([$roomId]);

$images = $imageStmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($images as $img) {

    @unlink($_SERVER['DOCUMENT_ROOT'] . "/" . $img['image_path']);
}

/* ===============================
   DELETE DATA
================================ */

$db->prepare("
DELETE FROM room_images
WHERE room_id=?
")->execute([$roomId]);

$db->prepare("
DELETE FROM room_facilities
WHERE room_id=?
")->execute([$roomId]);

$db->prepare("
DELETE FROM service_room_categories
WHERE id=?
")->execute([$roomId]);

header("Location: ../edit-service.php?id=" . $serviceId);
exit;
?>