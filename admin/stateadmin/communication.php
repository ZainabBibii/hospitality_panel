<?php
$page_title = "Communication Management";

require_once "../../config/auth.php";
requireRole(ROLE_STATEADMIN);
require_once "../../config/db.php";
require_once "../../admin/helpers/mailer.php";

$stateId = $_SESSION['state_id'] ?? null;
if (!$stateId)
    die("State not assigned");

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax'])) {

    header('Content-Type: application/json');

    /* ========= SAVE EMAIL ========= */
    if ($_POST['ajax'] === 'save_email') {

        $id = $_POST['id'] ?? null;
        $title = trim($_POST['title'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $subject = trim($_POST['subject'] ?? '');
        $content = trim($_POST['content'] ?? '');

        if ($title === '' || $category === '' || $content === '') {
            echo json_encode(['success' => false, 'message' => 'Missing fields']);
            exit;
        }

        if ($id) {
            $stmt = $db->prepare("
                UPDATE notification_templates
                SET title=?, category=?, subject=?, content=?
                WHERE id=? AND type='email'
            ");
            $stmt->execute([$title, $category, $subject, $content, $id]);
        } else {
            $stmt = $db->prepare("
                INSERT INTO notification_templates
                (category, type, title, subject, content, status, created_at)
                VALUES (?, 'email', ?, ?, ?, 1, NOW())
            ");
            $stmt->execute([$category, $title, $subject, $content]);
        }

        echo json_encode(['success' => true]);
        exit;
    }

    /* ========= SAVE SMS ========= */
    if ($_POST['ajax'] === 'save_sms') {

        $id = $_POST['id'] ?? null;
        $title = trim($_POST['title'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $content = trim($_POST['content'] ?? '');

        if ($title === '' || $category === '' || $content === '') {
            echo json_encode(['success' => false, 'message' => 'Missing fields']);
            exit;
        }

        if ($id) {
            $stmt = $db->prepare("
                UPDATE notification_templates
                SET title=?, category=?, content=?
                WHERE id=? AND type='sms'
            ");
            $stmt->execute([$title, $category, $content, $id]);
        } else {
            $stmt = $db->prepare("
                INSERT INTO notification_templates
                (category, type, title, content, status, created_at)
                VALUES (?, 'sms', ?, ?, 1, NOW())
            ");
            $stmt->execute([$category, $title, $content]);
        }

        echo json_encode(['success' => true]);
        exit;
    }
}

/* ========= BULK SEND / SCHEDULE ========= */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['ajax']) &&
    in_array($_POST['ajax'], ['send_bulk','schedule_bulk'])
) {

    header('Content-Type: application/json');

    $channel = $_POST['channel'] ?? 'email';
    $message = trim($_POST['message'] ?? '');

    if ($message === '') {
        echo json_encode(['success'=>false,'message'=>'Message required']);
        exit;
    }

    /* ===== GET USERS ===== */
    $sql = "SELECT id, full_name, email, phone
            FROM users
            WHERE status = 1";

    $params = [];

    if (!empty($_POST['state'])) {
        $sql .= " AND state_id=?";
        $params[] = $_POST['state'];
    }

    if (!empty($_POST['lga'])) {
        $sql .= " AND lga_id=?";
        $params[] = $_POST['lga'];
    }

    if (!empty($_POST['agent'])) {
        $sql .= " AND id=?";
        $params[] = $_POST['agent'];
    }

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$users) {
        echo json_encode(['success'=>false,'message'=>'No recipients found']);
        exit;
    }

    $sent = 0;
    $failed = 0;

    /* ===== SEND EMAIL ===== */
    if ($channel === 'email') {

        foreach ($users as $u) {

            if (!$u['email']) continue;

            $variables = [
                "OWNER_NAME"=>$u['full_name']
            ];

            $content = parseTemplateVariables($message,$variables);

            $result = sendEmail(
                $u['email'],
                "Notification",
                $content
            );

            if ($result) {
                $sent++;
                $status = 'sent';
            } else {
                $failed++;
                $status = 'failed';
            }

            /* LOG */
            $log = $db->prepare("
                INSERT INTO notification_logs
                (user_id, channel, message, status, created_at)
                VALUES (?,?,?,?,NOW())
            ");

            $log->execute([
                $u['id'],
                'email',
                $content,
                $status
            ]);
        }
    }

    echo json_encode([
        'success'=>true,
        'sent'=>$sent,
        'failed'=>$failed
    ]);

    exit;
}

/* ========= VIEW AUDIENCE ========= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax']) && $_POST['ajax'] === 'view_audience') {

    header('Content-Type: application/json');

    $date = $_POST['date'] ?? null;
    $channel = $_POST['channel'] ?? null;
    $templateId = $_POST['template_id'] ?? null;
    $status = $_POST['status'] ?? null;

    if (!$date || !$channel || !$status) {
        echo json_encode(['success' => false, 'message' => 'Invalid request']);
        exit;
    }

    $stmt = $db->prepare("
    SELECT
        u.full_name,
        u.email,
        u.phone
    FROM notification_logs nl
    INNER JOIN users u ON u.id = nl.user_id
    WHERE DATE(nl.created_at) = ?
      AND nl.channel = ?
      AND nl.status = ?
      AND (
            (? IS NULL AND nl.template_id IS NULL)
         OR nl.template_id = ?
      )
    ORDER BY u.full_name
");

    $templateId = $_POST['template_id'] !== '' ? (int) $_POST['template_id'] : null;

    $stmt->execute([
        $date,
        $channel,
        $status,
        $templateId,
        $templateId
    ]);

    echo json_encode([
        'success' => true,
        'users' => $stmt->fetchAll(PDO::FETCH_ASSOC)
    ]);
    exit;
}



// Date ranges
$thisMonthStart = date('Y-m-01');
$lastMonthStart = date('Y-m-01', strtotime('-1 month'));
$lastMonthEnd = date('Y-m-t', strtotime('-1 month'));

/* =========================
   TOTAL TEMPLATES
========================= */
$totalTemplates = (int) $db->query("
    SELECT COUNT(*) FROM notification_templates
")->fetchColumn();

$lastMonthTemplatesStmt = $db->prepare("
    SELECT COUNT(*) FROM notification_templates
    WHERE created_at BETWEEN ? AND ?
");
$lastMonthTemplatesStmt->execute([$lastMonthStart, $lastMonthEnd]);
$lastMonthTemplates = (int) $lastMonthTemplatesStmt->fetchColumn();

/* =========================
   ACTIVE TEMPLATES
========================= */
$activeTemplates = (int) $db->query("
    SELECT COUNT(*) FROM notification_templates WHERE status = 1
")->fetchColumn();

/* =========================
   NOTIFICATIONS SENT
========================= */
$totalLogs = (int) $db->query("
    SELECT COUNT(*) FROM notification_logs
")->fetchColumn();

$sentLogs = (int) $db->query("
    SELECT COUNT(*) FROM notification_logs WHERE status = 'sent'
")->fetchColumn();

$lastMonthSentStmt = $db->prepare("
    SELECT COUNT(*) FROM notification_logs
    WHERE status = 'sent'
    AND created_at BETWEEN ? AND ?
");
$lastMonthSentStmt->execute([$lastMonthStart, $lastMonthEnd]);
$lastMonthSent = (int) $lastMonthSentStmt->fetchColumn();

/* =========================
   DELIVERY RATE
========================= */
$deliveryRate = $totalLogs > 0
    ? round(($sentLogs / $totalLogs) * 100, 1)
    : 0;

/* =========================
   TREND FUNCTION
========================= */
function trend($current, $previous)
{
    if ($previous == 0)
        return 0;
    return round((($current - $previous) / $previous) * 100, 1);
}

$templateTrend = trend($totalTemplates, $lastMonthTemplates);
$sentTrend = trend($sentLogs, $lastMonthSent);

$emailTemplatesStmt = $db->prepare("
    SELECT * FROM notification_templates
    WHERE type = 'email'
    ORDER BY updated_at DESC
");
$emailTemplatesStmt->execute();
$emailTemplates = $emailTemplatesStmt->fetchAll(PDO::FETCH_ASSOC);

$smsTemplatesStmt = $db->prepare("
    SELECT * FROM notification_templates
    WHERE type = 'sms'
    ORDER BY updated_at DESC
");
$smsTemplatesStmt->execute();
$smsTemplates = $smsTemplatesStmt->fetchAll(PDO::FETCH_ASSOC);

$states = $db->query("SELECT id, name FROM states ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$lgas = $db->query("SELECT id, name FROM lgas ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$agents = $db->query("SELECT id, full_name FROM users WHERE role='3' ORDER BY full_name")->fetchAll(PDO::FETCH_ASSOC);
$services = $db->query("SELECT id, name FROM service_categories ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);

$templates = $db->query("
    SELECT id, title, type, content
    FROM notification_templates
    WHERE status = 1
")->fetchAll(PDO::FETCH_ASSOC);

$history = $db->query("
    SELECT
        DATE(nl.created_at) AS sent_date,
        nl.channel,
        nl.template_id,
        nt.title AS template_title,
        nl.status,
        COUNT(DISTINCT nl.user_id) AS recipients
    FROM notification_logs nl
    LEFT JOIN notification_templates nt ON nt.id = nl.template_id
    GROUP BY DATE(nl.created_at), nl.channel, nl.template_id, nl.status
    ORDER BY sent_date DESC
    LIMIT 10
")->fetchAll(PDO::FETCH_ASSOC);


include "../../includes/header.php";
include "../../includes/stateadmin-sidebar.php";
?>


<style>
    body {
        background-color: #f8f9fa;
    }

    .app-content-header {
        background: linear-gradient(135deg, #1173d4 0%, #0d5cb6 100%);
        color: white;
        padding: 1.5rem 0;
        margin-bottom: 1.5rem;
    }

    .app-content-header h3 {
        font-weight: 600;
        margin: 0;
    }

    .card {
        border-radius: 12px;
        box-shadow: 0 2px 12px rgba(0, 0, 0, 0.08);
        border: 1px solid #e9ecef;
        margin-bottom: 1.5rem;
    }

    .card-header {
        background-color: #fff;
        border-bottom: 1px solid #e9ecef;
        padding: 1.25rem 1.5rem;
        border-radius: 12px 12px 0 0 !important;
    }

    .card-header h5 {
        font-weight: 600;
        color: #2c3e50;
        margin: 0;
    }

    .nav-tabs {
        border-bottom: 2px solid #e9ecef;
    }

    .nav-tabs .nav-link {
        border: none;
        color: #6c757d;
        font-weight: 500;
        padding: 0.75rem 1.5rem;
        border-radius: 8px 8px 0 0;
    }

    .nav-tabs .nav-link.active {
        color: #1173d4;
        background-color: transparent;
        border-bottom: 3px solid #1173d4;
    }

    .nav-pills .nav-link {
        color: #6c757d;
        font-weight: 500;
        padding: 0.5rem 1rem;
        border-radius: 6px;
        margin-right: 0.5rem;
    }

    .nav-pills .nav-link.active {
        background-color: #1173d4;
        color: white;
    }

    .table {
        margin-bottom: 0;
    }

    .table thead th {
        border-top: none;
        font-weight: 600;
        color: #2c3e50;
        background-color: #f8f9fa;
        padding: 1rem 0.75rem;
    }

    .table tbody td {
        padding: 1rem 0.75rem;
        vertical-align: middle;
    }

    .badge {
        font-weight: 500;
        padding: 0.35em 0.65em;
    }

    .btn {
        border-radius: 6px;
        font-weight: 500;
        padding: 0.5rem 1rem;
    }

    .btn-primary {
        background-color: #1173d4;
        border-color: #1173d4;
    }

    .btn-primary:hover {
        background-color: #0d5cb6;
        border-color: #0d5cb6;
    }

    .modal-header {
        border-bottom: 1px solid #e9ecef;
        padding: 1.25rem 1.5rem;
    }

    .modal-footer {
        border-top: 1px solid #e9ecef;
        padding: 1rem 1.5rem;
    }

    .form-label {
        font-weight: 500;
        color: #2c3e50;
        margin-bottom: 0.5rem;
    }

    .form-control,
    .form-select {
        border-radius: 6px;
        padding: 0.5rem 0.75rem;
    }

    .form-control:focus,
    .form-select:focus {
        border-color: #1173d4;
        box-shadow: 0 0 0 0.2rem rgba(17, 115, 212, 0.25);
    }

    .ql-toolbar {
        border-top-left-radius: 6px;
        border-top-right-radius: 6px;
    }

    .ql-container {
        border-bottom-left-radius: 6px;
        border-bottom-right-radius: 6px;
    }

    .template-actions .btn {
        padding: 0.25rem 0.5rem;
        margin-right: 0.25rem;
    }

    .status-badge {
        font-size: 0.75rem;
    }

    .notification-stats {
        display: flex;
        gap: 1rem;
        margin-bottom: 1.5rem;
    }

    .stat-card {
        flex: 1;
        background: white;
        border-radius: 10px;
        padding: 1.25rem;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        border: 1px solid #e9ecef;
    }

    .stat-card h5 {
        font-size: 0.875rem;
        color: #6c757d;
        margin: 0 0 0.5rem 0;
        font-weight: 500;
    }

    .stat-card .value {
        font-size: 1.75rem;
        font-weight: 600;
        color: #2c3e50;
        margin: 0;
    }

    .stat-card .trend {
        font-size: 0.75rem;
        margin-top: 0.25rem;
    }

    .trend.up {
        color: #28a745;
    }

    .trend.down {
        color: #dc3545;
    }

    .filter-section {
        background: white;
        border-radius: 10px;
        padding: 1.25rem;
        margin-bottom: 1.5rem;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        border: 1px solid #e9ecef;
    }

    .filter-section h6 {
        font-weight: 600;
        color: #2c3e50;
        margin-bottom: 1rem;
    }
    
    .notification-stats{
    display:grid;
    grid-template-columns: repeat(4, 1fr);
    gap:20px;
    margin-bottom:20px;
}

/* Card style */

.stat-card{
    background:#fff;
    padding:20px;
    border-radius:10px;
    box-shadow:0 2px 8px rgba(0,0,0,0.08);
}

.stat-card h5{
    font-size:14px;
    color:#6c757d;
    margin-bottom:10px;
}

.stat-card .value{
    font-size:26px;
    font-weight:700;
    margin-bottom:8px;
}

.trend{
    font-size:13px;
}

.trend.up{
    color:#28a745;
}

.trend.down{
    color:#dc3545;
}

/* =======================
   Responsive Breakpoints
======================= */

@media (max-width:1200px){
    .notification-stats{
        grid-template-columns: repeat(2, 1fr);
    }
}

@media (max-width:768px){
    .notification-stats{
        grid-template-columns: 1fr;
    }
}.notification-stats{
    display:grid;
    grid-template-columns: repeat(4, 1fr);
    gap:20px;
    margin-bottom:20px;
}

/* Card style */

.stat-card{
    background:#fff;
    padding:20px;
    border-radius:10px;
    box-shadow:0 2px 8px rgba(0,0,0,0.08);
}

.stat-card h5{
    font-size:14px;
    color:#6c757d;
    margin-bottom:10px;
}

.stat-card .value{
    font-size:26px;
    font-weight:700;
    margin-bottom:8px;
}

.trend{
    font-size:13px;
}

.trend.up{
    color:#28a745;
}

.trend.down{
    color:#dc3545;
}

/* =======================
   Responsive Breakpoints
======================= */

@media (max-width:1200px){
    .notification-stats{
        grid-template-columns: repeat(2, 1fr);
    }
}

@media (max-width:768px){
    .notification-stats{
        grid-template-columns: 1fr;
    }
}
</style>

<!-- Main Content -->
<main class="app-main">
    <div class="app-content-header">
        <div class="container-fluid">
            <div class="row">
                <div class="col-sm-6">
                    <h3 class="mb-0">Notifications Management</h3>
                    <p class="mb-0 opacity-75">Manage email and SMS templates and send bulk notifications</p>
                </div>
                <div class="col-sm-6 text-sm-end">
                    <div class="btn-group">
                        <button class="btn btn-light">
                            <i class="bi bi-download me-1"></i> Export
                        </button>
                        <button class="btn btn-light">
                            <i class="bi bi-filter me-1"></i> Filter
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="app-content">
        <div class="container-fluid">
            <!-- Notification Stats -->
           <div class="notification-stats">

    <div class="stat-card">
        <h5>Total Templates</h5>
        <p class="value"><?= number_format($totalTemplates) ?></p>
        <div class="trend <?= $templateTrend >= 0 ? 'up' : 'down' ?>">
            <i class="bi bi-arrow-<?= $templateTrend >= 0 ? 'up' : 'down' ?>"></i>
            <?= abs($templateTrend) ?>% from last month
        </div>
    </div>

    <div class="stat-card">
        <h5>Active Templates</h5>
        <p class="value"><?= number_format($activeTemplates) ?></p>
        <div class="trend up">
            <i class="bi bi-arrow-up"></i> Enabled
        </div>
    </div>

    <div class="stat-card">
        <h5>Notifications Sent</h5>
        <p class="value"><?= number_format($sentLogs) ?></p>
        <div class="trend <?= $sentTrend >= 0 ? 'up' : 'down' ?>">
            <i class="bi bi-arrow-<?= $sentTrend >= 0 ? 'up' : 'down' ?>"></i>
            <?= abs($sentTrend) ?>% from last month
        </div>
    </div>

    <div class="stat-card">
        <h5>Delivery Rate</h5>
        <p class="value"><?= $deliveryRate ?>%</p>
        <div class="trend up">
            <i class="bi bi-arrow-up"></i> From logs
        </div>
    </div>

</div>

            <!-- Notifications Tabs -->
            <ul class="nav nav-tabs" id="notificationsTab" role="tablist">
                <li class="nav-item">
                    <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#templates" type="button">
                        <i class="bi bi-file-earmark-text me-1"></i> Templates
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link" data-bs-toggle="tab" data-bs-target="#bulk" type="button">
                        <i class="bi bi-send me-1"></i> Bulk Notifications
                    </button>
                </li>
            </ul>

            <div class="tab-content mt-4">
                <!-- Templates Tab -->
                <div class="tab-pane fade show active" id="templates">
                    <ul class="nav nav-pills mb-4">
                        <li class="nav-item">
                            <button class="nav-link active" data-bs-toggle="pill" data-bs-target="#emailTemplates">
                                <i class="bi bi-envelope me-1"></i> Email Templates
                            </button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link" data-bs-toggle="pill" data-bs-target="#smsTemplates">
                                <i class="bi bi-chat-dots me-1"></i> SMS Templates
                            </button>
                        </li>
                    </ul>

                    <div class="tab-content">
                        <!-- Email Templates -->
                        <div class="tab-pane fade show active" id="emailTemplates">
                            <div class="card">
                                <div class="card-header">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <h5 class="mb-0">Email Templates</h5>
                                        <button class="btn btn-primary" data-bs-toggle="modal"
                                            data-bs-target="#addEmailTemplate">
                                            <i class="bi bi-plus-circle me-1"></i> Add Template
                                        </button>
                                    </div>
                                </div>
                                <div class="card-body">
                                    <div class="table-responsive">
                                        <table class="table table-hover">
                                            <thead>
                                                <tr>
                                                    <th>Template Name</th>
                                                    <th>Category</th>
                                                    <th>Last Edited</th>
                                                    <th>Status</th>
                                                    <th>Actions</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($emailTemplates as $tpl): ?>
                                                    <tr>
                                                        <td><?= htmlspecialchars($tpl['title']) ?></td>
                                                        <td><?= ucfirst($tpl['category']) ?></td>
                                                        <td><?= date('Y-m-d', strtotime($tpl['updated_at'])) ?></td>
                                                        <td>
                                                            <span
                                                                class="badge <?= $tpl['status'] ? 'bg-success' : 'bg-secondary' ?> status-badge">
                                                                <?= $tpl['status'] ? 'Active' : 'Inactive' ?>
                                                            </span>
                                                        </td>
                                                        <td class="template-actions">
                                                            <button class="btn btn-sm btn-outline-primary editBtn"
                                                                data-id="<?= $tpl['id'] ?>"
                                                                data-title="<?= htmlspecialchars($tpl['title']) ?>"
                                                                data-category="<?= $tpl['category'] ?>"
                                                                data-subject="<?= htmlspecialchars($tpl['subject']) ?>"
                                                                data-content="<?= htmlspecialchars($tpl['content']) ?>">
                                                                <i class="bi bi-pencil"></i> Edit
                                                            </button>

                                                            <button class="btn btn-sm btn-outline-secondary previewBtn"
                                                                data-subject="<?= htmlspecialchars($tpl['subject']) ?>"
                                                                data-content="<?= htmlspecialchars($tpl['content']) ?>">
                                                                <i class="bi bi-eye"></i> Preview
                                                            </button>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>

                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <!-- SMS Templates -->
                        <div class="tab-pane fade" id="smsTemplates">
                            <div class="card">
                                <div class="card-header">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <h5 class="mb-0">SMS Templates</h5>
                                        <button class="btn btn-primary" data-bs-toggle="modal"
                                            data-bs-target="#addSMSTemplate">
                                            <i class="bi bi-plus-circle me-1"></i> Add Template
                                        </button>
                                    </div>
                                </div>
                                <div class="card-body">
                                    <div class="table-responsive">
                                        <table class="table table-hover">
                                            <thead>
                                                <tr>
                                                    <th>Template Name</th>
                                                    <th>Category</th>
                                                    <th>Last Edited</th>
                                                    <th>Status</th>
                                                    <th>Actions</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($smsTemplates as $tpl): ?>
                                                    <tr>
                                                        <td>
                                                            <?= htmlspecialchars($tpl['title']) ?>
                                                        </td>
                                                        <td>
                                                            <?= ucfirst($tpl['category']) ?>
                                                        </td>
                                                        <td>
                                                            <?= date('Y-m-d', strtotime($tpl['updated_at'])) ?>
                                                        </td>
                                                        <td>
                                                            <span
                                                                class="badge <?= $tpl['status'] ? 'bg-success' : 'bg-secondary' ?> status-badge">
                                                                <?= $tpl['status'] ? 'Active' : 'Inactive' ?>
                                                            </span>
                                                        </td>
                                                        <td class="template-actions">
                                                            <button class="btn btn-sm btn-outline-primary editSmsBtn"
                                                                data-id="<?= $tpl['id'] ?>"
                                                                data-title="<?= htmlspecialchars($tpl['title']) ?>"
                                                                data-category="<?= $tpl['category'] ?>"
                                                                data-content="<?= htmlspecialchars($tpl['content']) ?>">
                                                                <i class="bi bi-pencil"></i> Edit
                                                            </button>
                                                            <button class="btn btn-sm btn-outline-secondary previewSmsBtn"
                                                                data-content="<?= htmlspecialchars($tpl['content']) ?>">
                                                                <i class="bi bi-eye"></i> Preview
                                                            </button>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>

                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Bulk Notifications Tab -->
                <div class="tab-pane fade" id="bulk">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0">Bulk Notifications</h5>
                        </div>
                        <div class="card-body">
                            <div class="filter-section">
                                <h6>Target Audience</h6>
                                <form class="row g-3">
                                    <div class="col-md-3">
                                        <label class="form-label">State</label>
                                        <select class="form-select" id="bulkState">
                                            <option value="">All States</option>
                                            <?php foreach ($states as $s): ?>
                                                <option value="<?= $s['id'] ?>">
                                                    <?= htmlspecialchars($s['name']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">LGA</label>
                                        <select class="form-select" id="bulkLga">
                                            <option value="">All LGAs</option>
                                            <?php foreach ($lgas as $l): ?>
                                                <option value="<?= $l['id'] ?>"><?= htmlspecialchars($l['name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Agent</label>
                                        <select class="form-select" id="bulkAgent">
                                            <option value="">All Agents</option>
                                            <?php foreach ($agents as $a): ?>
                                                <option value="<?= $a['id'] ?>"><?= htmlspecialchars($a['full_name']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Service Type</label>
                                        <select class="form-select" id="bulkService">
                                            <option value="">All Services</option>
                                            <?php foreach ($services as $s): ?>
                                                <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </form>
                            </div>

                            <div class="mb-4">
                                <label class="form-label">Channel</label>
                                <select class="form-select" id="bulkChannel">
                                    <option value="email">Email</option>
                                    <option value="sms">SMS</option>
                                </select>
                            </div>
                            <div class="mb-4">
                                <label class="form-label">Message Template</label>
                                <select class="form-select mb-3" id="bulkTemplate">
                                    <option value="">Select a template...</option>
                                    <?php foreach ($templates as $t): ?>
                                        <option value="<?= $t['id'] ?>" data-type="<?= $t['type'] ?>"
                                            data-content="<?= htmlspecialchars($t['content']) ?>">
                                            <?= htmlspecialchars($t['title']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <label class="form-label">Message Content</label>
                                <textarea class="form-control" rows="4" id="bulkMessage"
                                    placeholder="Type or select a template..."></textarea>
                            </div>
                            <div class="mb-4">
                                <button class="btn btn-success" id="sendNowBtn">
                                    <i class="bi bi-send me-1"></i> Send Now
                                </button>
                                <button class="btn btn-outline-primary ms-2" id="scheduleBtn">
                                    <i class="bi bi-clock me-1"></i> Schedule
                                </button>
                            </div>

                            <h6 class="mt-4 mb-3">Notification History</h6>
                            <div class="table-responsive">
                                <table class="table table-bordered">
                                    <thead>
                                        <tr>
                                            <th>Date</th>
                                            <th>Channel</th>
                                            <th>Template</th>
                                            <th>Audience</th>
                                            <th>Recipients</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($history as $h): ?>
                                            <tr>
                                                <td>
                                                    <?= !empty($h['sent_date'])
                                                        ? date('Y-m-d', strtotime($h['sent_date']))
                                                        : '—'
                                                        ?>
                                                </td>

                                                <td><?= ucfirst($h['channel']) ?></td>

                                                <td><?= htmlspecialchars($h['template_title'] ?? '—') ?></td>

                                                <td>
                                                    <?php
                                                    $audience = $h['audience'] ?? '';
                                                    if ($audience === '') {
                                                        echo '—';
                                                    } else {
                                                        $names = explode(', ', $audience);
                                                        echo htmlspecialchars(
                                                            count($names) > 3
                                                            ? implode(', ', array_slice($names, 0, 3)) . ' …'
                                                            : $audience
                                                        );
                                                    }
                                                    ?>
                                                </td>

                                                <td><?= (int) $h['recipients'] ?></td>

                                                <td>
                                                    <span class="badge bg-<?=
                                                        $h['status'] === 'sent'
                                                        ? 'success'
                                                        : ($h['status'] === 'failed' ? 'danger' : 'warning')
                                                        ?>">
                                                        <?= ucfirst($h['status']) ?>
                                                    </span>
                                                </td>

                                                <td>
                                                    <button class="btn btn-sm btn-outline-primary viewAudienceBtn"
                                                        data-date="<?= $h['sent_date'] ?>"
                                                        data-channel="<?= $h['channel'] ?>"
                                                        data-status="<?= $h['status'] ?>"
                                                        data-template="<?= $h['template_id'] ?? '' ?>">
                                                        View
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>

                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<div class="modal fade" id="audienceModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">Notification Audience</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <table class="table table-bordered table-sm">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Phone</th>
                        </tr>
                    </thead>
                    <tbody id="audienceTableBody">
                        <tr>
                            <td colspan="3" class="text-center text-muted">Loading…</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>


<!-- Email Preview Modal -->
<div class="modal fade" id="previewEmailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title">
                    <i class="bi bi-eye me-2"></i>Email Preview
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <h6 class="fw-bold mb-2" id="previewEmailSubject"></h6>
                <hr>
                <div id="previewEmailBody"></div>
            </div>
        </div>
    </div>
</div>

<!-- SMS Preview Modal -->
<div class="modal fade" id="previewSMSModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title">
                    <i class="bi bi-eye me-2"></i>SMS Preview
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p id="previewSMSBody" class="mb-0"></p>
                <hr>
                <small class="text-muted">
                    Characters: <span id="smsCharCount">0</span>/160
                </small>
            </div>
        </div>
    </div>
</div>

<!-- Modals -->
<!-- Add Email Template Modal -->
<div class="modal fade" id="addEmailTemplate" tabindex="-1" aria-labelledby="addEmailTemplateLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="addEmailTemplateLabel">
                    <i class="bi bi-envelope-plus me-2"></i>Add Email Template
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                    aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="emailTemplateForm">
                    <div class="mb-3">
                        <label for="templateName" class="form-label fw-semibold">
                            Template Name <span class="text-danger">*</span>
                        </label>
                        <input type="text" class="form-control" id="templateName"
                            placeholder="e.g., Welcome Email, Payment Confirmation" required />
                        <input type="hidden" id="emailTemplateId">
                    </div>
                    <div class="mb-3">
                        <label for="templateCategory" class="form-label fw-semibold">
                            Category <span class="text-danger">*</span>
                        </label>
                        <select class="form-select" id="templateCategory" required>
                            <option value="" selected disabled>Choose a category...</option>
                            <option value="classification">Classification</option>
                            <option value="onboarding">Onboarding</option>
                            <option value="booking">Booking</option>
                            <option value="payments">Payments</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="emailSubject" class="form-label fw-semibold">
                            Email Subject <span class="text-danger">*</span>
                        </label>
                        <input type="text" class="form-control" id="emailSubject" placeholder="Enter email subject line"
                            required />
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">
                            Email Body <span class="text-danger">*</span>
                        </label>
                        <div id="quillEditor"
                            style="height: 250px; border: 1px solid #dee2e6; border-radius: 0.375rem;"></div>
                        <small class="text-muted">
                            <i class="bi bi-info-circle me-1"></i>Use the toolbar to format your email content
                        </small>
                    </div>
                </form>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    <i class="bi bi-x-circle me-1"></i>Cancel
                </button>
                <button type="button" class="btn btn-primary">
                    <i class="bi bi-check-circle me-1"></i>Save Template
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Add SMS Template Modal -->
<div class="modal fade" id="addSMSTemplate" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add SMS Template</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Template Name</label>
                    <input type="text" class="form-control" id="smsTemplateName" />
                    <input type="hidden" id="smsTemplateId">
                </div>
                <div class="mb-3">
                    <label class="form-label">Category</label>
                    <select class="form-select" id="smsTemplateCategory">
                        <option>Classification</option>
                        <option>Onboarding</option>
                        <option>Booking</option>
                        <option>Payments</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">SMS Body</label>
                    <textarea class="form-control" id="smsTemplateBody" maxlength="160" rows="3"></textarea>
                    <small class="text-muted">160 characters max</small>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary">Save</button>
            </div>
        </div>
    </div>
</div>

<!-- Edit Email Template Modal -->
<div class="modal fade" id="editEmailTemplate" tabindex="-1" aria-labelledby="editEmailTemplateLabel"
    aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title" id="editEmailTemplateLabel">
                    <i class="bi bi-pencil-square me-2"></i>Edit Email Template
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="editEmailTemplateForm">
                    <input type="hidden" id="templateId">
                    <div class="mb-3">
                        <label for="editTemplateName" class="form-label fw-semibold">Template Name</label>
                        <input type="text" class="form-control" id="editTemplateName" />
                    </div>
                    <div class="mb-3">
                        <label for="editTemplateCategory" class="form-label fw-semibold">Category</label>
                        <select class="form-select" id="editTemplateCategory">
                            <option value="classification">Classification</option>
                            <option value="onboarding">Onboarding</option>
                            <option value="booking">Booking</option>
                            <option value="payments">Payments</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="editEmailSubject" class="form-label fw-semibold">Email Subject</label>
                        <input type="text" class="form-control" id="editEmailSubject" />
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Email Body</label>
                        <div id="editQuillEditor"
                            style="height: 200px; border: 1px solid #dee2e6; border-radius: 0.375rem;"></div>
                    </div>
                </form>
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-warning">Update Template</button>
            </div>
        </div>
    </div>
</div>

<!-- Edit SMS Template Modal -->
<div class="modal fade" id="editSMSTemplate" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit SMS Template</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form>
                    <input type="text" class="form-control mb-2" id="editSMSName" placeholder="Template Name" />
                    <input type="text" class="form-control mb-2" id="editSMSCategory" placeholder="Category" />
                    <textarea class="form-control mb-2" id="editSMSMessage" placeholder="Message"></textarea>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary">Update</button>
            </div>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {

        document.querySelectorAll('.viewAudienceBtn').forEach(btn => {
            btn.addEventListener('click', function () {

                const fd = new FormData();
                fd.append('ajax', 'view_audience');
                fd.append('date', this.dataset.date);
                fd.append('channel', this.dataset.channel);
                fd.append('status', this.dataset.status);
                fd.append('template_id', this.dataset.template || '');

                const tbody = document.getElementById('audienceTableBody');
                tbody.innerHTML = `<tr><td colspan="3" class="text-center">Loading…</td></tr>`;

                fetch(location.href, {
                    method: 'POST',
                    body: fd
                })
                    .then(r => r.json())
                    .then(r => {

                        if (!r.success || r.users.length === 0) {
                            tbody.innerHTML = `<tr><td colspan="3" class="text-center text-muted">No users found</td></tr>`;
                            return;
                        }

                        tbody.innerHTML = '';
                        r.users.forEach(u => {
                            tbody.innerHTML += `
                        <tr>
                            <td>${u.full_name}</td>
                            <td>${u.email ?? '—'}</td>
                            <td>${u.phone ?? '—'}</td>
                        </tr>
                    `;
                        });
                    });

                new bootstrap.Modal(document.getElementById('audienceModal')).show();
            });
        });

    });
</script>


<script>
    document.addEventListener('DOMContentLoaded', function () {

        const quillAdd = new Quill('#quillEditor', { theme: 'snow' });
        const quillEdit = new Quill('#editQuillEditor', { theme: 'snow' });

        /* ===== ADD EMAIL ===== */
        document.querySelector('#addEmailTemplate .btn-primary')
            .addEventListener('click', function () {

                const fd = new FormData();
                fd.append('ajax', 'save_email');
                fd.append('id', '');
                fd.append('title', document.getElementById('templateName').value);
                fd.append('category', document.getElementById('templateCategory').value);
                fd.append('subject', document.getElementById('emailSubject').value);
                fd.append('content', quillAdd.root.innerHTML);

                fetch(location.href, { method: 'POST', body: fd })
                    .then(r => r.json())
                    .then(r => r.success ? location.reload() : alert(r.message));
            });

        /* ===== OPEN EDIT EMAIL ===== */
        document.querySelectorAll('.editBtn').forEach(btn => {
            btn.addEventListener('click', function () {

                document.getElementById('emailTemplateId').value = this.dataset.id;
                document.getElementById('editTemplateName').value = this.dataset.title;
                document.getElementById('editTemplateCategory').value = this.dataset.category;
                document.getElementById('editEmailSubject').value = this.dataset.subject;
                quillEdit.root.innerHTML = this.dataset.content;

                new bootstrap.Modal(document.getElementById('editEmailTemplate')).show();
            });
        });

        /* ===== UPDATE EMAIL ===== */
        document.querySelector('#editEmailTemplate .btn-warning')
            .addEventListener('click', function () {

                const fd = new FormData();
                fd.append('ajax', 'save_email');
                fd.append('id', document.getElementById('emailTemplateId').value);
                fd.append('title', document.getElementById('editTemplateName').value);
                fd.append('category', document.getElementById('editTemplateCategory').value);
                fd.append('subject', document.getElementById('editEmailSubject').value);
                fd.append('content', quillEdit.root.innerHTML);

                fetch(location.href, { method: 'POST', body: fd })
                    .then(r => r.json())
                    .then(r => r.success ? location.reload() : alert(r.message));
            });

    });
</script>

<script>
    function sendBulk(schedule = false) {

        const fd = new FormData();
        fd.append('ajax', schedule ? 'schedule_bulk' : 'send_bulk');
        fd.append('state', bulkState.value);
        fd.append('lga', bulkLga.value);
        fd.append('agent', bulkAgent.value);
        fd.append('service', bulkService.value);
        fd.append('channel', bulkChannel.value);
        fd.append('message', bulkMessage.value);

        fetch(location.href, { method: 'POST', body: fd })
            .then(r => r.json())
            .then(r => r.success ? location.reload() : alert(r.message));
    }

    sendNowBtn.onclick = () => sendBulk(false);
    scheduleBtn.onclick = () => sendBulk(true);
</script>



<script>
    document.addEventListener('DOMContentLoaded', function () {

        const channel = document.getElementById('bulkChannel');
        const template = document.getElementById('bulkTemplate');
        const message = document.getElementById('bulkMessage');

        function filterTemplates() {
            const type = channel.value;
            [...template.options].forEach(opt => {
                if (!opt.dataset.type) return;
                opt.hidden = opt.dataset.type !== type;
            });
            template.value = '';
            message.value = '';
        }

        channel.addEventListener('change', filterTemplates);

        template.addEventListener('change', function () {
            const opt = template.selectedOptions[0];
            message.value = opt?.dataset.content || '';
        });

        filterTemplates();
    });
</script>


<script>
    document.addEventListener('DOMContentLoaded', function () {

        /* ===== ADD SMS ===== */
        document.querySelector('#addSMSTemplate .btn-primary')
            .addEventListener('click', function () {

                const fd = new FormData();
                fd.append('ajax', 'save_sms');
                fd.append('id', '');
                fd.append('title', document.getElementById('smsTemplateName').value);
                fd.append('category', document.getElementById('smsTemplateCategory').value);
                fd.append('content', document.getElementById('smsTemplateBody').value);

                fetch(location.href, { method: 'POST', body: fd })
                    .then(r => r.json())
                    .then(r => r.success ? location.reload() : alert(r.message));
            });

        /* ===== EDIT SMS ===== */
        document.querySelectorAll('.editSmsBtn').forEach(btn => {
            btn.addEventListener('click', function () {

                document.getElementById('smsTemplateId').value = this.dataset.id;
                document.getElementById('smsTemplateName').value = this.dataset.title;
                document.getElementById('smsTemplateCategory').value = this.dataset.category;
                document.getElementById('smsTemplateBody').value = this.dataset.content;

                new bootstrap.Modal(document.getElementById('addSMSTemplate')).show();
            });
        });

    });
</script>

<script>
    document.addEventListener('DOMContentLoaded', function () {

        /* ===== EMAIL PREVIEW ===== */
        document.querySelectorAll('.previewBtn').forEach(btn => {
            btn.addEventListener('click', function () {

                const subject = this.dataset.subject || '(No Subject)';
                const content = this.dataset.content || '';

                document.getElementById('previewEmailSubject').innerText = subject;
                document.getElementById('previewEmailBody').innerHTML = content;

                new bootstrap.Modal(
                    document.getElementById('previewEmailModal')
                ).show();
            });
        });

        /* ===== SMS PREVIEW ===== */
        document.querySelectorAll('.previewSmsBtn').forEach(btn => {
            btn.addEventListener('click', function () {

                const content = this.dataset.content || '';
                document.getElementById('previewSMSBody').innerText = content;
                document.getElementById('smsCharCount').innerText = content.length;

                new bootstrap.Modal(
                    document.getElementById('previewSMSModal')
                ).show();
            });
        });

    });
</script>

<script>
    document.addEventListener('DOMContentLoaded', function () {

        const previewSampleData = {
            name: 'John Doe',
            email: 'john@example.com',
            booking_id: 'BK-10293',
            amount: '₦45,000',
            date: '2026-01-15',
            otp: '123456',
            state: 'Lagos',
            lga: 'Ikeja'
        };

        function applyPreviewVariables(text) {
            return text.replace(/{{\s*([\w]+)\s*}}/g, function (_, key) {
                return previewSampleData[key] ?? `{{${key}}}`;
            });
        }

        /* ===== EMAIL PREVIEW ===== */
        document.querySelectorAll('.previewBtn').forEach(btn => {
            btn.addEventListener('click', function () {

                const subject = applyPreviewVariables(
                    this.dataset.subject || '(No Subject)'
                );

                const content = applyPreviewVariables(
                    this.dataset.content || ''
                );

                document.getElementById('previewEmailSubject').innerText = subject;
                document.getElementById('previewEmailBody').innerHTML = content;

                new bootstrap.Modal(
                    document.getElementById('previewEmailModal')
                ).show();
            });
        });

        /* ===== SMS PREVIEW ===== */
        document.querySelectorAll('.previewSmsBtn').forEach(btn => {
            btn.addEventListener('click', function () {

                const content = applyPreviewVariables(
                    this.dataset.content || ''
                );

                document.getElementById('previewSMSBody').innerText = content;
                document.getElementById('smsCharCount').innerText = content.length;

                new bootstrap.Modal(
                    document.getElementById('previewSMSModal')
                ).show();
            });
        });

    });
</script>


<?php include "../../includes/footer.php"; ?>