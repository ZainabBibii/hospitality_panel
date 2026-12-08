<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

$id     = (int)($_POST['id'] ?? 0);
$status = $_POST['status'] === 'inactive' ? 0 : 1;

if($id === 0){
    echo "INVALID_ID";
    exit;
}

$update = $db->prepare("UPDATE states SET status=:status WHERE id=:id");
$update->execute([
    ':status' => $status,
    ':id'     => $id
]);

echo "OK";
exit;
