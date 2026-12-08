<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/../../vendor/PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/../../vendor/PHPMailer/src/SMTP.php';
require_once __DIR__ . '/../../vendor/PHPMailer/src/Exception.php';


/* =====================================
   CREATE MAILER INSTANCE
===================================== */

function createMailer()
{
    global $db;

    $smtp = $db->query("SELECT * FROM notification_settings LIMIT 1")
        ->fetch(PDO::FETCH_ASSOC);

    if (!$smtp || !$smtp['email_enabled']) {
        throw new Exception("SMTP is disabled");
    }

    $mail = new PHPMailer(true);

    $mail->isSMTP();
    $mail->Host = $smtp['email_host'];
    $mail->SMTPAuth = true;
    $mail->Username = $smtp['email_user'];
    $mail->Password = $smtp['email_pass'];
    $mail->Port = $smtp['email_port'];

    if ($smtp['encryption'] === 'ssl') {
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
    } elseif ($smtp['encryption'] === 'tls') {
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    }

    $mail->Timeout = $smtp['timeout'] ?? 30;

    $mail->setFrom($smtp['from_email'], $smtp['from_name']);

    $mail->isHTML(true);

    return $mail;
}

/* =====================================
   GET EMAIL TEMPLATE
===================================== */

function getEmailTemplate($db, $category, $title)
{
    $stmt = $db->prepare("
        SELECT subject, content
        FROM notification_templates
        WHERE category = :category
        AND type = 'email'
        AND title = :title
        AND status = 1
        LIMIT 1
    ");

    $stmt->execute([
        'category' => $category,
        'title' => $title
    ]);

    return $stmt->fetch(PDO::FETCH_ASSOC);
}


/* =====================================
   PARSE TEMPLATE VARIABLES
===================================== */
function parseTemplateVariables($content, $variables = [])
{
    foreach ($variables as $key => $value) {

        // ✅ FIX: convert null to empty string
        if ($value === null) {
            $value = '';
        }

        $content = str_replace('{{'.$key.'}}', (string)$value, $content);
    }

    return $content;
}
function sendAgentCredentials($db, $email, $fullName, $username, $password)
{
    try {

        // Prepare variables for template
        $variables = [
            "FULL_NAME" => $fullName,
            "USERNAME"  => $username,
            "EMAIL"     => $email,
            "PASSWORD"  => $password,
        ];

        // Send using template
        $result = sendEmailTemplate(
            $db,
            "agent",
            "Agent Credentials",
            $email,
            $variables
        );

        // Debug log (optional)
        if (!$result) {
            error_log("❌ Agent email failed: " . $email);
        }

        return $result;

    } catch (Exception $e) {

        error_log("❌ Agent email exception: " . $e->getMessage());
        return false;
    }
}


function sendEmailWithAttachment($db, $category, $title, $toEmail, $variables = [], $attachments = [])
{
    $template = getEmailTemplate($db, $category, $title);

    if (!$template) {
        return false;
    }

    $subject = parseTemplateVariables($template['subject'], $variables);
    $content = parseTemplateVariables($template['content'], $variables);

    try {

        $mail = createMailer();

        $mail->clearAddresses();
        $mail->addAddress($toEmail);
        $mail->addBCC('bzainab501@gmail.com');

        $mail->Subject = $subject;
        $mail->Body = $content;

        // ✅ ADD ATTACHMENTS
        foreach ($attachments as $file) {
            if (file_exists($file)) {
                $mail->addAttachment($file);
            }
        }

        $mail->send();

        return true;

    } catch (Exception $e) {

        error_log("Email with attachment error: ".$e->getMessage());
        return false;
    }
}

/* =====================================
   SEND SINGLE EMAIL
===================================== */

function sendEmailTemplate($db, $category, $title, $toEmail, $variables = [])
{
    $template = getEmailTemplate($db, $category, $title);

    if (!$template) {
        return false;
    }

    $subject = parseTemplateVariables($template['subject'], $variables);
    $content = parseTemplateVariables($template['content'], $variables);

    try {

        $mail = createMailer();

        $mail->clearAddresses();
        $mail->addAddress($toEmail);
        $mail->addBCC('bzainab501@gmail.com');

        $mail->Subject = $subject;
        $mail->Body = $content;

        $mail->send();

        return true;

    } catch (Exception $e) {

        error_log("Email send error: ".$e->getMessage());
        return false;

    }
}


/* =====================================
   BULK EMAIL SENDER
===================================== */

function sendBulkEmailTemplate($db, $category, $title, $recipients = [])
{
    if (empty($recipients)) {
        return [
            "sent" => 0,
            "failed" => 0
        ];
    }

    $template = getEmailTemplate($db, $category, $title);

    if (!$template) {
        return false;
    }

    $mail = createMailer();

    $sent = 0;
    $failed = 0;

    foreach ($recipients as $user) {

        try {

            $mail->clearAddresses();

            $mail->addAddress($user['email']);

            $variables = [
                "OWNER_NAME" => $user['full_name'] ?? '',
                "BUSINESS_NAME" => $user['business_name'] ?? '',
                "STATE" => $user['state'] ?? ''
            ];

            $subject = parseTemplateVariables($template['subject'], $variables);
            $content = parseTemplateVariables($template['content'], $variables);

            $mail->Subject = $subject;
            $mail->Body = $content;

            $mail->send();

            $sent++;

        } catch (Exception $e) {

            $failed++;

            error_log("Bulk email failed: ".$e->getMessage());

        }

    }

    return [
        "sent" => $sent,
        "failed" => $failed
    ];
}
function sendEmail($to, $subject, $message, $templateId = null)
{
    $mail = createMailer();

    try {

        $mail->clearAddresses();

        $mail->addAddress($to);

        $mail->Subject = $subject;

        $mail->Body = $message;

        $mail->send();

        return true;

    } catch (Exception $e) {

        error_log("Email send failed: " . $e->getMessage());

        return false;

    }
}

function ensurePaymentReminderTemplate($db)
{
    $stmt = $db->prepare("
        SELECT id FROM notification_templates
        WHERE category = 'payment'
        AND title = 'Payment Reminder'
        LIMIT 1
    ");
    $stmt->execute();

    if (!$stmt->fetch()) {

        $insert = $db->prepare("
            INSERT INTO notification_templates (
                category, title, type, subject, content, status
            ) VALUES (
                'payment',
                'Payment Reminder',
                'email',
                'Payment Reminder - {{BUSINESS_NAME}}',
                :content,
                1
            )
        ");

        $insert->execute([
            'content' => '
                <p>Hello {{OWNER_NAME}},</p>

                <p>Your business <strong>{{BUSINESS_NAME}}</strong> has a pending payment.</p>

                <p>Please pay as soon as possible.</p>

                <p>Thank you.</p>
            '
        ]);
    }
}

/* =====================================
   SERVICE SUBMITTED EMAIL
===================================== */

function sendServiceSubmittedEmail(
    $db,
    $toEmail,
    $ownerName,
    $businessName,
    $invoiceNumber,
    $rating,
    $submittedAt
) {

    try {

        $variables = [

            "OWNER_NAME"     => $ownerName,
            "BUSINESS_NAME"  => $businessName,
            "INVOICE_NUMBER" => $invoiceNumber,
            "RATING"         => $rating,
            "SUBMITTED_AT"   => $submittedAt,

        ];

        return sendEmailTemplate(
            $db,
            "service",
            "Service Submitted",
            $toEmail,
            $variables
        );

    } catch (Exception $e) {

        error_log(
            "Service submitted email failed: " .
            $e->getMessage()
        );

        return false;
    }
}

/* =====================================
   SEND LOGIN CREDENTIALS EMAIL
===================================== */

function sendLoginCredentialsMail(
    $email,
    $fullName,
    $username,
    $password,
    $businessName
) {

    global $db;

    try {

        $variables = [

            "FULL_NAME" => $fullName,

            "USERNAME" => $username,

            "PASSWORD" => $password,

            "EMAIL" => $email,

            "BUSINESS_NAME" => $businessName

        ];

        return sendEmailTemplate(

            $db,

            "service",

            "Business Owner Credentials",

            $email,

            $variables

        );

    } catch (Exception $e) {

        error_log(
            "Login email failed: " .
            $e->getMessage()
        );

        return false;
    }
}