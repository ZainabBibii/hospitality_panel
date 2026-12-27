<?php
require_once "../../config/db.php";
require_once "../helpers/response.php";

$data = json_decode(file_get_contents("php://input"), true);

// 🔒 Validate input
if (!$data || empty($data['email']) || empty($data['password'])) {
    jsonResponse(false, "Email/Username and password are required");
}

$loginInput = trim($data['email']);   // Can be email OR username
$password   = trim($data['password']);

try {

    // 🔎 Find user by email OR username
    $stmt = $db->prepare("
        SELECT id, full_name, email, username, profile_image, password, status, role
        FROM users
        WHERE email = :input OR username = :input
        LIMIT 1
    ");

    $stmt->execute(['input' => $loginInput]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    // ❌ User not found
    if (!$user) {
        jsonResponse(false, "Incorrect e-mail/username or password.");
    }

    // ❌ Wrong password
    if (!password_verify($password, $user['password'])) {
        jsonResponse(false, "Incorrect e-mail/username or password.");
    }

    // 🔐 Check email verification
    if ((int)$user['status'] === 0) {
        jsonResponse(false, "Please verify your e-mail address first. Check your inbox for the verification link.");
    }

    // 🚫 Suspended or blocked account
    if ((int)$user['status'] !== 1) {
        jsonResponse(false, "Your account is suspended. Please contact support.");
    }

    // 🔑 Generate API token
    $token  = bin2hex(random_bytes(40));
    $expiry = date("Y-m-d H:i:s", strtotime("+30 days"));

    $update = $db->prepare("
        UPDATE users
        SET api_token = :token,
            token_expiry = :expiry,
            last_login = NOW()
        WHERE id = :id
    ");

    $update->execute([
        'token'  => $token,
        'expiry' => $expiry,
        'id'     => $user['id']
    ]);

    // Remove password before returning user
    unset($user['password']);

    // ✅ Success response
    jsonResponse(true, "Login successful", [
        "token" => $token,
        "user"  => $user
    ]);

} catch (Exception $e) {
    jsonResponse(false, "Something went wrong on our side. Please try again in a few minutes.");
}