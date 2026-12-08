<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

$id = $_GET['id'];

$stmt = $db->prepare("DELETE FROM facilities WHERE id = :id");
$stmt->execute(['id' => $id]);

header("Location: facilities.php");
exit;
?>
