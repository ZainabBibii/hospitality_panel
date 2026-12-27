<?php
$page_title = "Certificate Generator";

require_once "../../config/auth.php";
requireRole(ROLE_STATEADMIN);
require_once "../../config/db.php";
require_once __DIR__ . "/../../config/uploads.php";
require_once __DIR__ . "/../helpers/certificate.php";


ini_set('display_errors', 0);
error_reporting(E_ALL);

$stateId = $_SESSION['state_id'] ?? null;

if (!$stateId) {
    echo json_encode([
        'success' => false,
        'error' => 'State not found'
    ]);
    exit;
}

/* =========================
   SAVE TEMPLATE
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_POST['action'] === 'save_template') {
    header('Content-Type: application/json');

    try {

        $content = $_POST['content'] ?? '';
        $admin = $_POST['admin'] ?? '';
        $config = json_decode($_POST['config'] ?? '{}', true);

        if (!$content) {
            echo json_encode([
                'success' => false,
                'error' => 'Content is required'
            ]);
            exit;
        }

        /* =========================
           HANDLE IMAGE UPLOAD
        ========================= */
        $bgImagePath = null;

        if (!empty($_FILES['bg_image']['name'])) {

            try {
                $bgImagePath = "/" . upload_image($_FILES['bg_image'], 'certificates', 'bg');
            } catch (UploadException $e) {
                error_log('[certificate template] ' . $e->getMessage());
            }
        }

        /* =========================
           MERGE CONFIG
        ========================= */
        if (!is_array($config)) {
            $config = [];
        }

        if ($bgImagePath) {
            $config['background'] = $bgImagePath;
        }

        $configJson = json_encode($config);

        /* =========================
           INSERT / UPDATE
        ========================= */
        $check = $db->prepare("SELECT id FROM certificate_templates WHERE state_id = ?");
        $check->execute([$stateId]);

        if ($check->fetch()) {

            $stmt = $db->prepare("
                UPDATE certificate_templates 
                SET content = ?, admin_text = ?, design_config = ?, updated_at = NOW()
                WHERE state_id = ?
            ");

            $stmt->execute([$content, $admin, $configJson, $stateId]);

        } else {

            $stmt = $db->prepare("
                INSERT INTO certificate_templates 
                (state_id, title, content, admin_text, design_config, status)
                VALUES (?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $stateId,
                'Default Template',
                $content,
                $admin,
                $configJson,
                'active'
            ]);
        }

        echo json_encode([
            'success' => true,
            'message' => 'Template saved successfully'
        ]);
        exit;

    } catch (Exception $e) {

        echo json_encode([
            'success' => false,
            'error' => $e->getMessage()
        ]);
        exit;
    }
}

// =========================
// FETCH TEMPLATE
// =========================

$stmt = $db->prepare("
    SELECT * FROM certificate_templates 
    WHERE state_id = ? 
    ORDER BY id DESC 
    LIMIT 1
");
$stmt->execute([$stateId]);

$template = $stmt->fetch(PDO::FETCH_ASSOC);
$configData = json_decode($template['design_config'] ?? '{}', true);

$content = $template['content'] ?? 'This certifies that <b>{{BUSINESS_NAME}}</b> is approved.';

// =========================
// CERTIFICATES (every business in this state; approved + paid = official,
// anything else can only get a provisional "NOT APPROVED" certificate)
// =========================

$certReadySql = "(s.status IN ('" . implode("','", PUBLIC_SERVICE_STATUSES) . "') AND s.payment_status = 'paid')";
$certWhere = ["s.state_id = :state_id"];
$certParams = ['state_id' => (int) $stateId];

$certStatus = in_array($_GET['cstatus'] ?? '', ['ready', 'not_ready'], true) ? $_GET['cstatus'] : 'all';
if ($certStatus === 'ready') {
    $certWhere[] = $certReadySql;
} elseif ($certStatus === 'not_ready') {
    $certWhere[] = "NOT $certReadySql";
}

[$certSearchSql, $certSearchParams] = search_sql(['s.business_name', 'u.full_name', 'u.email', 'l.name', 's.invoice_number'], 'cq');
if ($certSearchSql) {
    $certWhere[] = $certSearchSql;
    $certParams += $certSearchParams;
}

$certLga = (int) ($_GET['clga'] ?? 0);
if ($certLga > 0) {
    $certWhere[] = 's.lga_id = :clga';
    $certParams['clga'] = $certLga;
}

$certOrder = sort_order([
    'business' => 's.business_name',
    'owner' => 'u.full_name',
    'lga' => 'l.name',
    'category' => 'c.name',
    'number' => 's.invoice_number',
    'status' => 's.status',
    'approved' => 's.updated_at',
], '-approved', 'csort');

[$certRows, $certPager] = paginate_query($db, "
    SELECT s.id, s.business_name, s.invoice_number, s.updated_at, s.status, s.payment_status,
           u.full_name AS owner_name, u.email AS owner_email,
           l.name AS lga_name, c.name AS category_name, st.name AS state_name
    FROM services s
    LEFT JOIN users u ON u.id = s.owner_id
    LEFT JOIN lgas l ON l.id = s.lga_id
    LEFT JOIN states st ON st.id = s.state_id
    LEFT JOIN service_categories c ON c.id = s.category_id
    WHERE " . implode(' AND ', $certWhere) . "
    ORDER BY $certOrder
", $certParams, 10, 'cpage');

$certLgas = $db->prepare("SELECT id, name FROM lgas WHERE state_id = ? ORDER BY name");
$certLgas->execute([(int) $stateId]);
$certLgas = $certLgas->fetchAll(PDO::FETCH_ASSOC);

$stateAdminEmails = $db->prepare("SELECT email FROM users WHERE role = ? AND state_id = ? AND status = 1 AND email IS NOT NULL AND email <> ''");
$stateAdminEmails->execute([ROLE_STATEADMIN, (int) $stateId]);
$stateAdminEmails = $stateAdminEmails->fetchAll(PDO::FETCH_COLUMN);
$adminText = $template['admin_text'] ?? '';

include "../../includes/header.php";
include "../../includes/stateadmin-sidebar.php";
?>

<style>
.certificate-container{
    max-width:900px;
    margin:auto;
}

.certificate-preview{
    position:relative;
    width:100%;
    border:2px solid #ddd;
    border-radius:10px;
    overflow:hidden;
    background:#fff;
}

.certificate-preview img{
    width:100%;
    display:block;
}

.cert-text{
    position:absolute;
    width:100%;
    text-align:center;
    color:#000;
    font-family:serif;
}

.cert-service{
    top:30%;
    font-size:32px;
    font-weight:bold;
}

.cert-owner{
    top:40%;
    font-size:26px;
}

.cert-custom{
    top:50%;
    font-size:18px;
}

.cert-date{
    top:75%;
    font-size:14px;
}

.cert-id{
    top:80%;
    font-size:14px;
}

.cert-admin{
    bottom:60px;
    font-size:16px;
}

.form-section{
    background:#ffffff;
    border-radius:12px;
    padding:20px;
}

.card{
    border-radius:10px;
    background:#f9fafb;
}

.card-body{
    padding:15px;
}

.form-label{
    font-size:13px;
    font-weight:600;
    color:#555;
}

h6{
    font-size:14px;
}

.btn-outline-secondary{
    border-radius:8px;
}

.modal-backdrop.fade.show{
    display:none;
}

/* IMPORTANT */
.app-main,
.container-fluid,
.row,
.col-lg-7{
    overflow:visible !important;
}

@media (min-width:992px){

    .col-lg-7{
        position:relative;
    }

    .certificate-container{
        position:sticky;
        top:20px;
        z-index:100;
    }

}
</style>

<main class="app-main">
<div class="container-fluid">
<div class="row">

<div class="col-lg-5">
<div class="form-section shadow-sm">

<div class="d-flex justify-content-between align-items-center mb-3">
    <h5 class="mb-0 fw-bold">
        <i class="bi bi-brush"></i>
        Certificate Builder
    </h5>

    <button type="button"
            class="btn btn-primary" style="display: none;"
            id="addElementBtn">
        <i class="bi bi-plus-circle"></i>
        Add Element
    </button>
</div>

<div class="card border-0 mb-3">
<div class="card-body">

<h6 class="fw-bold text-primary mb-3">
    <i class="bi bi-gear"></i>
    Basic Settings
</h6>

<div class="mb-3">
    <label class="form-label">
        Background Image
    </label>

    <input type="file"
           class="form-control"
           id="bgUpload"
           accept="image/*">
</div>

<div class="mb-3">
    <label class="form-label">
        Certificate Content
    </label>

    <textarea id="customText"
              class="form-control"
              rows="4"><?= $content ?></textarea>
</div>

<div>
    <label class="form-label">
        Issued By
    </label>

    <input type="text"
           id="certAdmin"
           class="form-control"
           value="<?= htmlspecialchars($adminText) ?>"
           placeholder="State Authority">
</div>

</div>
</div>

<div class="card border-0 mb-3">
<div class="card-body">

<h6 class="fw-bold text-primary mb-3">
    <i class="bi bi-cursor"></i>
    Element Settings
</h6>

<div class="mb-3">
    <label class="form-label">
        Select Element
    </label>

    <select id="elementSelect"
            class="form-select">

        <option value="service">
            Service Name
        </option>

        <option value="owner">
            Owner Name
        </option>

        <option value="custom">
            Custom Content
        </option>

        <option value="date">
            Date
        </option>

        <option value="id">
            Certificate ID
        </option>

        <option value="admin">
            Admin Text
        </option>

    </select>
</div>

<div class="form-check form-switch">
    <input class="form-check-input"
           type="checkbox"
           id="elementVisible"
           checked>

    <label class="form-check-label">
        Show Element
    </label>
</div>

</div>
</div>

<div class="card border-0 mb-3">
<div class="card-body">

<h6 class="fw-bold text-primary mb-3">
    <i class="bi bi-type"></i>
    Typography
</h6>

<div class="row g-3">

<div class="col-md-6">
    <label class="form-label">
        Font Size
    </label>

    <input type="number"
           id="fontSize"
           class="form-control"
           value="32">
</div>

<div class="col-md-6">
    <label class="form-label">
        Text Color
    </label>

    <input type="color"
           id="textColor"
           class="form-control form-control-color w-100">
</div>

<div class="col-md-6">
    <label class="form-label">
        Font Family
    </label>

    <select id="fontFamily"
            class="form-select">

        <option value="Arial">Arial</option>
        <option value="Verdana">Verdana</option>
        <option value="Tahoma">Tahoma</option>
        <option value="Georgia">Georgia</option>
        <option value="Times New Roman">Times New Roman</option>
        <option value="Courier New">Courier New</option>

    </select>
</div>

<div class="col-md-6">
    <label class="form-label">
        Font Weight
    </label>

    <select id="fontWeight"
            class="form-select">

        <option value="300">Light</option>
        <option value="400">Normal</option>
        <option value="500">Medium</option>
        <option value="600">Semi Bold</option>
        <option value="700">Bold</option>
        <option value="800">Extra Bold</option>

    </select>
</div>

<div class="col-md-6">
    <label class="form-label">
        Alignment
    </label>

    <select id="alignSelect"
            class="form-select">

        <option value="center">Center</option>
        <option value="left">Left</option>
        <option value="right">Right</option>

    </select>
</div>

<div class="col-md-6">
    <label class="form-label">
        Text Transform
    </label>

    <select id="textTransform"
            class="form-select">

        <option value="none">Normal</option>
        <option value="uppercase">UPPERCASE</option>
        <option value="lowercase">lowercase</option>
        <option value="capitalize">Capitalize</option>

    </select>
</div>

<div class="col-md-6">
    <label class="form-label">
        Letter Spacing
    </label>

    <input type="range"
           id="letterSpacing"
           min="-10"
           max="30"
           value="0"
           class="form-range">
</div>

<div class="col-md-6">
    <label class="form-label">
        Line Height
    </label>

    <input type="range"
           id="lineHeight"
           min="1"
           max="4"
           step="0.1"
           value="1.2"
           class="form-range">
</div>

<div class="col-md-6">
    <label class="form-label">
        Opacity
    </label>

    <input type="range"
           id="opacity"
           min="0"
           max="100"
           value="100"
           class="form-range">
</div>

<div class="col-md-6">
    <label class="form-label">
        Text Shadow
    </label>

    <input type="range"
           id="shadow"
           min="0"
           max="20"
           value="0"
           class="form-range">
</div>

</div>

<div class="row mt-3 g-2">

<div class="col-3">
    <button type="button"
            class="btn btn-outline-secondary w-100"
            id="boldBtn">
        <i class="bi bi-type-bold"></i>
    </button>
</div>

<div class="col-3">
    <button type="button"
            class="btn btn-outline-secondary w-100"
            id="italicBtn">
        <i class="bi bi-type-italic"></i>
    </button>
</div>

<div class="col-3">
    <button type="button"
            class="btn btn-outline-secondary w-100"
            id="underlineBtn">
        U
    </button>
</div>

<div class="col-3">
    <button type="button"
            class="btn btn-outline-secondary w-100"
            id="strikeBtn">
        S
    </button>
</div>

</div>

</div>
</div>

<div class="card border-0 mb-3">
<div class="card-body">

<h6 class="fw-bold text-primary mb-3">
    <i class="bi bi-arrows-move"></i>
    Position & Layout
</h6>

<label class="form-label">
    Vertical Position
</label>

<input type="range"
       id="topPosition"
       min="0"
       max="100"
       value="40"
       class="form-range">

<label class="form-label mt-3">
    Horizontal Position
</label>

<input type="range"
       id="leftPosition"
       min="0"
       max="100"
       value="50"
       class="form-range">

<label class="form-label mt-3">
    Rotation
</label>

<input type="range"
       id="rotatePosition"
       min="-180"
       max="180"
       value="0"
       class="form-range">

<label class="form-label mt-3 " style="display:none;">
    Width
</label>

<input type="range " style="display:none;"
       id="elementWidth"
       min="10"
       max="100"
       value="100"
       class="form-range">

<label class="form-label mt-3" style="display:none;">
    Layer Order
</label>

<input type="range"
       id="zIndex"
       min="1"
       max="50"
       value="1"
       class="form-range" style="display:none;">

</div>
</div>

<button class="btn btn-success w-100 py-2 fw-bold"
        id="saveTemplate">
    <i class="bi bi-save"></i>
    Save Template
</button>

</div>
</div>

<div class="col-lg-7">
<div class="certificate-container">

<div class="card border-0 shadow-sm">

<div class="card-header bg-white">
    <h5 class="mb-0 fw-bold">
        <i class="bi bi-eye"></i>
        Live Preview
    </h5>
</div>

<div class="card-body">

<div class="certificate-preview">

<?php $bg = $configData['background'] ?? '/assets/img/default-certificate.png'; ?>

<img id="bgImage" src="<?= $bg ?>">

<div class="cert-text cert-service" id="previewService">
    Sunshine Hotel Lagos
</div>

<div class="cert-text cert-owner" id="previewOwner">
    Owned by John Doe
</div>

<div class="cert-text cert-custom" id="previewCustom">
    <?= $content ?>
</div>

<div class="cert-text cert-date">
    Date: <?= date('d M Y') ?>
</div>

<div class="cert-text cert-id">
    ED/AK/APARTMENTS/20260401/00002
</div>

<div class="cert-text cert-admin" id="previewAdmin">
    Issued by <?= $adminText ?: 'State Authority' ?>
</div>

<div id="customElements"></div>

</div>

</div>

</div>

</div>
</div>

</div>
</div>

<!-- =========================================================
     ISSUE CERTIFICATES: download or send each one separately
========================================================= -->
<div class="container-fluid mt-4" id="issueCertificates">
<div class="card shadow-sm border-0">
<div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
    <div>
        <h5 class="mb-0 fw-bold"><i class="bi bi-award"></i> Issue Certificates</h5>
        <small class="text-muted">Every business in your state. Download or send each certificate on its own, or tick several and send them together. Businesses that are not approved and paid get a provisional certificate marked <b class="text-danger">NOT APPROVED</b>.</small>
    </div>
    <button type="button" class="btn btn-success" id="bulkSendBtn" disabled>
        <i class="bi bi-send"></i> Send selected (<span id="bulkCount">0</span>)
    </button>
</div>
<div class="card-body">

<form method="get" action="#issueCertificates" class="row g-2 mb-3">
    <div class="col-md-4">
        <input type="search" name="cq" class="form-control" placeholder="Search business, owner, e-mail, LGA or certificate number"
               value="<?= htmlspecialchars(search_term('cq')) ?>">
    </div>
    <div class="col-md-3">
        <select name="cstatus" class="form-select">
            <option value="all" <?= $certStatus === 'all' ? 'selected' : '' ?>>All businesses</option>
            <option value="ready" <?= $certStatus === 'ready' ? 'selected' : '' ?>>Approved &amp; paid (official)</option>
            <option value="not_ready" <?= $certStatus === 'not_ready' ? 'selected' : '' ?>>Not approved / not paid (provisional)</option>
        </select>
    </div>
    <div class="col-md-3">
        <select name="clga" class="form-select">
            <option value="">All LGAs</option>
            <?php foreach ($certLgas as $lga): ?>
                <option value="<?= (int) $lga['id'] ?>" <?= $certLga === (int) $lga['id'] ? 'selected' : '' ?>><?= htmlspecialchars($lga['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-2 d-flex gap-2">
        <?php if (!empty($_GET['csort'])): ?><input type="hidden" name="csort" value="<?= htmlspecialchars((string) $_GET['csort']) ?>"><?php endif; ?>
        <button class="btn btn-primary flex-fill"><i class="bi bi-funnel"></i> Filter</button>
        <a href="?#issueCertificates" class="btn btn-outline-secondary" title="Clear"><i class="bi bi-x-lg"></i></a>
    </div>
</form>

<div class="table-responsive">
<table class="table table-hover align-middle" data-sort-param="csort" data-page-param="cpage" data-sort-default="-approved">
    <thead class="table-light">
        <tr>
            <th style="width:36px"><input type="checkbox" class="form-check-input" id="certSelectAll" title="Select all on this page"></th>
            <th data-sort-key="business">Business</th>
            <th data-sort-key="owner">Facility Operator</th>
            <th data-sort-key="lga">LGA</th>
            <th data-sort-key="category">Category</th>
            <th data-sort-key="number">Certificate No.</th>
            <th data-sort-key="status">Status</th>
            <th class="text-end">Actions</th>
        </tr>
    </thead>
    <tbody>
    <?php if (!$certRows): ?>
        <tr><td colspan="8" class="text-center text-muted py-4">
            <?= search_term('cq') !== '' || $certLga || $certStatus !== 'all' ? 'No businesses match your search.' : 'No businesses are registered in your state yet.' ?>
        </td></tr>
    <?php endif; ?>
    <?php foreach ($certRows as $row):
        [$rowReady, $rowReason] = certificate_eligibility($row);
        $rowExtra = $rowReady ? '' : '&allow_unapproved=1';
    ?>
        <tr class="<?= $rowReady ? '' : 'table-warning' ?>">
            <td><input type="checkbox" class="form-check-input cert-check" value="<?= (int) $row['id'] ?>"
                       data-name="<?= htmlspecialchars($row['business_name']) ?>"
                       data-ready="<?= $rowReady ? '1' : '0' ?>"></td>
            <td class="fw-semibold"><?= htmlspecialchars($row['business_name']) ?></td>
            <td>
                <?= htmlspecialchars($row['owner_name'] ?: 'Not available') ?>
                <div class="small text-muted"><?= htmlspecialchars($row['owner_email'] ?: 'No e-mail on file') ?></div>
            </td>
            <td><?= htmlspecialchars($row['lga_name'] ?: 'Not available') ?></td>
            <td><?= htmlspecialchars($row['category_name'] ?: 'Not available') ?></td>
            <td><small><?= htmlspecialchars(certificate_number($row)) ?></small></td>
            <td>
                <?php if ($rowReady): ?>
                    <span class="badge bg-success">Approved</span>
                <?php else: ?>
                    <span class="badge bg-danger" title="<?= htmlspecialchars($rowReason) ?>"><i class="bi bi-exclamation-triangle"></i> Not approved</span>
                    <div class="small text-muted"><?= htmlspecialchars(ucfirst((string) $row['status'])) ?> · <?= htmlspecialchars(ucfirst((string) ($row['payment_status'] ?: 'unpaid'))) ?></div>
                <?php endif; ?>
            </td>
            <td class="text-end text-nowrap">
                <a class="btn btn-sm btn-outline-secondary" target="_blank" title="Preview"
                   href="/admin/certificate.php?action=download&inline=1&service_id=<?= (int) $row['id'] . $rowExtra ?>"><i class="bi bi-eye"></i></a>
                <a class="btn btn-sm btn-outline-primary <?= $rowReady ? '' : 'cert-provisional-link' ?>" title="Download PDF"
                   href="/admin/certificate.php?action=download&service_id=<?= (int) $row['id'] . $rowExtra ?>"><i class="bi bi-download"></i> Download</a>
                <button type="button" class="btn btn-sm btn-success cert-send-btn" title="Send by e-mail"
                        data-id="<?= (int) $row['id'] ?>"
                        data-name="<?= htmlspecialchars($row['business_name']) ?>"
                        data-ready="<?= $rowReady ? '1' : '0' ?>"
                        data-owner-email="<?= htmlspecialchars((string) $row['owner_email']) ?>"><i class="bi bi-send"></i> Send</button>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?= pagination_links($certPager, 'issueCertificates') ?>

</div>
</div>
</div>

<!-- SEND CERTIFICATE MODAL -->
<div class="modal fade" id="sendCertModal" tabindex="-1">
<div class="modal-dialog">
<div class="modal-content">
    <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-send"></i> Send certificate</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
    </div>
    <div class="modal-body">
        <p class="mb-3">Business: <b id="sendCertTitle"></b></p>
        <div class="alert alert-danger d-none" id="sendCertWarning">
            <i class="bi bi-exclamation-triangle-fill"></i>
            <b>Not approved:</b> <span id="sendCertWarningText"></span>
            The certificate will be marked <b>PROVISIONAL – NOT APPROVED</b>, and the e-mail will say it is not valid.
            <div class="form-check mt-2">
                <input class="form-check-input" type="checkbox" id="sendCertAck">
                <label class="form-check-label" for="sendCertAck">I understand and still want to send it</label>
            </div>
        </div>
        <label class="form-label fw-semibold">Send to</label>
        <div class="form-check">
            <input class="form-check-input" type="checkbox" id="sendToOwner" checked>
            <label class="form-check-label" for="sendToOwner">Facility Operator <small class="text-muted" id="sendOwnerEmail"></small></label>
        </div>
        <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" id="sendToState" checked>
            <label class="form-check-label" for="sendToState">State Administrators
                <small class="text-muted">(<?= htmlspecialchars($stateAdminEmails ? implode(', ', $stateAdminEmails) : 'no e-mail on file') ?>)</small></label>
        </div>
        <label class="form-label fw-semibold" for="sendExtraEmails">Other e-mail addresses <small class="text-muted fw-normal">(optional, separate with commas)</small></label>
        <input type="text" class="form-control" id="sendExtraEmails" placeholder="name@example.com, other@example.com">
        <div class="small text-danger mt-2 d-none" id="sendCertError"></div>
        <div class="small mt-3 d-none" id="sendCertProgress"></div>
    </div>
    <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
        <button type="button" class="btn btn-success" id="sendCertConfirm"><i class="bi bi-send"></i> Send</button>
    </div>
</div>
</div>
</div>

<script>
(function () {
    const modalEl = document.getElementById('sendCertModal');
    const modal = new bootstrap.Modal(modalEl);
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const checks = () => Array.from(document.querySelectorAll('.cert-check'));
    let queue = [];

    document.querySelectorAll('.cert-provisional-link').forEach(a => a.addEventListener('click', e => {
        if (!confirm('This business is not approved yet.\n\nThe certificate will be marked "PROVISIONAL – NOT APPROVED" and is not valid. Download it anyway?')) {
            e.preventDefault();
        }
    }));

    function updateBulk() {
        const n = checks().filter(c => c.checked).length;
        document.getElementById('bulkCount').textContent = n;
        document.getElementById('bulkSendBtn').disabled = n === 0;
    }
    document.getElementById('certSelectAll')?.addEventListener('change', e => {
        checks().forEach(c => c.checked = e.target.checked);
        updateBulk();
    });
    checks().forEach(c => c.addEventListener('change', updateBulk));

    function openModal(items, ownerEmail) {
        queue = items;
        const notReady = items.filter(i => i.ready !== '1');
        document.getElementById('sendCertWarning').classList.toggle('d-none', notReady.length === 0);
        document.getElementById('sendCertAck').checked = false;
        document.getElementById('sendCertWarningText').textContent = items.length === 1
            ? 'this business has not been approved and paid yet.'
            : notReady.length + ' of the ' + items.length + ' selected businesses have not been approved and paid yet.';
        document.getElementById('sendCertTitle').textContent =
            items.length === 1 ? items[0].name : items.length + ' businesses';
        document.getElementById('sendOwnerEmail').textContent = items.length === 1
            ? '(' + (ownerEmail || 'no e-mail on file') + ')'
            : '(each business owner)';
        document.getElementById('sendExtraEmails').value = '';
        document.getElementById('sendCertError').classList.add('d-none');
        document.getElementById('sendCertProgress').classList.add('d-none');
        document.getElementById('sendCertConfirm').disabled = false;
        modal.show();
    }

    document.querySelectorAll('.cert-send-btn').forEach(btn => btn.addEventListener('click', () =>
        openModal([{id: btn.dataset.id, name: btn.dataset.name, ready: btn.dataset.ready}], btn.dataset.ownerEmail)));

    document.getElementById('bulkSendBtn').addEventListener('click', () =>
        openModal(checks().filter(c => c.checked).map(c => ({id: c.value, name: c.dataset.name, ready: c.dataset.ready}))));

    document.getElementById('sendCertConfirm').addEventListener('click', async () => {
        const owner = document.getElementById('sendToOwner').checked;
        const state = document.getElementById('sendToState').checked;
        const emails = document.getElementById('sendExtraEmails').value.trim();
        const err = document.getElementById('sendCertError');
        const progress = document.getElementById('sendCertProgress');
        if (!owner && !state && !emails) {
            err.textContent = 'Choose at least one recipient or enter an e-mail address.';
            err.classList.remove('d-none');
            return;
        }
        if (queue.some(i => i.ready !== '1') && !document.getElementById('sendCertAck').checked) {
            err.textContent = 'Please confirm that you want to send a provisional (not approved) certificate.';
            err.classList.remove('d-none');
            return;
        }
        err.classList.add('d-none');
        const confirmBtn = document.getElementById('sendCertConfirm');
        confirmBtn.disabled = true;
        progress.classList.remove('d-none');
        progress.innerHTML = '';

        let ok = 0;
        for (const item of queue) {
            const line = document.createElement('div');
            line.innerHTML = '<span class="spinner-border spinner-border-sm"></span> ' + esc(item.name) + '…';
            progress.appendChild(line);
            const body = new FormData();
            body.append('action', 'send');
            body.append('service_id', item.id);
            if (owner) body.append('targets[]', 'owner');
            if (state) body.append('targets[]', 'state');
            body.append('emails', emails);
            if (item.ready !== '1') body.append('allow_unapproved', '1');
            try {
                const res = await fetch('/admin/certificate.php', {method: 'POST', body, credentials: 'same-origin'});
                const data = await res.json();
                if (data.success) ok++;
                line.innerHTML = (data.success ? '<i class="bi bi-check-circle text-success"></i> ' : '<i class="bi bi-x-circle text-danger"></i> ')
                    + '<b>' + esc(item.name) + ':</b> ' + esc(data.message || (data.success ? 'Sent' : 'Not sent'));
            } catch (e) {
                line.innerHTML = '<i class="bi bi-x-circle text-danger"></i> <b>' + esc(item.name) + ':</b> Could not reach the server. Please try again.';
            }
        }
        confirmBtn.disabled = false;
        if (typeof showToast === 'function') {
            showToast(ok === queue.length ? 'Certificate(s) sent' : ok + ' of ' + queue.length + ' sent', ok === queue.length);
        }
    });
})();
</script>

<div class="position-fixed top-0 end-0 p-3"
     style="z-index:9999">

<div id="saveToast"
     class="toast align-items-center border-0"
     role="alert">

<div class="d-flex">

<div class="toast-body fw-semibold"
     id="saveToastMsg">
    Saved
</div>

<button type="button"
        class="btn-close me-2 m-auto"
        data-bs-dismiss="toast">
</button>

</div>

</div>

</div>

<div class="modal fade"
     id="addElementModal"
     tabindex="-1">

    <div class="modal-dialog">

        <div class="modal-content">

            <div class="modal-header">

                <h5 class="modal-title">
                    Add New Element
                </h5>

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="modal">
                </button>

            </div>

            <div class="modal-body">

                <div class="mb-3">

                    <label class="form-label">
                        Element Name
                    </label>

                    <input type="text"
                           id="newElementName"
                           class="form-control"
                           placeholder="Example: QR Code Text">

                </div>

                <div class="mb-3">

                    <label class="form-label">
                        Element Text
                    </label>

                    <textarea id="newElementText"
                              class="form-control"
                              rows="3"></textarea>

                </div>

            </div>

            <div class="modal-footer">

                <button type="button"
                        class="btn btn-secondary"
                        data-bs-dismiss="modal">

                    Cancel

                </button>

                <button type="button"
                        class="btn btn-primary"
                        id="createElementBtn">

                    Create Element

                </button>

            </div>

        </div>

    </div>

</div>

</main>

<script>
const elements = {
    service: document.getElementById("previewService"),
    owner: document.getElementById("previewOwner"),
    custom: document.getElementById("previewCustom"),
    date: document.querySelector(".cert-date"),
    id: document.querySelector(".cert-id"),
    admin: document.getElementById("previewAdmin")
};

let currentElement = "service";
let designConfig = <?= json_encode($configData ?? []) ?> || {};

Object.keys(designConfig).forEach(key => {
    if (
        key === "background" ||
        key === "service" ||
        key === "owner" ||
        key === "custom" ||
        key === "date" ||
        key === "id" ||
        key === "admin"
    ) {
        return;
    }
    createDynamicElement(key, designConfig[key].text || key);
});

Object.keys(elements).forEach(key => {
    if (!designConfig[key]) {
        designConfig[key] = {
            fontSize: 24,
            color: "#000000",
            top: 40,
            left: 50,
            width: 100,
            rotate: 0,
            zIndex: 1,
            align: "center",
            fontFamily: "Arial",
            fontWeight: "400",
            lineHeight: 1.2,
            letterSpacing: 0,
            opacity: 100,
            shadow: 0,
            bold: false,
            italic: false,
            underline: false,
            strike: false,
            visible: true
        };
    }
});

function applyStylesToElement(key) {
    const el = elements[key];
    const cfg = designConfig[key];
    if (!el || !cfg) {
        return;
    }
    el.style.position = "absolute";
    el.style.top = cfg.top + "%";
    el.style.left = cfg.left + "%";
    el.style.width = cfg.width + "%";
    el.style.fontSize = cfg.fontSize + "px";
    el.style.color = cfg.color;
    el.style.fontFamily = cfg.fontFamily;
    el.style.fontWeight = cfg.bold ? "700" : cfg.fontWeight;
    el.style.fontStyle = cfg.italic ? "italic" : "normal";
    el.style.textDecoration = (cfg.underline ? "underline " : "") + (cfg.strike ? "line-through" : "");
    el.style.textAlign = cfg.align;
    el.style.lineHeight = cfg.lineHeight;
    el.style.letterSpacing = cfg.letterSpacing + "px";
    el.style.opacity = cfg.opacity / 100;
    el.style.textShadow = cfg.shadow > 0 ? `0px 0px ${cfg.shadow}px rgba(0,0,0,.6)` : "none";
    el.style.zIndex = cfg.zIndex;
    el.style.transform = `translateX(-50%) rotate(${cfg.rotate}deg)`;
    el.style.display = cfg.visible ? "block" : "none";
}

Object.keys(elements).forEach(key => {
    applyStylesToElement(key);
});

function createDynamicElement(key, text) {
    const div = document.createElement("div");
    div.className = "cert-text";
    div.id = "preview_" + key;
    div.innerHTML = text;
    document.getElementById("customElements").appendChild(div);
    elements[key] = div;
    if (!designConfig[key]) {
        designConfig[key] = {
            text: text,
            fontSize: 24,
            color: "#000000",
            top: 50,
            left: 50,
            width: 100,
            rotate: 0,
            zIndex: 1,
            align: "center",
            fontFamily: "Arial",
            fontWeight: "400",
            lineHeight: 1.2,
            letterSpacing: 0,
            opacity: 100,
            shadow: 0,
            bold: false,
            italic: false,
            underline: false,
            strike: false,
            visible: true
        };
    }
    applyStylesToElement(key);
}

function loadControls() {
    const cfg = designConfig[currentElement];
    document.getElementById("fontSize").value = cfg.fontSize;
    document.getElementById("textColor").value = cfg.color;
    document.getElementById("topPosition").value = cfg.top;
    document.getElementById("leftPosition").value = cfg.left;
    document.getElementById("elementWidth").value = cfg.width;
    document.getElementById("rotatePosition").value = cfg.rotate;
    document.getElementById("zIndex").value = cfg.zIndex;
    document.getElementById("alignSelect").value = cfg.align;
    document.getElementById("fontFamily").value = cfg.fontFamily;
    document.getElementById("fontWeight").value = cfg.fontWeight;
    document.getElementById("lineHeight").value = cfg.lineHeight;
    document.getElementById("letterSpacing").value = cfg.letterSpacing;
    document.getElementById("opacity").value = cfg.opacity;
    document.getElementById("shadow").value = cfg.shadow;
    document.getElementById("elementVisible").checked = cfg.visible;
}

loadControls();

document.getElementById("elementSelect").addEventListener("change", function () {
    currentElement = this.value;
    loadControls();
});

function updateCurrent() {
    const cfg = designConfig[currentElement];
    cfg.fontSize = parseInt(document.getElementById("fontSize").value) || 24;
    cfg.color = document.getElementById("textColor").value;
    cfg.top = parseInt(document.getElementById("topPosition").value) || 0;
    cfg.left = parseInt(document.getElementById("leftPosition").value) || 50;
    cfg.width = parseInt(document.getElementById("elementWidth").value) || 100;
    cfg.rotate = parseInt(document.getElementById("rotatePosition").value) || 0;
    cfg.zIndex = parseInt(document.getElementById("zIndex").value) || 1;
    cfg.align = document.getElementById("alignSelect").value;
    cfg.fontFamily = document.getElementById("fontFamily").value;
    cfg.fontWeight = document.getElementById("fontWeight").value;
    cfg.lineHeight = parseFloat(document.getElementById("lineHeight").value) || 1.2;
    cfg.letterSpacing = parseInt(document.getElementById("letterSpacing").value) || 0;
    cfg.opacity = parseInt(document.getElementById("opacity").value) || 100;
    cfg.shadow = parseInt(document.getElementById("shadow").value) || 0;
    cfg.visible = document.getElementById("elementVisible").checked;
    applyStylesToElement(currentElement);
}

[
    "#fontSize",
    "#textColor",
    "#topPosition",
    "#leftPosition",
    "#elementWidth",
    "#rotatePosition",
    "#zIndex",
    "#alignSelect",
    "#fontFamily",
    "#fontWeight",
    "#lineHeight",
    "#letterSpacing",
    "#opacity",
    "#shadow",
    "#elementVisible"
].forEach(selector => {
    const el = document.querySelector(selector);
    if (el) {
        el.addEventListener("input", updateCurrent);
        el.addEventListener("change", updateCurrent);
    }
});

document.getElementById("boldBtn").addEventListener("click", function () {
    designConfig[currentElement].bold = !designConfig[currentElement].bold;
    applyStylesToElement(currentElement);
});

document.getElementById("italicBtn").addEventListener("click", function () {
    designConfig[currentElement].italic = !designConfig[currentElement].italic;
    applyStylesToElement(currentElement);
});

if (document.getElementById("underlineBtn")) {
    document.getElementById("underlineBtn").addEventListener("click", function () {
        designConfig[currentElement].underline = !designConfig[currentElement].underline;
        applyStylesToElement(currentElement);
    });
}

if (document.getElementById("strikeBtn")) {
    document.getElementById("strikeBtn").addEventListener("click", function () {
        designConfig[currentElement].strike = !designConfig[currentElement].strike;
        applyStylesToElement(currentElement);
    });
}

document.getElementById("customText").addEventListener("input", function () {
    elements.custom.innerHTML = this.value;
});

document.getElementById("certAdmin").addEventListener("input", function () {
    elements.admin.innerHTML = "Issued by " + (this.value || "State Authority");
});

document.getElementById("bgUpload").addEventListener("change", function (e) {
    const file = e.target.files[0];
    if (!file) {
        return;
    }
    const reader = new FileReader();
    reader.onload = function (event) {
        document.getElementById("bgImage").src = event.target.result;
    };
    reader.readAsDataURL(file);
});

document.getElementById("saveTemplate").addEventListener("click", function () {
    const formData = new FormData();
    formData.append("action", "save_template");
    formData.append("content", document.getElementById("customText").value);
    formData.append("admin", document.getElementById("certAdmin").value);
    formData.append("config", JSON.stringify(designConfig));
    const fileInput = document.getElementById("bgUpload");
    if (fileInput.files.length > 0) {
        formData.append("bg_image", fileInput.files[0]);
    }
    fetch("", {
        method: "POST",
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showToast(data.message || "Template saved successfully", true);
            setTimeout(() => {
                location.reload();
            }, 1000);
        } else {
            showToast(data.error || "Save failed", false);
        }
    })
    .catch(() => {
        showToast("Server error occurred", false);
    });
});

function showToast(message, success = true) {
    const toastEl = document.getElementById("saveToast");
    const msg = document.getElementById("saveToastMsg");
    msg.innerText = message;
    toastEl.classList.remove("text-bg-success", "text-bg-danger");
    toastEl.classList.add(success ? "text-bg-success" : "text-bg-danger");
    const toast = new bootstrap.Toast(toastEl, { delay: 3000 });
    toast.show();
}

document.getElementById("addElementBtn").addEventListener("click", function () {
    const modal = new bootstrap.Modal(document.getElementById("addElementModal"));
    modal.show();
});

document.getElementById("createElementBtn").addEventListener("click", function () {
    const name = document.getElementById("newElementName").value.trim();
    const text = document.getElementById("newElementText").value.trim();
    if (!name) {
        showToast("Element name required", false);
        return;
    }
    const key = name.toLowerCase().replace(/[^a-z0-9]/g, "_");
    if (elements[key]) {
        showToast("Element already exists", false);
        return;
    }
    createDynamicElement(key, text || name);
    const option = document.createElement("option");
    option.value = key;
    option.textContent = name;
    document.getElementById("elementSelect").appendChild(option);
    document.getElementById("elementSelect").value = key;
    currentElement = key;
    loadControls();
    bootstrap.Modal.getInstance(document.getElementById("addElementModal")).hide();
    document.getElementById("newElementName").value = "";
    document.getElementById("newElementText").value = "";
});
</script>


<?php include "../../includes/footer.php"; ?>