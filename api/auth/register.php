<?php
require_once "../../config/db.php";
require_once "../helpers/response.php";
require_once "../helpers/mailer.php";

header("Content-Type: application/json");

ini_set('display_errors', 0);
error_reporting(E_ALL);

try {

    $data = json_decode(file_get_contents("php://input"), true);

    if (
        empty($data['full_name']) ||
        empty($data['email']) ||
        empty($data['password'])
    ) {
        jsonResponse(false, "All fields required");
    }

    $fullName = trim($data['full_name']);
    $email = trim($data['email']);
    $password = trim($data['password']);

    $username = strtolower(preg_replace('/\s+/', '', $fullName));
    $username .= "_" . rand(100, 999);

    $check = $db->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
    $check->execute([$email]);

    if ($check->fetch()) {
        jsonResponse(false, "Email already registered");
    }

    $hashedPassword = password_hash($password, PASSWORD_BCRYPT);
    $token = bin2hex(random_bytes(32));

    $stmt = $db->prepare("
        INSERT INTO users
        (full_name,email,password,username,role,status,verification_token,created_at)
        VALUES
        (?,?,?,?,5,0,?,NOW())
    ");

    $stmt->execute([
        $fullName,
        $email,
        $hashedPassword,
        $username,
        $token
    ]);

    // email send
    $mailSent = sendVerificationMail($email, $fullName, $username, $token);

    if (!$mailSent) {
        jsonResponse(true, "Account created, but email could not be sent.");
    }

    jsonResponse(true, "Registration successful. Please check your email.");

} catch (Throwable $e) {

    jsonResponse(false, $e->getMessage());
}