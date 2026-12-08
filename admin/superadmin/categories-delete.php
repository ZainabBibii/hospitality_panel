<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

$id = $_GET['id'];

$stmt = $db->prepare("DELETE FROM service_categories WHERE id = :id");
$stmt->execute(['id' => $id]);

header("Location: categories.php");
exit;
?>
