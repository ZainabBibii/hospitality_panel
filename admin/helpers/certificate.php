<?php
/**
 * DisNaija – certificate service.
 *
 * One place that loads a facility, checks who may access its certificate,
 * renders the PDF from the state's designed template and e-mails it.
 *
 * Used by:
 *   - admin/certificate.php                 (download / send actions, all roles)
 *   - admin/stateadmin/services.php         (auto-send after payment confirmation)
 *   - admin/stateadmin/send_certificate.php (legacy endpoint, now a thin wrapper)
 */

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/visibility.php';
require_once __DIR__ . '/../../vendor/tcpdf/tcpdf.php';
require_once __DIR__ . '/mailer.php';

const CERTIFICATE_STORAGE_DIR = __DIR__ . '/../../uploads/certificates/issued/';

/* =====================================================
   DATA
===================================================== */

function certificate_load_service(PDO $db, int $serviceId): ?array
{
    $stmt = $db->prepare("
        SELECT
            s.*,
            u.full_name AS owner_name,
            u.email     AS owner_email,
            u.phone     AS owner_phone,
            st.name     AS state_name,
            l.name      AS lga_name,
            c.name      AS category_name
        FROM services s
        LEFT JOIN users u               ON u.id = s.owner_id
        LEFT JOIN states st             ON st.id = s.state_id
        LEFT JOIN lgas l                ON l.id = s.lga_id
        LEFT JOIN service_categories c  ON c.id = s.category_id
        WHERE s.id = ?
        LIMIT 1
    ");
    $stmt->execute([$serviceId]);
    $service = $stmt->fetch(PDO::FETCH_ASSOC);

    return $service ?: null;
}

/**
 * A certificate exists once the business is approved and its registration is paid.
 * Returns [bool $eligible, string $reason].
 */
/** Payment values that mean the registration fee has been paid. */
const CERTIFICATE_PAID_STATUSES = ['paid', 'completed', 'complete', 'success', 'successful', 'confirmed'];

function certificate_is_paid($paymentStatus): bool
{
    return in_array(strtolower(trim((string) $paymentStatus)), CERTIFICATE_PAID_STATUSES, true);
}

/** SQL condition for "approved and paid" (same rule as certificate_eligibility). */
function certificate_ready_sql(string $alias = 's'): string
{
    $statuses = "'" . implode("','", PUBLIC_SERVICE_STATUSES) . "'";
    $paid = "'" . implode("','", CERTIFICATE_PAID_STATUSES) . "'";
    return "(LOWER(TRIM({$alias}.status)) IN ($statuses) AND LOWER(TRIM(COALESCE({$alias}.payment_status, ''))) IN ($paid))";
}

function certificate_eligibility(array $service): array
{
    if (!in_array(strtolower(trim((string) ($service['status'] ?? ''))), PUBLIC_SERVICE_STATUSES, true)) {
        return [false, 'The certificate is issued after the business has been approved.'];
    }
    if (!certificate_is_paid($service['payment_status'] ?? '')) {
        return [false, 'Approved – the certificate will be available once the registration fee payment is confirmed by the State Administrator.'];
    }
    return [true, ''];
}

/** Role-based access: Super Admin (all), State Admin (own state), Business Owner (own facility). */
function certificate_user_can_access(array $service, array $session): bool
{
    $role = (int) ($session['role'] ?? 0);
    $userId = (int) ($session['user_id'] ?? 0);

    switch ($role) {
        case ROLE_SUPERADMIN:
            return true;
        case ROLE_STATEADMIN:
            return (int) ($session['state_id'] ?? 0) === (int) $service['state_id'];
        case ROLE_OWNER:
            return $userId > 0 && $userId === (int) $service['owner_id'];
        default:
            return false;
    }
}

function certificate_number(array $service): string
{
    if (!empty($service['invoice_number'])) {
        return (string) $service['invoice_number'];
    }
    return sprintf('DN/%s/%06d', strtoupper(substr(preg_replace('/[^A-Za-z]/', '', (string) $service['state_name']), 0, 2) ?: 'NG'), (int) $service['id']);
}

function certificate_file_name(array $service): string
{
    $slug = trim(preg_replace('/[^A-Za-z0-9]+/', '-', (string) $service['business_name']), '-');
    $prefix = certificate_eligibility($service)[0] ? 'Certificate-' : 'Provisional-Certificate-NOT-APPROVED-';
    return $prefix . ($slug !== '' ? $slug : 'Facility') . '-' . (int) $service['id'] . '.pdf';
}

/* =====================================================
   RENDERING
===================================================== */

function certificate_load_template(PDO $db, int $stateId): ?array
{
    $stmt = $db->prepare("
        SELECT * FROM certificate_templates
        WHERE state_id = ?
        ORDER BY id DESC
        LIMIT 1
    ");
    $stmt->execute([$stateId]);
    $template = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$template) {
        // Fall back to any template so a certificate can still be produced.
        $template = $db->query("SELECT * FROM certificate_templates ORDER BY id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    }

    return $template ?: null;
}

/**
 * Renders the certificate PDF for a facility and stores it in a non-public folder.
 * Returns the absolute file path.
 */
function certificate_generate(PDO $db, array $service): string
{
    // Not yet approved or not paid: still printable by administrators, but
    // clearly marked as provisional and never recorded as officially issued.
    [$eligible, $notApprovedReason] = certificate_eligibility($service);
    $provisional = !$eligible;

    $template = certificate_load_template($db, (int) $service['state_id']) ?? [];

    $config = json_decode($template['design_config'] ?? '{}', true);
    $config = is_array($config) ? $config : [];

    $certNo = certificate_number($service);
    $issuedAt = !empty($service['certificate_issued_at']) ? strtotime($service['certificate_issued_at']) : time();
    $date = date('d M Y', $issuedAt);
    $adminText = trim((string) ($template['admin_text'] ?? '')) ?: (($service['state_name'] ?? '') ? $service['state_name'] . ' State Authority' : 'State Authority');

    $placeholders = [
        '{{BUSINESS_NAME}}' => (string) $service['business_name'],
        '{{OWNER_NAME}}' => (string) ($service['owner_name'] ?? ''),
        '{{CERT_ID}}' => $certNo,
        '{{CERTIFICATE_ID}}' => $certNo,
        '{{DATE}}' => $date,
        '{{ADMIN}}' => $adminText,
        '{{EMAIL}}' => (string) ($service['owner_email'] ?? ''),
        '{{ADDRESS}}' => (string) ($service['address'] ?? ''),
        '{{STATE}}' => (string) ($service['state_name'] ?? ''),
        '{{LGA}}' => (string) ($service['lga_name'] ?? ''),
        '{{CATEGORY}}' => (string) ($service['category_name'] ?? ''),
        '{{RATING}}' => number_format((float) ($service['rating'] ?? 0), 1),
        '{{STAR}}' => (string) round((float) ($service['rating'] ?? 0)),
    ];

    $escapedPlaceholders = array_map(fn($v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8'), $placeholders);

    $contentHtml = strtr($template['content'] ?? 'This certifies that <b>{{BUSINESS_NAME}}</b> has been duly registered and classified.', $escapedPlaceholders);
    $contentHtml = preg_replace('/<\s*\/?\s*br\s*\/?\s*>/i', '<br />', $contentHtml);
    $contentHtml = strip_tags($contentHtml, '<br><b><strong><i><em><u><s><strike><p><span><div><ul><ol><li><small><sup><sub>');

    $defaultStyle = [
        'fontSize' => 16, 'color' => '#000000', 'top' => 50, 'left' => 50, 'width' => 100,
        'rotate' => 0, 'zIndex' => 1, 'align' => 'center', 'fontFamily' => 'Arial',
        'fontWeight' => '400', 'lineHeight' => 1.2, 'letterSpacing' => 0, 'opacity' => 100,
        'shadow' => 0, 'bold' => false, 'italic' => false, 'underline' => false,
        'strike' => false, 'visible' => true,
    ];

    // Same labels the State Admin sees in the certificate designer preview.
    $fieldText = [
        'service' => (string) $service['business_name'],
        'owner' => 'Owned by ' . ($service['owner_name'] ?? ''),
        'custom' => $contentHtml,
        'date' => 'Date: ' . $date,
        'id' => $certNo,
        'admin' => 'Issued by ' . $adminText,
    ];

    // Sensible layout when the template has never been designed.
    $fallbackLayout = [
        'service' => ['top' => 30, 'fontSize' => 28, 'bold' => true],
        'owner' => ['top' => 40, 'fontSize' => 16],
        'custom' => ['top' => 50, 'fontSize' => 14, 'width' => 80],
        'date' => ['top' => 72, 'fontSize' => 12],
        'id' => ['top' => 77, 'fontSize' => 12, 'bold' => true],
        'admin' => ['top' => 84, 'fontSize' => 14, 'bold' => true],
    ];

    $fields = [];
    foreach ($fieldText as $key => $text) {
        $style = isset($config[$key]) && is_array($config[$key])
            ? array_replace($defaultStyle, $config[$key])
            : array_replace($defaultStyle, $fallbackLayout[$key]);
        $fields[$key] = ['style' => $style, 'text' => $text, 'html' => $key === 'custom'];
    }

    // Extra elements added in the designer (custom_xxx with their own text)
    foreach ($config as $key => $style) {
        if (isset($fields[$key]) || $key === 'background' || !is_array($style) || !isset($style['text'])) {
            continue;
        }
        $fields[$key] = [
            'style' => array_replace($defaultStyle, $style),
            'text' => strtr((string) $style['text'], $placeholders),
            'html' => false,
        ];
    }

    uasort($fields, fn($a, $b) => ((float) ($a['style']['zIndex'] ?? 1)) <=> ((float) ($b['style']['zIndex'] ?? 1)));

    $pdf = new TCPDF('L', 'mm', 'A4', true, 'UTF-8', false);
    $pdf->SetCreator('DisNaija');
    $pdf->SetAuthor('DisNaija');
    $pdf->SetTitle('Certificate – ' . $service['business_name']);
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    $pdf->SetMargins(0, 0, 0);
    $pdf->SetAutoPageBreak(false, 0);
    $pdf->AddPage('L', 'A4');

    $pageW = 297;
    $pageH = 210;

    $bgRelative = $template['bg_image'] ?? ($config['background'] ?? '');
    $bgPath = $bgRelative ? __DIR__ . '/../../' . ltrim($bgRelative, '/') : '';
    if (!$bgPath || !is_file($bgPath)) {
        $bgPath = __DIR__ . '/../../assets/img/default-certificate.png';
    }
    if (is_file($bgPath)) {
        $pdf->Image($bgPath, 0, 0, $pageW, $pageH, '', '', '', false, 300, '', false, false, 0);
    }

    foreach ($fields as $key => $field) {
        $s = $field['style'];
        $text = trim((string) $field['text']);
        if (empty($s['visible']) || $text === '') {
            continue;
        }

        $boxW = min($pageW * ((float) $s['width'] / 100), $pageW - 40);
        $centerX = $pageW * ((float) $s['left'] / 100);
        $x = max(20, min($centerX - $boxW / 2, $pageW - 20 - $boxW));
        $y = $pageH * ((float) $s['top'] / 100);

        $family = strtolower((string) $s['fontFamily']);
        $font = (str_contains($family, 'times') || str_contains($family, 'georgia') || str_contains($family, 'serif')) ? 'times'
            : ((str_contains($family, 'courier') || str_contains($family, 'mono')) ? 'courier' : 'helvetica');

        $style = '';
        if (!empty($s['bold']) || (int) $s['fontWeight'] >= 700) $style .= 'B';
        if (!empty($s['italic'])) $style .= 'I';
        if (!empty($s['underline'])) $style .= 'U';
        if (!empty($s['strike'])) $style .= 'D';

        $pdf->SetFont($font, $style, (float) $s['fontSize']);
        $pdf->setFontSpacing((float) $s['letterSpacing'] * 0.2);

        $hex = ltrim((string) ($s['color'] ?: '#000000'), '#');
        $rgb = strlen($hex) === 6 ? [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))] : [0, 0, 0];
        $pdf->SetTextColor(...$rgb);
        $pdf->setAlpha(max(0, min(100, (float) $s['opacity'])) / 100);

        $align = ['left' => 'L', 'right' => 'R'][strtolower((string) $s['align'])] ?? 'C';

        $rotate = (float) $s['rotate'];
        if ($rotate != 0) {
            $pdf->StartTransform();
            $pdf->Rotate($rotate, $centerX, $y);
        }

        if ($field['html']) {
            $cssAlign = ['L' => 'left', 'R' => 'right'][$align] ?? 'center';
            $html = sprintf(
                '<div style="text-align:%s; line-height:%s; color:#%s;">%s</div>',
                $cssAlign,
                (float) $s['lineHeight'],
                strlen($hex) === 6 ? $hex : '000000',
                $text
            );
            $pdf->writeHTMLCell($boxW, 0, $x, $y, $html, 0, 1, false, true, $align);
        } else {
            $pdf->SetXY($x, $y);
            $pdf->Cell($boxW, 10, $text, 0, 1, $align);
        }

        if ($rotate != 0) {
            $pdf->StopTransform();
        }
        $pdf->setAlpha(1);
    }

    if ($provisional) {
        // Large diagonal watermark across the page
        $pdf->SetFont('helvetica', 'B', 64);
        $pdf->SetTextColor(220, 38, 38);
        $pdf->setAlpha(0.18);
        $pdf->StartTransform();
        $pdf->Rotate(25, $pageW / 2, $pageH / 2);
        $pdf->SetXY(0, $pageH / 2 - 15);
        $pdf->Cell($pageW, 30, 'NOT APPROVED', 0, 1, 'C');
        $pdf->StopTransform();
        $pdf->setAlpha(1);

        // Notice band at the bottom
        $pdf->SetFillColor(254, 226, 226);
        $pdf->SetTextColor(153, 27, 27);
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->SetXY(10, $pageH - 16);
        $pdf->MultiCell($pageW - 20, 10, 'PROVISIONAL – NOT A VALID CERTIFICATE. ' . $notApprovedReason, 0, 'C', true, 1, '', '', true, 0, false, true, 10, 'M');
    }

    if (!is_dir(CERTIFICATE_STORAGE_DIR)) {
        mkdir(CERTIFICATE_STORAGE_DIR, 0755, true);
    }
    // Issued certificates are served only through admin/certificate.php (access-checked).
    $guard = CERTIFICATE_STORAGE_DIR . '.htaccess';
    if (!is_file($guard)) {
        file_put_contents($guard, "Require all denied\n");
    }

    $path = CERTIFICATE_STORAGE_DIR . 'certificate_' . (int) $service['id'] . ($provisional ? '_provisional' : '') . '.pdf';
    $pdf->Output($path, 'F');

    // Remember when the certificate was first issued (official ones only).
    if (!$provisional && empty($service['certificate_issued_at'])) {
        try {
            $db->prepare("UPDATE services SET certificate_issued_at = NOW(), certificate_path = ? WHERE id = ?")
                ->execute(['uploads/certificates/issued/' . basename($path), (int) $service['id']]);
        } catch (PDOException $e) {
            error_log('[certificate] could not record issue date: ' . $e->getMessage());
        }
    }

    return $path;
}

/* =====================================================
   DELIVERY
===================================================== */

/**
 * Who receives the certificate.
 * $targets: 'owner' (Facility Operator / Business Owner) and/or 'state' (State Administrators).
 * $extraEmails: any other addresses typed in by the administrator.
 */
function certificate_recipients(PDO $db, array $service, array $targets = ['owner', 'state'], array $extraEmails = []): array
{
    $recipients = [];

    foreach ($extraEmails as $email) {
        $email = trim((string) $email);
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $recipients[strtolower($email)] = [
                'email' => $email,
                'name' => $email,
                'type' => 'Other recipient',
            ];
        }
    }

    if (in_array('owner', $targets, true) && filter_var($service['owner_email'] ?? '', FILTER_VALIDATE_EMAIL)) {
        $recipients[strtolower($service['owner_email'])] = [
            'email' => $service['owner_email'],
            'name' => $service['owner_name'] ?: $service['business_name'],
            'type' => 'Facility Operator',
        ];
    }

    if (in_array('state', $targets, true) && !empty($service['state_id'])) {
        $stmt = $db->prepare("
            SELECT full_name, email FROM users
            WHERE role = ? AND state_id = ? AND status = 1 AND email IS NOT NULL AND email <> ''
        ");
        $stmt->execute([ROLE_STATEADMIN, (int) $service['state_id']]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $admin) {
            if (filter_var($admin['email'], FILTER_VALIDATE_EMAIL)) {
                $recipients[strtolower($admin['email'])] = [
                    'email' => $admin['email'],
                    'name' => $admin['full_name'] ?: 'State Administrator',
                    'type' => 'State Administrator',
                ];
            }
        }
    }

    return array_values($recipients);
}

/**
 * Generates and e-mails the certificate. Returns ['sent' => [...emails], 'failed' => [...emails]].
 * Uses the "certificate / Business Certificate" e-mail template when present,
 * otherwise a built-in message.
 */
function certificate_send(PDO $db, array $service, array $targets = ['owner', 'state'], array $extraEmails = []): array
{
    $file = certificate_generate($db, $service);
    $attachmentName = certificate_file_name($service);
    $certNo = certificate_number($service);

    $result = ['sent' => [], 'failed' => []];

    $template = null;
    try {
        $template = getEmailTemplate($db, 'certificate', 'Business Certificate');
    } catch (Throwable $e) {
    }

    [$eligible, $notApprovedReason] = certificate_eligibility($service);

    foreach (certificate_recipients($db, $service, $targets, $extraEmails) as $recipient) {
        $variables = [
            'OWNER_NAME' => $service['owner_name'] ?? '',
            'RECIPIENT_NAME' => $recipient['name'],
            'BUSINESS_NAME' => $service['business_name'],
            'CERTIFICATE_ID' => $certNo,
            'DATE' => date('d M Y'),
        ];

        if ($template) {
            $subject = parseTemplateVariables($template['subject'], $variables);
            $body = parseTemplateVariables($template['content'], $variables);
        } else {
            $subject = 'Certificate of Registration – ' . $service['business_name'];
            $body = sprintf(
                'Hello %s,<br><br>Please find attached the certificate of registration for <b>%s</b> (Certificate ID: %s).<br><br>'
                . 'Location: %s, %s State.<br><br>Regards,<br>DisNaija Hospitality Management',
                htmlspecialchars($recipient['name']),
                htmlspecialchars($service['business_name']),
                htmlspecialchars($certNo),
                htmlspecialchars((string) ($service['lga_name'] ?? '')),
                htmlspecialchars((string) ($service['state_name'] ?? ''))
            );
        }

        if (!$eligible) {
            $subject = '[PROVISIONAL – NOT APPROVED] ' . $subject;
            $body = '<div style="background:#fee2e2;color:#991b1b;padding:12px 14px;border-radius:8px;margin-bottom:16px">'
                . '<b>Please note:</b> this business has not been approved yet, so the attached certificate is provisional and is <b>not valid</b>. '
                . htmlspecialchars($notApprovedReason) . '</div>' . $body;
        }

        try {
            $mail = createMailer();
            $mail->clearAddresses();
            $mail->addAddress($recipient['email'], $recipient['name']);
            $mail->Subject = $subject;
            $mail->Body = $body;
            $mail->addAttachment($file, $attachmentName);
            $mail->send();
            $result['sent'][] = $recipient['email'];
        } catch (Throwable $e) {
            error_log('[certificate] mail to ' . $recipient['email'] . ' failed: ' . $e->getMessage());
            $result['failed'][] = $recipient['email'];
        }
    }

    return $result;
}
