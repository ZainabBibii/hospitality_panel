<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/mail_transport.php';

/* ======================================
   FETCH APP SETTINGS
====================================== */
function getAppSetting($key)
{
    global $db;

    try {

        $stmt = $db->prepare("
            SELECT setting_value
            FROM app_settings
            WHERE setting_key = ?
            LIMIT 1
        ");

        $stmt->execute([$key]);

        return $stmt->fetchColumn();

    } catch (Exception $e) {

        error_log(
            "App setting error: " .
            $e->getMessage()
        );

        return null;
    }
}

/* ======================================
   CREATE MAILER
====================================== */
// createMailer() lives in config/mail_transport.php

/* ======================================
   EMAIL WRAPPER TEMPLATE
====================================== */
function emailTemplate($title, $content)
{
    // Same layout as every other e-mail (config/mail_transport.php).
    return disnaija_email_layout((string) $title, (string) $content);
}

/* ======================================
   GENERIC EMAIL TEMPLATE SENDER
====================================== */
function sendEmailTemplate(
    $category,
    $title,
    $toEmail,
    $variables = [],
    $attachments = [],
    $cc = []
) {

    global $db;

    try {

        $stmt = $db->prepare("
            SELECT subject, content
            FROM notification_templates
            WHERE category = ?
            AND title = ?
            AND type = 'email'
            AND status = 1
            LIMIT 1
        ");

        $stmt->execute([
            $category,
            $title
        ]);

        $tpl = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$tpl) {

            throw new Exception(
                "Email template not found"
            );
        }

        $subject = $tpl['subject'];
        $content = $tpl['content'];

        /* ======================================
           VARIABLE REPLACEMENT
        ====================================== */

        foreach (
            $variables as $key => $value
        ) {

            $subject = str_replace(
                "{{{$key}}}",
                $value,
                $subject
            );

            $content = str_replace(
                "{{{$key}}}",
                $value,
                $content
            );
        }

        /* ======================================
           CREATE MAIL
        ====================================== */

        $mail = createMailer();

        $mail->addAddress($toEmail);

        /* ======================================
           CC
        ====================================== */

        if (!empty($cc)) {

            foreach ($cc as $ccEmail) {

                if (!empty($ccEmail)) {

                    $mail->addCC($ccEmail);
                }
            }
        }

        /* ======================================
           ATTACHMENTS
        ====================================== */

        if (!empty($attachments)) {

            foreach ($attachments as $file) {

                if (
                    !empty($file) &&
                    file_exists($file)
                ) {

                    $mail->addAttachment($file);
                }
            }
        }

        /* ======================================
           SEND
        ====================================== */

        $mail->Subject = $subject;

        $mail->Body = emailTemplate(
            $subject,
            $content
        );

        $mail->send();

        return true;

    } catch (Exception $e) {

        error_log(
            "Send template email failed: " .
            $e->getMessage()
        );

        return false;
    }
}

/* ======================================
   LOGIN CREDENTIALS EMAIL
====================================== */
function sendLoginCredentialsMail(
    $email,
    $fullName,
    $username,
    $password,
    $businessName
) {

    return sendEmailTemplate(

        "service",

        "Business Owner Credentials",

        $email,

        [

            "FULL_NAME"     => $fullName,
            "USERNAME"      => $username,
            "PASSWORD"      => $password,
            "EMAIL"         => $email,
            "BUSINESS_NAME" => $businessName

        ]
    );
}

/* ======================================
   VERIFICATION EMAIL
====================================== */
function sendVerificationMail(
    $email,
    $name,
    $username,
    $token
) {

    $verifyLink =
        "https://dis-naija.com/api/auth/verify.php?token=" .
        urlencode($token);

    return sendEmailTemplate(

        "onboarding",

        "Email Verification",

        $email,

        [

            "name"         => $name,
            "username"     => $username,
            "verify_link"  => $verifyLink

        ]
    );
}

/* ======================================
   BILLING EMAIL
====================================== */
function sendBillingMail(
    $service_id,
    $ownerEmail,
    $agentEmail,
    $hotelName,
    $rating,
    $star,
    $amount,
    $dueDate,
    $pdfPath
) {

    global $db;

    $stmt = $db->prepare("
        SELECT invoice_number
        FROM services
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([
        $service_id
    ]);

    $invoiceNo =
        $stmt->fetchColumn();

    return sendEmailTemplate(

        "service",

        "Billing Invoice",

        $ownerEmail,

        [

            "BUSINESS_NAME" => $hotelName,
            "INVOICE_NUMBER" => $invoiceNo,
            "RATING" => $rating . " ★",
            "STAR" => $star . " Star",
            "DUE_DATE" => $dueDate,
            "AMOUNT" => number_format($amount, 2)

        ],

        [$pdfPath],

        [$agentEmail]
    );
}

/* ======================================
   SERVICE SUBMITTED EMAIL
====================================== */
function sendServiceSubmittedEmail(
    $db,
    $toEmail,
    $ownerName,
    $businessName,
    $invoiceNumber,
    $rating,
    $submittedAt
) {

    return sendEmailTemplate(

        "service",

        "Service Submitted",

        $toEmail,

        [

            "OWNER_NAME"     => $ownerName,
            "BUSINESS_NAME"  => $businessName,
            "INVOICE_NUMBER" => $invoiceNumber,
            "RATING"         => $rating,
            "SUBMITTED_AT"   => $submittedAt

        ]
    );
}