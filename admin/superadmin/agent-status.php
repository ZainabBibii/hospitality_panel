<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

$id = (int)$_GET['id'];

$stmt = $db->prepare("
    UPDATE users
    SET status = IF(status = 1, 0, 1)
    WHERE id = ?
");

$stmt->execute([$id]);

header("Location: agents.php");
exit;