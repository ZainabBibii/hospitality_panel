<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

$id = $_GET['id'];

// toggle status
$db->query("
    UPDATE users 
    SET status = IF(status=1,0,1) 
    WHERE id=$id AND role=4
");

header("Location: business-owners.php");
exit;
