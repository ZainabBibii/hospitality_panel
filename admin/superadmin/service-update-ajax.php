<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

$id = (int)$_POST['id'];

$db->prepare("
UPDATE services SET
 business_name=?,
 category_id=?,
 registration_fee=?,
 status=?,
 is_public = IF(? = 'approved', 1, is_public)
WHERE id=?
")->execute([
    $_POST['business_name'],
    $_POST['category_id'],
    $_POST['registration_fee'],
    $_POST['status'],
    $_POST['status'],
    $id
]);

$db->prepare("DELETE FROM service_facilities WHERE service_id=?")->execute([$id]);

if (!empty($_POST['facilities'])) {
    $stmt = $db->prepare("INSERT INTO service_facilities (service_id, facility_id) VALUES (?,?)");
    foreach ($_POST['facilities'] as $fid) {
        $stmt->execute([$id, $fid]);
    }
}

echo json_encode(['success' => true]);
