<?php
$page_title = "Rating Reports & Analytics";

require_once "../../config/auth.php";
requireRole(ROLE_STATEADMIN);
require_once "../../config/db.php";
$agentsOrder = sort_order(['id' => 'u.id', 'name' => 'u.full_name', 'lga' => 'lga', 'assigned' => 'businesses_assigned', 'classified' => 'businesses_classified', 'activity' => 'u.last_login', 'status' => 'u.status'], '-assigned', 'asort');
$paymentsOrder = sort_order(['id' => 't.id', 'business' => 's.business_name', 'type' => 'category', 'amount' => 'gross_amount', 'due' => 's.next_payment_date', 'paid' => 't.created_at', 'status' => 't.status'], '-paid', 'psort');
$businessOrder = sort_order(['id' => 's.id', 'name' => 's.business_name', 'type' => 'category', 'lga' => 'lga', 'status' => 's.status', 'rating' => 's.rating', 'date' => 's.created_at', 'payment' => 'last_payment'], '-date', 'bsort');

require_once  '../../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;


$stateId = $_SESSION['state_id'] ?? null;
if (!$stateId)
    die("State not assigned");

// -------------------- PERIOD & DATE RANGE --------------------
$period = $_GET['period'] ?? 'monthly';

$fromDate = $_GET['from'] ?? null;
$toDate = $_GET['to'] ?? null;

switch ($period) {
    case 'weekly':
        $fromDate = date('Y-m-d', strtotime('monday this week'));
        $toDate = date('Y-m-d', strtotime('sunday this week'));
        break;

    case 'monthly':
        $fromDate = date('Y-m-01');
        $toDate = date('Y-m-t');
        break;

    case 'quarterly':
        $currentMonth = date('n');
        $quarterStartMonth = floor(($currentMonth - 1) / 3) * 3 + 1;
        $fromDate = date('Y-' . str_pad($quarterStartMonth, 2, '0', STR_PAD_LEFT) . '-01');
        $toDate = date('Y-m-t', strtotime($fromDate . ' +2 months'));
        break;

    case 'yearly':
        $fromDate = date('Y-01-01');
        $toDate = date('Y-12-31');
        break;

    case 'custom':
        // keep user provided dates
        if (!$fromDate || !$toDate) {
            $fromDate = date('Y-m-01');
            $toDate = date('Y-m-t');
        }
        break;

    default:
        $period = 'monthly';
        $fromDate = date('Y-m-01');
        $toDate = date('Y-m-t');
}


// -------------------- SETTINGS --------------------
$currencyStmt = $db->prepare("
    SELECT setting_value FROM app_settings WHERE setting_key='currency' LIMIT 1
");
$currencyStmt->execute();
$currency = $currencyStmt->fetchColumn() ?: 'NGN';

// Commission %
$commissionStmt = $db->prepare("
    SELECT setting_value 
    FROM app_settings 
    WHERE setting_key = 'commission_default'
    LIMIT 1
");
$commissionStmt->execute();
$adminPercent = (float) ($commissionStmt->fetchColumn() ?? 0);

// -------------------- TOTAL BUSINESSES --------------------
$businessStmt = $db->prepare("
    SELECT COUNT(*) 
    FROM services 
    WHERE state_id = ?
");
$businessStmt->execute([$stateId]);
$totalBusinesses = (int) $businessStmt->fetchColumn();

// -------------------- ACTIVE AGENTS --------------------
$agentStmt = $db->prepare("
    SELECT COUNT(*) 
    FROM users 
    WHERE role = 3 AND status = 1 AND state_id = ?
");
$agentStmt->execute([$stateId]);
$activeAgents = (int) $agentStmt->fetchColumn();

// -------------------- REVENUE --------------------
$revenueStmt = $db->prepare("
    SELECT 
        SUM(amount) AS total_revenue,
        COUNT(*) AS total_transactions
    FROM transactions
    WHERE status = 'paid'
      AND created_at BETWEEN ? AND ?
      AND service_id IN (
          SELECT id FROM services WHERE state_id = ?
      )
");
$revenueStmt->execute([$fromDate, $toDate, $stateId]);
$revenueData = $revenueStmt->fetch(PDO::FETCH_ASSOC);

$totalRevenue = (float) ($revenueData['total_revenue'] ?? 0);
$totalTransactions = (int) ($revenueData['total_transactions'] ?? 0);

// -------------------- ADMIN CHARGES --------------------
$adminCharges = ($adminPercent / 100) * $totalRevenue;
$netToState = $totalRevenue - $adminCharges;

// -------------------- PENDING COLLECTIONS --------------------
$pendingStmt = $db->prepare("
    SELECT SUM(amount)
    FROM transactions
    WHERE status = 'pending'
      AND created_at BETWEEN ? AND ?
      AND service_id IN (
          SELECT id FROM services WHERE state_id = ?
      )
");
$pendingStmt->execute([$fromDate, $toDate, $stateId]);
$pendingCollections = (float) ($pendingStmt->fetchColumn() ?? 0);

// -------------------- PROJECTED ADMIN CHARGES --------------------
$projectedAdminCharges = ($adminPercent / 100) * $pendingCollections;

// -------------------- FORMATTER --------------------
function money($amount, $currency)
{
    return $currency . number_format($amount, 2);
}

$businessGrowthStmt = $db->prepare("
    SELECT COUNT(*) 
    FROM services 
    WHERE state_id = ?
      AND created_at >= DATE_SUB(CURDATE(), INTERVAL 1 MONTH)
");
$businessGrowthStmt->execute([$stateId]);
$newBusinesses = (int) $businessGrowthStmt->fetchColumn();

$totalAgentsStmt = $db->prepare("
    SELECT COUNT(*) FROM users WHERE role = 3 AND state_id = ?
");
$totalAgentsStmt->execute([$stateId]);
$totalAgents = (int) $totalAgentsStmt->fetchColumn();

$activeRate = $totalAgents > 0 ? round(($activeAgents / $totalAgents) * 100) : 0;

$previousFrom = date('Y-m-d', strtotime("$fromDate -1 month"));
$previousTo = date('Y-m-d', strtotime("$toDate -1 month"));

$lastPeriodStmt = $db->prepare("
    SELECT SUM(amount)
    FROM transactions
    WHERE status='paid'
      AND created_at BETWEEN ? AND ?
      AND service_id IN (SELECT id FROM services WHERE state_id=?)
");
$lastPeriodStmt->execute([$previousFrom, $previousTo, $stateId]);
$lastRevenue = (float) $lastPeriodStmt->fetchColumn();

$growthPercent = $lastRevenue > 0
    ? round((($totalRevenue - $lastRevenue) / $lastRevenue) * 100, 1)
    : 0;

// -------------------- REVENUE TRENDS --------------------
$groupFormat = match ($period) {
    'weekly' => '%Y-%u',
    'monthly' => '%Y-%m',
    'quarterly' => '%Y-Q%q',
    'yearly' => '%Y',
    default => '%Y-%m'
};

$revenueTrendStmt = $db->prepare("
    SELECT 
        DATE_FORMAT(created_at, '%Y-%m-%d') as label,
        SUM(amount) as total
    FROM transactions
    WHERE status='paid'
      AND created_at BETWEEN ? AND ?
      AND service_id IN (SELECT id FROM services WHERE state_id=?)
    GROUP BY label
    ORDER BY label
");
$revenueTrendStmt->execute([$fromDate, $toDate, $stateId]);
$revenueTrends = $revenueTrendStmt->fetchAll(PDO::FETCH_ASSOC);

$businessDistStmt = $db->prepare("
    SELECT sc.name, COUNT(s.id) as total
    FROM services s
    JOIN service_categories sc ON sc.id = s.category_id
    WHERE s.state_id = ?
    GROUP BY sc.name
");
$businessDistStmt->execute([$stateId]);
$businessDistribution = $businessDistStmt->fetchAll(PDO::FETCH_ASSOC);

$performanceStmt = $db->prepare("
    SELECT 
        COUNT(*) as transactions,
        SUM(amount) as revenue
    FROM transactions
    WHERE status='paid'
      AND created_at BETWEEN ? AND ?
      AND service_id IN (SELECT id FROM services WHERE state_id=?)
");
$performanceStmt->execute([$fromDate, $toDate, $stateId]);
$performanceMetrics = $performanceStmt->fetch(PDO::FETCH_ASSOC);

$adminChartStmt = $db->prepare("
    SELECT 
        SUM(amount) as revenue
    FROM transactions
    WHERE status='paid'
      AND created_at BETWEEN ? AND ?
      AND service_id IN (SELECT id FROM services WHERE state_id=?)
");
$adminChartStmt->execute([$fromDate, $toDate, $stateId]);
$totalChartRevenue = (float) $adminChartStmt->fetchColumn();

$adminChargeValue = ($adminPercent / 100) * $totalChartRevenue;
$stateRevenueValue = $totalChartRevenue - $adminChargeValue;

// -------------------- BUSINESS REPORT --------------------
$businessStmt = $db->prepare("
    SELECT 
        s.id,
        s.business_name,
        sc.name AS category,
        l.name AS lga,
        s.status,
        s.rating,
        s.created_at,
        (
            SELECT SUM(t.amount)
            FROM transactions t
            WHERE t.service_id = s.id
              AND t.status = 'paid'
              AND t.created_at BETWEEN ? AND ?
        ) AS last_payment
    FROM services s
    LEFT JOIN service_categories sc ON sc.id = s.category_id
    LEFT JOIN lgas l ON l.id = s.lga_id
    WHERE s.state_id = ?
    ORDER BY {$businessOrder}
");
$businessStmt->execute([$fromDate, $toDate, $stateId]);
$businesses = $businessStmt->fetchAll(PDO::FETCH_ASSOC);
$businesses = search_rows($businesses, ['business_name', 'category', 'lga', 'status'], 'bq');
[$businesses, $businessesPager] = paginate_array($businesses, PAGINATION_PER_PAGE, 'bpage');

function businessStatusBadge($status)
{
    return match ($status) {
        'approved', 'active' =>
        '<span class="status-badge status-active">Active</span>',
        'pending' =>
        '<span class="status-badge status-pending">Pending</span>',
        'rejected' =>
        '<span class="status-badge status-rejected">Rejected</span>',
        default =>
        '<span class="status-badge status-inactive">Inactive</span>',
    };
}

// -------------------- PAYMENTS REPORT --------------------
$paymentsStmt = $db->prepare("
    SELECT 
        t.id,
        t.amount AS gross_amount,
        t.status,
        t.created_at AS paid_date,
        s.business_name,
        sc.name AS category,
        s.next_payment_date
    FROM transactions t
    JOIN services s ON s.id = t.service_id
    LEFT JOIN service_categories sc ON sc.id = s.category_id
    WHERE s.state_id = ?
      AND t.created_at BETWEEN ? AND ?
    ORDER BY {$paymentsOrder}
");
$paymentsStmt->execute([$stateId, $fromDate, $toDate]);
$payments = $paymentsStmt->fetchAll(PDO::FETCH_ASSOC);
$payments = search_rows($payments, ['business_name', 'category', 'status'], 'pq');
// Totals cover every matching payment, not only the current page.
$totalGross = (float) array_sum(array_column($payments, 'gross_amount'));
$totalAdmin = ($adminPercent / 100) * $totalGross;
$totalNet = $totalGross - $totalAdmin;
[$payments, $paymentsPager] = paginate_array($payments, PAGINATION_PER_PAGE, 'ppage');


function paymentStatusBadge($status)
{
    return match ($status) {
        'paid' =>
        '<span class="status-badge status-active">Paid</span>',
        'pending' =>
        '<span class="status-badge status-pending">Pending</span>',
        'failed', 'overdue' =>
        '<span class="status-badge status-rejected">Overdue</span>',
        default =>
        '<span class="status-badge status-inactive">Unknown</span>',
    };
}

// -------------------- AGENT PERFORMANCE REPORT --------------------
$agentsStmt = $db->prepare("
    SELECT 
        u.id,
        u.full_name,
        u.status,
        u.last_login,
        l.name AS lga,

        COUNT(s.id) AS businesses_assigned,

        SUM(
            CASE 
                WHEN s.status = 'approved' 
                     AND s.created_at BETWEEN ? AND ?
                THEN 1 ELSE 0 
            END
        ) AS businesses_classified

    FROM users u
    LEFT JOIN services s ON s.agent_id = u.id
    LEFT JOIN lgas l ON l.id = u.lga_id

    WHERE u.role = 3
      AND u.state_id = ?

    GROUP BY u.id
    ORDER BY {$agentsOrder}
");
$agentsStmt->execute([$fromDate, $toDate, $stateId]);
$agents = $agentsStmt->fetchAll(PDO::FETCH_ASSOC);
$agents = search_rows($agents, ['full_name', 'lga'], 'aq');
[$agents, $agentsPager] = paginate_array($agents, PAGINATION_PER_PAGE, 'apage');

function agentStatusBadge($status)
{
    return $status == 1
        ? '<span class="status-badge status-active">Active</span>'
        : '<span class="status-badge status-inactive">Inactive</span>';
}

function timeAgo($datetime)
{
    if (!$datetime)
        return '-';

    $diff = time() - strtotime($datetime);

    if ($diff < 60)
        return 'Just now';
    if ($diff < 3600)
        return floor($diff / 60) . ' min ago';
    if ($diff < 86400)
        return floor($diff / 3600) . ' hrs ago';
    if ($diff < 604800)
        return floor($diff / 86400) . ' days ago';

    return date('d M Y', strtotime($datetime));
}

// -------------------- EXPORT CONFIG --------------------
$exportReports = [
    'overview' => 'Overview Report',
    'businesses' => 'Business Report',
    'payments' => 'Payment Report',
    'agents' => 'Agent Performance Report',
    'admin_charges' => 'Admin Charges Report',
    'full' => 'Comprehensive Report'
];

$exportFormats = [
    'xlsx' => 'Excel (.xlsx)',
    'pdf' => 'PDF Document',
    'csv' => 'CSV File',
    'html' => 'HTML Report'
];

$exportDateRanges = [
    'current' => 'Current Period',
    '7days' => 'Last 7 Days',
    '30days' => 'Last 30 Days',
    'quarter' => 'Last Quarter',
    'year' => 'Last Year',
    'custom' => 'Custom Range'
];

$adminChargeOptions = [
    'include' => 'Yes, include detailed breakdown',
    'exclude' => 'No, show net amounts only',
    'separate' => 'Separate admin charges report'
];

// -------------------- HANDLE EXPORT --------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['export_report'])) {

    $reportType  = $_POST['report_type'];
    $format      = $_POST['export_format'];
    $dateRange   = $_POST['date_range'];
    $adminOpt    = $_POST['admin_charges'];
    $charts      = isset($_POST['include_charts']);

    // Resolve date range
    switch ($dateRange) {
        case '7days':   $expFrom = date('Y-m-d', strtotime('-7 days')); break;
        case '30days':  $expFrom = date('Y-m-d', strtotime('-30 days')); break;
        case 'quarter': $expFrom = date('Y-m-d', strtotime('-3 months')); break;
        case 'year':    $expFrom = date('Y-m-d', strtotime('-1 year')); break;
        case 'custom':  $expFrom = $_POST['from_date']; break;
        default:        $expFrom = $fromDate;
    }
    $expTo = $dateRange === 'custom' ? $_POST['to_date'] : date('Y-m-d');

    // ---------------- FETCH DATA ----------------
    switch ($reportType) {

        case 'businesses':
            $dataStmt = $db->prepare("
                SELECT s.business_name, sc.name category, l.name lga,
                       s.status, s.rating, s.created_at
                FROM services s
                LEFT JOIN service_categories sc ON sc.id=s.category_id
                LEFT JOIN lgas l ON l.id=s.lga_id
                WHERE s.state_id=?
            ");
            $dataStmt->execute([$stateId]);
            $rows = $dataStmt->fetchAll(PDO::FETCH_ASSOC);
            break;

        case 'payments':
            $dataStmt = $db->prepare("
                SELECT s.business_name, t.amount, t.status, t.created_at
                FROM transactions t
                JOIN services s ON s.id=t.service_id
                WHERE s.state_id=? AND t.created_at BETWEEN ? AND ?
            ");
            $dataStmt->execute([$stateId, $expFrom, $expTo]);
            $rows = $dataStmt->fetchAll(PDO::FETCH_ASSOC);
            break;

        case 'agents':
            $dataStmt = $db->prepare("
                SELECT u.full_name, l.name lga, u.status, u.last_login
                FROM users u
                LEFT JOIN lgas l ON l.id=u.lga_id
                WHERE u.role=3 AND u.state_id=?
            ");
            $dataStmt->execute([$stateId]);
            $rows = $dataStmt->fetchAll(PDO::FETCH_ASSOC);
            break;

        case 'admin_charges':
            $rows = [[
                'Admin %' => $adminPercent,
                'Revenue' => $totalRevenue,
                'Admin Charges' => $adminCharges,
                'Net' => $netToState
            ]];
            break;

        case 'overview':
        case 'full':
        default:
            $rows = [
                ['Metric' => 'Revenue', 'Value' => $totalRevenue],
                ['Metric' => 'Admin Charges', 'Value' => $adminCharges],
                ['Metric' => 'Net to State', 'Value' => $netToState]
            ];
    }
    if ($format === 'csv') {
        header('Content-Type: text/csv');
        header("Content-Disposition: attachment; filename=$reportType.csv");
        $out = fopen('php://output', 'w');
        fputcsv($out, array_keys($rows[0]));
        foreach ($rows as $r) fputcsv($out, $r);
        fclose($out);
        exit;
    }

    if ($format === 'xlsx') {
        $sheet = new Spreadsheet();
        $ws = $sheet->getActiveSheet();

        $ws->fromArray(array_keys($rows[0]), NULL, 'A1');
        $ws->fromArray($rows, NULL, 'A2');

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header("Content-Disposition: attachment; filename=$reportType.xlsx");
        (new Xlsx($sheet))->save('php://output');
        exit;
    }

        if ($format === 'pdf') {
        $html = '<h2>'.ucfirst($reportType).' Report</h2><table border="1" width="100%"><tr>';
        foreach (array_keys($rows[0]) as $h) $html .= "<th>$h</th>";
        $html .= '</tr>';
        foreach ($rows as $r) {
            $html .= '<tr>';
            foreach ($r as $v) $html .= "<td>$v</td>";
            $html .= '</tr>';
        }
        $html .= '</table>';

        $dompdf = new Dompdf();
        $dompdf->loadHtml($html);
        $dompdf->render();
        $dompdf->stream($reportType.'.pdf');
        exit;
    }

        if ($format === 'html') {
        header("Content-Type: text/html");
        echo $html;
        exit;
    }
}


include "../../includes/header.php";
include "../../includes/stateadmin-sidebar.php";
?>

<style>
    /* =========================
   Period Selector
========================= */

.period-selector{
    display:flex;
    flex-wrap:wrap;
    gap:10px;
    margin-bottom:20px;
}

.period-btn{
    padding:8px 16px;
    border:1px solid #dee2e6;
    background:#fff;
    border-radius:6px;
    font-size:14px;
    cursor:pointer;
    transition:all .2s ease;
}

.period-btn:hover{
    background:#f1f3f5;
}

.period-btn.active{
    background:#0d6efd;
    color:#fff;
    border-color:#0d6efd;
}


/* =========================
   Date Range Picker
========================= */

.date-range-picker{
    display:flex;
    gap:20px;
    align-items:end;
    flex-wrap:wrap;
}

.date-range-picker .form-group{
    min-width:200px;
}

/* =========================
   Tablet
========================= */

@media (max-width:768px){

    .date-range-picker{
        flex-direction:column;
        align-items:stretch;
    }

    .date-range-picker .form-group{
        width:100%;
    }

}


/* =========================
   Mobile
========================= */

@media (max-width:480px){

    .period-selector{
        display:grid;
        grid-template-columns:repeat(2,1fr);
        gap:8px;
    }

    .period-btn{
        width:100%;
        text-align:center;
    }

}/* =========================
   Period Selector
========================= */

.period-selector{
    display:flex;
    flex-wrap:wrap;
    gap:10px;
    margin-bottom:20px;
}

.period-btn{
    padding:8px 16px;
    border:1px solid #dee2e6;
    background:#fff;
    border-radius:6px;
    font-size:14px;
    cursor:pointer;
    transition:all .2s ease;
}

.period-btn:hover{
    background:#f1f3f5;
}

.period-btn.active{
    background:#0d6efd;
    color:#fff;
    border-color:#0d6efd;
}


/* =========================
   Date Range Picker
========================= */

.date-range-picker{
    display:flex;
    gap:20px;
    align-items:end;
    flex-wrap:wrap;
}

.date-range-picker .form-group{
    min-width:200px;
}

/* =========================
   Tablet
========================= */

@media (max-width:768px){

    .date-range-picker{
        flex-direction:column;
        align-items:stretch;
    }

    .date-range-picker .form-group{
        width:100%;
    }

}


/* =========================
   Mobile
========================= */

@media (max-width:480px){

    .period-selector{
        display:grid;
        grid-template-columns:repeat(2,1fr);
        gap:8px;
    }

    .period-btn{
        width:100%;
        text-align:center;
    }

}
</style>
<!-- Main Content -->
<main class="app-main">
    <div class="container-fluid py-4">
        <!-- Page Header -->
        <div class="page-header">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h1 class="h2 fw-bold text-primary">Reports & Analytics</h1>
                    <p class="text-muted">Comprehensive state performance reports with super admin charges tracking</p>
                </div>
                <div>
                    <button class="btn btn-success me-2">
                        <i class="bi bi-file-earmark-excel-fill me-1"></i> Export Excel
                    </button>
                    <button class="btn btn-danger me-2">
                        <i class="bi bi-file-earmark-pdf-fill me-1"></i> Export PDF
                    </button>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#exportModal">
                        <i class="bi bi-download me-1"></i> Export Options
                    </button>
                </div>
            </div>
        </div>

        <!-- Period Selector -->
        <div class="period-selector">
            <button class="period-btn <?= $period === 'weekly' ? 'active' : '' ?>" data-period="weekly">Weekly</button>
            <button class="period-btn <?= $period === 'monthly' ? 'active' : '' ?>"
                data-period="monthly">Monthly</button>
            <button class="period-btn <?= $period === 'quarterly' ? 'active' : '' ?>"
                data-period="quarterly">Quarterly</button>
            <button class="period-btn <?= $period === 'yearly' ? 'active' : '' ?>" data-period="yearly">Yearly</button>
            <button class="period-btn <?= $period === 'custom' ? 'active' : '' ?>" data-period="custom">Custom
                Range</button>
        </div>

        <!-- Date Range Picker (Visible for Custom Range) -->
        <div class="card mb-4" id="customDateRange" style="<?= $period === 'custom' ? '' : 'display:none;' ?>">
            <div class="card-body">
                <h5 class="card-title">Select Date Range</h5>
                <div class="date-range-picker">
                    <div class="form-group">
                        <label class="form-label">From Date</label>
                        <input type="date" class="form-control" id="fromDate" value="<?= $fromDate ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">To Date</label>
                        <input type="date" class="form-control" id="toDate" value="<?= $toDate ?>">
                    </div>
                    <div class="form-group">
                        <button class="btn btn-primary" id="applyDateRange">Apply Range</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Summary Cards -->
        <div class="row mb-4">
            <div class="col-md-2">
                <div class="card stats-card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h5 class="card-title text-muted">Total Businesses</h5>
                                <h2 class="mb-0"><?= $totalBusinesses ?></h2>
                            </div>
                            <div class="align-self-center">
                                <span class="text-primary fs-1">
                                    <i class="bi bi-building"></i>
                                </span>
                            </div>
                        </div>
                        <p class="text-muted mb-0">
                            <span class="trend-up">+<?= $newBusinesses ?></span> this month
                        </p>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card stats-card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h5 class="card-title text-muted">Active Agents</h5>
                                <h2 class="mb-0"><?= $activeAgents ?></h2>
                            </div>
                            <div class="align-self-center">
                                <span class="text-success fs-1">
                                    <i class="bi bi-people-fill"></i>
                                </span>
                            </div>
                        </div>
                        <p class="text-muted mb-0"><?= $activeRate ?>% active rate</p>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <div class="card stats-card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h5 class="card-title text-muted">Total Revenue</h5>
                                <h2 class="mb-0"><?= money($totalRevenue, $currency) ?></h2>
                            </div>
                            <div class="align-self-center">
                                <span class="text-info fs-1">
                                    <i class="bi bi-currency-exchange"></i>
                                </span>
                            </div>
                        </div>
                        <p class="text-muted mb-0">
                            <span class="trend-up">+<?= $growthPercent ?>%</span> growth
                        </p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card admin-charges-card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h5 class="card-title text-muted">Admin Charges</h5>
                                <h2 class="mb-0"><?= money($adminCharges, $currency) ?></h2>
                                <span class="admin-percentage-badge"><?= $adminPercent ?>%</span>
                            </div>
                            <div class="align-self-center">
                                <span class="text-brown fs-1" style="color: var(--admin-charges);">
                                    <i class="bi bi-building-gear"></i>
                                </span>
                            </div>
                        </div>
                        <p class="text-muted mb-0">From total revenue</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card stats-card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h5 class="card-title text-muted">Net to State</h5>
                                <h2 class="mb-0"><?= money($netToState, $currency) ?></h2>
                            </div>
                            <div class="align-self-center">
                                <span class="text-success fs-1">
                                    <i class="bi bi-graph-up-arrow"></i>
                                </span>
                            </div>
                        </div>
                        <p class="text-muted mb-0">After admin charges</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Revenue Breakdown -->
        <div class="row mb-4">
            <div class="col-md-6">
                <div class="summary-card">
                    <div class="row">
                        <div class="col-md-8">
                            <h3><?= money($totalRevenue, $currency) ?></h3>
                            <p>Total Gross Revenue (Current Period)</p>
                        </div>
                        <div class="col-md-4 text-end">
                            <div class="fs-5">+18.2% vs previous period</div>
                            <div class="fs-6 opacity-75">
                                Based on
                                <?= $totalTransactions ?> transactions
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="admin-charges-summary">
                    <div class="row">
                        <div class="col-md-8">
                            <h3><?= money($adminCharges, $currency) ?></h3>
                            <p>Super Admin Charges (<?= $adminPercent ?>%)</p>
                        </div>
                        <div class="col-md-4 text-end">
                            <div class="fs-5">Net: <?= money($netToState, $currency) ?></div>
                            <div class="fs-6 opacity-75">After admin charges</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Detailed Revenue Breakdown -->
        <div class="card mb-4">
                <h5 class="card-title">Revenue Breakdown</h5>
            <div class="card-body">
                <div class="revenue-breakdown">
                    <div class="breakdown-item">
                        <span class="breakdown-label">Total Gross Revenue</span>
                        <span class="breakdown-value"><?= money($totalRevenue, $currency) ?></span>
                    </div>
                    <div class="breakdown-item">
                        <p>Super Admin Charges (<?= $adminPercent ?>%)</p>
                        <span class="breakdown-value admin-charges-cell">
                            -
                            <?= money($adminCharges, $currency) ?>
                        </span>

                    </div>
                    <div class="breakdown-item">
                        <span class="breakdown-label">Net Revenue to State</span>
                        <span class="breakdown-value" style="color: var(--amenaprimary);">
                            <?= money($netToState, $currency) ?>
                        </span>
                    </div>
                    <div class="breakdown-item">
                        <span class="breakdown-label">Pending Collections</span>
                        <span class="breakdown-value"><?= money($pendingCollections, $currency) ?></span>
                    </div>
                    <div class="breakdown-item">
                        <span class="breakdown-label">Projected Admin Charges</span>
                        <span class="breakdown-value admin-charges-cell">
                            <?= money($projectedAdminCharges, $currency) ?>
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Report Tabs -->
        <ul class="nav nav-tabs report-tabs" id="reportTabs" role="tablist">
            <li class="nav-item">
                <button class="nav-link active" id="overview-tab" data-bs-toggle="tab" data-bs-target="#overview"
                    type="button" role="tab">
                    <i class="bi bi-speedometer2 me-1"></i> Overview
                </button>
            </li>
            <li class="nav-item">
                <button class="nav-link" id="businesses-tab" data-bs-toggle="tab" data-bs-target="#businesses"
                    type="button" role="tab">
                    <i class="bi bi-building me-1"></i> Businesses
                </button>
            </li>
            <li class="nav-item">
                <button class="nav-link" id="payments-tab" data-bs-toggle="tab" data-bs-target="#payments" type="button"
                    role="tab">
                    <i class="bi bi-currency-dollar me-1"></i> Payments
                </button>
            </li>
            <li class="nav-item">
                <button class="nav-link" id="agents-tab" data-bs-toggle="tab" data-bs-target="#agents" type="button"
                    role="tab">
                    <i class="bi bi-people me-1"></i> Agents
                </button>
            </li>
        </ul>

        <div class="tab-content mt-3">
            <!-- Overview Tab -->
            <div class="tab-pane fade show active" id="overview" role="tabpanel">
                <div class="row mb-4">
                    <div class="col-md-8">
                        <div class="card">
                            <h5 class="card-title">Revenue Trends</h5>
                            <div class="card-body">
                                <div class="chart-container">
                                    <canvas id="revenueTrendsChart"></canvas>
                                    admin charges
                                </div>
                            </div>
                            <div class="text-muted">Visual representation of revenue collection trends with
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card">
                            <h5 class="card-title">Business Distribution</h5>
                            <div class="card-body">
                                <div class="chart-container">
                                    <canvas id="businessDistributionChart"></canvas>
                                </div>
                            </div>
                            <div class="text-muted">Breakdown by business type and LGA</div>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="card">
                            <h5 class="card-title">Performance Metrics</h5>
                            <div class="card-body">
                                <div class="chart-container">
                                    <canvas id="performanceChart"></canvas>
                                </div>
                            </div>
                            <div class="text-muted">Key performance indicators and trends</div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card">
                            <h5 class="card-title">Admin Charges Breakdown</h5>
                            <div class="card-body">
                                <div class="chart-container">
                                    <canvas id="adminChargesChart" height="200"></canvas>
                                </div>
                            </div>
                            <div class="text-muted">Detailed view of super admin charges distribution</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Businesses Tab -->
            <div class="tab-pane fade" id="businesses" role="tabpanel">
                <div class="card">
                        <h5 class="card-title">Business Report</h5>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table data-sort-default="-date" data-sort-param="bsort" data-page-param="bpage" data-search-param="bq" class="table table-hover">
                                <thead>
                                    <tr>
                                        <th data-sort-key="id">Business ID</th>
                                        <th data-sort-key="name">Business Name</th>
                                        <th data-sort-key="type">Type</th>
                                        <th data-sort-key="lga">LGA</th>
                                        <th data-sort-key="status">Status</th>
                                        <th data-sort-key="rating">Rating</th>
                                        <th data-sort-key="date">Registration Date</th>
                                        <th data-sort-key="payment">Last Payment</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($businesses) > 0): ?>
                                        <?php foreach ($businesses as $biz): ?>
                                            <tr>
                                                <td>BUS-
                                                    <?= str_pad($biz['id'], 3, '0', STR_PAD_LEFT) ?>
                                                </td>
                                                <td>
                                                    <?= htmlspecialchars($biz['business_name']) ?>
                                                </td>
                                                <td>
                                                    <?= htmlspecialchars($biz['category'] ?? '-') ?>
                                                </td>
                                                <td>
                                                    <?= htmlspecialchars($biz['lga'] ?? '-') ?>
                                                </td>
                                                <td>
                                                    <?= businessStatusBadge($biz['status']) ?>
                                                </td>
                                                <td>
                                                    <?= $biz['rating'] ? number_format($biz['rating'], 1) . ' ★' : '-' ?>
                                                </td>
                                                <td>
                                                    <?= date('Y-m-d', strtotime($biz['created_at'])) ?>
                                                </td>
                                                <td>
                                                    <?= $biz['last_payment']
                                                        ? money($biz['last_payment'], $currency)
                                                        : '-' ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="8" class="text-center text-muted">
                                                No businesses found for selected period
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <?= pagination_links($businessesPager, 'businesses') ?>
                    </div>
                </div>
            </div>

            <!-- Payments Tab -->
            <div class="tab-pane fade" id="payments" role="tabpanel">
                <div class="card">
                        <h5 class="card-title">Payment Report with Admin Charges</h5>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table data-sort-default="-paid" data-sort-param="psort" data-page-param="ppage" data-search-param="pq" class="table table-hover">
                                <thead>
                                    <tr>
                                        <th data-sort-key="id">Payment ID</th>
                                        <th data-sort-key="business">Business</th>
                                        <th data-sort-key="type">Type</th>
                                        <th data-sort-key="amount">Gross Amount</th>
                                        <th>Admin Charge</th>
                                        <th>Net Amount</th>
                                        <th data-sort-key="due">Due Date</th>
                                        <th data-sort-key="paid">Paid Date</th>
                                        <th data-sort-key="status">Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($payments) > 0): ?>
                                        <?php foreach ($payments as $pay): ?>
                                            <?php
                                            $adminCharge = ($adminPercent / 100) * $pay['gross_amount'];
                                            $netAmount = $pay['gross_amount'] - $adminCharge;

                                            ?>
                                            <tr>
                                                <td>PAY-
                                                    <?= str_pad($pay['id'], 5, '0', STR_PAD_LEFT) ?>
                                                </td>
                                                <td>
                                                    <?= htmlspecialchars($pay['business_name']) ?>
                                                </td>
                                                <td>
                                                    <?= htmlspecialchars($pay['category'] ?? '-') ?>
                                                </td>
                                                <td class="amount-cell">
                                                    <?= money($pay['gross_amount'], $currency) ?>
                                                </td>
                                                <td class="admin-charges-cell">
                                                    <?= money($adminCharge, $currency) ?>
                                                </td>
                                                <td class="amount-cell">
                                                    <?= money($netAmount, $currency) ?>
                                                </td>
                                                <td>
                                                    <?= $pay['next_payment_date']
                                                        ? date('d M Y', strtotime($pay['next_payment_date']))
                                                        : '-' ?>
                                                </td>
                                                <td>
                                                    <?= $pay['status'] === 'paid'
                                                        ? date('d M Y', strtotime($pay['paid_date']))
                                                        : '-' ?>
                                                </td>
                                                <td>
                                                    <?= paymentStatusBadge($pay['status']) ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="9" class="text-center text-muted">
                                                No payments found for selected period
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                                <tfoot>
                                    <tr class="table-active">
                                        <td colspan="3" class="text-end fw-bold">Period Total:</td>
                                        <td class="amount-cell fw-bold"><?= money($totalGross, $currency) ?></td>
                                        <td class="admin-charges-cell fw-bold"><?= money($totalAdmin, $currency) ?></td>
                                        <td class="amount-cell fw-bold"><?= money($totalNet, $currency) ?></td>
                                        <td colspan="3"></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                        <?= pagination_links($paymentsPager, 'payments') ?>
                    </div>
                </div>
            </div>

            <!-- Agents Tab -->
            <div class="tab-pane fade" id="agents" role="tabpanel">
                <div class="card">
                        <h5 class="card-title">Agent Performance Report</h5>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table data-sort-default="-assigned" data-sort-param="asort" data-page-param="apage" data-search-param="aq" class="table table-hover">
                                <thead>
                                    <tr>
                                        <th data-sort-key="id">Agent ID</th>
                                        <th data-sort-key="name">Agent Name</th>
                                        <th data-sort-key="lga">LGA</th>
                                        <th data-sort-key="assigned">Businesses Assigned</th>
                                        <th data-sort-key="classified">Businesses Classified</th>
                                        <th>Success Rate</th>
                                        <th data-sort-key="activity">Last Activity</th>
                                        <th data-sort-key="status">Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($agents) > 0): ?>
                                        <?php foreach ($agents as $agent): ?>
                                            <?php
                                            $assigned = (int) $agent['businesses_assigned'];
                                            $classified = (int) $agent['businesses_classified'];
                                            $successRate = $assigned > 0
                                                ? round(($classified / $assigned) * 100)
                                                : 0;
                                            ?>
                                            <tr>
                                                <td>AGT-
                                                    <?= str_pad($agent['id'], 3, '0', STR_PAD_LEFT) ?>
                                                </td>
                                                <td>
                                                    <?= htmlspecialchars($agent['full_name']) ?>
                                                </td>
                                                <td>
                                                    <?= htmlspecialchars($agent['lga'] ?? '-') ?>
                                                </td>
                                                <td>
                                                    <?= $assigned ?>
                                                </td>
                                                <td>
                                                    <?= $classified ?>
                                                </td>
                                                <td>
                                                    <?= $successRate ?>%
                                                </td>
                                                <td>
                                                    <?= timeAgo($agent['last_login']) ?>
                                                </td>
                                                <td>
                                                    <?= agentStatusBadge($agent['status']) ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="8" class="text-center text-muted">
                                                No agents found for selected period
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <?= pagination_links($agentsPager, 'agents') ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<!-- Export Modal -->
<div class="modal fade" id="exportModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Export Reports</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <form method="post">
                        <input type="hidden" name="export_report" value="1">
                        <input type="hidden" name="from_date" value="<?= $fromDate ?>">
                        <input type="hidden" name="to_date" value="<?= $toDate ?>">

                        <div class="row">
                            <div class="col-md-6">
                                <label class="form-label">Report Type</label>
                                <select name="report_type" class="form-select mb-3" required>
                                    <?php foreach ($exportReports as $key => $label): ?>
                                        <option value="<?= $key ?>"><?= $label ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Format</label>
                                <select name="export_format" class="form-select mb-3" required>
                                    <?php foreach ($exportFormats as $key => $label): ?>
                                        <option value="<?= $key ?>"><?= $label ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6">
                                <label class="form-label">Date Range</label>
                                <select name="date_range" class="form-select mb-3">
                                    <?php foreach ($exportDateRanges as $key => $label): ?>
                                        <option value="<?= $key ?>"><?= $label ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Include Admin Charges</label>
                                <select name="admin_charges" class="form-select">
                                    <?php foreach ($adminChargeOptions as $key => $label): ?>
                                        <option value="<?= $key ?>"><?= $label ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="form-check mt-3">
                            <input class="form-check-input" type="checkbox" name="include_charts" id="includeCharts">
                            <label class="form-check-label" for="includeCharts">
                                Include charts and visualizations
                            </label>
                        </div>

                        <div class="modal-footer px-0 mt-4">
                            <button class="btn btn-secondary" data-bs-dismiss="modal" type="button">
                                Cancel
                            </button>
                            <button class="btn btn-success" type="submit">
                                <i class="bi bi-download me-1"></i> Generate Export
                            </button>
                        </div>
                    </form>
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
                padding: 15px 20px;
                text-align: center;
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
                flex-direction: column;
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

        <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

        <script>
            const revenueLabels = <?= json_encode(array_column($revenueTrends, 'label')) ?>;
            const revenueData = <?= json_encode(array_column($revenueTrends, 'total')) ?>;

            // Revenue Trends
            new Chart(document.getElementById('revenueTrendsChart'), {
                type: 'line',
                data: {
                    labels: revenueLabels,
                    datasets: [{
                        label: 'Revenue',
                        data: revenueData,
                        borderWidth: 2,
                        tension: 0.4,
                        fill: true
                    }]
                }
            });

            // Business Distribution
            new Chart(document.getElementById('businessDistributionChart'), {
                type: 'doughnut',
                data: {
                    labels: <?= json_encode(array_column($businessDistribution, 'name')) ?>,
                    datasets: [{
                        data: <?= json_encode(array_column($businessDistribution, 'total')) ?>
                    }]
                }
            });

            // Performance Metrics
            new Chart(document.getElementById('performanceChart'), {
                type: 'bar',
                data: {
                    labels: ['Revenue', 'Transactions'],
                    datasets: [{
                        data: [
                            <?= (float) $performanceMetrics['revenue'] ?>,
                            <?= (int) $performanceMetrics['transactions'] ?>
                        ]
                    }]
                }
            });

            // Admin Charges Breakdown
            new Chart(document.getElementById('adminChargesChart'), {
                type: 'pie',
                data: {
                    labels: ['Admin Charges', 'State Revenue'],
                    datasets: [{
                        data: [
                            <?= $adminChargeValue ?>,
                            <?= $stateRevenueValue ?>
                        ]
                    }]
                }
            });
        </script>


        <script>
            document.querySelectorAll('.period-btn').forEach(btn => {
                btn.addEventListener('click', () => {
                    const period = btn.dataset.period;

                    if (period === 'custom') {
                        document.getElementById('customDateRange').style.display = 'block';
                        return;
                    }

                    window.location.href = `?period=${period}`;
                });
            });

            document.getElementById('applyDateRange')?.addEventListener('click', () => {
                const from = document.getElementById('fromDate').value;
                const to = document.getElementById('toDate').value;

                if (!from || !to) {
                    alert('Please select both dates');
                    return;
                }

                window.location.href = `?period=custom&from=${from}&to=${to}`;
            });
        </script>

        <?= pagination_tab_script() ?>
        <?php include "../../includes/footer.php"; ?>