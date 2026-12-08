<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/config.php";

/**
 * Normal protected pages
 */
function requireLogin() {
    if (!isset($_SESSION['user_id'])) {
        header("Location: /login.php");
        exit();
    }

    // Auto-lock after 20 minutes
    if (
        !empty($_SESSION['last_active']) &&
        time() - $_SESSION['last_active'] > 1200 &&
        empty($_SESSION['locked'])
    ) {
        $_SESSION['locked'] = true;
        $_SESSION['locked_redirect'] = $_SERVER['REQUEST_URI'];
        header("Location: /lockscreen.php");
        exit();
    }

    $_SESSION['last_active'] = time();
}

/**
 * Lockscreen-safe check
 */
function requireUserOnly() {
    if (!isset($_SESSION['user_id'])) {
        header("Location: /login.php");
        exit();
    }
}

/**
 * Role-based protection (USED BY DASHBOARD)
 */
function requireRole($role) {
    requireLogin();

    if (!isset($_SESSION['role']) || $_SESSION['role'] != $role) {
        http_response_code(403);
        die("Unauthorized Access");
    }
}

function hasPermission($permKey) {
    global $db;
    $userId = $_SESSION['user_id'] ?? 0;

    if (!$userId) return false;

    $stmt = $db->prepare("
        SELECT COUNT(*) 
        FROM role_permissions rp
        INNER JOIN permissions_catalog pc ON rp.permission_id = pc.id
        INNER JOIN users u ON u.role = rp.role_id
        WHERE u.id = :uid AND pc.perm_key = :perm
    ");
    $stmt->execute(['uid' => $userId, 'perm' => $permKey]);
    return $stmt->fetchColumn() > 0;
}
