<?php
/**
 * Legacy endpoint kept for compatibility – sends a facility certificate.
 *
 * Previously this endpoint had no login check (anyone could make the server e-mail
 * arbitrary PDFs) and referenced an undefined $pdo, so it always failed.
 * It now delegates to the shared certificate service.
 *
 * POST JSON or form: service_id, targets (optional: ["owner","state"])
 */

require_once __DIR__ . '/../../config/auth.php';
requireLogin();
require_once __DIR__ . '/../helpers/certificate.php';

header('Content-Type: application/json');

$role = (int) ($_SESSION['role'] ?? 0);
if (!in_array($role, [ROLE_SUPERADMIN, ROLE_STATEADMIN], true)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Not allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}

$serviceId = (int) ($input['service_id'] ?? 0);
$service = $serviceId > 0 ? certificate_load_service($db, $serviceId) : null;

if (!$service || !certificate_user_can_access($service, $_SESSION)) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Facility not found']);
    exit;
}

[$eligible, $reason] = certificate_eligibility($service);
if (!$eligible) {
    echo json_encode(['success' => false, 'error' => $reason]);
    exit;
}

$targets = array_values(array_intersect((array) ($input['targets'] ?? ['owner', 'state']), ['owner', 'state'])) ?: ['owner', 'state'];

try {
    $result = certificate_send($db, $service, $targets);
    echo json_encode([
        'success' => (bool) $result['sent'],
        'message' => $result['sent'] ? 'Certificate sent successfully' : 'Certificate could not be e-mailed',
        'sent' => $result['sent'],
        'failed' => $result['failed'],
    ]);
} catch (Throwable $e) {
    error_log('[send_certificate] ' . $e->getMessage());
    echo json_encode(['success' => false, 'error' => 'Certificate could not be generated']);
}
