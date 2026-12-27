<?php
/**
 * Step 1 of "Forgot password": e-mails a 6-digit code (valid 15 minutes).
 *
 * POST {"email": "..."}
 * Always answers the same way, so nobody can find out which e-mails have an
 * account.
 */
require_once "../../config/db.php";
require_once "../../config/mail_transport.php";
require_once "../helpers/response.php";

$data = json_decode(file_get_contents("php://input"), true) ?: $_POST;
$email = strtolower(trim((string) ($data['email'] ?? '')));

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    jsonResponse(false, "Enter a valid e-mail address.", null, 422);
}

$done = "If an account exists for this e-mail, a 6-digit reset code has been sent. Check your inbox and spam folder.";

try {
    $stmt = $db->prepare("SELECT id, full_name FROM users WHERE LOWER(email) = ? LIMIT 1");
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$user) {
        jsonResponse(true, $done);
    }

    // One code per minute at most.
    $recent = $db->prepare("SELECT COUNT(*) FROM password_resets WHERE user_id = ? AND created_at > (NOW() - INTERVAL 1 MINUTE)");
    $recent->execute([$user['id']]);
    if ((int) $recent->fetchColumn() > 0) {
        jsonResponse(true, $done);
    }

    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $db->prepare("DELETE FROM password_resets WHERE user_id = ?")->execute([$user['id']]);
    $db->prepare("
        INSERT INTO password_resets (user_id, code_hash, attempts, expires_at, created_at)
        VALUES (?, ?, 0, NOW() + INTERVAL 15 MINUTE, NOW())
    ")->execute([$user['id'], password_hash($code, PASSWORD_DEFAULT)]);

    $name = htmlspecialchars((string) ($user['full_name'] ?: 'there'), ENT_QUOTES, 'UTF-8');
    $mail = createMailer();
    $mail->addAddress($email, (string) $user['full_name']);
    $mail->Subject = "Your password reset code";
    $mail->Body = "<p>Hello {$name},</p>
        <p>Use this code to reset your password in the DisNaija app:</p>
        <p style='font-size:28px;font-weight:bold;letter-spacing:6px;margin:18px 0;'>{$code}</p>
        <p>The code expires in 15 minutes. If you did not ask to reset your password, you can ignore this e-mail; your password stays the same.</p>";
    $mail->send();

    jsonResponse(true, $done);
} catch (Throwable $e) {
    error_log('forgot_password: ' . $e->getMessage());
    jsonResponse(false, "The reset code could not be sent right now. Please try again in a few minutes.", null, 500);
}
