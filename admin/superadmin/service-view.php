<?php
/**
 * Super Admin – "View" modal content for a hospitality service.
 * Shows the full facility profile (address, GPS, operator, rooms & rates, certificate …).
 */
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../admin/helpers/facility-profile.php";

$id = (int) ($_GET['id'] ?? 0);
$data = $id > 0 ? facility_profile_load($db, $id) : null;

if (!$data) {
    echo '<div class="modal-body text-danger">Service not found</div>';
    exit;
}
?>
<div class="modal-header">
    <h5 class="modal-title fw-bold mb-0">Facility profile</h5>
    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
</div>
<div class="modal-body">
    <?= facility_profile_render($data, $_SESSION) ?>
</div>
<div class="modal-footer">
    <a class="btn btn-outline-primary" href="/admin/facility-profile.php?id=<?= (int) $id ?>" target="_blank">
        <i class="bi bi-box-arrow-up-right me-1"></i>Open full page
    </a>
    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
</div>
