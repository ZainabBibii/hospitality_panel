<?php
require_once "../../config/db.php";
require_once "../helpers/response.php";

$data = json_decode(file_get_contents("php://input"), true);

if (
    empty($data['token']) ||
    empty($data['old_password']) ||
    empty($data['new_password'])
) {
    jsonResponse(false, "All fields required");
}

$token = $data['token'];
$oldPassword = $data['old_password'];
$newPassword = $data['new_password'];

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
        jsonResponse(false, "Unauthorized");
    }

    if (!password_verify($oldPassword, $user['password'])) {
        jsonResponse(false, "Old password incorrect");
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
    jsonResponse(false, "Server error");
}