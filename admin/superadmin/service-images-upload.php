<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

$serviceId = (int)$_POST['service_id'];

foreach ($_FILES['images']['tmp_name'] as $i => $tmp) {
    $name = time() . '_' . $_FILES['images']['name'][$i];
    $path = "/uploads/services/" . $name;
    move_uploaded_file($tmp, $_SERVER['DOCUMENT_ROOT'] . $path);

    $db->prepare("
        INSERT INTO service_images (service_id, image_path, sort_order)
        VALUES (?, ?, 0)
    ")->execute([$serviceId, $path]);
}

echo json_encode(['message' => 'Images uploaded']);
