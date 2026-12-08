<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/../vendor/PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/../vendor/PHPMailer/src/SMTP.php';
require_once __DIR__ . '/../vendor/PHPMailer/src/Exception.php';
require_once __DIR__ . '/db.php';

/**
 * SEND EMAIL
 */
function sendEmail(string $to, string $subject, string $message, ?int $templateId = null): bool
{
    try {
        $mail = new PHPMailer(true);

        // SMTP CONFIG (values live in config/secrets.php, not in git)
        $__s = is_file(__DIR__ . '/secrets.php') ? (array) require __DIR__ . '/secrets.php' : [];
        $mail->isSMTP();
        $mail->Host       = (string) ($__s['SMTP_HOST'] ?? '');
        $mail->SMTPAuth   = true;
        $mail->Username   = (string) ($__s['SMTP_USER'] ?? '');
        $mail->Password   = (string) ($__s['SMTP_PASS'] ?? '');
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;

        $mail->setFrom('no-reply@yourdomain.com', 'Amena Platform');
        $mail->addAddress($to);

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = nl2br($message);

        $mail->send();

        logNotification($to, 'email', $templateId);

        return true;
    } catch (Exception $e) {
        error_log("Email error: " . $mail->ErrorInfo);
        return false;
    }
}

/**
 * LOG NOTIFICATION
 */
function logNotification(string $recipient, string $type, ?int $templateId): void
{
    global $db;

    if (!$db) return;

    $stmt = $db->prepare("
        INSERT INTO notification_logs 
        (recipient, type, template_id, created_at)
        VALUES (?, ?, ?, NOW())
    ");
    $stmt->execute([$recipient, $type, $templateId]);
}
