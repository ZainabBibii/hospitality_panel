<?php
require_once "../../config/db.php";
require_once "../helpers/response.php";

$data = json_decode(file_get_contents("php://input"), true);

if (
    empty($data['token']) ||
    empty($data['old_password']) ||
    empty($data['new_password'])
) {
    jsonResponse(false, "Enter your current password and a new password.");
}

$token = $data['token'];
$oldPassword = $data['old_password'];
$newPassword = $data['new_password'];

if (strlen((string) $newPassword) < 8) {
    jsonResponse(false, "Password must be at least 8 characters.");
}

try {

    $stmt = $db->prepare("
        SELECT id, password FROM users
        WHERE api_token = :token
        AND token_expiry > NOW()
        LIMIT 1
    ");

    $stmt->execute(['token' => $token]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        jsonResponse(false, "Your session has expired. Please log in again.");
    }

    if (!password_verify($oldPassword, $user['password'])) {
        jsonResponse(false, "Your current password is not correct.");
    }

    $hashed = password_hash($newPassword, PASSWORD_BCRYPT);

    $update = $db->prepare("
        UPDATE users
        SET password = :password,
            updated_at = NOW()
        WHERE id = :id
    ");

    $update->execute([
        'password' => $hashed,
        'id' => $user['id']
    ]);

    jsonResponse(true, "Password updated successfully");

} catch (Exception $e) {
    jsonResponse(false, "Something went wrong on our side. Please try again in a few minutes.");
}