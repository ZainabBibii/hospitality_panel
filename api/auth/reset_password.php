<?php
/**
 * Step 2 of "Forgot password": checks the e-mailed code and sets a new
 * password. Five wrong codes cancel the request.
 *
 * POST {"email": "...", "code": "123456", "password": "..."}
 */
require_once "../../config/db.php";
require_once "../helpers/response.php";

$data = json_decode(file_get_contents("php://input"), true) ?: $_POST;
$email = strtolower(trim((string) ($data['email'] ?? '')));
$code = preg_replace('/\D/', '', (string) ($data['code'] ?? ''));
$password = (string) ($data['password'] ?? '');

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($code) !== 6) {
    jsonResponse(false, "Enter your e-mail and the 6-digit code from the e-mail.", null, 422);
}
if (strlen($password) < 8) {
    jsonResponse(false, "The new password must be at least 8 characters.", null, 422);
}

$invalid = "This code is wrong or has expired. Request a new code and try again.";

try {
    $stmt = $db->prepare("
        SELECT r.id, r.user_id, r.code_hash, r.attempts
        FROM password_resets r
        INNER JOIN users u ON u.id = r.user_id
        WHERE LOWER(u.email) = ? AND r.expires_at > NOW()
        ORDER BY r.id DESC LIMIT 1
    ");
    $stmt->execute([$email]);
    $reset = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$reset || (int) $reset['attempts'] >= 5) {
        jsonResponse(false, $invalid, null, 400);
    }

    if (!password_verify($code, $reset['code_hash'])) {
        $db->prepare("UPDATE password_resets SET attempts = attempts + 1 WHERE id = ?")->execute([$reset['id']]);
        jsonResponse(false, $invalid, null, 400);
    }

    // New password; signs out every device that used the old one.
    $db->prepare("UPDATE users SET password = ?, api_token = NULL, token_expiry = NULL WHERE id = ?")
        ->execute([password_hash($password, PASSWORD_BCRYPT), $reset['user_id']]);
    $db->prepare("DELETE FROM password_resets WHERE user_id = ?")->execute([$reset['user_id']]);

    jsonResponse(true, "Your password has been changed. You can now log in with the new password.");
} catch (Throwable $e) {
    error_log('reset_password: ' . $e->getMessage());
    jsonResponse(false, "The password could not be changed right now. Please try again.", null, 500);
}
