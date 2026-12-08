<?php
$page_title = "Notifications Management";
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";
require_once "../../admin/helpers/mailer.php";

/* =====================================================
   FETCH DATA
===================================================== */
$templates = $db->query("
    SELECT * FROM notification_templates
    ORDER BY category, type, created_at DESC
")->fetchAll(PDO::FETCH_ASSOC);

$templateCount = count($templates);
$activeCount = count(array_filter($templates, fn($t) => $t['status'] == 1));
$sentCount = $db->query("SELECT COUNT(*) FROM notification_logs WHERE status='sent'")->fetchColumn();
$deliveryRate = $sentCount > 0 ? round(($sentCount / max(1, $sentCount)) * 100, 1) : 0;

/* =====================================================
   HANDLE ADD / EDIT TEMPLATE
===================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_template'])) {

    $type = $_POST['type'];
    $title = trim($_POST['title']);
    $category = $_POST['category'];
    $subject = $type === 'email' ? trim($_POST['subject']) : null;
    $content = trim($_POST['content']);
    $status = 1;

    if ($title && $category && $content) {
        $stmt = $db->prepare("
            INSERT INTO notification_templates
            (category, type, title, subject, content, status, created_at, updated_at)
            VALUES (?,?,?,?,?,1,NOW(),NOW())
        ");
        $stmt->execute([
            $category,
            $type,
            $title,
            $subject,
            $content
        ]);
    }

    header("Location: notifications.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_template'])) {

    $stmt = $db->prepare("
        UPDATE notification_templates
        SET category=?, type=?, title=?, subject=?, content=?, status=?, updated_at=NOW()
        WHERE id=?
    ");
    $stmt->execute([
        $_POST['category'],
        $_POST['type'],
        $_POST['title'],
        $_POST['subject'] ?: null,
        $_POST['content'],
        $_POST['status'],
        $_POST['template_id']
    ]);

    header("Location: notifications.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_bulk'])) {

    $channel = $_POST['channel'] ?? 'email';
    $message = trim($_POST['message'] ?? '');

    if ($channel === 'email' && $message !== '') {

        /* GET USERS */
        $users = $db->query("
            SELECT id, email, full_name
            FROM users
            WHERE email IS NOT NULL
            AND status = 1
        ")->fetchAll(PDO::FETCH_ASSOC);

        $sent = 0;
        $failed = 0;

        foreach ($users as $user) {

            $subject = "System Notification";

            $variables = [
                "OWNER_NAME" => $user['full_name']
            ];

            $content = parseTemplateVariables($message, $variables);

            $result = sendEmail(
                $user['email'],
                $subject,
                $content
            );

            if ($result) {

                $sent++;

                /* SAVE LOG PER USER */
                $stmt = $db->prepare("
                    INSERT INTO notification_logs
                    (user_id, template_id, state_id, lga_id, role_id, channel, message, status, created_at)
                    VALUES (?, NULL, NULL, NULL, NULL, ?, ?, 'sent', NOW())
                ");

                $stmt->execute([
                    $user['id'],
                    $channel,
                    $message
                ]);

            } else {

                $failed++;

                $stmt = $db->prepare("
                    INSERT INTO notification_logs
                    (user_id, template_id, state_id, lga_id, role_id, channel, message, status, created_at)
                    VALUES (?, NULL, NULL, NULL, NULL, ?, ?, 'failed', NOW())
                ");

                $stmt->execute([
                    $user['id'],
                    $channel,
                    $message
                ]);
            }
        }
    }

    header("Location: notifications.php#bulk");
    exit;
}

/* =====================================================
   BULK TAB DATA
===================================================== */

// STATES
$states = $db->query("
    SELECT id, name 
    FROM states 
    ORDER BY name
")->fetchAll(PDO::FETCH_ASSOC);

// LGAs
$lgas = $db->query("
    SELECT id, name, state_id 
    FROM lgas 
    ORDER BY name
")->fetchAll(PDO::FETCH_ASSOC);

// AGENTS (users table)
$agents = $db->query("
    SELECT id, full_name
    FROM users
    WHERE role = 3 AND status = 1
    ORDER BY full_name
")->fetchAll(PDO::FETCH_ASSOC);

// SERVICES
$services = $db->query("
    SELECT id, business_name
    FROM services
    WHERE status = 'approved'
    ORDER BY business_name
")->fetchAll(PDO::FETCH_ASSOC);


$serviceTypes = $db->query("
    SELECT id, name
    FROM service_categories
    WHERE status = 1
    ORDER BY name
")->fetchAll(PDO::FETCH_ASSOC);

$categories = $db->query("
    SELECT DISTINCT LOWER(category) as category 
    FROM notification_templates
    ORDER BY category
")->fetchAll(PDO::FETCH_ASSOC);


// ACTIVE TEMPLATES ONLY
$bulkTemplates = $db->query("
    SELECT id, title, content, type
    FROM notification_templates
    WHERE status = 1
    ORDER BY title
")->fetchAll(PDO::FETCH_ASSOC);

$where = [];
$params = [];

/* FILTER: CHANNEL */
if (!empty($_GET['f_channel'])) {
    $where[] = 'nl.channel = ?';
    $params[] = $_GET['f_channel'];
}

/* FILTER: STATUS */
if (!empty($_GET['f_status'])) {
    $where[] = 'nl.status = ?';
    $params[] = $_GET['f_status'];
}

/* FILTER: DATE FROM */
if (!empty($_GET['f_from'])) {
    $where[] = 'DATE(nl.created_at) >= ?';
    $params[] = $_GET['f_from'];
}

/* FILTER: DATE TO */
if (!empty($_GET['f_to'])) {
    $where[] = 'DATE(nl.created_at) <= ?';
    $params[] = $_GET['f_to'];
}

$whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $db->prepare("
    SELECT
        nl.id,
        nl.channel,
        nl.status,
        nl.created_at,

        CONCAT(
            IF(st.name IS NULL, 'All States', st.name),
            ' / ',
            IF(lg.name IS NULL, 'All LGAs', lg.name),
            ' / ',
            IF(r.name IS NULL, 'All Users', r.name)
        ) AS audience,

        COUNT(u.id) AS recipients

    FROM notification_logs nl
    LEFT JOIN states st ON st.id = nl.state_id
    LEFT JOIN lgas lg ON lg.id = nl.lga_id
    LEFT JOIN roles r ON r.id = nl.role_id

    LEFT JOIN users u
        ON (nl.state_id IS NULL OR u.state_id = nl.state_id)
       AND (nl.lga_id IS NULL OR u.lga_id = nl.lga_id)
       AND (nl.role_id IS NULL OR u.role = nl.role_id)

    $whereSQL
    GROUP BY nl.id
    ORDER BY nl.created_at DESC
");

$stmt->execute($params);
$history = $stmt->fetchAll(PDO::FETCH_ASSOC);



/* =========================
   CURRENT PERIOD (THIS MONTH)
========================= */
$totalTemplates = $db->query("
    SELECT COUNT(*) FROM notification_templates
")->fetchColumn();

$activeTemplates = $db->query("
    SELECT COUNT(*) FROM notification_templates WHERE status = 1
")->fetchColumn();

$sentNow = $db->query("
    SELECT COUNT(*) FROM notification_logs
")->fetchColumn();

/* =========================
   LAST MONTH RANGE
========================= */
$lastMonthStart = date('Y-m-01', strtotime('-1 month'));
$lastMonthEnd = date('Y-m-t', strtotime('-1 month'));

$totalLast = $db->prepare("
    SELECT COUNT(*) FROM notification_templates
    WHERE created_at BETWEEN ? AND ?
");
$totalLast->execute([$lastMonthStart, $lastMonthEnd]);
$totalLast = $totalLast->fetchColumn();

$activeLast = $db->prepare("
    SELECT COUNT(*) FROM notification_templates
    WHERE status = 1 AND created_at BETWEEN ? AND ?
");
$activeLast->execute([$lastMonthStart, $lastMonthEnd]);
$activeLast = $activeLast->fetchColumn();

$sentLast = $db->prepare("
    SELECT COUNT(*) FROM notification_logs
    WHERE created_at BETWEEN ? AND ?
");
$sentLast->execute([$lastMonthStart, $lastMonthEnd]);
$sentLast = $sentLast->fetchColumn();

/* =========================
   DELIVERY RATE
========================= */
$failed = $db->query("
    SELECT COUNT(*) FROM notification_logs WHERE status='failed'
")->fetchColumn();

$deliveryRate = $sentNow > 0
    ? round((($sentNow - $failed) / $sentNow) * 100, 1)
    : 0;

/* =========================
   PERCENTAGE CALCULATOR
========================= */
function percentChange($current, $previous)
{
    if ($previous == 0)
        return 100;
    return round((($current - $previous) / $previous) * 100, 1);
}

$totalChange = percentChange($totalTemplates, $totalLast);
$activeChange = percentChange($activeTemplates, $activeLast);
$sentChange = percentChange($sentNow, $sentLast);

function e($value)
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";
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
    
    /* STATS GRID */
.notification-stats{
    display:grid;
    grid-template-columns:repeat(4,1fr);
    gap:16px;
}

/* STAT CARD */
.stat-card{
    background:#fff;
    border-radius:10px;
    padding:20px;
    box-shadow:0 2px 10px rgba(0,0,0,0.05);
    width:100%;
}

/* VALUE */
.stat-card .value{
    font-size:28px;
    font-weight:700;
    margin:8px 0;
}

/* TREND */
.trend{
    font-size:13px;
}

/* ================= RESPONSIVE ================= */

/* Tablets */
@media (max-width:992px){
    .notification-stats{
        grid-template-columns:repeat(2,1fr);
    }
}

/* Mobile */
@media (max-width:576px){
    .notification-stats{
        grid-template-columns:1fr;
    }

    .stat-card{
        padding:16px;
    }

    .stat-card .value{
        font-size:24px;
    }
}
</style>

<main class="app-main">

    <!-- ================= HEADER ================= -->
    <div class="app-content-header">
        <div class="container-fluid">
            <div class="row">
                <div class="col-sm-6">
                    <h3 class="mb-0">Notifications Management</h3>
                    <p class="mb-0 opacity-75">Manage email and SMS templates and send bulk notifications</p>
                </div>
                <div class="col-sm-6 text-sm-end">
                    <div class="btn-group">
                        <a href="notifications-export.php" class="btn btn-light">
                            <i class="bi bi-download me-1"></i> Export
                        </a>
                        <button class="btn btn-light" data-bs-toggle="modal" data-bs-target="#filterModal">
                            <i class="bi bi-filter me-1"></i> Filter
                        </button>

                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="app-content">
        <div class="container-fluid">

            <!-- ================= STATS ================= -->
            <!-- Notification Stats -->
            <div class="notification-stats">

                <div class="stat-card">
                    <h5>Total Templates</h5>
                    <p class="value"><?= $totalTemplates ?></p>
                    <div class="trend <?= $totalChange >= 0 ? 'up' : 'down' ?>">
                        <i class="bi bi-arrow-<?= $totalChange >= 0 ? 'up' : 'down' ?>"></i>
                        <?= abs($totalChange) ?>% from last month
                    </div>
                </div>

                <div class="stat-card">
                    <h5>Active Templates</h5>
                    <p class="value"><?= $activeTemplates ?></p>
                    <div class="trend <?= $activeChange >= 0 ? 'up' : 'down' ?>">
                        <i class="bi bi-arrow-<?= $activeChange >= 0 ? 'up' : 'down' ?>"></i>
                        <?= abs($activeChange) ?>% from last month
                    </div>
                </div>

                <div class="stat-card">
                    <h5>Notifications Sent</h5>
                    <p class="value"><?= number_format($sentNow) ?></p>
                    <div class="trend <?= $sentChange >= 0 ? 'up' : 'down' ?>">
                        <i class="bi bi-arrow-<?= $sentChange >= 0 ? 'up' : 'down' ?>"></i>
                        <?= abs($sentChange) ?>% from last month
                    </div>
                </div>

                <div class="stat-card">
                    <h5>Delivery Rate</h5>
                    <p class="value"><?= $deliveryRate ?>%</p>
                    <div class="trend <?= $deliveryRate >= 95 ? 'up' : 'down' ?>">
                        <i class="bi bi-arrow-<?= $deliveryRate >= 95 ? 'up' : 'down' ?>"></i>
                        <?= $deliveryRate >= 95 ? 'Stable' : 'Dropped' ?> from last month
                    </div>
                </div>

            </div>


            <!-- ================= TABS ================= -->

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
                                <div class="card-body table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>Name</th>
                                                <th>Category</th>
                                                <th>Last Edited</th>
                                                <th>Status</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($templates as $t):
                                                if ($t['type'] !== 'email')
                                                    continue;

                                                // Prefer updated_at, fallback to created_at
                                                $lastEdited = !empty($t['updated_at'])
                                                    ? $t['updated_at']
                                                    : $t['created_at'];
                                                ?>
                                                <tr>
                                                    <td><?= htmlspecialchars($t['title']) ?></td>

                                                    <td><?= ucfirst($t['category']) ?></td>

                                                    <td>
                                                        <?= date('Y-m-d', strtotime($lastEdited)) ?>
                                                    </td>

                                                    <td>
                                                        <span
                                                            class="badge <?= $t['status'] ? 'bg-success' : 'bg-secondary' ?>">
                                                            <?= $t['status'] ? 'Active' : 'Inactive' ?>
                                                        </span>
                                                    </td>

                                                    <td class="template-actions">
                                                        <button class="btn btn-sm btn-outline-primary editBtn"
                                                            data-id="<?= $t['id'] ?>" data-category="<?= $t['category'] ?>"
                                                            data-type="<?= $t['type'] ?>"
                                                            data-title="<?= htmlspecialchars($t['title']) ?>"
                                                            data-subject="<?= htmlspecialchars($t['subject'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                            data-content="<?= htmlspecialchars($t['content'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                            data-status="<?= $t['status'] ?>" data-bs-toggle="modal"
                                                            data-bs-target="#templateModal">
                                                            <i class="bi bi-pencil"></i> Edit
                                                        </button>

                                                        <button class="btn btn-sm btn-outline-secondary previewBtn"
                                                            data-type="email"
                                                            data-title="<?= htmlspecialchars($t['title']) ?>"
                                                            data-category="<?= ucfirst($t['category']) ?>"
                                                            data-subject="<?= htmlspecialchars($t['subject'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                            data-content="<?= htmlspecialchars($t['content'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                            data-bs-toggle="modal" data-bs-target="#previewTemplateModal">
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

                        <!-- ================= SMS TABLE ================= -->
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
                                                <?php foreach ($templates as $t):
                                                    if ($t['type'] !== 'sms')
                                                        continue;

                                                    // Prefer updated_at, fallback to created_at
                                                    $lastEdited = !empty($t['updated_at'])
                                                        ? $t['updated_at']
                                                        : $t['created_at'];
                                                    ?>
                                                    <tr>
                                                        <td><?= htmlspecialchars($t['title']) ?></td>

                                                        <td><?= ucfirst($t['category']) ?></td>

                                                        <td>
                                                            <?= date('Y-m-d', strtotime($lastEdited)) ?>
                                                        </td>

                                                        <td>
                                                            <span
                                                                class="badge <?= $t['status'] ? 'bg-success' : 'bg-secondary' ?>">
                                                                <?= $t['status'] ? 'Active' : 'Inactive' ?>
                                                            </span>
                                                        </td>

                                                        <td class="template-actions">
                                                            <button class="btn btn-sm btn-outline-primary editBtn"
                                                                data-id="<?= $t['id'] ?>"
                                                                data-category="<?= $t['category'] ?>"
                                                                data-type="<?= $t['type'] ?>"
                                                                data-title="<?= htmlspecialchars($t['title']) ?>"
                                                                data-subject="<?= htmlspecialchars($t['subject'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                                data-content="<?= htmlspecialchars($t['content']) ?>"
                                                                data-status="<?= $t['status'] ?>" data-bs-toggle="modal"
                                                                data-bs-target="#templateModal">
                                                                <i class="bi bi-pencil"></i> Edit
                                                            </button>

                                                            <button class="btn btn-sm btn-outline-secondary previewBtn"
                                                                data-type="sms"
                                                                data-title="<?= htmlspecialchars($t['title']) ?>"
                                                                data-category="<?= ucfirst($t['category']) ?>"
                                                                data-content="<?= htmlspecialchars($t['content']) ?>"
                                                                data-bs-toggle="modal"
                                                                data-bs-target="#previewTemplateModal">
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

                                    <!-- STATE -->
                                    <div class="col-md-3">
                                        <label class="form-label">State</label>
                                        <select class="form-select" id="stateSelect" name="state">
                                            <option value="">All States</option>
                                            <?php foreach ($states as $s): ?>
                                                <option value="<?= $s['id'] ?>">
                                                    <?= e($s['name']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <!-- LGA -->
                                    <div class="col-md-3">
                                        <label class="form-label">LGA</label>
                                        <select class="form-select" id="lgaSelect" name="lga">
                                            <option value="">All LGAs</option>
                                        </select>
                                    </div>

                                    <!-- AGENT -->
                                    <div class="col-md-3">
                                        <label class="form-label">Agent</label>
                                        <select class="form-select" name="agent">
                                            <option value="">All Agents</option>
                                            <?php foreach ($agents as $a): ?>
                                                <option value="<?= $a['id'] ?>">
                                                    <?= e($a['full_name']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <!-- SERVICE TYPE -->
                                    <div class="col-md-3">
                                        <label class="form-label">Service Type</label>
                                        <select class="form-select" name="service_type">
                                            <option value="">All Services</option>
                                            <?php foreach ($serviceTypes as $st): ?>
                                                <option value="<?= $st['id'] ?>">
                                                    <?= e($st['name']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                </form>
                            </div>

                            <form method="POST">
                                <!-- CHANNEL -->
                                <div class="mb-4">
                                    <label class="form-label">Channel</label>
                                    <select class="form-select" id="channelSelect" name="channel">
                                        <option value="email">Email</option>
                                        <option value="sms">SMS</option>
                                    </select>
                                </div>

                                <!-- MESSAGE -->
                                <div class="mb-4">
                                    <label class="form-label">Message Template</label>
                                    <select class="form-select mb-3" id="templateSelect">
                                        <option value="">Select a template...</option>
                                        <?php foreach ($bulkTemplates as $t): ?>
                                            <option value="<?= $t['id'] ?>" data-type="<?= $t['type'] ?>"
                                                data-content="<?= e($t['content']) ?>">
                                                <?= e($t['title']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>

                                    <label class="form-label">Message Content</label>
                                    <textarea class="form-control" rows="4" id="bulkMessage" name="message"
                                        placeholder="Type or select a template..."></textarea>
                                </div>

                                <!-- ACTIONS -->
                                <div class="mb-4">
                                   <button class="btn btn-success" name="send_bulk">
                                        <i class="bi bi-send me-1"></i> Send Now
                                    </button>
                                    <button class="btn btn-outline-primary ms-2">
                                        <i class="bi bi-clock me-1"></i> Schedule
                                    </button>
                                </div>

                            </form>
                            <!-- HISTORY -->
                            <h6 class="mt-4 mb-3">Notification History</h6>

                            <div class="table-responsive">
                                <table class="table table-bordered">
                                    <thead>
                                        <tr>
                                            <th>Date</th>
                                            <th>Channel</th>
                                            <th>Audience</th>
                                            <th>Status</th>
                                            <th>Recipients</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if ($history):
                                            foreach ($history as $h): ?>
                                                <tr>
                                                    <td><?= date('Y-m-d', strtotime($h['created_at'])) ?></td>
                                                    <td><?= strtoupper($h['channel']) ?></td>
                                                    <td><?= e($h['audience']) ?></td>
                                                    <td>
                                                        <span
                                                            class="badge <?= $h['status'] == 'sent' ? 'bg-success' : 'bg-warning' ?>">
                                                            <?= ucfirst($h['status']) ?>
                                                        </span>
                                                    </td>
                                                    <td><?= (int) $h['recipients'] ?></td>
                                                </tr>
                                            <?php endforeach; else: ?>
                                            <tr>
                                                <td colspan="5" class="text-center text-muted">No history yet</td>
                                            </tr>
                                        <?php endif; ?>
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

<div class="modal fade" id="filterModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="GET" class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title">Filter Notifications</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">

                <!-- CHANNEL -->
                <div class="mb-3">
                    <label class="form-label">Channel</label>
                    <select name="f_channel" class="form-select">
                        <option value="">All</option>
                        <option value="email">Email</option>
                        <option value="sms">SMS</option>
                    </select>
                </div>

                <!-- STATUS -->
                <div class="mb-3">
                    <label class="form-label">Status</label>
                    <select name="f_status" class="form-select">
                        <option value="">All</option>
                        <option value="sent">Sent</option>
                        <option value="pending">Pending</option>
                        <option value="failed">Failed</option>
                    </select>
                </div>

                <!-- DATE RANGE -->
                <div class="row g-2">
                    <div class="col-md-6">
                        <label class="form-label">From</label>
                        <input type="date" name="f_from" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">To</label>
                        <input type="date" name="f_to" class="form-control">
                    </div>
                </div>

            </div>

            <div class="modal-footer">
                <a href="notifications.php#bulk" class="btn btn-outline-secondary">
                    Reset
                </a>
                <button class="btn btn-primary">
                    Apply Filter
                </button>
            </div>

        </form>
    </div>
</div>

<!-- ================= TEMPLATE MODAL ================= -->
<div class="modal fade" id="templateModal">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="template_id" id="template_id">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">Template</h5>
                    <button class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">

                   <select name="category" id="category" class="form-select" required>
    <option value="">Choose Category</option>

    <?php foreach ($categories as $c): ?>
        <option value="<?= $c['category'] ?>">
            <?= ucfirst($c['category']) ?>
        </option>
    <?php endforeach; ?>

</select>

                    <select name="type" id="type" class="form-select mb-2">
                        <option value="email">Email</option>
                        <option value="sms">SMS</option>
                    </select>

                    <input name="title" id="title" class="form-control mb-2" placeholder="Template Name" required>
                    <input name="subject" id="subject" class="form-control mb-2" placeholder="Email Subject">
                    <textarea name="content" id="content" rows="5" class="form-control mb-2" required></textarea>

                    <select name="status" id="status" class="form-select">
                        <option value="1">Active</option>
                        <option value="0">Inactive</option>
                    </select>

                </div>
                <div class="modal-footer">
                    <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button class="btn btn-primary" name="update_template">Update</button>

                </div>
            </form>
        </div>
    </div>
</div>

<!-- ================= TEMPLATE PREVIEW MODAL ================= -->
<div class="modal fade" id="previewTemplateModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">

            <div class="modal-header bg-light">
                <div>
                    <h5 class="modal-title" id="previewTitle">Template Preview</h5>
                    <small class="text-muted" id="previewCategory"></small>
                </div>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">

                <!-- EMAIL SUBJECT -->
                <div id="previewSubjectWrapper" class="mb-3">
                    <label class="form-label fw-semibold">Subject</label>
                    <div class="border rounded p-2 bg-light" id="previewSubject"></div>
                </div>

                <!-- MESSAGE BODY -->
                <div>
                    <label class="form-label fw-semibold">Message</label>
                    <div class="border rounded p-3" id="previewContent" style="min-height:120px"></div>
                </div>

            </div>

            <div class="modal-footer bg-light">
                <button class="btn btn-secondary" data-bs-dismiss="modal">
                    <i class="bi bi-x-circle me-1"></i> Close
                </button>
            </div>

        </div>
    </div>
</div>

<!-- ================= ADD EMAIL TEMPLATE MODAL ================= -->
<div class="modal fade" id="addEmailTemplate" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content">

            <input type="hidden" name="add_template" value="1">
            <input type="hidden" name="type" value="email">

            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">
                    <i class="bi bi-envelope-plus me-2"></i>Add Email Template
                </h5>
                <button class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">

                <div class="mb-3">
                    <label class="form-label fw-semibold">Template Name *</label>
                    <input type="text" name="title" class="form-control" required>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold">Category *</label>
                    <select name="category" class="form-select" required>
    <option value="">Choose Category</option>

    <?php foreach ($categories as $c): ?>
        <option value="<?= $c['category'] ?>">
            <?= ucfirst($c['category']) ?>
        </option>
    <?php endforeach; ?>

</select>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold">Email Subject *</label>
                    <input type="text" name="subject" class="form-control" required>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold">Email Body *</label>
                    <textarea name="content" class="form-control" rows="6" required></textarea>
                </div>

            </div>

            <div class="modal-footer bg-light">
                <button class="btn btn-secondary" data-bs-dismiss="modal">
                    <i class="bi bi-x-circle me-1"></i>Cancel
                </button>
                <button class="btn btn-primary">
                    <i class="bi bi-check-circle me-1"></i>Save Template
                </button>
            </div>

        </form>
    </div>
</div>

<!-- ================= ADD SMS TEMPLATE MODAL ================= -->
<div class="modal fade" id="addSMSTemplate" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">

            <input type="hidden" name="add_template" value="1">
            <input type="hidden" name="type" value="sms">

            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="bi bi-chat-dots me-2"></i>Add SMS Template
                </h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">

                <div class="mb-3">
                    <label class="form-label">Template Name *</label>
                    <input type="text" name="title" class="form-control" required>
                </div>

                <div class="mb-3">
                    <label class="form-label">Category *</label>
                    <select name="category" class="form-select" required>
                        <option value="classification">Classification</option>
                        <option value="onboarding">Onboarding</option>
                        <option value="booking">Booking</option>
                        <option value="payments">Payments</option>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label">SMS Body *</label>
                    <textarea name="content" class="form-control" rows="3" maxlength="160" required></textarea>
                    <small class="text-muted">160 characters max</small>
                </div>

            </div>

            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary">Save</button>
            </div>

        </form>
    </div>
</div>


<script>
    document.querySelectorAll('.editBtn').forEach(btn => {
        btn.onclick = () => {
            template_id.value = btn.dataset.id;
            category.value = btn.dataset.category;
            type.value = btn.dataset.type;
            title.value = btn.dataset.title;
            subject.value = btn.dataset.subject || '';
            content.value = btn.dataset.content;
            status.value = btn.dataset.status;
        };
    });
</script>

<script>
    document.querySelectorAll('.previewBtn').forEach(btn => {
        btn.addEventListener('click', () => {

            const type = btn.dataset.type;
            const title = btn.dataset.title;
            const category = btn.dataset.category;
            const subject = btn.dataset.subject || '';
            const content = btn.dataset.content;

            document.getElementById('previewTitle').innerText = title;
            document.getElementById('previewCategory').innerText = category;

            const subjectBox = document.getElementById('previewSubjectWrapper');
            const subjectVal = document.getElementById('previewSubject');
            const contentBox = document.getElementById('previewContent');

            if (type === 'email') {
                subjectBox.classList.remove('d-none');
                subjectVal.innerText = subject;
                contentBox.innerHTML = content; // render HTML email
            } else {
                subjectBox.classList.add('d-none');
                contentBox.innerText = content; // plain SMS
            }
        });
    });
</script>

<script>
    document.addEventListener('DOMContentLoaded', () => {

        /* ================= STATE → LGA ================= */
        const stateSelect = document.getElementById('stateSelect');
        const lgaSelect = document.getElementById('lgaSelect');
        const templateSel = document.getElementById('templateSelect');
        const bulkMsg = document.getElementById('bulkMessage');

        if (stateSelect && lgaSelect) {
            const lgas = <?= json_encode($lgas ?? []) ?>;

            stateSelect.addEventListener('change', e => {
                lgaSelect.innerHTML = '<option value="">All LGAs</option>';

                lgas.forEach(lga => {
                    if (String(lga.state_id) === String(e.target.value)) {
                        const opt = document.createElement('option');
                        opt.value = lga.id;
                        opt.textContent = lga.name;
                        lgaSelect.appendChild(opt);
                    }
                });
            });
        }

        /* ================= TEMPLATE → MESSAGE ================= */
        if (templateSel && bulkMsg) {
            templateSel.addEventListener('change', e => {
                const opt = e.target.selectedOptions[0];
                if (!opt) return;
                bulkMsg.value = opt.dataset.content || '';
            });
        }

    });
</script>


<?php include "../../includes/footer.php"; ?>