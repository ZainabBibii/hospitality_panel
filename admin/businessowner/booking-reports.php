<?php
$page_title = "Revenue Reports";
require_once "../../config/auth.php";
requireRole(ROLE_OWNER);
require_once "../../config/db.php";

$ownerId = $_SESSION['user_id'];

/* ==============================
   AJAX: LOAD LGA BY STATE
============================== */
if (isset($_GET['ajax']) && $_GET['ajax'] === 'get_lgas') {

    $stateId = $_GET['state_id'] ?? '';

    if ($stateId == '') {
        echo json_encode([]);
        exit;
    }

    $stmt = $db->prepare("
        SELECT DISTINCT l.id, l.name
        FROM services s
        JOIN lgas l ON l.id = s.lga_id
        WHERE s.owner_id = :owner_id
          AND s.state_id = :state_id
        ORDER BY l.name ASC
    ");

    $stmt->execute([
        'owner_id' => $ownerId,
        'state_id' => $stateId
    ]);

    echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
    exit;
}

/* ==============================
   FILTER INPUTS
============================== */
$range = $_GET['range'] ?? '30';
$state = $_GET['state'] ?? '';
$lga = $_GET['lga'] ?? '';
$service = $_GET['service'] ?? '';
$status = $_GET['status'] ?? '';

$dateCondition = "";
$prevCondition = "";

switch ($range) {
    case '7':
        $dateCondition = "AND b.created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
        $prevCondition = "AND b.created_at BETWEEN DATE_SUB(CURDATE(), INTERVAL 14 DAY) AND DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
        break;
    case '30':
        $dateCondition = "AND b.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
        $prevCondition = "AND b.created_at BETWEEN DATE_SUB(CURDATE(), INTERVAL 60 DAY) AND DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
        break;
    case '90':
        $dateCondition = "AND b.created_at >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)";
        $prevCondition = "AND b.created_at BETWEEN DATE_SUB(CURDATE(), INTERVAL 180 DAY) AND DATE_SUB(CURDATE(), INTERVAL 90 DAY)";
        break;
    case '365':
        $dateCondition = "AND b.created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)";
        $prevCondition = "AND b.created_at BETWEEN DATE_SUB(CURDATE(), INTERVAL 24 MONTH) AND DATE_SUB(CURDATE(), INTERVAL 12 MONTH)";
        break;
}

/* ==============================
   FILTER CONDITIONS
============================== */
$filterCondition = "";
$params = ['owner_id' => $ownerId];

if ($state !== '') {
    $filterCondition .= " AND s.state_id = :state";
    $params['state'] = $state;
}

if ($lga !== '') {
    $filterCondition .= " AND s.lga_id = :lga";
    $params['lga'] = $lga;
}

if ($service !== '') {
    $filterCondition .= " AND b.service_id = :service";
    $params['service'] = $service;
}

if ($status !== '') {
    $filterCondition .= " AND b.booking_status = :status";
    $params['status'] = $status;
}

/* ==============================
   CURRENT KPIs
============================== */
$stmt = $db->prepare("
    SELECT 
        COUNT(*) total_bookings,
        SUM(CASE WHEN b.payment_status='paid' THEN b.net_amount ELSE 0 END) revenue,
        SUM(b.booking_status='confirmed') confirmed,
        SUM(b.booking_status='pending') pending,
        SUM(b.booking_status='cancelled') cancelled,
        AVG(b.net_amount) avg_booking
    FROM bookings b
    JOIN services s ON s.id = b.service_id
    WHERE b.owner_id=:owner_id
    $dateCondition
    $filterCondition
");
$stmt->execute($params);
$current = $stmt->fetch(PDO::FETCH_ASSOC);

/* ==============================
   PREVIOUS KPIs
============================== */
$stmt = $db->prepare("
    SELECT 
        COUNT(*) total_bookings,
        SUM(CASE WHEN b.payment_status='paid' THEN b.net_amount ELSE 0 END) revenue
    FROM bookings b
    JOIN services s ON s.id = b.service_id
    WHERE b.owner_id=:owner_id
    $prevCondition
    $filterCondition
");
$stmt->execute($params);
$previous = $stmt->fetch(PDO::FETCH_ASSOC);

/* ==============================
   PERCENT CHANGE
============================== */
function percentChange($cur, $prev)
{
    if ($prev == 0)
        return 0;
    return round((($cur - $prev) / $prev) * 100);
}

$kpi = [
    'revenue' => [
        'value' => $current['revenue'] ?? 0,
        'change' => percentChange($current['revenue'] ?? 0, $previous['revenue'] ?? 0)
    ],
    'bookings' => [
        'value' => $current['total_bookings'] ?? 0,
        'change' => percentChange($current['total_bookings'] ?? 0, $previous['total_bookings'] ?? 0)
    ],
    'pending' => ['value' => $current['pending'] ?? 0],
    'cancelled' => ['value' => $current['cancelled'] ?? 0],
    'avg_booking' => ['value' => $current['avg_booking'] ?? 0],
];

/* ==============================
   REVENUE OVER TIME
============================== */
$stmt = $db->prepare("
    SELECT DATE(b.created_at) date,
           SUM(b.net_amount) total
    FROM bookings b
    JOIN services s ON s.id = b.service_id
    WHERE b.owner_id=:owner_id
      AND b.payment_status='paid'
    $dateCondition
    $filterCondition
    GROUP BY DATE(b.created_at)
    ORDER BY DATE(b.created_at)
");
$stmt->execute($params);
$revenueChart = $stmt->fetchAll(PDO::FETCH_ASSOC);
$chartLabels = array_column($revenueChart, 'date');
$chartData = array_column($revenueChart, 'total');

/* ==============================
   REVENUE BY SERVICE
============================== */
$stmt = $db->prepare("
    SELECT s.business_name label,
           SUM(b.net_amount) total
    FROM bookings b
    JOIN services s ON s.id = b.service_id
    WHERE b.owner_id=:owner_id
      AND b.payment_status='paid'
    $dateCondition
    $filterCondition
    GROUP BY s.id
    ORDER BY total DESC
    LIMIT 5
");
$stmt->execute($params);
$serviceChart = $stmt->fetchAll(PDO::FETCH_ASSOC);
$serviceLabels = array_column($serviceChart, 'label');
$serviceData = array_column($serviceChart, 'total');

/* ==============================
   BOOKINGS BY STATUS
============================== */
$stmt = $db->prepare("
    SELECT b.booking_status label,
           COUNT(*) total
    FROM bookings b
    JOIN services s ON s.id = b.service_id
    WHERE b.owner_id=:owner_id
    $dateCondition
    $filterCondition
    GROUP BY b.booking_status
");
$stmt->execute($params);
$statusChart = $stmt->fetchAll(PDO::FETCH_ASSOC);
$statusLabels = array_column($statusChart, 'label');
$statusData = array_column($statusChart, 'total');

/* ==============================
   MONTHLY REVENUE
============================== */
$stmt = $db->prepare("
    SELECT DATE_FORMAT(b.created_at,'%b') month,
           SUM(b.net_amount) total
    FROM bookings b
    JOIN services s ON s.id = b.service_id
    WHERE b.owner_id=:owner_id
      AND b.payment_status='paid'
    $dateCondition
    $filterCondition
    GROUP BY MONTH(b.created_at)
    ORDER BY MONTH(b.created_at)
");
$stmt->execute($params);
$monthly = $stmt->fetchAll(PDO::FETCH_ASSOC);
$monthlyLabels = array_column($monthly, 'month');
$monthlyData = array_column($monthly, 'total');

/* ==============================
   EXPORT
============================== */
if (isset($_GET['export'])) {

    $stmt = $db->prepare("
        SELECT b.*
        FROM bookings b
        JOIN services s ON s.id = b.service_id
        WHERE b.owner_id=:owner_id
        $dateCondition
        $filterCondition
    ");
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($rows)) {
        die("No data available.");
    }

    if ($_GET['export'] === 'csv') {
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="bookings.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, array_keys($rows[0]));
        foreach ($rows as $r) {
            fputcsv($out, $r);
        }
        fclose($out);
        exit;
    }

    if ($_GET['export'] === 'pdf') {
        require '../../vendor/autoload.php';
        $mpdf = new \Mpdf\Mpdf();
        $html = "<h2>Bookings Report</h2><table border='1' cellpadding='6'><tr>";
        foreach (array_keys($rows[0]) as $h) {
            $html .= "<th>$h</th>";
        }
        $html .= "</tr>";
        foreach ($rows as $r) {
            $html .= "<tr>";
            foreach ($r as $v) {
                $html .= "<td>$v</td>";
            }
            $html .= "</tr>";
        }
        $html .= "</table>";
        $mpdf->WriteHTML($html);
        $mpdf->Output('bookings.pdf', 'D');
        exit;
    }
}

include "../../includes/header.php";
include "../../includes/businessowner-sidebar.php";
?>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<main class="app-main">
    <!--begin::App Content Header-->
<div class="app-content-header">
    <div class="container-fluid">

        <div class="row align-items-center">

            <div class="col-sm-6">
                <h3 class="mb-0">Revenue & Analytics</h3>
                <p class="mb-0 opacity-75">
                    Monitor booking performance and revenue insights
                </p>
            </div>

            <div class="col-sm-6 text-sm-end">

                <a href="?<?= http_build_query($_GET + ['export' => 'pdf']) ?>"
                   class="d-inline-flex align-items-center justify-content-center gap-2 rounded-lg h-10 px-4 text-sm font-medium bg-[#28a745] text-white me-2">
                    <i class="bi bi-filetype-pdf"></i>
                    <span class="truncate">Export to PDF</span>
                </a>

                <a href="?<?= http_build_query($_GET + ['export' => 'csv']) ?>"
                   class="d-inline-flex align-items-center justify-content-center gap-2 rounded-lg h-10 px-4 text-sm font-medium bg-primary text-white">
                    <i class="bi bi-file-earmark-spreadsheet"></i>
                    <span class="truncate">Export to Excel</span>
                </a>

            </div>

        </div>

    </div>
</div>
<!--end::App Content Header-->

<div class="app-content container-fluid">
    <form method="get"
        class="bg-white dark:bg-background-dark rounded-xl border border-black/10 dark:border-white/10 p-4 mb-8">

        <div class="flex flex-col md:flex-row md:items-center gap-4">

            <div class="flex-1 grid grid-cols-1 md:grid-cols-5 gap-4">

                <!-- Date Range -->
                <div>
                    <label class="block text-sm font-medium mb-1">Date Range</label>
                    <div class="relative">
                        <select name="range"
                            class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30">
                            <option value="7" <?= $range == '7' ? 'selected' : '' ?>>Last 7 days</option>
                            <option value="30" <?= $range == '30' ? 'selected' : '' ?>>Last 30 days</option>
                            <option value="90" <?= $range == '90' ? 'selected' : '' ?>>Last 90 days</option>
                            <option value="365" <?= $range == '365' ? 'selected' : '' ?>>Last 12 months</option>
                        </select>
                        <i class="bi bi-calendar absolute right-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                    </div>
                </div>

                <!-- State -->
                <div>
                    <label class="block text-sm font-medium mb-1">State</label>
                    <div class="relative">
                        <select name="state" id="stateDropdown"
                            class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 px-3 py-2 text-sm">
                            <option value="">All States</option>
                            <?php foreach ($states as $row): ?>
                                <option value="<?= $row['id'] ?>" <?= $state == $row['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($row['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <i class="bi bi-chevron-down absolute right-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                    </div>
                </div>

                <!-- LGA -->
                <div>
                    <label class="block text-sm font-medium mb-1">LGA</label>
                    <div class="relative">
                        <select name="lga" id="lgaDropdown"
                            class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 px-3 py-2 text-sm">
                            <option value="">All LGA</option>
                            <?php if (!empty($lgas)): ?>
                                <?php foreach ($lgas as $row): ?>
                                    <option value="<?= $row['id'] ?>" <?= $lga == $row['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($row['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                        <i class="bi bi-chevron-down absolute right-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                    </div>
                </div>

                <!-- Service -->
                <div>
                    <label class="block text-sm font-medium mb-1">Service</label>
                    <div class="relative">
                        <select name="service"
                            class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 px-3 py-2 text-sm">
                            <option value="">All Services</option>
                            <?php foreach ($services as $s): ?>
                                <option value="<?= $s['id'] ?>" <?= $service == $s['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($s['business_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <i class="bi bi-chevron-down absolute right-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                    </div>
                </div>

                <!-- Status -->
                <div>
                    <label class="block text-sm font-medium mb-1">Status</label>
                    <div class="relative">
                        <select name="status"
                            class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 px-3 py-2 text-sm">
                            <option value="">All Status</option>
                            <option value="pending" <?= $status == 'pending' ? 'selected' : '' ?>>Pending</option>
                            <option value="confirmed" <?= $status == 'confirmed' ? 'selected' : '' ?>>Confirmed</option>
                            <option value="cancelled" <?= $status == 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                        </select>
                        <i class="bi bi-chevron-down absolute right-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                    </div>
                </div>

            </div>

            <div class="flex items-end">
                <button class="h-10 px-4 text-sm font-medium bg-primary text-white rounded-lg">
                    Apply Filters
                </button>
            </div>

        </div>
    </form>

    <!-- Key Performance Indicators -->
    <section class="mb-12">
        <h2 class="text-2xl font-bold mb-6">Key Performance Indicators</h2>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">

            <!-- Total Revenue -->
            <div
                class="flex flex-col gap-2 rounded-xl p-6 bg-white dark:bg-background-dark border border-black/10 dark:border-white/10 shadow-sm">
                <div class="flex items-center justify-between">
                    <p class="text-base font-medium">Total Revenue</p>
                    <i class="bi bi-currency-dollar text-primary text-xl"></i>
                </div>

                <p class="text-3xl font-bold">
                    ₦<?= number_format($kpi['revenue']['value'], 2) ?>
                </p>

                <div class="flex items-center gap-2 text-sm">
                    <span class="<?= $kpi['revenue']['change'] >= 0
                        ? 'text-green-600 dark:text-green-400'
                        : 'text-red-600 dark:text-red-400' ?> font-medium">
                        <?= $kpi['revenue']['change'] >= 0 ? '+' : '' ?>
                        <?= $kpi['revenue']['change'] ?>%
                    </span>
                    <span class="text-inherit/70">vs last period</span>
                </div>
            </div>


            <!-- Total Bookings -->
            <div
                class="flex flex-col gap-2 rounded-xl p-6 bg-white dark:bg-background-dark border border-black/10 dark:border-white/10 shadow-sm">
                <div class="flex items-center justify-between">
                    <p class="text-base font-medium">Total Bookings</p>
                    <i class="bi bi-calendar-check text-primary text-xl"></i>
                </div>

                <p class="text-3xl font-bold">
                    <?= number_format($kpi['bookings']['value']) ?>
                </p>

                <div class="flex items-center gap-2 text-sm">
                    <span class="<?= $kpi['bookings']['change'] >= 0
                        ? 'text-green-600 dark:text-green-400'
                        : 'text-red-600 dark:text-red-400' ?> font-medium">
                        <?= $kpi['bookings']['change'] >= 0 ? '+' : '' ?>
                        <?= $kpi['bookings']['change'] ?>%
                    </span>
                    <span class="text-inherit/70">vs last period</span>
                </div>
            </div>


            <!-- Pending Bookings -->
            <div
                class="flex flex-col gap-2 rounded-xl p-6 bg-white dark:bg-background-dark border border-black/10 dark:border-white/10 shadow-sm">
                <div class="flex items-center justify-between">
                    <p class="text-base font-medium">Pending</p>
                    <i class="bi bi-hourglass-split text-primary text-xl"></i>
                </div>

                <p class="text-3xl font-bold">
                    <?= number_format($kpi['pending']['value']) ?>
                </p>

                <div class="flex items-center gap-2 text-sm">
                    <span class="text-inherit/70">Current period</span>
                </div>
            </div>


            <!-- Cancelled Bookings -->
            <div
                class="flex flex-col gap-2 rounded-xl p-6 bg-white dark:bg-background-dark border border-black/10 dark:border-white/10 shadow-sm">
                <div class="flex items-center justify-between">
                    <p class="text-base font-medium">Cancelled</p>
                    <i class="bi bi-x-circle text-primary text-xl"></i>
                </div>

                <p class="text-3xl font-bold">
                    <?= number_format($kpi['cancelled']['value']) ?>
                </p>

                <div class="flex items-center gap-2 text-sm">
                    <span class="text-inherit/70">Current period</span>
                </div>
            </div>

        </div>
    </section>

    <!-- Summary Cards -->
    <section class="mb-12">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">

            <!-- Total Revenue -->
            <div
                class="flex flex-col gap-3 rounded-xl p-6 bg-white dark:bg-background-dark border border-black/10 dark:border-white/10 shadow-sm">

                <div class="flex items-center justify-between">
                    <p class="text-base font-medium">Total Revenue</p>
                    <i class="bi bi-graph-up-arrow text-primary text-xl"></i>
                </div>

                <p class="text-4xl font-bold">
                    ₦<?= number_format($kpi['revenue']['value'], 2) ?>
                </p>

                <div class="flex items-center gap-2 text-sm">
                    <span class="<?= $kpi['revenue']['change'] >= 0
                        ? 'text-green-600 dark:text-green-400'
                        : 'text-red-600 dark:text-red-400' ?> font-medium">
                        <?= $kpi['revenue']['change'] >= 0 ? '+' : '' ?>
                        <?= $kpi['revenue']['change'] ?>%
                    </span>
                    <span class="text-inherit/70">vs previous period</span>
                </div>
            </div>


            <!-- Total Bookings -->
            <div
                class="flex flex-col gap-3 rounded-xl p-6 bg-white dark:bg-background-dark border border-black/10 dark:border-white/10 shadow-sm">

                <div class="flex items-center justify-between">
                    <p class="text-base font-medium">Total Bookings</p>
                    <i class="bi bi-calendar-event text-primary text-xl"></i>
                </div>

                <p class="text-4xl font-bold">
                    <?= number_format($kpi['bookings']['value']) ?>
                </p>

                <div class="flex items-center gap-2 text-sm">
                    <span class="<?= $kpi['bookings']['change'] >= 0
                        ? 'text-green-600 dark:text-green-400'
                        : 'text-red-600 dark:text-red-400' ?> font-medium">
                        <?= $kpi['bookings']['change'] >= 0 ? '+' : '' ?>
                        <?= $kpi['bookings']['change'] ?>%
                    </span>
                    <span class="text-inherit/70">vs previous period</span>
                </div>
            </div>

        </div>
    </section>

    <!-- CHARTS ROW 1 -->
    <div class="row">

        <div class="col-md-6">
            <div class="card p-4 shadow-sm">
                <h6>Revenue Over Time</h6>
                <canvas id="revenueChart" height="450"></canvas>
            </div>
        </div>

        <div class="col-md-6">
            <div class="card p-4 shadow-sm flex justify-center align-items-center "
                style="max-height: 500px; !important;">
                <h6>Bookings by Status</h6>
                <canvas id="statusChart" height="200"></canvas>
            </div>
        </div>

    </div>

    <!-- CHARTS ROW 2 -->
    <div class="row mt-4">

        <div class="col-md-6">
            <div class="card p-4 shadow-sm">
                <h6>Revenue by Service</h6>
                <canvas id="serviceChart"></canvas>
            </div>
        </div>

        <div class="col-md-6">
            <div class="card p-4 shadow-sm">
                <h6>Monthly Revenue</h6>
                <canvas id="monthlyChart"></canvas>
            </div>
        </div>

    </div>
</div>
</main>

<script>

    new Chart(document.getElementById('revenueChart'), {
        type: 'line',
        data: {
            labels: <?= json_encode($chartLabels) ?>,
            datasets: [{
                label: 'Revenue',
                data: <?= json_encode($chartData) ?>,
                borderColor: '#0d6efd',
                backgroundColor: 'rgba(13,110,253,0.2)',
                fill: true,
                tension: 0.4
            }]
        }
    });

    new Chart(document.getElementById('serviceChart'), {
        type: 'bar',
        data: {
            labels: <?= json_encode($serviceLabels) ?>,
            datasets: [{
                data: <?= json_encode($serviceData) ?>,
                backgroundColor: 'rgba(40,167,69,0.6)'
            }]
        },
        options: { plugins: { legend: { display: false } } }
    });

    new Chart(document.getElementById('statusChart'), {
        type: 'doughnut',
        data: {
            labels: <?= json_encode($statusLabels) ?>,
            datasets: [{
                data: <?= json_encode($statusData) ?>,
                backgroundColor: ['#2883a7', '#28a745', '#ffc107', '#dc3545']
            }]
        }
    });

    new Chart(document.getElementById('monthlyChart'), {
        type: 'line',
        data: {
            labels: <?= json_encode($monthlyLabels) ?>,
            datasets: [{
                label: 'Monthly Revenue',
                data: <?= json_encode($monthlyData) ?>,
                borderColor: '#755ef6',
                backgroundColor: 'rgba(117,94,246,0.15)',
                fill: true,
                tension: 0.4,
                pointRadius: 5,
                pointBackgroundColor: '#755ef6'
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: { display: true }
            },
            scales: {
                y: {
                    beginAtZero: true
                }
            }
        }
    });

</script>
<script>
    document.getElementById('stateDropdown').addEventListener('change', function () {

        let stateId = this.value;
        let lgaDropdown = document.getElementById('lgaDropdown');

        lgaDropdown.innerHTML = '<option value="">Loading...</option>';

        if (stateId === '') {
            lgaDropdown.innerHTML = '<option value="">All LGA</option>';
            return;
        }

        fetch('?ajax=get_lgas&state_id=' + stateId)
            .then(response => response.json())
            .then(data => {

                let options = '<option value="">All LGA</option>';

                data.forEach(function (lga) {
                    options += `<option value="${lga.id}">${lga.name}</option>`;
                });

                lgaDropdown.innerHTML = options;
            })
            .catch(error => {
                lgaDropdown.innerHTML = '<option value="">Error loading</option>';
            });

    });
</script>

<?php include "../../includes/footer.php"; ?>