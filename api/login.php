<?php
require_once "../config/db.php";
require_once "helpers/response.php";

$data = json_decode(file_get_contents("php://input"), true);

if (!$data || !isset($data['email']) || !isset($data['password'])) {
    jsonResponse(false, "Email and password required", null, 422);
}

$email = trim($data['email']);
$password = trim($data['password']);

$stmt = $db->prepare("SELECT * FROM users WHERE email = :email AND role = 5 LIMIT 1");
$stmt->execute(['email' => $email]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user || !password_verify($password, $user['password'])) {
    jsonResponse(false, "Incorrect e-mail/username or password.", null, 401);
}

if ($user['status'] == 0) {
    jsonResponse(false, "Account suspended", null, 403);
}

// Generate secure token
$token = bin2hex(random_bytes(40));
$expiry = date("Y-m-d H:i:s", strtotime("+30 days"));

$db->prepare("UPDATE users SET api_token = :token, token_expiry = :expiry WHERE id = :id")
    ->execute([
        'token' => $token,
        'expiry' => $expiry,
        'id' => $user['id']
    ]);

jsonResponse(true, "Login successful", [
    "token" => $token,
    "user" => [
        "id" => $user['id'],
        "full_name" => $user['full_name'],
        "email" => $user['email']
    ]
]);