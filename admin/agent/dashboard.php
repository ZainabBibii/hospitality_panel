<?php
require_once "../../config/auth.php";
requireRole(ROLE_AGENT);
require_once "../../config/db.php";

$agentId = $_SESSION['user_id'] ?? null;
if (!$agentId)
    die("Unauthorized");

$statusFilter = $_GET['status'] ?? '';
$categoryFilter = $_GET['category'] ?? '';
$lgaFilter = $_GET['lga'] ?? '';

$page = max(1, (int) ($_GET['page'] ?? 1));
$limit = 10;
$offset = ($page - 1) * $limit;

$where = "s.agent_id = ?";
$params = [$agentId];

if ($statusFilter !== '') {
    $where .= " AND s.status = ?";
    $params[] = $statusFilter;
}
if ($categoryFilter !== '') {
    $where .= " AND s.category_id = ?";
    $params[] = $categoryFilter;
}
if ($lgaFilter !== '') {
    $where .= " AND s.lga_id = ?";
    $params[] = $lgaFilter;
}

$countStmt = $db->prepare("
    SELECT COUNT(*)
    FROM services s
    WHERE $where
");
$countStmt->execute($params);
$totalRows = (int) $countStmt->fetchColumn();
$totalPages = ceil($totalRows / $limit);



if (isset($_GET['ajax']) && $_GET['ajax'] === 'business_detail') {
    requireRole(ROLE_AGENT);

    $id = (int) $_GET['id'];

    $stmt = $db->prepare("
        SELECT s.business_name, s.description, s.status, s.rating,
               sc.name category, l.name lga
        FROM services s
        LEFT JOIN service_categories sc ON sc.id = s.category_id
        LEFT JOIN lgas l ON l.id = s.lga_id
        WHERE s.id=? AND s.agent_id=?
    ");
    $stmt->execute([$id, $agentId]);
    echo json_encode($stmt->fetch(PDO::FETCH_ASSOC));
    exit;
}


// -------- Period Logic (same as admin) --------
$period = $_GET['period'] ?? 'monthly';
$fromDate = $_GET['from'] ?? null;
$toDate = $_GET['to'] ?? null;

switch ($period) {
    case 'weekly':
        $fromDate = date('Y-m-d', strtotime('monday this week'));
        $toDate = date('Y-m-d', strtotime('sunday this week'));
        break;
    case 'quarterly':
        $q = ceil(date('n') / 3);
        $fromDate = date('Y-' . (($q - 1) * 3 + 1) . '-01');
        $toDate = date('Y-m-t', strtotime($fromDate . ' +2 months'));
        break;
    case 'yearly':
        $fromDate = date('Y-01-01');
        $toDate = date('Y-12-31');
        break;
    case 'custom':
        $fromDate = $fromDate ?: date('Y-m-01');
        $toDate = $toDate ?: date('Y-m-t');
        break;
    default:
        $fromDate = date('Y-m-01');
        $toDate = date('Y-m-t');
}

// -------------------- AGENT PROFILE --------------------
$profileStmt = $db->prepare("
    SELECT 
        u.full_name, u.email, u.phone, u.status, u.last_login,
        l.name AS lga, s.name AS state
    FROM users u
    LEFT JOIN lgas l ON l.id = u.lga_id
    LEFT JOIN states s ON s.id = u.state_id
    WHERE u.id = ? AND u.role = 3
");
$profileStmt->execute([$agentId]);
$agent = $profileStmt->fetch(PDO::FETCH_ASSOC);


if (!$agent) {
    die('Agent profile not found');
}

// -------------------- AGENT PERFORMANCE --------------------
$statsStmt = $db->prepare("
    SELECT
        COUNT(*) AS assigned,

        SUM(CASE WHEN status='pending' THEN 1 ELSE 0 END) AS pending,

        SUM(CASE WHEN status='submitted' THEN 1 ELSE 0 END) AS submitted,

        SUM(CASE WHEN status='onboarded' THEN 1 ELSE 0 END) AS onboarded,

        SUM(CASE WHEN status='rejected' THEN 1 ELSE 0 END) AS rejected

    FROM services
    WHERE agent_id = ?
      AND created_at BETWEEN ? AND ?
");
$statsStmt->execute([$agentId, $fromDate, $toDate]);
$stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

$assigned = (int) $stats['assigned'];
$pending = (int) $stats['pending'];
$submitted = (int) $stats['submitted'];
$onboarded = (int) $stats['onboarded'];
$rejected = (int) $stats['rejected'];

$successRate = $assigned > 0
    ? round(($onboarded / $assigned) * 100)
    : 0;

$revenueStmt = $db->prepare("
    SELECT SUM(t.amount)
    FROM transactions t
    JOIN services s ON s.id = t.service_id
    WHERE s.agent_id = ?
      AND t.status = 'paid'
      AND t.created_at BETWEEN ? AND ?
");
$revenueStmt->execute([$agentId, $fromDate, $toDate]);
$agentRevenue = (float) $revenueStmt->fetchColumn();


function agentStatus($status)
{
    return $status == 1
        ? '<span class="status-badge status-active">Active</span>'
        : '<span class="status-badge status-inactive">Inactive</span>';
}

function timeAgo($dt)
{
    if (!$dt)
        return '-';
    $d = time() - strtotime($dt);
    if ($d < 3600)
        return floor($d / 60) . ' min ago';
    if ($d < 86400)
        return floor($d / 3600) . ' hrs ago';
    return floor($d / 86400) . ' days ago';
}

function statusBadge($s)
{
    return $s == 1
        ? '<span class="status-badge status-active">Active</span>'
        : '<span class="status-badge status-inactive">Inactive</span>';
}

// -------------------- AGENT ASSIGNED BUSINESSES --------------------

$assignedStmt = $db->prepare("
    SELECT
        s.id,
        s.business_name,
        sc.name AS category,
        l.name AS lga,
        s.status,
        s.rating,
        s.created_at,
        s.updated_at,

        (
            SELECT MAX(created_at)
            FROM rating_history_logs
            WHERE service_id = s.id
        ) AS last_activity

    FROM services s
    LEFT JOIN service_categories sc ON sc.id = s.category_id
    LEFT JOIN lgas l ON l.id = s.lga_id
    WHERE $where
    ORDER BY s.updated_at DESC
    LIMIT $limit OFFSET $offset
");
$assignedStmt->execute($params);
$assignedBusinesses = $assignedStmt->fetchAll(PDO::FETCH_ASSOC);


function classificationBadge($status)
{
    return match ($status) {

        'pending' =>
        '<span class="status-badge status-pending">Pending</span>',

        'submitted' =>
        '<span class="status-badge bg-info text-white">Submitted</span>',

        'onboarded' =>
        '<span class="status-badge status-active">Onboarded</span>',

        'rejected' =>
        '<span class="status-badge status-rejected">Rejected</span>',

        default =>
        '<span class="status-badge status-inactive">Unknown</span>',
    };
}


require_once "../../includes/header.php";
require_once "../../includes/agent-sidebar.php";
?>
<style>
    /* Period Selector Layout */
.period-selector{
    display:flex;
    flex-wrap:wrap;
    gap:10px;
    margin-bottom:20px;
}

/* Buttons */
.period-btn{
    display:inline-flex;
    align-items:center;
    justify-content:center;
    padding:8px 16px;
    border-radius:6px;
    font-size:14px;
    font-weight:500;
    text-decoration:none;
    border:1px solid #dee2e6;
    background:#fff;
    color:#333;
    transition:all .2s ease;
}

/* Active Button */
.period-btn.active{
    background:#0d6efd;
    color:#fff;
    border-color:#0d6efd;
}

/* Hover */
.period-btn:hover{
    background:#f8f9fa;
}

/* ================= MOBILE ================= */

@media (max-width:768px){

    .period-selector{
        gap:8px;
    }

    .period-btn{
        flex:1 1 calc(50% - 8px);
        text-align:center;
    }
}

@media (max-width:480px){

    .period-btn{
        flex:1 1 100%;
    }

}
</style>

<main class="app-main">
    <div class="container-fluid py-4">

        <!-- Page Header -->
        <div class="page-header">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h1 class="h2 fw-bold text-primary">My Profile & Performance</h1>
                    <p class="text-muted">Personal overview and activity summary</p>
                </div>
            </div>
        </div>

        <!-- Period Selector -->
        <div class="period-selector">
            <a href="?period=weekly" class="period-btn <?= $period == 'weekly' ? 'active' : '' ?>">
                Weekly
            </a>

            <a href="?period=monthly" class="period-btn <?= $period == 'monthly' ? 'active' : '' ?>">
                Monthly
            </a>

            <a href="?period=quarterly" class="period-btn <?= $period == 'quarterly' ? 'active' : '' ?>">
                Quarterly
            </a>

            <a href="?period=yearly" class="period-btn <?= $period == 'yearly' ? 'active' : '' ?>">
                Yearly
            </a>

            <a href="?period=custom" class="period-btn <?= $period == 'custom' ? 'active' : '' ?>">
                Custom Range
            </a>
        </div>

        <!-- Summary Cards -->
        <div class="row mb-4">
            <div class="col-md-2">
                <div class="card stats-card">
                    <div class="card-body">
                        <h5 class="text-muted">Assigned</h5>
                        <h2><?= $assigned ?></h2>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card stats-card">
                    <div class="card-body">
                        <h5 class="text-muted">Classified</h5>
                        <h2><?= $onboarded ?></h2>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card stats-card">
                    <div class="card-body">
                        <h5 class="text-muted">Pending</h5>
                        <h2><?= $pending ?></h2>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card stats-card">
                    <div class="card-body">
                        <h5 class="text-muted">Success Rate</h5>
                        <h2><?= $successRate ?>%</h2>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card stats-card">
                    <div class="card-body">
                        <h5 class="text-muted">Revenue</h5>
                        <h2>₦<?= number_format($agentRevenue) ?></h2>
                    </div>
                </div>
            </div>
        </div>

        <!-- Profile Info -->
        <div class="card">
                <h5 class="card-title">Profile Information</h5>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-4"><strong>Name:</strong> <?= htmlspecialchars($agent['full_name']) ?></div>
                    <div class="col-md-4"><strong>Email:</strong> <?= htmlspecialchars($agent['email']) ?></div>
                    <div class="col-md-4"><strong>Phone:</strong> <?= htmlspecialchars($agent['phone'] ?? '-') ?></div>
                    <div class="col-md-4 mt-2"><strong>LGA:</strong> <?= $agent['lga'] ?></div>
                    <div class="col-md-4 mt-2"><strong>State:</strong> <?= $agent['state'] ?></div>
                    <div class="col-md-4 mt-2"><strong>Status:</strong> <?= statusBadge($agent['status']) ?></div>
                    <div class="col-md-4 mt-2"><strong>Last Login:</strong> <?= timeAgo($agent['last_login']) ?></div>
                </div>
            </div>
        </div>

        <form method="get" class="row mb-3">
            <div class="col-md-3">
                <select name="status" class="form-select" onchange="this.form.submit()">
                    <option value="">All Status</option>
                    <option value="pending" <?= $statusFilter == 'pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="submitted" <?= $statusFilter == 'submitted' ? 'selected' : '' ?>>Submitted</option>
                    <option value="onboarded" <?= $statusFilter == 'onboarded' ? 'selected' : '' ?>>Onboarded</option>
                    <option value="rejected" <?= $statusFilter == 'rejected' ? 'selected' : '' ?>>Rejected</option>
                </select>
            </div>

            <div class="col-md-3">
                <select name="category" class="form-select" onchange="this.form.submit()">
                    <option value="">All Categories</option>
                    <?php
                    $cats = $db->query("SELECT id,name FROM service_categories WHERE status=1");
                    foreach ($cats as $c):
                        ?>
                        <option value="<?= $c['id'] ?>" <?= $categoryFilter == $c['id'] ? 'selected' : '' ?>>
                            <?= $c['name'] ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-3">
                <select name="lga" class="form-select" onchange="this.form.submit()">
                    <option value="">All LGAs</option>
                    <?php
                    $lgas = $db->prepare("SELECT id,name FROM lgas WHERE state_id=?");
                    $lgas->execute([$_SESSION['state_id']]);
                    foreach ($lgas as $l):
                        ?>
                        <option value="<?= $l['id'] ?>" <?= $lgaFilter == $l['id'] ? 'selected' : '' ?>>
                            <?= $l['name'] ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>

        <div class="card mt-4 p-4 ">
            <h5 class="card-title">Assigned & Classified Businesses</h5>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead>
                            <tr>
                                <th>Business ID</th>
                                <th>Business Name</th>
                                <th>Category</th>
                                <th>LGA</th>
                                <th>Status</th>
                                <th>Rating</th>
                                <th>Assigned Date</th>
                                <th>Last Update</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($assignedBusinesses): ?>
                                <?php foreach ($assignedBusinesses as $biz):

                                    // Check override first
                                    $overrideStmt = $db->prepare("
        SELECT new_rating 
        FROM rating_overrides
        WHERE service_id = ?
        ORDER BY created_at DESC
        LIMIT 1
    ");
                                    $overrideStmt->execute([$biz['id']]);
                                    $overrideRating = $overrideStmt->fetchColumn();

                                    $finalRating = $overrideRating !== false
                                        ? $overrideRating
                                        : $biz['rating'];

                                    // Progress = rating percentage out of 5
                                    $progress = $finalRating !== null
                                        ? round(($finalRating / 5) * 100)
                                        : 0;
                                    ?>
                                    <tr>
                                        <td>BUS-<?= str_pad($biz['id'], 3, '0', STR_PAD_LEFT) ?></td>
                                        <td><?= htmlspecialchars($biz['business_name']) ?></td>
                                        <td><?= $biz['category'] ?? '-' ?></td>
                                        <td><?= $biz['lga'] ?? '-' ?></td>
                                        <td><?= classificationBadge($biz['status']) ?></td>
                                        <td>
                                            <?= $finalRating !== null
                                                ? number_format($finalRating, 1) . ' ★'
                                                : '-' ?>
                                        </td>
                                        <td><?= $biz['last_activity'] ? date('d M Y', strtotime($biz['last_activity'])) : '-' ?>
                                        </td>
                                        <td>
                                            <div class="progress">
                                                <div class="progress-bar" style="width:<?= $progress ?>%">
                                                    <?= $progress ?>%
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <button class="btn btn-sm btn-primary" data-bs-toggle="modal"
                                                data-bs-target="#businessModal" onclick="openBusiness(<?= $biz['id'] ?>)">
                                                <i class="bi bi-eye"></i>
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="9" class="text-center text-muted">
                                        No records found
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                    <nav class="mt-3">
                        <ul class="pagination justify-content-end">
                            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                                <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                                    <a class="page-link"
                                        href="?page=<?= $i ?>&status=<?= $statusFilter ?>&category=<?= $categoryFilter ?>&lga=<?= $lgaFilter ?>">
                                        <?= $i ?>
                                    </a>
                                </li>
                            <?php endfor; ?>
                        </ul>
                    </nav>

                </div>
            </div>
        </div>
    </div>
</main>

<div class="modal fade" id="businessModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Business Details</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="businessModalBody">Loading…</div>
            <div class="modal-footer" id="businessModalFooter">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>


<style>
    :root {
        --amenaprimary: #0d5c63;
        --amenaprimary-light: #1a7a83;
        --amenaprimary-dark: #094147;
        --amenasecondary: #c9a96e;
        --amenalight: #f8f9fa;
        --amenadark: #1a2a2e;
        --admin-charges: #8B4513;
    }

    .status-rejected {
        background-color: #fee2e2;
        color: #991b1b;
    }

    body {
        background-color: #f8f9fa;
    }

    .container {
        margin-top: 40px;
    }

    .card {
        border-radius: 12px;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        border: none;
    }

    .btn-primary {
        background-color: var(--amenaprimary);
        border-color: var(--amenaprimary);
    }

    .btn-primary:hover {
        background-color: var(--amenaprimary-dark);
        border-color: var(--amenaprimary-dark);
    }

    .btn-outline-primary {
        color: var(--amenaprimary);
        border-color: var(--amenaprimary);
    }

    .btn-outline-primary:hover {
        background-color: var(--amenaprimary);
        border-color: var(--amenaprimary);
    }

    .table thead th {
        background-color: var(--amenaprimary);
        color: white;
        font-weight: 600;
    }

    .navbar {
        background-color: white;
        box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
    }

    .sidebar {
        background-color: var(--amenadark);
    }

    .sidebar .nav-link {
        color: rgba(255, 255, 255, 0.8);
    }

    .sidebar .nav-link:hover,
    .sidebar .nav-link.active {
        color: white;
        background-color: rgba(255, 255, 255, 0.1);
    }

    .status-badge {
        padding: 0.35em 0.65em;
        font-size: 0.75em;
        font-weight: 600;
        border-radius: 0.375rem;
    }

    .status-active {
        background-color: #d1fae5;
        color: #065f46;
    }

    .status-inactive {
        background-color: #e5e7eb;
        color: #374151;
    }

    .status-pending {
        background-color: #fef3cd;
        color: #856404;
    }

    .stats-card {
        border-left: 4px solid var(--amenaprimary);
    }

    .admin-charges-card {
        border-left: 4px solid var(--admin-charges);
    }

    .page-header {
        border-bottom: 1px solid #dee2e6;
        padding-bottom: 1rem;
        margin-bottom: 2rem;
    }

    .filter-card {
        background-color: white;
        border-radius: 8px;
        padding: 1.5rem;
        box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
    }

    .period-selector {
        display: flex;
        gap: 0.5rem;
        margin-bottom: 1.5rem;
    }

    .period-btn {
        flex: 1;
        padding: 0.75rem 1rem;
        border: 1px solid #dee2e6;
        background: white;
        color: #495057;
        border-radius: 0.375rem;
        cursor: pointer;
        transition: all 0.2s;
        text-align: center;
    }

    .period-btn.active {
        background-color: var(--amenaprimary);
        color: white;
        border-color: var(--amenaprimary);
    }

    .period-btn:hover:not(.active) {
        background-color: #f8f9fa;
    }

    .summary-card {
        background: linear-gradient(135deg, var(--amenaprimary), var(--amenaprimary-light));
        color: white;
        border-radius: 12px;
        padding: 1.5rem;
        margin-bottom: 1.5rem;
    }

    .admin-charges-summary {
        background: linear-gradient(135deg, var(--admin-charges), #A0522D);
        color: white;
        border-radius: 12px;
        padding: 1.5rem;
        margin-bottom: 1.5rem;
    }

    .summary-card h3,
    .admin-charges-summary h3 {
        margin: 0;
        font-size: 2rem;
        font-weight: 700;
    }

    .summary-card p,
    .admin-charges-summary p {
        margin: 0;
        opacity: 0.9;
    }

    .chart-container {
        background: #f8f9fa;
        border-radius: 8px;
        padding: 1rem;
        margin-bottom: 1.5rem;
        height: 300px;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .date-range-picker {
        display: flex;
        gap: 1rem;
        align-items: end;
    }

    .date-range-picker .form-group {
        flex: 1;
    }

    .amount-cell {
        font-weight: 600;
        color: var(--amenaprimary);
    }

    .admin-charges-cell {
        font-weight: 600;
        color: var(--admin-charges);
    }

    .trend-up {
        color: #10b981;
    }

    .trend-down {
        color: #ef4444;
    }

    .revenue-breakdown {
        background: #f8f9fa;
        border-radius: 8px;
        padding: 1rem;
        margin-bottom: 1.5rem;
    }

    .breakdown-item {
        display: flex;
        justify-content: space-between;
        padding: 0.5rem 0;
        border-bottom: 1px solid #e9ecef;
    }

    .breakdown-item:last-child {
        border-bottom: none;
    }

    .breakdown-label {
        font-weight: 500;
    }

    .breakdown-value {
        font-weight: 600;
    }

    .admin-percentage-badge {
        background-color: var(--admin-charges);
        color: white;
        padding: 0.25rem 0.5rem;
        border-radius: 0.25rem;
        font-size: 0.75rem;
        font-weight: 600;
    }

    .report-tabs .nav-link.active {
        color: var(--amenaprimary);
        font-weight: 600;
        border-bottom: 3px solid var(--amenaprimary);
    }
</style>

<script>
    function openBusiness(id) {
        const body = document.getElementById('businessModalBody');
        body.innerHTML = 'Loading…';

        fetch(`<?= basename(__FILE__) ?>?ajax=business_detail&id=${id}`)
            .then(res => res.json())
            .then(data => {
                if (!data) {
                    body.innerHTML = '<div class="text-danger">Business not found</div>';
                    return;
                }

                body.innerHTML = `
                <div class="row">
                    <div class="col-md-6"><strong>Name:</strong> ${data.business_name}</div>
                    <div class="col-md-6"><strong>Status:</strong> ${data.status}</div>

                    <div class="col-md-6 mt-2"><strong>Category:</strong> ${data.category ?? '-'}</div>
                    <div class="col-md-6 mt-2"><strong>LGA:</strong> ${data.lga ?? '-'}</div>

                    <div class="col-md-6 mt-2"><strong>Rating:</strong> ${data.rating ?? '-'}</div>

                    <div class="col-md-12 mt-3">
                        <strong>Description:</strong>
                        <p class="text-muted">${data.description ?? 'No description available'}</p>
                    </div>
                </div>
            `;
            })
            .catch(() => {
                body.innerHTML = '<div class="text-danger">Failed to load details</div>';
            });
    }
</script>


<?php include_once "../../includes/footer.php"; ?>