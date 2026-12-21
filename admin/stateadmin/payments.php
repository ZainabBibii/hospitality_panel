<?php
$page_title = "Rating Fee Payment Management";

require_once "../../config/auth.php";
requireRole(ROLE_STATEADMIN);
require_once "../../config/db.php";
$paymentsOrder = sort_order(['id' => 'b.id', 'code' => 'b.booking_reference', 'business' => 's.business_name', 'type' => 'rc.room_name', 'amount' => 'b.total_amount', 'admin' => 'b.admin_charge', 'net' => 'b.net_amount', 'due' => 'b.check_in', 'paid' => 'b.created_at', 'status' => 'b.payment_status', 'method' => 'pg.gateway'], '-paid');
require_once __DIR__ . "/../../admin/helpers/mailer.php";

$stateId = $_SESSION['state_id'] ?? null;
if (!$stateId)
    die("State not assigned");

/* =========================
   AJAX HANDLER
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax'])) {
    try {
        $action = (string) ($_POST['action'] ?? '');

        // Actions on one booking or business must stay inside this state.
        if (in_array($action, ['payment_details', 'escalate_payment', 'record_payment'], true)) {
            $own = $db->prepare("
                SELECT COUNT(*) FROM bookings b
                JOIN services s ON s.id = b.service_id
                WHERE b.id = ? AND s.state_id = ?
            ");
            $own->execute([(int) ($_POST['id'] ?? 0), $stateId]);
            if (!$own->fetchColumn()) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Booking not found in your state.']);
                exit;
            }
        }
        if ($action === 'send_reminder') {
            $own = $db->prepare("SELECT COUNT(*) FROM services WHERE id = ? AND state_id = ?");
            $own->execute([(int) ($_POST['service_id'] ?? 0), $stateId]);
            if (!$own->fetchColumn()) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Business not found in your state.']);
                exit;
            }
        }

        switch ($action) {

            /* =========================
               PAYMENT STATS
            ========================= */
            case 'payment_stats':

                $stmt = $db->prepare("
        SELECT
            COALESCE(SUM(CASE WHEN payment_status='paid' THEN total_amount END),0) AS total_collected,
            COALESCE(SUM(CASE WHEN payment_status='pending' THEN total_amount END),0) AS pending_amount,
            COALESCE(SUM(CASE WHEN payment_status IN ('failed','overdue') THEN total_amount END),0) AS failed_amount,
            COUNT(CASE WHEN payment_status='paid' THEN 1 END) AS paid_count
        FROM bookings
    ");
                $stmt->execute();
                $stats = $stmt->fetch(PDO::FETCH_ASSOC);

                /* Admin Charges already stored */
                $stmt = $db->query("
        SELECT COALESCE(SUM(admin_charge),0) FROM bookings WHERE payment_status='paid'
    ");
                $stats['admin_charges'] = (float) $stmt->fetchColumn();

                /* GET ADMIN RATE */
                $adminRate = (float) $db
                    ->query("SELECT COALESCE(MAX(percentage),10) FROM commission_settings")
                    ->fetchColumn();

                $stats['admin_rate'] = $adminRate;

                echo json_encode([
                    'success' => true,
                    'stats' => $stats
                ]);
                exit;

            /* =========================
               PAYMENT SUMMARY
            ========================= */
            case 'payment_summary':

                $period = $_POST['period'] ?? 'weekly';

                if ($period === 'monthly') {
                    $from = date('Y-m-01');
                } elseif ($period === 'yearly') {
                    $from = date('Y-01-01');
                } elseif ($period === 'custom') {
                    $from = $_POST['from'];
                    $to = $_POST['to'];
                } else {
                    $from = date('Y-m-d', strtotime('-7 days'));
                }
                $to = $to ?? date('Y-m-d');

                /* TOTAL COLLECTED */
                $stmt = $db->prepare("
        SELECT COALESCE(SUM(total_amount),0)
        FROM bookings
        WHERE payment_status='paid'
        AND DATE(created_at) BETWEEN ? AND ?
    ");
                $stmt->execute([$from, $to]);
                $totalCollected = (float) $stmt->fetchColumn();

                /* PENDING */
                $stmt = $db->query("
        SELECT 
            COALESCE(SUM(total_amount),0) AS amount,
            COUNT(*) AS count
        FROM bookings
        WHERE payment_status='pending'
    ");
                $pending = $stmt->fetch(PDO::FETCH_ASSOC);

                /* FAILED */
                $stmt = $db->query("
        SELECT 
            COALESCE(SUM(total_amount),0) AS amount,
            COUNT(*) AS count
        FROM bookings
        WHERE payment_status='failed'
    ");
                $failed = $stmt->fetch(PDO::FETCH_ASSOC);

                /* ADMIN + NET */
                $stmt = $db->prepare("
        SELECT 
            COALESCE(SUM(admin_charge),0),
            COALESCE(SUM(net_amount),0)
        FROM bookings
        WHERE payment_status='paid'
        AND DATE(created_at) BETWEEN ? AND ?
    ");
                $stmt->execute([$from, $to]);
                [$adminCharges, $netRevenue] = $stmt->fetch(PDO::FETCH_NUM);

                echo json_encode([
                    'success' => true,
                    'data' => [
                        'totalCollected' => $totalCollected,
                        'pendingAmount' => (float) $pending['amount'],
                        'pendingCount' => (int) $pending['count'],
                        'overdueAmount' => (float) $failed['amount'], // mapped
                        'overdueCount' => (int) $failed['count'],
                        'adminCharges' => (float) $adminCharges,
                        'netRevenue' => (float) $netRevenue
                    ]
                ]);
                exit;

            /* =========================
               FILTER PAYMENTS (AJAX)
            ========================= */
            case 'filter_payments':

                $page = max(1, (int) ($_POST['page'] ?? 1));
                $limit = 5;
                $offset = ($page - 1) * $limit;

                $where = "1=1";
                $params = [];

                /* SEARCH */
                if (!empty($_POST['search'])) {
                    $where .= " AND (
        b.booking_reference LIKE ?
        OR s.business_name LIKE ?
    )";
                    $q = '%' . $_POST['search'] . '%';
                    array_push($params, $q, $q);
                }

                /* STATUS */
                if (!empty($_GET['status'])) {

                    if ($_POST['status'] === 'overdue') {
                        $where .= " AND b.payment_status IN ('overdue','failed')";
                    } else {
                        $where .= " AND b.payment_status = ?";
                        $params[] = $_POST['status'];
                    }
                }

                /* METHOD (IMPORTANT: ID NOT NAME) */
                if (!empty($_POST['method'])) {
                    $where .= " AND b.payment_gateway = ?";
                    $params[] = $_POST['method'];
                }

                /* COUNT */
                $count = $db->prepare("
    SELECT COUNT(*)
    FROM bookings b
    LEFT JOIN services s ON s.id = b.service_id
    WHERE $where
");
                $count->execute($params);
                $total = (int) $count->fetchColumn();
                $pages = ceil($total / $limit);

                /* DATA */
                $stmt = $db->prepare("
    SELECT
        b.id,
        b.booking_reference,
        s.business_name,
        rc.room_name,
        b.total_amount,
        b.admin_charge,
        b.net_amount,
        b.payment_status,
        DATE(b.created_at) AS paid_date,
        b.check_in,
        pg.gateway AS payment_method

    FROM bookings b
    LEFT JOIN services s ON s.id = b.service_id
    LEFT JOIN service_room_categories rc ON rc.id = b.room_category_id
    LEFT JOIN payment_gateways pg ON pg.id = b.payment_gateway

    WHERE $where
    ORDER BY {$paymentsOrder}
    LIMIT $limit OFFSET $offset
");

                $stmt->execute($params);

                echo json_encode([
                    'success' => true,
                    'data' => $stmt->fetchAll(PDO::FETCH_ASSOC),
                    'pages' => $pages,
                    'total' => $total,
                    'per_page' => $limit
                ]);
                exit;

            case 'payment_details':

                $id = (int) $_POST['id'];

                $stmt = $db->prepare("
    SELECT
        b.id,
        b.booking_reference,
        b.total_amount,
        b.admin_charge,
        b.net_amount,
        b.payment_status,
b.reference,
b.created_at,
        b.check_in,
        s.business_name,
        pg.gateway AS payment_method
    FROM bookings b
    LEFT JOIN services s ON s.id = b.service_id
    LEFT JOIN payment_gateways pg ON pg.id = b.payment_gateway
    WHERE b.id = ?
");
                $stmt->execute([$id]);

                $data = $stmt->fetch(PDO::FETCH_ASSOC);

                echo json_encode([
                    'success' => true,
                    'data' => $data
                ]);
                exit;

            case 'send_reminder':

                $id = (int) $_POST['service_id'];

                /* GET BUSINESS + OWNER EMAIL */
                $stmt = $db->prepare("
    SELECT 
        b.total_amount,
        b.check_in,
        s.business_name,
        u.full_name,
        u.email
    FROM bookings b
    LEFT JOIN services s ON s.id = b.service_id
    LEFT JOIN users u ON u.id = b.user_id
    WHERE b.id = ?
    AND u.role = 5
");
                $stmt->execute([$id]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$row || empty($row['email'])) {
                    echo json_encode(['success' => false, 'error' => 'No email found']);
                    exit;
                }

                /* ENSURE TEMPLATE EXISTS */
                ensurePaymentReminderTemplate($db);

                /* SEND EMAIL */
                $sent = sendEmailWithAttachment(
    $db,
    'certificate',
    'Business Certificate',
    $data['email'],
    $variables,
    [$filePath] // PDF attached
);

                echo json_encode([
                    'success' => $sent,
                    'debug' => $row
                ]);
                exit;

            case 'get_methods':

                $methods = $db->query("
        SELECT id, gateway 
        FROM payment_gateways 
        WHERE status='active'
    ")->fetchAll(PDO::FETCH_ASSOC);

                echo json_encode(['success' => true, 'data' => $methods]);
                exit;

            case 'escalate_payment':

                $id = (int) $_POST['id'];

                /* UPDATE STATUS */
                $update = $db->prepare("
        UPDATE bookings 
        SET payment_status = 'overdue' 
        WHERE id = ?
    ");
                $update->execute([$id]);

                /* GET USER */
                $stmt = $db->prepare("
        SELECT 
            b.total_amount,
            b.check_in,
            s.business_name,
            u.full_name,
            u.email
        FROM bookings b
        LEFT JOIN services s ON s.id = b.service_id
        LEFT JOIN users u ON u.id = b.user_id
        WHERE b.id = ?
        AND u.role = 5
    ");
                $stmt->execute([$id]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($row && $row['email']) {

                    sendEmailTemplate(
                        $db,
                        "payments",
                        "Payment Escalated",
                        $row['email'],
                        [
                            "OWNER_NAME" => $row['full_name'],
                            "BUSINESS_NAME" => $row['business_name'],
                            "AMOUNT" => number_format($row['total_amount'], 2),
                            "DUE_DATE" => $row['check_in']
                        ]
                    );
                }

                echo json_encode(['success' => true]);
                exit;

            case 'get_state_hotels':

                $stmt = $db->prepare("
        SELECT id, business_name 
        FROM services
        WHERE state_id = ?
        ORDER BY business_name ASC
    ");
                $stmt->execute([$stateId]);

                echo json_encode([
                    'success' => true,
                    'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)
                ]);
                exit;

            case 'record_payment':

                $id = (int) $_POST['id'];
                $amount = (float) $_POST['amount'];
                $method = (int) $_POST['method'];
                $reference = $_POST['reference'] ?? null;

                /* GET ADMIN RATE */
                $adminRate = (float) $db
                    ->query("SELECT COALESCE(MAX(percentage),10) FROM commission_settings")
                    ->fetchColumn();

                /* CALCULATIONS */
                $adminCharge = round($amount * ($adminRate / 100), 2);
                $netAmount = $amount - $adminCharge;

                /* UPDATE BOOKING */
                $stmt = $db->prepare("
    UPDATE bookings
    SET 
        total_amount = ?,
        admin_charge = ?,
        net_amount = ?,
        payment_gateway = ?,
        payment_status = 'paid',
        reference = ?,
        paid_at = NOW()
    WHERE id = ?
");

                $stmt->execute([
                    $amount,
                    $adminCharge,
                    $netAmount,
                    $method,
                    $reference,
                    $id
                ]);

                echo json_encode(['success' => true]);
                exit;


        }

    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }
}

/* =========================
   PAYMENT DASHBOARD STATS
========================= */

/* DEFAULT PERIOD (weekly) */
$from = date('Y-m-d', strtotime('-7 days'));
$to = date('Y-m-d');

/* =========================
   TOTAL COLLECTED (PAID TRANSACTIONS)
========================= */
/* TOTAL COLLECTED */
$stmt = $db->query("
    SELECT COALESCE(SUM(total_amount),0)
    FROM bookings
    WHERE payment_status='paid'
");
$totalCollected = (float) $stmt->fetchColumn();

/* PENDING */
$stmt = $db->query("
    SELECT COALESCE(SUM(total_amount),0), COUNT(*)
    FROM bookings
    WHERE payment_status='pending'
");
[$pendingAmount, $pendingCount] = $stmt->fetch(PDO::FETCH_NUM);

/* FAILED */
$stmt = $db->query("
    SELECT COALESCE(SUM(total_amount),0), COUNT(*)
    FROM bookings
    WHERE payment_status='failed'
");
[$overdueAmount, $overdueCount] = $stmt->fetch(PDO::FETCH_NUM);

/* ADMIN + NET */
$stmt = $db->query("
    SELECT 
        COALESCE(SUM(admin_charge),0),
        COALESCE(SUM(net_amount),0)
    FROM bookings
    WHERE payment_status='paid'
");
[$adminCharges, $netRevenue] = $stmt->fetch(PDO::FETCH_NUM);

/* =========================
   PENDING PAYMENTS (services.payment_status)
========================= */
$stmt = $db->prepare("
    SELECT 
        COALESCE(SUM(registration_fee),0) AS amount,
        COUNT(*) AS count
    FROM services
    WHERE state_id = ?
      AND payment_status = 'pending'
");
$stmt->execute([$stateId]);
$pendingRow = $stmt->fetch(PDO::FETCH_ASSOC);
$pendingAmount = (float) $pendingRow['amount'];
$pendingCount = (int) $pendingRow['count'];

/* =========================
   OVERDUE PAYMENTS
========================= */
$stmt = $db->prepare("
    SELECT 
        COALESCE(SUM(registration_fee),0) AS amount,
        COUNT(*) AS count
    FROM services
    WHERE state_id = ?
      AND payment_status = 'overdue'
");
$stmt->execute([$stateId]);
$overdueRow = $stmt->fetch(PDO::FETCH_ASSOC);
$overdueAmount = (float) $overdueRow['amount'];
$overdueCount = (int) $overdueRow['count'];

/* =========================
   ADMIN COMMISSION RATE
========================= */
$adminRate = (float) $db
    ->query("SELECT COALESCE(MAX(percentage),10) FROM commission_settings")
    ->fetchColumn();

/* =========================
   CALCULATIONS
========================= */
$adminCharges = round($totalCollected * ($adminRate / 100), 2);
$netRevenue = $totalCollected - $adminCharges;

/* =========================
   REVENUE BREAKDOWN
========================= */
$grossRevenue = $totalCollected;
$adminChargeAmount = $adminCharges;
$netRevenueToState = $netRevenue;

/* =========================
   PENDING COLLECTIONS
========================= */
$stmt = $db->prepare("
    SELECT COALESCE(SUM(registration_fee),0)
    FROM services
    WHERE state_id = ?
      AND payment_status = 'pending'
");
$stmt->execute([$stateId]);
$pendingCollections = (float) $stmt->fetchColumn();

/* PROJECTED ADMIN CHARGES */
$projectedAdminCharges = round($pendingCollections * ($adminRate / 100), 2);

/* =========================
   PAYMENT TRENDS DATA
========================= */
$fromDT = $from . ' 00:00:00';
$toDT = $to . ' 23:59:59';

/* CHECK IF WEEKLY HAS DATA */
$check = $db->prepare("
    SELECT COUNT(*)
    FROM transactions t
    INNER JOIN services s ON s.id = t.service_id
    WHERE t.type = 'classification_fee'
      AND t.status = 'paid'
      AND s.state_id = ?
      AND t.created_at BETWEEN ? AND ?
");
$check->execute([$stateId, $fromDT, $toDT]);

if ($check->fetchColumn() == 0) {
    $from = date('Y-m-01');
    $to = date('Y-m-d');
}
/* FETCH TREND DATA */
$stmt = $db->prepare("
SELECT 
    DATE_FORMAT(t.created_at,'%Y-%m') AS month,
    SUM(t.amount) AS total_amount
FROM transactions t
JOIN services s ON s.id = t.service_id
WHERE t.type='classification_fee'
AND t.status='paid'
AND s.state_id=?
AND YEAR(t.created_at)=YEAR(CURDATE())
GROUP BY DATE_FORMAT(t.created_at,'%Y-%m')
ORDER BY month ASC
");
$stmt->execute([$stateId]);
$trendData = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* JS SAFE ARRAYS */
$trendLabels = [];
$trendValues = [];

foreach ($trendData as $row) {
    $trendLabels[] = date('M Y', strtotime($row['month'] . '-01'));
    $trendValues[] = (float) $row['total_amount'];
}

/* =========================
   PAYMENTS TABLE (FIXED)
========================= */

$limit = 5;
$page = max(1, (int) ($_GET['page'] ?? 1));
$offset = ($page - 1) * $limit;

$params = [];
$where = "1=1";

/* SEARCH */
if (!empty($_GET['search'])) {
    $where .= " AND (
        b.booking_reference LIKE ?
        OR s.business_name LIKE ?
    )";
    $q = '%' . $_GET['search'] . '%';
    array_push($params, $q, $q);
}

/* STATUS */
if (!empty($_POST['status'])) {

    if ($_POST['status'] === 'overdue') {
        $where .= " AND b.payment_status IN ('overdue','failed')";
    } else {
        $where .= " AND b.payment_status = ?";
        $params[] = $_POST['status'];
    }
}
/* METHOD (ID BASED) */
if (!empty($_GET['method'])) {
    $where .= " AND b.payment_gateway = ?";
    $params[] = $_GET['method'];
}

/* COUNT */
$countStmt = $db->prepare("
    SELECT COUNT(*)
    FROM bookings b
    LEFT JOIN services s ON s.id = b.service_id
    WHERE $where
");
$countStmt->execute($params);
$totalRows = $countStmt->fetchColumn();
$totalPages = ceil($totalRows / $limit);
$pager = paginate((int) $totalRows, (int) $limit);

/* DATA */
$stmt = $db->prepare("
    SELECT
        b.id,
        b.booking_reference AS payment_code,
        s.business_name,
        rc.room_name,
        b.total_amount AS amount,
        b.admin_charge,
        b.net_amount,
        b.payment_status AS status,
        DATE(b.created_at) AS paid_date,
        b.check_in AS due_date,
        pg.gateway AS payment_method

    FROM bookings b
    LEFT JOIN services s ON s.id = b.service_id
    LEFT JOIN service_room_categories rc ON rc.id = b.room_category_id
    LEFT JOIN payment_gateways pg ON pg.id = b.payment_gateway

    WHERE $where
    ORDER BY {$paymentsOrder}
    LIMIT $limit OFFSET $offset
");

$stmt->execute($params);
$payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

include "../../includes/header.php";
include "../../includes/stateadmin-sidebar.php";
?>

<style>
    :root {
        --amenaprimary: #0d5c63;
        --amenaprimary-light: #1a7a83;
        --amenaprimary-dark: #094147;
        --amenasecondary: #c9a96e;
        --amenalight: #f8f9fa;
        --amenadark: #1a2a2e;
        --admin-charges: #8B4513;
        /* Brown color for admin charges */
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

    .chart-container {
        position: relative;
        height: 400px;
        width: 100%;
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

    .status-paid {
        background-color: #d1fae5;
        color: #065f46;
    }

    .status-pending {
        background-color: #fef3cd;
        color: #856404;
    }

    .status-overdue {
        background-color: #fee2e2;
        color: #991b1b;
    }

    .status-refunded {
        background-color: #e0f2fe;
        color: #0369a1;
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

    .payment-chart {
        height: 300px;
        background: #f8f9fa;
        border-radius: 8px;
        display: flex;
        align-items: center;
        justify-content: center;
        margin-bottom: 1.5rem;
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
</style>

<!--end::App Main--> <!--begin::App Main-->
<main class="app-main">
    <div class="container-fluid py-4">
        <!-- Page Header -->
        <div class="page-header">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h1 class="h2 fw-bold text-primary">Rating Fee Payment Management</h1>
                    <p class="text-muted">Manage and track rating fee payments with super admin charges</p>
                </div>
                <div>
                    <button class="btn btn-success me-2">
                        <i class="bi bi-file-earmark-excel-fill me-2"></i> Export
                    </button>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addPaymentModal">
                        <i class="bi bi-plus-circle me-2"></i> Record Payment
                    </button>
                </div>
            </div>
        </div>

        <!-- Period Selector -->
        <div class="period-selector">
            <button class="period-btn active" data-period="weekly">Weekly</button>
            <button class="period-btn" data-period="monthly">Monthly</button>
            <button class="period-btn" data-period="yearly">Yearly</button>
            <button class="period-btn" data-period="custom">Custom Range</button>
        </div>

        <!-- Date Range Picker (Visible for Custom Range) -->
        <div class="card mb-4" id="customDateRange" style="display: none;">
            <div class="card-body">
                <h5 class="card-title">Select Date Range</h5>
                <div class="date-range-picker">
                    <div class="form-group">
                        <label class="form-label">From Date</label>
                        <input type="date" class="form-control" id="fromDate" value="2023-12-01">
                    </div>
                    <div class="form-group">
                        <label class="form-label">To Date</label>
                        <input type="date" class="form-control" id="toDate" value="2023-12-31">
                    </div>
                    <div class="form-group">
                        <button class="btn btn-primary" id="applyDateRange">Apply Range</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Summary Cards -->
        <div class="row mb-4">

            <!-- Total Collected -->
            <div class="col-md-3">
                <div class="card stats-card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h5 class="card-title text-muted">Total Collected</h5>
                                <h2 class="mb-0">₦<?= number_format((float) $totalCollected, 2) ?></h2>
                            </div>
                            <div class="align-self-center">
                                <span class="text-success fs-1">
                                    <i class="bi bi-currency-exchange"></i>
                                </span>
                            </div>
                        </div>
                        <p class="text-muted mb-0">
                            From <?= date('d M Y', strtotime($from)) ?> to <?= date('d M Y', strtotime($to)) ?>
                        </p>
                    </div>
                </div>
            </div>

            <!-- Pending Payments -->
            <div class="col-md-3">
                <div class="card stats-card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h5 class="card-title text-muted">Pending Payments</h5>
                                <h2 class="mb-0">₦<?= number_format($pendingAmount, 2) ?></h2>
                            </div>
                            <div class="align-self-center">
                                <span class="text-warning fs-1">
                                    <i class="bi bi-clock-history"></i>
                                </span>
                            </div>
                        </div>
                        <p class="text-muted mb-0"><?= $pendingCount ?> businesses</p>
                    </div>
                </div>
            </div>

            <!-- Overdue Payments -->
            <div class="col-md-3">
                <div class="card stats-card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h5 class="card-title text-muted">Overdue</h5>
                                <h2 class="mb-0">₦<?= number_format($overdueAmount, 2) ?></h2>
                            </div>
                            <div class="align-self-center">
                                <span class="text-danger fs-1">
                                    <i class="bi bi-exclamation-triangle"></i>
                                </span>
                            </div>
                        </div>
                        <p class="text-muted mb-0"><?= $overdueCount ?> businesses</p>
                    </div>
                </div>
            </div>

            <!-- Admin Charges -->
            <div class="col-md-3">
                <div class="card admin-charges-card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h5 class="card-title text-muted">Admin Charges</h5>
                                <h2 class="mb-0">₦<?= number_format($adminCharges, 2) ?></h2>
                                <span class="admin-percentage-badge"><?= number_format($adminRate, 2) ?>%</span>
                            </div>
                            <div class="align-self-center">
                                <span class="fs-1" style="color: var(--admin-charges);">
                                    <i class="bi bi-building-gear"></i>
                                </span>
                            </div>
                        </div>
                        <p class="text-muted mb-0">From total collected</p>
                    </div>
                </div>
            </div>

        </div>

        <!-- Revenue Breakdown -->
        <div class="row mb-4">

            <!-- Gross Revenue -->
            <div class="col-md-6">
                <div class="summary-card">
                    <div class="row">
                        <div class="col-md-8">
                            <h3>₦
                                <?= number_format((float) $totalCollected, 2) ?>
                            </h3>
                            <p>Total Rating Fee Revenue (Current Period)</p>
                        </div>
                        <div class="col-md-4 text-end">
                            <div class="fs-6 opacity-75">
                                Period:
                                <?= date('d M Y', strtotime($from)) ?> –
                                <?= date('d M Y', strtotime($to)) ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>


            <!-- Admin Charges Summary -->
            <div class="col-md-6">
                <div class="admin-charges-summary">
                    <div class="row">
                        <div class="col-md-8">
                            <h3>₦
                                <?= number_format($adminCharges, 2) ?>
                            </h3>
                            <p>Super Admin Charges (
                                <?= number_format($adminRate, 2) ?>%)
                            </p>
                        </div>
                        <div class="col-md-4 text-end">
                            <div class="fs-5">Net: ₦
                                <?= number_format($netRevenue, 2) ?>
                            </div>
                            <div class="fs-6 opacity-75">After admin charges</div>
                        </div>
                    </div>
                </div>
            </div>

        </div>


        <!-- Detailed Revenue Breakdown -->
        <div class="card mb-4 p-4">
            <h5 class="card-title">Revenue Breakdown</h5>
            <div class="card-body">

                <div class="revenue-breakdown">

                    <div class="breakdown-item">
                        <span class="breakdown-label">Total Gross Revenue</span>
                        <span class="breakdown-value">
                            ₦
                            <?= number_format($grossRevenue, 2) ?>
                        </span>
                    </div>

                    <div class="breakdown-item">
                        <span class="breakdown-label">
                            Super Admin Charges (
                            <?= number_format($adminRate, 2) ?>%)
                        </span>
                        <span class="breakdown-value admin-charges-cell">
                            - ₦
                            <?= number_format($adminChargeAmount, 2) ?>
                        </span>
                    </div>

                    <div class="breakdown-item">
                        <span class="breakdown-label">Net Revenue to State</span>
                        <span class="breakdown-value" style="color: var(--amenaprimary);">
                            ₦
                            <?= number_format($netRevenueToState, 2) ?>
                        </span>
                    </div>

                    <div class="breakdown-item">
                        <span class="breakdown-label">Pending Collections</span>
                        <span class="breakdown-value">
                            ₦
                            <?= number_format($pendingCollections, 2) ?>
                        </span>
                    </div>

                    <div class="breakdown-item">
                        <span class="breakdown-label">Projected Admin Charges</span>
                        <span class="breakdown-value admin-charges-cell">
                            ₦
                            <?= number_format($projectedAdminCharges, 2) ?>
                        </span>
                    </div>

                </div>
            </div>
        </div>

        <!-- Payment Trends Chart -->
        <div class="card mb-4 p-4">
            <h5 class="card-title">Payment Trends & Admin Charges</h5>
            <div class="card-body">

                <div class="chart-container">
                    <canvas id="paymentTrendsChart" height="200"></canvas>
                </div>

            </div>
        </div>


        <!-- Filters -->
        <div class="card mb-4 p-4">
            <h5 class="card-title">Filter Payments</h5>
            <div class="card-body">
                <form id="filterForm" class="row g-3 mb-4">
                    <div class="col-md-3">
                        <input class="form-control" name="search" placeholder="Business / ID / Reference"
                            value="<?= htmlspecialchars($_GET['search'] ?? '') ?>">
                    </div>

                    <div class="col-md-2">
                        <select class="form-select" name="status">
                            <option value="">All Status</option>
                            <?php foreach (['paid', 'pending', 'overdue', 'refunded'] as $s): ?>
                                <option value="<?= $s ?>" <?= ($_GET['status'] ?? '') === $s ? 'selected' : '' ?>>
                                    <?= ucfirst($s) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-2">
                        <select class="form-select" name="method">
                            <option value="">All Methods</option>

                            <?php
                            $gws = $db->query("SELECT id, gateway FROM payment_gateways WHERE status='active'")->fetchAll();
                            foreach ($gws as $g):
                                ?>
                                <option value="<?= $g['id'] ?>" <?= ($_GET['method'] ?? '') == $g['id'] ? 'selected' : '' ?>>
                                    <?= ucfirst($g['gateway']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-2">
                        <button class="btn btn-primary w-100">Apply</button>
                    </div>
                </form>

            </div>
        </div>

        <!-- Payments Table -->
        <div class="card">
            <div class="card-body">
                <div class="table-responsive">
                    <table data-sort-default="-paid" class="table table-hover">
                        <thead>
                            <tr>
                                <th data-sort-key="id">#</th>
                                <th data-sort-key="code">Payment ID</th>
                                <th data-sort-key="business">Business</th>
                                <th data-sort-key="type">Type</th>
                                <th data-sort-key="amount">Amount</th>
                                <th data-sort-key="admin">Admin Charge</th>
                                <th data-sort-key="net">Net Amount</th>
                                <th data-sort-key="due">Due Date</th>
                                <th data-sort-key="paid">Paid Date</th>
                                <th data-sort-key="status">Status</th>
                                <th data-sort-key="method">Method</th>
                                <th>Actions</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php if (!$payments): ?>
                                <tr>
                                    <td colspan="12" class="text-center text-muted">
                                        No payments found
                                    </td>
                                </tr>
                            <?php endif; ?>

                            <?php foreach ($payments as $i => $p): ?>
                                <tr>

                                    <!-- INDEX -->
                                    <td><?= ($page - 1) * $limit + $i + 1 ?></td>

                                    <!-- PAYMENT ID (BOOKING REF) -->
                                    <td><?= htmlspecialchars($p['payment_code']) ?></td>

                                    <!-- BUSINESS -->
                                    <td>
                                        <strong><?= htmlspecialchars($p['business_name'] ?? '-') ?></strong>
                                    </td>

                                    <!-- TYPE (ROOM NAME) -->
                                    <td><?= htmlspecialchars($p['room_name'] ?? 'Room Booking') ?></td>

                                    <!-- AMOUNT -->
                                    <td class="amount-cell">
                                        ₦<?= number_format($p['amount'], 2) ?>
                                    </td>

                                    <!-- ADMIN -->
                                    <td class="admin-charges-cell">
                                        ₦<?= number_format($p['admin_charge'], 2) ?>
                                    </td>

                                    <!-- NET -->
                                    <td class="amount-cell">
                                        ₦<?= number_format($p['net_amount'], 2) ?>
                                    </td>

                                    <!-- DUE DATE -->
                                    <td><?= $p['due_date'] ?></td>

                                    <!-- PAID DATE -->
                                    <td><?= $p['paid_date'] ?></td>

                                    <!-- STATUS -->
                                    <td>
                                        <span class="status-badge status-<?= $p['status'] ?>">
                                            <?= ucfirst($p['status']) ?>
                                        </span>
                                    </td>

                                    <!-- METHOD -->
                                    <td>
                                        <?= $p['payment_method'] ?? '-' ?? ucfirst($p['payment_method'] ?? '-') ?>
                                    </td>

                                    <!-- ACTIONS -->
                                    <td>
                                        <div class="btn-group btn-group-sm">

                                            <!-- VIEW -->
                                            <button class="btn btn-outline-info" data-bs-toggle="modal"
                                                data-bs-target="#paymentDetailsModal" data-id="<?= $p['id'] ?>">
                                                <i class="bi bi-eye"></i>
                                            </button>

                                            <!-- RECORD PAYMENT -->
                                            <button class="btn btn-outline-success" data-bs-toggle="modal"
                                                data-bs-target="#recordPaymentModal" data-id="<?= $p['id'] ?>">
                                                <i class="bi bi-cash-stack"></i>
                                            </button>

                                            <!-- REMINDER -->
                                            <?php if ($p['status'] === 'pending'): ?>
                                                <button class="btn btn-outline-warning" data-id="<?= $p['id'] ?>">
                                                    <i class="bi bi-send"></i>
                                                </button>
                                            <?php endif; ?>

                                            <!-- ESCALATE -->
                                            <?php if ($p['status'] !== 'paid'): ?>
                                                <button class="btn btn-outline-danger btn-escalate" data-id="<?= $p['id'] ?>">
                                                    <i class="bi bi-exclamation-diamond"></i>
                                                </button>
                                            <?php endif; ?>

                                        </div>
                                    </td>

                                </tr>
                            <?php endforeach; ?>
                        </tbody>

                    </table>

                </div>

                <?= pagination_links($pager) ?>

            </div>
        </div>
    </div>
</main>

<!-- Add Payment Modal -->
<div class="modal fade" id="addPaymentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Record New Payment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="addPaymentForm">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Select Business</label>
                            <select class="form-select" name="business" id="businessDropdown" required>
                                <option value="">Loading...</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Payment Amount</label>
                            <input type="number" class="form-control" name="amount" placeholder="Enter amount" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Payment Date</label>
                            <input type="date" class="form-control" name="paymentDate" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Due Date</label>
                            <input type="date" class="form-control" name="dueDate" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Payment Method</label>
                            <select class="form-select" name="paymentMethod" id="add_method" required>
                                <option value="">Loading...</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Transaction Reference</label>
                            <input type="text" class="form-control" name="reference"
                                placeholder="Enter reference number">
                        </div>
                        <div class="col-12">
                            <div class="alert alert-info">
                                <strong>Admin Charges Calculation:</strong><br>
                                <strong>Payment Amount:</strong> ₦<span id="paymentAmountPreview">0</span><br>
                                <strong>Super Admin Charge (10%):</strong> ₦<span id="adminChargePreview">0</span><br>
                                <strong>Net to State:</strong> ₦<span id="netAmountPreview">0</span>
                            </div>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Notes</label>
                            <textarea class="form-control" rows="3" placeholder="Additional notes"></textarea>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary" type="submit" form="addPaymentForm">Record Payment</button>
            </div>
        </div>
    </div>
</div>

<!-- Record Payment Modal -->
<div class="modal fade" id="recordPaymentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Record Payment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">

                <p>Business: <strong id="rp_business"></strong></p>

                <input type="hidden" id="rp_id">

                <div class="mb-3">
                    <label class="form-label">Amount</label>
                    <input type="number" class="form-control" id="rp_amount">
                </div>

                <div class="mb-3">
                    <label class="form-label">Payment Method</label>
                    <select class="form-select" id="rp_method"></select>
                </div>

                <div class="mb-3">
                    <label class="form-label">Reference</label>
                    <input type="text" class="form-control" id="rp_reference">
                </div>

                <div class="alert alert-info">
                    <strong>Admin Charge:</strong> ₦<span id="rp_admin">0</span><br>
                    <strong>Net:</strong> ₦<span id="rp_net">0</span>
                </div>

            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-success">Confirm Payment</button>
            </div>
        </div>
    </div>
</div>

<!-- Payment Details Modal -->
<div class="modal fade" id="paymentDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Payment Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6">
                        <p><strong>Payment ID:</strong> <span id="d_payment_id"></span></p>
                        <p><strong>Business:</strong> <span id="d_business"></span></p>
                        <p><strong>Amount:</strong> ₦<span id="d_amount"></span></p>
                        <p><strong>Admin Charge:</strong> ₦<span id="d_admin"></span></p>
                    </div>
                    <div class="col-md-6">
                        <p><strong>Net:</strong> ₦<span id="d_net"></span></p>
                        <p><strong>Due Date:</strong> <span id="d_due"></span></p>
                        <p><strong>Paid Date:</strong> <span id="d_paid"></span></p>
                        <p><strong>Method:</strong> <span id="d_method"></span></p>
                    </div>
                </div>

                <div class="mt-2">
                    <strong>Status:</strong>
                    <span id="d_status"></span>
                </div>

                <div class="mt-2">
                    <strong>Reference:</strong>
                    <span id="d_reference"></span>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button class="btn btn-primary">Print Receipt</button>
            </div>
        </div>
    </div>
</div>

<!-- Refund Details Modal -->
<div class="modal fade" id="refundDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Refund Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p><strong>Original Payment:</strong> PAY-00126</p>
                <p><strong>Business:</strong> Sunrise Restaurant</p>
                <p><strong>Refund Amount:</strong> ₦120,000</p>
                <p><strong>Admin Charge Refund:</strong> ₦12,000</p>
                <p><strong>Refund Date:</strong> 20 Dec 2023</p>
                <p><strong>Reason:</strong> Duplicate payment</p>
                <p><strong>Processed By:</strong> Admin User</p>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!--end::App Main-->


<script>
    function postAjax(data) {
        return fetch(location.href, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams(data)
        }).then(r => r.json());
    }

    /* =====================
       DETAILS / RECEIPT
    ===================== */
    document.addEventListener('click', e => {

        const btn = e.target.closest('[data-bs-target="#paymentDetailsModal"]');
        if (!btn) return;

        const id = btn.dataset.id;

        postAjax({
            ajax: 1,
            action: 'payment_details',
            id: id
        }).then(r => {

            if (!r.success || !r.data) {
                console.log("No data", r);
                return;
            }

            const d = r.data;

            document.getElementById('d_payment_id').innerText = d.booking_reference ?? '-';
            document.getElementById('d_business').innerText = d.business_name ?? '-';
            document.getElementById('d_amount').innerText = Number(d.total_amount || 0).toLocaleString();
            document.getElementById('d_admin').innerText = Number(d.admin_charge || 0).toLocaleString();
            document.getElementById('d_net').innerText = Number(d.net_amount || 0).toLocaleString();

            document.getElementById('d_due').innerText = d.check_in ?? '-';
            document.getElementById('d_paid').innerText = d.created_at ?? '-';
            document.getElementById('d_method').innerText = d.payment_method ?? '-';

            document.getElementById('d_status').innerHTML =
                `<span class="status-badge status-${d.payment_status}">
                ${d.payment_status}
            </span>`;

            document.getElementById('d_reference').innerText = d.reference ?? '-';
        });
    });

    document.querySelector('#addPaymentModal')
        .addEventListener('show.bs.modal', loadStateHotels);
    function loadStateHotels() {
        postAjax({
            ajax: 1,
            action: 'get_state_hotels'
        }).then(r => {

            if (!r.success) return;

            let html = '<option value="">Choose Business</option>';

            r.data.forEach(h => {
                html += `<option value="${h.id}">${h.business_name}</option>`;
            });

            document.getElementById('businessDropdown').innerHTML = html;
        });
    }


    document.addEventListener('click', e => {

        const btn = e.target.closest('[data-bs-target="#recordPaymentModal"]');
        if (!btn) return;

        const id = btn.dataset.id;

        /* GET PAYMENT DETAILS */
        postAjax({
            ajax: 1,
            action: 'payment_details',
            id: id
        }).then(r => {

            if (!r.success) return;

            const d = r.data;

            document.getElementById('rp_id').value = d.id;
            document.getElementById('rp_business').innerText = d.business_name;
            document.getElementById('rp_amount').value = d.total_amount;
            document.getElementById('rp_reference').value = d.reference ?? '';

        });

        /* LOAD PAYMENT METHODS */
        postAjax({ ajax: 1, action: 'get_methods' })
            .then(r => {

                if (!r.success) return;

                let html = '<option value="">Select</option>';

                r.data.forEach(g => {
                    html += `<option value="${g.id}">${g.gateway}</option>`;
                });

                document.getElementById('rp_method').innerHTML = html;
            });

    });
</script>

<script>
    let currentServiceId = null;

    document.addEventListener('click', e => {
        const btn = e.target.closest('[data-bs-target="#recordPaymentModal"]');
        if (!btn) return;
        currentServiceId = btn.dataset.id;
    });

    document.querySelector('#recordPaymentModal .btn-success')
        .addEventListener('click', () => {

            postAjax({
                ajax: 1,
                action: 'record_payment',
                id: currentServiceId,
                amount: document.getElementById('rp_amount').value,
                method: document.getElementById('rp_method').value,
                reference: document.getElementById('rp_reference').value
            }).then(r => {
                if (r.success) location.reload();
            });
        });

    function renderTable(rows) {

        const tbody = document.querySelector('tbody');
        tbody.innerHTML = '';

        if (!rows.length) {
            tbody.innerHTML = `<tr><td colspan="12" class="text-center">No data</td></tr>`;
            return;
        }

        rows.forEach((p, i) => {

            tbody.innerHTML += `
        <tr>
            <td>${i + 1}</td>
            <td>${p.booking_reference}</td>
            <td><strong>${p.business_name ?? '-'}</strong></td>
            <td>${p.room_name ?? 'Room Booking'}</td>
            <td>₦${Number(p.total_amount).toLocaleString()}</td>
            <td>₦${Number(p.admin_charge).toLocaleString()}</td>
            <td>₦${Number(p.net_amount).toLocaleString()}</td>
            <td>${p.check_in}</td>
            <td>${p.paid_date}</td>
            <td>${p.payment_status}</td>
            <td>${p.payment_method ?? '-'}</td>
            <td>-</td>
        </tr>`;
        });
    }

    function renderPagination(total, perPage, currentPage) {
        const nav = document.querySelector('nav[data-pager="server"]');
        if (!nav) return;
        nav.hidden = false;
        TableTools.renderPager(nav, currentPage, perPage, total, loadPayments);
    }

    document.addEventListener('click', e => {
        const btn = e.target.closest('.btn-escalate');
        if (!btn) return;

        if (!confirm('Escalate this payment?')) return;

        postAjax({
            ajax: 1,
            action: 'escalate_payment',
            id: btn.dataset.id
        }).then(r => {
            alert(r.success ? 'Escalated!' : 'Failed');
        });
    });
</script>

<script>
    document.addEventListener('click', e => {
        const btn = e.target.closest('.btn-outline-warning');
        if (!btn || !btn.dataset.id) return;

        if (!confirm('Send payment reminder?')) return;

        postAjax({
            ajax: 1,
            action: 'send_reminder',
            service_id: btn.dataset.id
        }).then(r => {
            alert(r.success ? 'Reminder sent' : 'Failed');
        });
    });
</script>

<script>
    let currentPage = 1;
    /* LOAD STATS */
    function loadStats() {
        postAjax({ ajax: 1, action: 'payment_stats' }).then(r => {
            if (!r.success) return;
            const s = r.stats;
            document.querySelectorAll('.stats-card h2')[0].innerText = '₦' + Number(s.total_collected).toLocaleString();
            document.querySelectorAll('.stats-card h2')[1].innerText = '₦' + Number(s.pending_amount).toLocaleString();
            document.querySelectorAll('.stats-card h2')[2].innerText = '₦' + Number(s.overdue_amount).toLocaleString();
            document.querySelector('.admin-charges-card h2').innerText = '₦' + Number(s.admin_charges).toLocaleString();
            document.querySelector('.admin-percentage-badge').innerText = s.admin_rate + '%';
        });
    }

    /* LOAD PAYMENTS */
    function loadPayments(page = 1) {

        const search = document.querySelector('[name="search"]').value;
        const status = document.querySelector('[name="status"]').value;
        const method = document.querySelector('[name="method"]').value;

        postAjax({
            ajax: 1,
            action: 'filter_payments',
            page: page,
            search: search,
            status: status,
            method: method
        }).then(r => {

            if (!r.success) return;

            renderTable(r.data);
            renderPagination(r.total, r.per_page, page);
        });
    }

    /* PERIOD SUMMARY */
    function loadSummary(period) {
        const data = { ajax: 1, action: 'payment_summary', period };
        if (period === 'custom') {
            data.from = document.getElementById('fromDate').value;
            data.to = document.getElementById('toDate').value;
        }
        postAjax(data).then(r => {
            if (!r.success) return;
            const d = r.data;
            document.querySelectorAll('.stats-card h2')[0].innerText = '₦' + Number(d.totalCollected).toLocaleString();
            document.querySelectorAll('.stats-card h2')[1].innerText = '₦' + Number(d.pendingAmount).toLocaleString();
            document.querySelectorAll('.stats-card h2')[2].innerText = '₦' + Number(d.overdueAmount).toLocaleString();
            document.querySelector('.admin-charges-card h2').innerText = '₦' + Number(d.adminCharges).toLocaleString();
        });
    }

    /* INIT */
    loadStats();
</script>


<script>
    /* ============================
       PERIOD SELECTOR + STATS
    ============================ */
    const periodButtons = document.querySelectorAll('.period-btn');
    const customBox = document.getElementById('customDateRange');

    function formatMoney(n) {
        return '₦' + Number(n).toLocaleString();
    }

    function loadSummary(period = 'weekly') {
        const data = {
            ajax: 1,
            action: 'payment_summary',
            period: period
        };

        if (period === 'custom') {
            data.from = document.getElementById('fromDate').value;
            data.to = document.getElementById('toDate').value;
        }

        postAjax(data).then(r => {
            if (!r.success) return;

            const d = r.data;

            /* SUMMARY CARDS */
            document.querySelectorAll('.stats-card h2')[0].innerText = formatMoney(d.totalCollected);
            document.querySelectorAll('.stats-card h2')[1].innerText = formatMoney(d.pendingAmount);
            document.querySelectorAll('.stats-card h2')[2].innerText = formatMoney(d.overdueAmount);

            document.querySelector('.admin-charges-card h2').innerText = formatMoney(d.adminCharges);
            document.querySelector('.admin-percentage-badge').innerText = d.adminRate + '%';

            /* SUB TEXTS */
            document.querySelectorAll('.stats-card p')[1].innerText =
                d.pendingCount + ' businesses';

            document.querySelectorAll('.stats-card p')[2].innerText =
                d.overdueCount + ' businesses';

            /* REVENUE BREAKDOWN */
            document.querySelector('.summary-card h3').innerText = formatMoney(d.totalCollected);
            document.querySelector('.admin-charges-summary h3').innerText = formatMoney(d.adminCharges);
            document.querySelector('.admin-charges-summary .fs-5').innerText =
                'Net: ' + formatMoney(d.netRevenue);
        });
    }

    /* PERIOD BUTTONS */
    periodButtons.forEach(btn => {
        btn.addEventListener('click', () => {
            periodButtons.forEach(b => b.classList.remove('active'));
            btn.classList.add('active');

            const period = btn.dataset.period;
            customBox.style.display = (period === 'custom') ? 'block' : 'none';

            loadSummary(period);
        });
    });

    /* APPLY CUSTOM RANGE */
    document.getElementById('applyDateRange').onclick = () => {
        loadSummary('custom');
    };

    /* INIT */
    loadSummary('weekly');
</script>
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const labels = <?= json_encode($trendLabels) ?>;
        const values = <?= json_encode($trendValues) ?>;
        if (!labels.length) return;

        new Chart(document.getElementById('paymentTrendsChart'), {
            type: 'line',
            data: {
                labels, datasets: [{
                    data: values,
                    borderColor: '#198754',
                    backgroundColor: 'rgba(25,135,84,.15)',
                    fill: true,
                    tension: .3
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } }
            }
        });
    });
</script>

<script>
    document.getElementById('filterForm').addEventListener('submit', function (e) {
        e.preventDefault();
        loadPayments(1);
    });
</script>

<script>
    const ADMIN_RATE = <?= $adminRate ?>; // from PHP

    function calculateAdmin() {

        const amount = parseFloat(document.getElementById('rp_amount').value) || 0;

        const admin = (amount * ADMIN_RATE / 100);
        const net = amount - admin;

        document.getElementById('rp_admin').innerText = admin.toLocaleString(undefined, { maximumFractionDigits: 2 });
        document.getElementById('rp_net').innerText = net.toLocaleString(undefined, { maximumFractionDigits: 2 });
    }

    // trigger when typing
    document.addEventListener('input', e => {
        if (e.target.id === 'rp_amount') {
            calculateAdmin();
        }
    });

    // trigger when modal opens
    document.addEventListener('click', e => {
        const btn = e.target.closest('[data-bs-target="#recordPaymentModal"]');
        if (!btn) return;

        setTimeout(calculateAdmin, 300); // after data loads
    });


</script>
<script>
    function loadPaymentMethodsForAdd() {

        postAjax({ ajax: 1, action: 'get_methods' })
            .then(r => {

                if (!r.success) return;

                let html = '<option value="">Select Method</option>';

                r.data.forEach(g => {
                    html += `<option value="${g.id}">${g.gateway}</option>`;
                });

                document.getElementById('add_method').innerHTML = html;
            });
    }

    // trigger when modal opens
    document.querySelector('#addPaymentModal')
        .addEventListener('show.bs.modal', loadPaymentMethodsForAdd);
</script>

<script>
    const ADMIN_RATE = <?= $adminRate ?>;

    function updatePreview() {

        const amount = parseFloat(document.getElementById('add_amount').value) || 0;

        const admin = (amount * ADMIN_RATE / 100);
        const net = amount - admin;

        document.getElementById('paymentAmountPreview').innerText =
            amount.toLocaleString(undefined, { maximumFractionDigits: 2 });

        document.getElementById('adminChargePreview').innerText =
            admin.toLocaleString(undefined, { maximumFractionDigits: 2 });

        document.getElementById('netAmountPreview').innerText =
            net.toLocaleString(undefined, { maximumFractionDigits: 2 });
    }

    // 🔥 LIVE calculation
    document.getElementById('add_amount').addEventListener('input', updatePreview);

    // 🔥 RESET when modal opens
    document.getElementById('addPaymentModal').addEventListener('show.bs.modal', () => {

        document.getElementById('add_amount').value = '';

        document.getElementById('paymentAmountPreview').innerText = '0';
        document.getElementById('adminChargePreview').innerText = '0';
        document.getElementById('netAmountPreview').innerText = '0';
    });
</script>

<?php include "../../includes/footer.php"; ?>