<?php
/**
 * Facility profile – every registered detail of a facility.
 *
 *   /admin/facility-profile.php?id=ID             full page
 *   /admin/facility-profile.php?id=ID&partial=1   HTML fragment for modals
 *
 * Access: Super Admin (all), State Admin (own state), Business Owner (own facility).
 */

require_once __DIR__ . '/../config/auth.php';
requireLogin();
require_once __DIR__ . '/helpers/facility-profile.php';

$serviceId = (int) ($_GET['id'] ?? 0);
$partial = !empty($_GET['partial']);

$data = $serviceId > 0 ? facility_profile_load($db, $serviceId) : null;

if (!$data || !certificate_user_can_access($data['service'], $_SESSION)) {
    http_response_code(404);
    echo $partial
        ? '<div class="alert alert-warning m-3">Facility not found or you do not have access to it.</div>'
        : 'Facility not found or you do not have access to it.';
    exit;
}

$html = facility_profile_render($data, $_SESSION);

if ($partial) {
    echo $html;
    exit;
}

$page_title = 'Facility Profile – ' . $data['service']['business_name'];

$role = (int) $_SESSION['role'];
$sidebar = [
    ROLE_SUPERADMIN => 'superadmin-sidebar.php',
    ROLE_STATEADMIN => 'stateadmin-sidebar.php',
    ROLE_OWNER => 'businessowner-sidebar.php',
][$role] ?? null;

$back = [
    ROLE_SUPERADMIN => '/admin/superadmin/all-services.php',
    ROLE_STATEADMIN => '/admin/stateadmin/services.php',
    ROLE_OWNER => '/admin/businessowner/my-services.php',
][$role] ?? '/';

include __DIR__ . '/../includes/header.php';
if ($sidebar) {
    include __DIR__ . '/../includes/' . $sidebar;
}
?>
<main class="app-main">
    <div class="app-content">
        <div class="container-fluid py-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <a href="<?= htmlspecialchars($back) ?>" class="btn btn-sm btn-light"><i class="bi bi-arrow-left me-1"></i> Back</a>
                <button class="btn btn-sm btn-outline-secondary" onclick="window.print()"><i class="bi bi-printer me-1"></i> Print</button>
            </div>
            <div class="card border-0 shadow-sm">
                <div class="card-body p-4">
                    <?= $html ?>
                </div>
            </div>
        </div>
    </div>
</main>
<script src="/assets/js/certificate-actions.js"></script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
