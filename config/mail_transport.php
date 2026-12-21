<?php
/**
 * SMTP transport shared by admin/helpers/mailer.php and api/helpers/mailer.php.
 * Settings come from the notification_settings table (Super Admin → settings).
 */

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/../vendor/PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/../vendor/PHPMailer/src/SMTP.php';
require_once __DIR__ . '/../vendor/PHPMailer/src/Exception.php';

if (!function_exists('createMailer')) {
    function createMailer(): PHPMailer
    {
        global $db;

        $smtp = $db->query("
            SELECT *
            FROM notification_settings
            LIMIT 1
        ")->fetch(PDO::FETCH_ASSOC);

        if (!$smtp) {
            throw new Exception(
                "SMTP settings missing"
            );
        }

        if (
            empty($smtp['email_enabled'])
        ) {
            throw new Exception(
                "SMTP disabled"
            );
        }

        $mail = new PHPMailer(true);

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
           SSL FIX
        ====================================== */

        $mail->SMTPOptions = [

            'ssl' => [

                'verify_peer'       => false,
                'verify_peer_name'  => false,
                'allow_self_signed' => true

            ]

        ];

        /* ======================================
           DEBUGGING
        ====================================== */

        $mail->SMTPDebug = 0;
        $mail->Debugoutput = 'html';

        /* ======================================
           GENERAL
        ====================================== */

        $mail->setFrom(
            trim($smtp['from_email']),
            trim($smtp['from_name'])
        );

        $mail->isHTML(true);

        $mail->CharSet = 'UTF-8';

        return $mail;
    }
}
