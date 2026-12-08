<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

$id = (int)($_GET['id'] ?? 0);

$stmt = $db->prepare("SELECT id, name, status FROM states WHERE id=?");
$stmt->execute([$id]);
$state = $stmt->fetch(PDO::FETCH_ASSOC);

echo json_encode($state);
exit;
