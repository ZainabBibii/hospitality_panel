<?php
/**
 * Certificate actions for Super Admin, State Admin and Business Owner.
 *
 *   GET  /admin/certificate.php?action=download&service_id=ID[&inline=1]
 *   POST /admin/certificate.php  action=send  service_id=ID  targets[]=owner|state  [emails=a@b.com, c@d.com]
 *
 * Access: Super Admin → any facility, State Admin → facilities in their state,
 * Business Owner → own facilities (download only).
 */

require_once __DIR__ . '/../config/auth.php';
requireLogin();
require_once __DIR__ . '/helpers/certificate.php';

$action = $_REQUEST['action'] ?? 'download';
$serviceId = (int) ($_REQUEST['service_id'] ?? 0);
$isAjax = $_SERVER['REQUEST_METHOD'] === 'POST';

function certificate_fail(string $message, int $code, bool $json): void
{
    http_response_code($code);
    if ($json) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => $message]);
    } else {
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><meta charset="utf-8"><title>Certificate</title>'
            . '<div style="font-family:system-ui;max-width:520px;margin:80px auto;padding:24px;border:1px solid #eee;border-radius:12px">'
            . '<h3 style="margin-top:0">Certificate unavailable</h3><p>' . htmlspecialchars($message) . '</p>'
            . '<a href="javascript:history.back()">&larr; Go back</a></div>';
    }
    exit;
}

if ($serviceId <= 0) {
    certificate_fail('A valid facility is required.', 422, $isAjax);
}

$service = certificate_load_service($db, $serviceId);

if (!$service || !certificate_user_can_access($service, $_SESSION)) {
    certificate_fail('Facility not found or you do not have access to it.', 404, $isAjax);
}

[$eligible, $reason] = certificate_eligibility($service);
$isAdmin = in_array((int) ($_SESSION['role'] ?? 0), [ROLE_SUPERADMIN, ROLE_STATEADMIN], true);
// Administrators may still download/send a provisional (clearly marked
// "NOT APPROVED") certificate when they confirm it with allow_unapproved=1.
if (!$eligible && !($isAdmin && !empty($_REQUEST['allow_unapproved']))) {
    certificate_fail($reason, 409, $isAjax);
}

try {
    switch ($action) {

        case 'download':
            $file = certificate_generate($db, $service);
            $name = certificate_file_name($service);
            $disposition = !empty($_GET['inline']) ? 'inline' : 'attachment';

            header('Content-Type: application/pdf');
            header('Content-Disposition: ' . $disposition . '; filename="' . $name . '"');
            header('Content-Length: ' . filesize($file));
            header('Cache-Control: private, no-store');
            readfile($file);
            exit;

        case 'send':
            if (!$isAjax) {
                certificate_fail('Use the Send button to e-mail a certificate.', 405, false);
            }

            $role = (int) $_SESSION['role'];
            if (!in_array($role, [ROLE_SUPERADMIN, ROLE_STATEADMIN], true)) {
                certificate_fail('Only administrators can send certificates.', 403, true);
            }

            $extraEmails = array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', (string) ($_POST['emails'] ?? '')))));
            $invalid = array_values(array_filter($extraEmails, fn($e) => !filter_var($e, FILTER_VALIDATE_EMAIL)));
            if ($invalid) {
                certificate_fail('Please check these e-mail addresses: ' . implode(', ', $invalid) . '.', 422, true);
            }

            $defaultTargets = $extraEmails ? [] : ['owner', 'state'];
            $targets = array_values(array_intersect((array) ($_POST['targets'] ?? $defaultTargets), ['owner', 'state']));
            if (!$targets && !$extraEmails) {
                certificate_fail('Choose at least one recipient.', 422, true);
            }

            $result = certificate_send($db, $service, $targets, $extraEmails);

            header('Content-Type: application/json');

            if (!$result['sent'] && !$result['failed']) {
                echo json_encode(['success' => false, 'message' => 'No recipient with a valid e-mail address was found.']);
                exit;
            }

            $message = $result['sent']
                ? 'Certificate sent to ' . implode(', ', $result['sent']) . '.'
                : 'The certificate could not be e-mailed. Check the SMTP settings.';
            if ($result['sent'] && $result['failed']) {
                $message .= ' Failed: ' . implode(', ', $result['failed']) . '.';
            }

            echo json_encode([
                'success' => (bool) $result['sent'],
                'message' => $message,
                'sent' => $result['sent'],
                'failed' => $result['failed'],
            ]);
            exit;

        default:
            certificate_fail('Unknown action.', 400, $isAjax);
    }
} catch (Throwable $e) {
    error_log('[certificate] ' . $e->getMessage());
    certificate_fail('The certificate could not be generated. Please try again.', 500, $isAjax);
}
