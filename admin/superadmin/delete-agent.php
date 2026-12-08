<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

if (!isset($_GET['id']) || empty($_GET['id'])) {
    header("Location: agents.php?error=invalid");
    exit;
}

$id = (int) $_GET['id'];

try {

    // Optional: Check if user exists & is State Admin
    $stmt = $db->prepare("SELECT id FROM users WHERE id = :id AND role = 2");
    $stmt->execute(['id' => $id]);

    if ($stmt->rowCount() == 0) {
        header("Location: agents.php?error=notfound");
        exit;
    }

    // 🔥 DELETE USER
    $stmt = $db->prepare("DELETE FROM users WHERE id = :id");
    $stmt->execute(['id' => $id]);

    header("Location: agents.php?success=deleted");
    exit;

} catch (Exception $e) {
    header("Location: agents.php?error=server");
    exit;
}