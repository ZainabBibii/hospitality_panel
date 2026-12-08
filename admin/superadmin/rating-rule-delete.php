<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

$id = $_GET['id'] ?? null;
if (!$id || !is_numeric($id)) {
    die("Invalid rule ID");
}

// Delete rule
$stmt = $db->prepare("DELETE FROM classification_rules WHERE id=?");
$stmt->execute([$id]);

header("Location: rating-rules.php");
exit;
