<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

$id = $_GET['id'];

$db->prepare("UPDATE services SET status='rejected', is_public=0 WHERE id=:id")
   ->execute(['id'=>$id]);

header("Location: all-services.php");
exit;
