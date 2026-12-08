<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require __DIR__ . '/../../vendor/PHPMailer/src/PHPMailer.php';
require __DIR__ . '/../../vendor/PHPMailer/src/SMTP.php';
require __DIR__ . '/../../vendor/PHPMailer/src/Exception.php';
require __DIR__ . '/../../config/db.php';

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

/* ======================================
   EMAIL WRAPPER TEMPLATE
====================================== */
function emailTemplate(
    $title,
    $content
) {

    $siteName =
        getAppSetting('site_name')
        ?? 'DisNaija';

    $logo =
        getAppSetting('logo_path');

    $website =
        getAppSetting('website')
        ?? 'https://dis-naija.com';

    $supportEmail =
        getAppSetting('support_email');

    $contactEmail =
        getAppSetting('contact_email');

    $logoUrl = '';

    if (!empty($logo)) {

        if (
            str_starts_with($logo, 'http')
        ) {

            $logoUrl = $logo;

        } else {

            $logoUrl =
                "https://dis-naija.com{$logo}";
        }
    }

    return "

    <div style='font-family:Arial,Helvetica,sans-serif;background:#f4f6f9;padding:15px;'>

        <div style='max-width:600px;margin:auto;background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #e5e7eb;'>

            <!-- HEADER -->
            <div style='background:#1EA7D7;padding:20px;text-align:center;'>

                " . (
                    $logoUrl
                    ? "<img src='{$logoUrl}' height='45' style='margin-bottom:10px;' />"
                    : ""
                ) . "

                <div style='color:#ffffff;font-size:18px;font-weight:bold;'>
                    {$siteName}
                </div>

            </div>

            <!-- BODY -->
            <div style='padding:20px;'>

                <h2 style='margin-top:0;color:#1EA7D7;'>
                    {$title}
                </h2>

                {$content}

            </div>

            <!-- FOOTER -->
            <div style='background:#fafafa;padding:15px;text-align:center;font-size:12px;color:#777;'>

                <p style='margin:5px 0;'>

                    <a href='{$website}' style='color:#1EA7D7;text-decoration:none;'>
                        Website
                    </a>

                    |

                    <a href='{$website}/privacy-policy' style='color:#1EA7D7;text-decoration:none;'>
                        Privacy
                    </a>

                    |

                    <a href='{$website}/terms' style='color:#1EA7D7;text-decoration:none;'>
                        Terms
                    </a>

                </p>

                <p style='margin:5px 0;'>

                    Support:
                    <strong>{$supportEmail}</strong>

                    <br>

                    Contact:
                    <strong>{$contactEmail}</strong>

                </p>

                <p style='margin:5px 0;'>

                    © " . date("Y") . " {$siteName}

                </p>

            </div>

        </div>

    </div>
    ";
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