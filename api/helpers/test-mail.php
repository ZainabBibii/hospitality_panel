<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require __DIR__ . '/../../vendor/PHPMailer/src/PHPMailer.php';
require __DIR__ . '/../../vendor/PHPMailer/src/SMTP.php';
require __DIR__ . '/../../vendor/PHPMailer/src/Exception.php';

require __DIR__ . '/../../config/db.php';

$mail = new PHPMailer(true);

try {

    /* ======================================
       FETCH SMTP SETTINGS
    ====================================== */

    $stmt = $db->prepare("
        SELECT *
        FROM notification_settings
        WHERE email_enabled = 1
        LIMIT 1
    ");

    $stmt->execute();

    $smtp = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$smtp) {

        die("SMTP settings not found");
    }

    /* ======================================
       SMTP CONFIG
    ====================================== */

    $mail->isSMTP();

    $mail->Host =
        trim($smtp['email_host']);

    $mail->SMTPAuth = true;

    $mail->Username =
        trim($smtp['email_user']);

    $mail->Password =
        trim($smtp['email_pass']);

    $mail->Port =
        (int)$smtp['email_port'];

    /* ======================================
       ENCRYPTION
    ====================================== */

    if (
        strtolower($smtp['encryption']) === 'ssl'
    ) {

        $mail->SMTPSecure =
            PHPMailer::ENCRYPTION_SMTPS;

    } elseif (
        strtolower($smtp['encryption']) === 'tls'
    ) {

        $mail->SMTPSecure =
            PHPMailer::ENCRYPTION_STARTTLS;
    }

    /* ======================================
       DEBUG
    ====================================== */

    $mail->SMTPDebug = 2;

    $mail->Debugoutput = 'html';

    /* ======================================
       GENERAL
    ====================================== */

    $mail->CharSet = 'UTF-8';

    $mail->isHTML(true);

    $mail->setFrom(

        trim($smtp['from_email']),

        trim($smtp['from_name'])

    );

    /* ======================================
       RECEIVER
    ====================================== */

    $mail->addAddress(
        "bzainab501@gmail.com"
    );

    /* ======================================
       EMAIL CONTENT
    ====================================== */

    $mail->Subject =
        "SMTP Testing Email";

    $mail->Body = "

        <h2>
            SMTP Working Successfully ✅
        </h2>

        <p>
            This is a simple test email
            from DisNaija SMTP system.
        </p>

        <p>
            If you received this email,
            then your SMTP configuration
            is working correctly.
        </p>

    ";

    /* ======================================
       SEND
    ====================================== */

    $mail->send();

    echo "

    <h2 style='color:green'>
        ✅ Email Sent Successfully
    </h2>

    ";

} catch (Exception $e) {

    echo "

    <h2 style='color:red'>
        ❌ Email Failed
    </h2>

    <pre>
    " . $mail->ErrorInfo . "
    </pre>

    <pre>
    " . $e->getMessage() . "
    </pre>

    ";
}