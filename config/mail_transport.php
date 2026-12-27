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

/* =====================================================
   ONE LOOK FOR EVERY E-MAIL
   Every e-mail goes through createMailer(), which returns this class. On
   send() the message gets the DisNaija layout (logo, title, footer with the
   support address), brand placeholders are filled in, and left-over
   template text such as "Your Company" or {{UNKNOWN}} is cleaned up.
   Brand details come from Super Admin → Account Settings.
===================================================== */

if (!function_exists('disnaija_brand')) {
    function disnaija_brand(): array
    {
        static $brand = null;
        if ($brand !== null) {
            return $brand;
        }
        global $db;
        $get = function (string $key, string $default = '') use ($db): string {
            if (!$db instanceof PDO) {
                return $default;
            }
            try {
                $stmt = $db->prepare("SELECT setting_value FROM app_settings WHERE setting_key = ? LIMIT 1");
                $stmt->execute([$key]);
                $value = trim((string) $stmt->fetchColumn());
                return $value !== '' ? $value : $default;
            } catch (Throwable $e) {
                return $default;
            }
        };
        $website = rtrim($get('website', 'https://dis-naija.com'), '/');
        $logo = $get('logo_path');
        if ($logo !== '' && !preg_match('#^https?://#i', $logo)) {
            $logo = $website . '/' . ltrim($logo, '/');
        }
        $name = $get('site_name', 'DisNaija');
        $support = $get('support_email', $get('contact_email', 'support@dis-naija.com'));
        return $brand = [
            'name' => $name,
            'full_name' => $name . ' Hospitality Management',
            'website' => $website,
            'logo' => $logo,
            'support_email' => $support,
            'color' => '#0BBAF9',
        ];
    }
}

if (!function_exists('disnaija_email_layout')) {
    /** Wraps message HTML in the DisNaija e-mail layout. */
    function disnaija_email_layout(string $title, string $content): string
    {
        $b = disnaija_brand();
        $e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

        // Templates saved as full HTML documents: keep only their body.
        if (preg_match('#<body[^>]*>(.*)</body>#is', $content, $m)) {
            $content = $m[1];
        }
        // Plain text: keep line breaks.
        if ($content === strip_tags($content)) {
            $content = nl2br($e($content));
        }

        $logo = $b['logo'] !== ''
            ? "<img src='{$e($b['logo'])}' alt='{$e($b['name'])}' height='44' style='display:block;margin:0 auto 8px;border:0;'>"
            : '';
        $year = date('Y');

        return "<!--disnaija-layout--><!DOCTYPE html><html><head><meta charset='utf-8'><meta name='viewport' content='width=device-width,initial-scale=1'></head>
<body style='margin:0;padding:0;background:#f4f6f9;'>
<div style='font-family:Arial,Helvetica,sans-serif;background:#f4f6f9;padding:24px 12px;'>
  <div style='max-width:600px;margin:0 auto;background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #e5e7eb;'>
    <div style='background:{$b['color']};padding:22px 20px;text-align:center;'>
      {$logo}
      <div style='color:#ffffff;font-size:18px;font-weight:bold;letter-spacing:.3px;'>{$e($b['full_name'])}</div>
    </div>
    <div style='padding:26px 24px;color:#1f2937;font-size:15px;line-height:1.6;'>
      <h2 style='margin:0 0 16px;font-size:20px;color:#111827;'>{$e($title)}</h2>
      {$content}
    </div>
    <div style='background:#fafafa;padding:16px 20px;text-align:center;font-size:12px;color:#6b7280;line-height:1.6;border-top:1px solid #eef0f3;'>
      Need help? Contact us at <a href='mailto:{$e($b['support_email'])}' style='color:{$b['color']};text-decoration:none;'>{$e($b['support_email'])}</a><br>
      <a href='{$e($b['website'])}' style='color:{$b['color']};text-decoration:none;'>{$e(preg_replace('#^https?://#', '', $b['website']))}</a>
      &nbsp;·&nbsp; <a href='{$e($b['website'])}/privacy-policy' style='color:{$b['color']};text-decoration:none;'>Privacy policy</a><br>
      This is an automated message from {$e($b['full_name'])}. &copy; {$year}
    </div>
  </div>
</div>
</body></html>";
    }
}

if (!function_exists('disnaija_brand_text')) {
    /** Fills brand placeholders and replaces generic template wording. */
    function disnaija_brand_text(string $text): string
    {
        $b = disnaija_brand();
        $text = strtr($text, [
            '{{COMPANY_NAME}}' => $b['full_name'],
            '{{COMPANY}}' => $b['full_name'],
            '{{SITE_NAME}}' => $b['name'],
            '{{APP_NAME}}' => $b['name'],
            '{{SUPPORT_EMAIL}}' => $b['support_email'],
            '{{CONTACT_EMAIL}}' => $b['support_email'],
            '{{WEBSITE}}' => $b['website'],
            '{{SITE_URL}}' => $b['website'],
            '{{LOGIN_URL}}' => $b['website'] . '/login',
            '{{YEAR}}' => date('Y'),
        ]);
        // Generic wording left in templates ("Your Company", "support@yourcompany.com", …)
        $text = preg_replace('/[A-Za-z0-9._%+-]+@(your[-_ ]?company|yourdomain|example)(\.[a-z]+)+/i', $b['support_email'], $text);
        $text = preg_replace('/\[\s*company(\s*name)?\s*\]|\byour\s+company(\s+name)?\b|@\s*your\s+company/i', $b['full_name'], $text);
        // Any placeholder nobody filled in
        return preg_replace('/\{\{\s*[A-Z0-9_]+\s*\}\}/', '', $text);
    }
}

if (!class_exists('DisNaijaMailer')) {
    class DisNaijaMailer extends PHPMailer
    {
        public function send()
        {
            $this->Subject = trim(disnaija_brand_text((string) $this->Subject));
            $body = disnaija_brand_text((string) $this->Body);

            if (!str_contains($body, '<!--disnaija-layout-->')) {
                $body = disnaija_email_layout($this->Subject !== '' ? $this->Subject : disnaija_brand()['name'], $body);
            }
            $this->isHTML(true);
            $this->Body = $body;

            if (trim((string) $this->AltBody) === '') {
                $plain = preg_replace('#<(br|/p|/div|/h[1-6]|/li)[^>]*>#i', "\n", $body);
                $this->AltBody = trim(html_entity_decode(strip_tags(preg_replace('#<(head|style)[^>]*>.*?</\1>#is', '', $plain)), ENT_QUOTES, 'UTF-8'));
            }

            return parent::send();
        }
    }
}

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

        $mail = new DisNaijaMailer(true);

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
            trim($smtp['from_name']) !== '' ? trim($smtp['from_name']) : disnaija_brand()['name']
        );

        // Replies go to the support address shown in every e-mail.
        $support = disnaija_brand()['support_email'];
        if (filter_var($support, FILTER_VALIDATE_EMAIL) && strcasecmp($support, trim($smtp['from_email'])) !== 0) {
            $mail->addReplyTo($support, disnaija_brand()['name']);
        }

        $mail->isHTML(true);

        $mail->CharSet = 'UTF-8';

        return $mail;
    }
}
