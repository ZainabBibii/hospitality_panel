<?php
$page_title = "Partner Logos";

require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";
require_once "../../config/visibility.php";

const PARTNER_LOGO_DIR = __DIR__ . '/../../uploads/partners/';
const PARTNER_LOGO_MAX_BYTES = 2 * 1024 * 1024;
const PARTNER_LOGO_TYPES = [
    'image/png' => 'png',
    'image/jpeg' => 'jpg',
    'image/webp' => 'webp',
    'image/gif' => 'gif',
];

/**
 * Validates and stores one uploaded logo. Returns the relative path or throws.
 * $file is a single entry from $_FILES (name/tmp_name/error/size).
 */
function storePartnerLogo(array $file): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Upload failed (error code ' . (int) ($file['error'] ?? -1) . ').');
    }
    if ($file['size'] > PARTNER_LOGO_MAX_BYTES) {
        throw new RuntimeException('Each logo must be 2 MB or smaller.');
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset(PARTNER_LOGO_TYPES[$mime]) || @getimagesize($file['tmp_name']) === false) {
        throw new RuntimeException('Only PNG, JPG, WEBP or GIF images are allowed.');
    }

    if (!is_dir(PARTNER_LOGO_DIR)) {
        mkdir(PARTNER_LOGO_DIR, 0755, true);
    }

    $name = 'partner_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . PARTNER_LOGO_TYPES[$mime];
    if (!move_uploaded_file($file['tmp_name'], PARTNER_LOGO_DIR . $name)) {
        throw new RuntimeException('Could not save the uploaded file.');
    }

    return 'uploads/partners/' . $name;
}

function deletePartnerLogoFile(?string $relativePath): void
{
    if (!$relativePath || !str_starts_with($relativePath, 'uploads/partners/')) {
        return;
    }
    $full = __DIR__ . '/../../' . $relativePath;
    if (is_file($full)) {
        @unlink($full);
    }
}

function cleanUrl(?string $url): ?string
{
    $url = trim((string) $url);
    if ($url === '') {
        return null;
    }
    return filter_var($url, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $url) ? $url : null;
}

/* =========================================================
   ACTIONS
========================================================= */

$flash = ['type' => '', 'message' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    try {
        switch ($action) {

            /* ---------- add one or many logos ---------- */
            case 'add':
                $files = $_FILES['logos'] ?? null;
                if (!$files || empty($files['name'][0])) {
                    throw new RuntimeException('Choose at least one image to upload.');
                }

                $baseName = trim($_POST['name'] ?? '');
                $link = cleanUrl($_POST['link_url'] ?? '');
                $nextOrder = (int) $db->query("SELECT COALESCE(MAX(sort_order), 0) FROM partner_logos")->fetchColumn();

                $insert = $db->prepare("
                    INSERT INTO partner_logos
                        (name, image_path, link_url, sort_order, is_active, show_app_login, show_app_home, show_web_login)
                    VALUES (?, ?, ?, ?, 1, ?, ?, ?)
                ");

                $added = 0;
                $errors = [];
                foreach ($files['name'] as $i => $originalName) {
                    if ($originalName === '') {
                        continue;
                    }
                    try {
                        $path = storePartnerLogo([
                            'name' => $originalName,
                            'tmp_name' => $files['tmp_name'][$i],
                            'error' => $files['error'][$i],
                            'size' => $files['size'][$i],
                        ]);

                        $label = $baseName !== ''
                            ? ($added > 0 || count(array_filter($files['name'])) > 1 ? $baseName . ' ' . ($added + 1) : $baseName)
                            : ucwords(str_replace(['-', '_'], ' ', pathinfo($originalName, PATHINFO_FILENAME)));

                        $insert->execute([
                            mb_substr($label, 0, 150),
                            $path,
                            $link,
                            ++$nextOrder,
                            isset($_POST['show_app_login']) ? 1 : 0,
                            isset($_POST['show_app_home']) ? 1 : 0,
                            isset($_POST['show_web_login']) ? 1 : 0,
                        ]);
                        $added++;
                    } catch (RuntimeException $e) {
                        $errors[] = $originalName . ': ' . $e->getMessage();
                    }
                }

                $flash = $added
                    ? ['type' => $errors ? 'warning' : 'success', 'message' => "$added logo(s) added." . ($errors ? ' Skipped – ' . implode('; ', $errors) : '')]
                    : ['type' => 'danger', 'message' => implode('; ', $errors) ?: 'No logo was added.'];
                break;

            /* ---------- edit details / replace image ---------- */
            case 'update':
                $id = (int) ($_POST['id'] ?? 0);
                $stmt = $db->prepare("SELECT * FROM partner_logos WHERE id = ?");
                $stmt->execute([$id]);
                $logo = $stmt->fetch(PDO::FETCH_ASSOC);
                if (!$logo) {
                    throw new RuntimeException('Logo not found.');
                }

                $imagePath = $logo['image_path'];
                if (!empty($_FILES['replace']['name'])) {
                    $imagePath = storePartnerLogo($_FILES['replace']);
                    deletePartnerLogoFile($logo['image_path']);
                }

                $name = trim($_POST['name'] ?? '') ?: $logo['name'];

                $db->prepare("
                    UPDATE partner_logos
                    SET name = ?, image_path = ?, link_url = ?, sort_order = ?,
                        is_active = ?, show_app_login = ?, show_app_home = ?, show_web_login = ?
                    WHERE id = ?
                ")->execute([
                    mb_substr($name, 0, 150),
                    $imagePath,
                    cleanUrl($_POST['link_url'] ?? ''),
                    (int) ($_POST['sort_order'] ?? $logo['sort_order']),
                    isset($_POST['is_active']) ? 1 : 0,
                    isset($_POST['show_app_login']) ? 1 : 0,
                    isset($_POST['show_app_home']) ? 1 : 0,
                    isset($_POST['show_web_login']) ? 1 : 0,
                    $id,
                ]);

                $flash = ['type' => 'success', 'message' => 'Logo updated.'];
                break;

            /* ---------- quick toggle visibility ---------- */
            case 'toggle':
                $db->prepare("UPDATE partner_logos SET is_active = 1 - is_active WHERE id = ?")
                    ->execute([(int) ($_POST['id'] ?? 0)]);
                $flash = ['type' => 'success', 'message' => 'Visibility updated.'];
                break;

            /* ---------- move up / down ---------- */
            case 'move':
                $id = (int) ($_POST['id'] ?? 0);
                $direction = ($_POST['direction'] ?? '') === 'up' ? 'up' : 'down';

                $ordered = $db->query("SELECT id FROM partner_logos ORDER BY sort_order ASC, id ASC")->fetchAll(PDO::FETCH_COLUMN);
                $pos = array_search($id, array_map('intval', $ordered), true);
                $swap = $direction === 'up' ? $pos - 1 : $pos + 1;

                if ($pos !== false && isset($ordered[$swap])) {
                    [$ordered[$pos], $ordered[$swap]] = [$ordered[$swap], $ordered[$pos]];
                    $update = $db->prepare("UPDATE partner_logos SET sort_order = ? WHERE id = ?");
                    foreach ($ordered as $index => $logoId) {
                        $update->execute([$index + 1, $logoId]);
                    }
                }
                $flash = ['type' => 'success', 'message' => 'Order updated.'];
                break;

            /* ---------- remove ---------- */
            case 'delete':
                $id = (int) ($_POST['id'] ?? 0);
                $stmt = $db->prepare("SELECT image_path FROM partner_logos WHERE id = ?");
                $stmt->execute([$id]);
                $path = $stmt->fetchColumn();

                $db->prepare("DELETE FROM partner_logos WHERE id = ?")->execute([$id]);
                deletePartnerLogoFile($path ?: null);

                $flash = ['type' => 'success', 'message' => 'Logo removed.'];
                break;
        }
    } catch (Throwable $e) {
        $flash = ['type' => 'danger', 'message' => $e->getMessage()];
    }

    // Post/Redirect/Get so a refresh does not resubmit
    $_SESSION['partner_logo_flash'] = $flash;
    header('Location: partner-logos.php');
    exit;
}

if (!empty($_SESSION['partner_logo_flash'])) {
    $flash = $_SESSION['partner_logo_flash'];
    unset($_SESSION['partner_logo_flash']);
}

$logos = $db->query("SELECT * FROM partner_logos ORDER BY sort_order ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
$activeCount = count(array_filter($logos, fn($l) => (int) $l['is_active'] === 1));

include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";

$e = fn($v) => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
?>
<style>
    .logo-thumb { width: 120px; height: 64px; object-fit: contain; background: #f8f9fa; border-radius: 8px; padding: 6px; border: 1px solid #eef0f3; }
    .placement-badge { font-size: .7rem; }
    .preview-strip { background: #fff; border: 1px dashed #d0d7de; border-radius: 12px; padding: 18px; }
    .preview-strip img { height: 40px; margin: 6px 12px; object-fit: contain; }
</style>

<main class="app-main">
    <div class="app-content">
        <div class="container-fluid py-4">

            <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
                <div>
                    <h3 class="fw-bold mb-1">Partner Logos</h3>
                    <p class="text-muted mb-0">Logos shown under “In collaboration with” in the mobile app and on the portal login page.</p>
                </div>
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addLogoModal">
                    <i class="bi bi-plus-lg me-1"></i> Add logos
                </button>
            </div>

            <?php if ($flash['message']): ?>
                <div class="alert alert-<?= $e($flash['type']) ?> alert-dismissible fade show">
                    <?= $e($flash['message']) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <!-- PREVIEW -->
            <div class="preview-strip text-center mb-4">
                <div class="text-muted small mb-2">Live preview (<?= $activeCount ?> visible)</div>
                <?php if ($activeCount): ?>
                    <?php foreach ($logos as $logo): if (!(int) $logo['is_active']) continue; ?>
                        <img src="<?= $e(public_asset_path($logo['image_path'])) ?>" alt="<?= $e($logo['name']) ?>" title="<?= $e($logo['name']) ?>">
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="text-muted">No visible partner logos – the app shows its built-in logos until you add some.</div>
                <?php endif; ?>
            </div>

            <!-- LIST -->
            <div class="card border-0 shadow-sm">
                <div class="card-body p-0">
                    <?php if (!$logos): ?>
                        <div class="text-center text-muted py-5">
                            <i class="bi bi-images fs-1 d-block mb-2"></i>
                            No partner logos yet. Click <b>Add logos</b> to upload one or several at once.
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th style="width:70px">Order</th>
                                        <th>Logo</th>
                                        <th>Name / link</th>
                                        <th>Shown on</th>
                                        <th>Status</th>
                                        <th class="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($logos as $index => $logo): ?>
                                        <tr>
                                            <td>
                                                <div class="btn-group-vertical btn-group-sm">
                                                    <form method="post"><input type="hidden" name="action" value="move"><input type="hidden" name="direction" value="up"><input type="hidden" name="id" value="<?= (int) $logo['id'] ?>">
                                                        <button class="btn btn-light btn-sm" <?= $index === 0 ? 'disabled' : '' ?> title="Move up"><i class="bi bi-chevron-up"></i></button></form>
                                                    <form method="post"><input type="hidden" name="action" value="move"><input type="hidden" name="direction" value="down"><input type="hidden" name="id" value="<?= (int) $logo['id'] ?>">
                                                        <button class="btn btn-light btn-sm" <?= $index === count($logos) - 1 ? 'disabled' : '' ?> title="Move down"><i class="bi bi-chevron-down"></i></button></form>
                                                </div>
                                            </td>
                                            <td><img class="logo-thumb" src="<?= $e(public_asset_path($logo['image_path'])) ?>" alt=""></td>
                                            <td>
                                                <div class="fw-semibold"><?= $e($logo['name']) ?></div>
                                                <?php if ($logo['link_url']): ?><a class="small" href="<?= $e($logo['link_url']) ?>" target="_blank" rel="noopener"><?= $e($logo['link_url']) ?></a><?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ((int) $logo['show_app_login']): ?><span class="badge bg-info-subtle text-info-emphasis placement-badge me-1">App login</span><?php endif; ?>
                                                <?php if ((int) $logo['show_app_home']): ?><span class="badge bg-info-subtle text-info-emphasis placement-badge me-1">App home</span><?php endif; ?>
                                                <?php if ((int) $logo['show_web_login']): ?><span class="badge bg-info-subtle text-info-emphasis placement-badge">Web login</span><?php endif; ?>
                                            </td>
                                            <td>
                                                <form method="post" class="d-inline">
                                                    <input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $logo['id'] ?>">
                                                    <button class="btn btn-sm <?= (int) $logo['is_active'] ? 'btn-success' : 'btn-outline-secondary' ?>">
                                                        <i class="bi <?= (int) $logo['is_active'] ? 'bi-eye' : 'bi-eye-slash' ?> me-1"></i><?= (int) $logo['is_active'] ? 'Visible' : 'Hidden' ?>
                                                    </button>
                                                </form>
                                            </td>
                                            <td class="text-end">
                                                <button class="btn btn-sm btn-outline-primary edit-logo-btn" data-bs-toggle="modal" data-bs-target="#editLogoModal"
                                                    data-logo='<?= $e(json_encode($logo)) ?>' data-src="<?= $e(public_asset_path($logo['image_path'])) ?>">
                                                    <i class="bi bi-pencil me-1"></i>Edit / replace
                                                </button>
                                                <form method="post" class="d-inline" onsubmit="return confirm('Remove this partner logo?');">
                                                    <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $logo['id'] ?>">
                                                    <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</main>

<!-- ADD MODAL -->
<div class="modal fade" id="addLogoModal" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" method="post" enctype="multipart/form-data">
            <input type="hidden" name="action" value="add">
            <div class="modal-header">
                <h5 class="modal-title">Add partner logos</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Logo images <span class="text-danger">*</span></label>
                    <input type="file" class="form-control" name="logos[]" accept="image/png,image/jpeg,image/webp,image/gif" multiple required>
                    <div class="form-text">Select one or several files. PNG with a transparent background works best. Max 2 MB each.</div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Partner name</label>
                    <input type="text" class="form-control" name="name" maxlength="150" placeholder="Defaults to the file name">
                </div>
                <div class="mb-3">
                    <label class="form-label">Website (optional)</label>
                    <input type="url" class="form-control" name="link_url" placeholder="https://">
                </div>
                <label class="form-label">Show on</label>
                <div class="form-check"><input class="form-check-input" type="checkbox" name="show_app_login" id="aAppLogin" checked><label class="form-check-label" for="aAppLogin">Mobile app – login screen</label></div>
                <div class="form-check"><input class="form-check-input" type="checkbox" name="show_app_home" id="aAppHome" checked><label class="form-check-label" for="aAppHome">Mobile app – home screen</label></div>
                <div class="form-check"><input class="form-check-input" type="checkbox" name="show_web_login" id="aWebLogin" checked><label class="form-check-label" for="aWebLogin">Web portal – login page</label></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary"><i class="bi bi-upload me-1"></i>Upload</button>
            </div>
        </form>
    </div>
</div>

<!-- EDIT MODAL -->
<div class="modal fade" id="editLogoModal" tabindex="-1">
    <div class="modal-dialog">
        <form class="modal-content" method="post" enctype="multipart/form-data">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="eId">
            <div class="modal-header">
                <h5 class="modal-title">Edit partner logo</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="text-center mb-3"><img id="ePreview" class="logo-thumb" src="" alt=""></div>
                <div class="mb-3">
                    <label class="form-label">Replace image</label>
                    <input type="file" class="form-control" name="replace" accept="image/png,image/jpeg,image/webp,image/gif">
                    <div class="form-text">Leave empty to keep the current image.</div>
                </div>
                <div class="mb-3"><label class="form-label">Partner name</label><input type="text" class="form-control" name="name" id="eName" maxlength="150" required></div>
                <div class="mb-3"><label class="form-label">Website</label><input type="url" class="form-control" name="link_url" id="eLink" placeholder="https://"></div>
                <div class="mb-3"><label class="form-label">Display order</label><input type="number" class="form-control" name="sort_order" id="eOrder" min="0"></div>
                <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" name="is_active" id="eActive"><label class="form-check-label" for="eActive">Visible</label></div>
                <label class="form-label">Show on</label>
                <div class="form-check"><input class="form-check-input" type="checkbox" name="show_app_login" id="eAppLogin"><label class="form-check-label" for="eAppLogin">Mobile app – login screen</label></div>
                <div class="form-check"><input class="form-check-input" type="checkbox" name="show_app_home" id="eAppHome"><label class="form-check-label" for="eAppHome">Mobile app – home screen</label></div>
                <div class="form-check"><input class="form-check-input" type="checkbox" name="show_web_login" id="eWebLogin"><label class="form-check-label" for="eWebLogin">Web portal – login page</label></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary">Save changes</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('click', function (e) {
    const btn = e.target.closest('.edit-logo-btn');
    if (!btn) return;
    const logo = JSON.parse(btn.dataset.logo);
    document.getElementById('eId').value = logo.id;
    document.getElementById('eName').value = logo.name || '';
    document.getElementById('eLink').value = logo.link_url || '';
    document.getElementById('eOrder').value = logo.sort_order || 0;
    document.getElementById('eActive').checked = logo.is_active == 1;
    document.getElementById('eAppLogin').checked = logo.show_app_login == 1;
    document.getElementById('eAppHome').checked = logo.show_app_home == 1;
    document.getElementById('eWebLogin').checked = logo.show_web_login == 1;
    document.getElementById('ePreview').src = btn.dataset.src;
});
</script>

<?php include "../../includes/footer.php"; ?>
