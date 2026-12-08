<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

$id = $_GET['id'];

$db->query("
    UPDATE service_categories
    SET status = IF(status=1,0,1)
    WHERE id = $id
");

header("Location: service-categories.php");
exit;
