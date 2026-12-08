<?php
$page_title = "Reports & Analytics";
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

/* =====================
   FILTER INPUTS
===================== */
$range = $_GET['range'] ?? '30';
$stateId = $_GET['state_id'] ?? 'all';
$categoryId = $_GET['category_id'] ?? 'all';

/* =====================
   DATE CONDITIONS
===================== */
$dateCondition = match ($range) {
    '7' => "AND t.created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)",
    '30' => "AND t.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)",
    '90' => "AND t.created_at >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)",
    '365' => "AND t.created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)",
    default => ""
};

$serviceDateCondition = match ($range) {
    '7' => "AND s.created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)",
    '30' => "AND s.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)",
    '90' => "AND s.created_at >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)",
    '365' => "AND s.created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)",
    default => ""
};

/* =====================
   FILTER CONDITIONS
===================== */
$stateCondition = $stateId !== 'all' ? "AND s.state_id=" . (int) $stateId : "";
$categoryCondition = $categoryId !== 'all' ? "AND s.category_id=" . (int) $categoryId : "";

/* =====================
   PAGINATION (REVENUE)
===================== */
$limit = 3;
$page = max(1, (int) ($_GET['page'] ?? 1));
$offset = ($page - 1) * $limit;

$totalRows = $db->query("
    SELECT COUNT(*)
    FROM transactions t
    JOIN services s ON s.id=t.service_id
    WHERE t.status='paid'
    $dateCondition $stateCondition $categoryCondition
")->fetchColumn();

$totalPages = max(1, ceil($totalRows / $limit));

/* =====================
   DROPDOWNS
===================== */
$states = $db->query("SELECT id,name FROM states ORDER BY name")->fetchAll();
$categories = $db->query("SELECT id,name FROM service_categories WHERE status=1")->fetchAll();

/* =====================
   REVENUE TABLE
===================== */
$revenueRows = $db->query("
    SELECT t.created_at, st.name state, lg.name lga, u.full_name agent,
           s.business_name, c.name category, t.amount
    FROM transactions t
    JOIN services s ON s.id=t.service_id
    JOIN users u ON u.id=s.agent_id
    JOIN service_categories c ON c.id=s.category_id
    JOIN states st ON st.id=s.state_id
    JOIN lgas lg ON lg.id=s.lga_id
    WHERE t.status='paid'
    $dateCondition $stateCondition $categoryCondition
    ORDER BY t.created_at DESC
    LIMIT $limit OFFSET $offset
")->fetchAll(PDO::FETCH_ASSOC);

/* =====================
   SERVICE FILTERS
===================== */
$lgaId = $_GET['lga_id'] ?? 'all';
$agentId = $_GET['agent_id'] ?? 'all';
$serviceId = $_GET['service_id'] ?? 'all';
$serviceCategoryId = $_GET['category_id'] ?? 'all';


$lgaCondition = $lgaId !== 'all' ? "AND s.lga_id=" . (int) $lgaId : "";
$agentCondition = $agentId !== 'all' ? "AND s.agent_id=" . (int) $agentId : "";
$serviceCondition = $serviceId !== 'all' ? "AND s.category_id=" . (int) $serviceId : "";
$serviceStateCondition =
    $stateId !== 'all'
    ? "AND s.state_id=" . (int) $stateId
    : "";
$classificationCondition =
    $serviceCategoryId !== 'all'
    ? "AND s.category_id=" . (int) $serviceCategoryId
    : "";



/* =====================
   PAGINATION (SERVICES)
===================== */
$serviceLimit = 3;
$servicePage = max(1, (int) ($_GET['spage'] ?? 1));
$serviceOffset = ($servicePage - 1) * $serviceLimit;

$serviceTotalRows = $db->query("
    SELECT COUNT(*)
    FROM services s
    WHERE 1=1
    $serviceDateCondition $serviceStateCondition $classificationCondition $lgaCondition $agentCondition $serviceCondition
")->fetchColumn();

$serviceTotalPages = max(1, ceil($serviceTotalRows / $serviceLimit));

/* =====================
   SERVICE KPIs
===================== */
$serviceKpi = $db->query("
    SELECT
        COUNT(*) total_services,
        ROUND(COUNT(*) / NULLIF(COUNT(DISTINCT state_id),0),0) avg_per_state,
        (SELECT st.name FROM services s2 JOIN states st ON st.id=s2.state_id
         WHERE 1=1 $serviceDateCondition GROUP BY s2.state_id
         ORDER BY COUNT(*) DESC LIMIT 1) top_state,
        (SELECT u.full_name FROM services s3 JOIN users u ON u.id=s3.agent_id
         WHERE 1=1 $serviceDateCondition GROUP BY s3.agent_id
         ORDER BY COUNT(*) DESC LIMIT 1) top_agent
    FROM services s
    WHERE 1=1
    $serviceDateCondition $serviceStateCondition $classificationCondition $lgaCondition $agentCondition $serviceCondition
")->fetch(PDO::FETCH_ASSOC);

/* =====================
   SERVICE TABLE
===================== */
$serviceRows = $db->query("
    SELECT s.created_at, st.name state, lg.name lga, c.name category,
           u.full_name agent, 1 services,
           s.registration_fee revenue, s.status
    FROM services s
    JOIN states st ON st.id=s.state_id
    JOIN lgas lg ON lg.id=s.lga_id
    JOIN service_categories c ON c.id=s.category_id
    JOIN users u ON u.id=s.agent_id
    WHERE 1=1
    $serviceDateCondition  $serviceStateCondition $classificationCondition $lgaCondition $agentCondition $serviceCondition
    ORDER BY s.created_at DESC
    LIMIT $serviceLimit OFFSET $serviceOffset
")->fetchAll(PDO::FETCH_ASSOC);

/* ===============================
   SERVICES BY CLASSIFICATION (CHART)
================================ */
$serviceChart = $db->query("
    SELECT
        c.name AS label,
        COUNT(s.id) AS total
    FROM services s
    JOIN service_categories c ON c.id = s.category_id
    WHERE 1=1
          $serviceDateCondition
          $serviceStateCondition
          $classificationCondition
          $lgaCondition
          $agentCondition
          $serviceCondition
    GROUP BY c.id
    ORDER BY total DESC
")->fetchAll(PDO::FETCH_ASSOC);

/* prepare arrays for JS */
$chartLabels = array_column($serviceChart, 'label');
$chartData = array_column($serviceChart, 'total');

/* ===============================
   SERVICE CHART TITLE
================================ */
$rangeLabel = match ($range) {
    '7' => 'Last 7 Days',
    '30' => 'Last 30 Days',
    '90' => 'Last 90 Days',
    '365' => 'Last 12 Months',
    default => 'All Time'
};


/* =====================================================
   AGENT REPORT FILTERS
===================================================== */
$agentReportLgaId = $_GET['agent_lga_id'] ?? 'all';
$agentReportAgentId = $_GET['agent_report_id'] ?? 'all';

$agentReportLgaCondition =
    $agentReportLgaId !== 'all'
    ? "AND s.lga_id=" . (int) $agentReportLgaId
    : "";

$agentReportAgentCondition =
    $agentReportAgentId !== 'all'
    ? "AND u.id=" . (int) $agentReportAgentId
    : "";

$agentStateCondition =
    $stateId !== 'all'
    ? "AND s.state_id=" . (int) $stateId
    : "";

$agentCategoryCondition =
    $categoryId !== 'all'
    ? "AND s.category_id=" . (int) $categoryId
    : "";


/* =====================================================
   AGENT PAGINATION
===================================================== */
$agentLimit = 3;
$agentPage = max(1, (int) ($_GET['apage'] ?? 1));
$agentOffset = ($agentPage - 1) * $agentLimit;

$agentTotalRows = $db->query("
    SELECT COUNT(*)
    FROM services s
    JOIN users u ON u.id = s.agent_id
WHERE 1=1
      $serviceDateCondition
      $agentStateCondition
      $agentCategoryCondition
      $agentReportLgaCondition
      $agentReportAgentCondition

")->fetchColumn();

$agentTotalPages = max(1, ceil($agentTotalRows / $agentLimit));

/* =====================================================
   AGENT KPI (TOTAL INSPECTIONS)
===================================================== */
$agentKpi = $db->query("
    SELECT COUNT(*) total_inspections
    FROM services s
    JOIN users u ON u.id = s.agent_id
WHERE 1=1
      $serviceDateCondition
      $agentStateCondition
      $agentCategoryCondition
      $agentReportLgaCondition
      $agentReportAgentCondition

")->fetch(PDO::FETCH_ASSOC);

/* =====================================================
   AGENT TABLE
===================================================== */
$agentRows = $db->query("
    SELECT
        s.created_at,
        st.name AS state,
        lg.name AS lga,
        c.name AS classification,
        u.full_name AS agent,
        1 AS services,
        s.registration_fee AS revenue,
        s.status
    FROM services s
    JOIN users u ON u.id = s.agent_id
    JOIN states st ON st.id = s.state_id
    JOIN lgas lg ON lg.id = s.lga_id
    JOIN service_categories c ON c.id = s.category_id
    WHERE 1=1
      $serviceDateCondition
      $agentStateCondition
      $agentCategoryCondition
      $agentReportLgaCondition
      $agentReportAgentCondition

    ORDER BY s.created_at DESC
    LIMIT $agentLimit OFFSET $agentOffset
")->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   AGENT PERFORMANCE CHART
===================================================== */
$agentChart = $db->query("
    SELECT u.full_name AS label, COUNT(s.id) total
    FROM services s
    JOIN users u ON u.id = s.agent_id
    WHERE 1=1
      $serviceDateCondition
      $agentStateCondition
      $agentCategoryCondition
    GROUP BY u.id
    ORDER BY total DESC
    LIMIT 5
")->fetchAll(PDO::FETCH_ASSOC);

$agentChartLabels = array_column($agentChart, 'label');
$agentChartData = array_column($agentChart, 'total');


/* =====================
   KPI COMPARISON
===================== */
$prevDateCondition = match ($range) {
    '7' => "AND t.created_at BETWEEN DATE_SUB(CURDATE(),INTERVAL 14 DAY) AND DATE_SUB(CURDATE(),INTERVAL 7 DAY)",
    '30' => "AND t.created_at BETWEEN DATE_SUB(CURDATE(),INTERVAL 60 DAY) AND DATE_SUB(CURDATE(),INTERVAL 30 DAY)",
    '90' => "AND t.created_at BETWEEN DATE_SUB(CURDATE(),INTERVAL 180 DAY) AND DATE_SUB(CURDATE(),INTERVAL 90 DAY)",
    '365' => "AND t.created_at BETWEEN DATE_SUB(CURDATE(),INTERVAL 24 MONTH) AND DATE_SUB(CURDATE(),INTERVAL 12 MONTH)",
    default => ""
};

$current = $db->query("
    SELECT COALESCE(SUM(t.amount),0) revenue,
           COUNT(DISTINCT s.id) services,
           (SELECT COUNT(*) FROM users WHERE role=3 AND status=1) agents,
           (SELECT ROUND(AVG(rating),1) FROM services WHERE rating IS NOT NULL) rating
    FROM transactions t
    JOIN services s ON s.id=t.service_id
    WHERE t.status='paid'
    $dateCondition $stateCondition $categoryCondition
")->fetch();

$previous = $db->query("
    SELECT COALESCE(SUM(t.amount),0) revenue,
           COUNT(DISTINCT s.id) services,
           COUNT(DISTINCT s.agent_id) agents,
           ROUND(AVG(s.rating),1) rating
    FROM transactions t
    JOIN services s ON s.id=t.service_id
    WHERE t.status='paid'
    $prevDateCondition $stateCondition $categoryCondition
")->fetch();

function change($cur, $prev)
{
    return $prev == 0 ? 0 : round((($cur - $prev) / $prev) * 100);
}

$kpi = [
    'revenue' => ['value' => $current['revenue'], 'change' => change($current['revenue'], $previous['revenue'])],
    'services' => ['value' => $current['services'], 'change' => change($current['services'], $previous['services'])],
    'agents' => ['value' => $current['agents'], 'change' => change($current['agents'], $previous['agents'])],
    'rating' => ['value' => $current['rating'], 'change' => change($current['rating'], $previous['rating'])]
];

$lgas = $db->query("SELECT id, name FROM lgas ORDER BY name")->fetchAll();
$agents = $db->query("SELECT id, full_name FROM users WHERE role = 3 ORDER BY full_name")->fetchAll();

include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";

?>

<!-- Tailwind config -->
<script>
    tailwind.config = {
        darkMode: "class",
        theme: {
            extend: {
                colors: {
                    primary: "#1173d4",
                    "background-light": "#f6f7f8",
                    "background-dark": "#101922",
                },
                fontFamily: {
                    display: ["Inter"],
                },
                borderRadius: {
                    DEFAULT: "0.25rem",
                    lg: "0.5rem",
                    xl: "0.75rem",
                    full: "9999px",
                },
            },
        },
    };
</script>

<!--begin::App Main-->
    <main class="app-main">
            <!--begin::App Content Header-->
<div class="app-content-header">
    <div class="container-fluid">

        <div class="row">

            <div class="col-sm-6">
                <h3 class="mb-0">
                    <?= $page_title ?? 'Reports & Analytics' ?>
                </h3>

                <p class="mb-0 opacity-75">
                    <?= $page_subtitle ?? 'Monitor performance metrics and service insights' ?>
                </p>
            </div>

            <div class="col-sm-6 text-sm-end flex justify-end">

                <a href="export-revenue-pdf.php?<?= http_build_query($_GET) ?>"
                    class="flex items-center justify-center gap-2 rounded-lg h-10 px-4 text-sm font-medium bg-background-light dark:bg-white/10 text-inherit bg-primary/10 dark:hover:bg-primary/20 me-2">
                    <i class="bi bi-filetype-pdf me-2"></i>
                    <span class="truncate">Export to PDF</span>
                </a>

                <a href="export-revenue-excel.php?<?= http_build_query($_GET) ?>"
                    class="flex items-center justify-center gap-2 rounded-lg h-10 px-4 text-sm font-medium bg-primary text-white">
                    <i class="bi bi-file-earmark-spreadsheet me-2"></i>
                    <span class="truncate">Export to Excel</span>
                </a>

            </div>

        </div>

    </div>
</div>
<!--end::App Content Header-->

            <form method="get"
                class="bg-white dark:bg-background-dark rounded-xl border border-black/10 dark:border-white/10 p-4 mb-8">
                <div class="flex flex-col md:flex-row md:items-center gap-4">
                    <div class="flex-1 grid grid-cols-1 md:grid-cols-3 gap-4">
                        <input type="hidden" name="state_id" id="regionFilter"
                            value="<?= htmlspecialchars($stateId) ?>">
                        <input type="hidden" name="category_id" id="classificationFilter"
                            value="<?= htmlspecialchars($categoryId) ?>">
                        <input type="hidden" name="page" value="1">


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
                                <select name="state_id"
                                    class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 px-3 py-2 text-sm">
                                    <option value="all">All States</option>
                                    <?php foreach ($states as $s): ?>
                                        <option value="<?= $s['id'] ?>" <?= $stateId == $s['id'] ? 'selected' : '' ?>>
                                            <?= $s['name'] ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <i
                                    class="bi bi-chevron-down absolute right-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                            </div>
                        </div>

                        <!-- Service Type (Category) -->
                        <div>
                            <label class="block text-sm font-medium mb-1">Service Type</label>
                            <div class="relative">
                                <select name="category_id"
                                    class="w-full rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 px-3 py-2 text-sm">
                                    <option value="all">All Services</option>
                                    <?php foreach ($categories as $c): ?>
                                        <option value="<?= $c['id'] ?>" <?= $categoryId == $c['id'] ? 'selected' : '' ?>>
                                            <?= $c['name'] ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <i
                                    class="bi bi-chevron-down absolute right-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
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
            <section class="mb-12 p-4">
                <h2 class="text-2xl font-bold mb-6">Key Performance Indicators</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">

                    <div
                        class="flex flex-col gap-2 rounded-xl p-6 bg-white dark:bg-background-dark border border-black/10 dark:border-white/10 shadow-sm">
                        <div class="flex items-center justify-between">
                            <p class="text-base font-medium">Total Revenue</p>
                            <i class="bi bi-currency-dollar text-primary text-xl"></i>
                        </div>
                        <p class="text-3xl font-bold">
                            ₦<?= number_format($kpi['revenue']['value']) ?>
                        </p>
                        <div class="flex items-center gap-2 text-sm">
                            <span class="text-green-600 dark:text-green-400 font-medium">
                                <?= $kpi['revenue']['change'] >= 0 ? '+' : '' ?><?= $kpi['revenue']['change'] ?>%
                            </span>
                            <span class="text-inherit/70">vs last period</span>
                        </div>
                    </div>

                    <div
                        class="flex flex-col gap-2 rounded-xl p-6 bg-white dark:bg-background-dark border border-black/10 dark:border-white/10 shadow-sm">
                        <div class="flex items-center justify-between">
                            <p class="text-base font-medium">Total Services</p>
                            <i class="bi bi-building text-primary text-xl"></i>
                        </div>
                        <p class="text-3xl font-bold">
                            <?= number_format($kpi['services']['value']) ?>
                        </p>
                        <div class="flex items-center gap-2 text-sm">
                            <span class="text-green-600 dark:text-green-400 font-medium">
                                <?= $kpi['services']['change'] >= 0 ? '+' : '' ?><?= $kpi['services']['change'] ?>%
                            </span>
                            <span class="text-inherit/70">vs last period</span>
                        </div>
                    </div>

                    <div
                        class="flex flex-col gap-2 rounded-xl p-6 bg-white dark:bg-background-dark border border-black/10 dark:border-white/10 shadow-sm">
                        <div class="flex items-center justify-between">
                            <p class="text-base font-medium">Active Agents</p>
                            <i class="bi bi-people text-primary text-xl"></i>
                        </div>
                        <p class="text-3xl font-bold">
                            <?= number_format($kpi['agents']['value']) ?>
                        </p>
                        <div class="flex items-center gap-2 text-sm">
                            <span class="text-green-600 dark:text-green-400 font-medium">
                                <?= $kpi['agents']['change'] >= 0 ? '+' : '' ?><?= $kpi['agents']['change'] ?>%
                            </span>
                            <span class="text-inherit/70">vs last period</span>
                        </div>
                    </div>

                    <div
                        class="flex flex-col gap-2 rounded-xl p-6 bg-white dark:bg-background-dark border border-black/10 dark:border-white/10 shadow-sm">
                        <div class="flex items-center justify-between">
                            <p class="text-base font-medium">Avg. Rating</p>
                            <i class="bi bi-star text-primary text-xl"></i>
                        </div>
                        <p class="text-3xl font-bold">
                            <?= $kpi['rating']['value'] ?? 'N/A' ?>
                        </p>
                        <div class="flex items-center gap-2 text-sm">
                            <span class="text-green-600 dark:text-green-400 font-medium">
                                <?= $kpi['rating']['change'] >= 0 ? '+' : '' ?><?= $kpi['rating']['change'] ?>
                            </span>
                            <span class="text-inherit/70">vs last period</span>
                        </div>
                    </div>

                </div>
            </section>

            <!-- Revenue Reports -->
            <section class="mb-12 p-4">
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-6">
                    <h2 class="text-2xl font-bold">Revenue Reports</h2>
                    <div class="flex flex-wrap items-center gap-2 relative">

                        <!-- REGION (STATE) DROPDOWN -->
                        <div class="relative">
                            <button type="button" onclick="toggleDropdown('regionDropdown')" class="flex items-center gap-2 h-9 px-3 text-sm font-medium
                   bg-background-light dark:bg-white/10 rounded-lg
                   hover:bg-primary/10 dark:hover:bg-primary/20">
                                <span>
                                    <?= $stateId !== 'all'
                                        ? htmlspecialchars(
                                            array_values(array_filter($states, fn($s) => $s['id'] == $stateId))[0]['name']
                                        )
                                        : 'Region' ?>
                                </span>
                                <i class="bi bi-chevron-down"></i>
                            </button>

                            <div id="regionDropdown" class="hidden absolute z-20 mt-2 w-48 rounded-lg border
                   bg-white dark:bg-background-dark shadow-lg">

                                <a href="?<?= http_build_query(array_merge($_GET, ['state_id' => 'all', 'page' => 1])) ?>"
                                    class="block px-4 py-2 text-sm hover:bg-primary/10">
                                    All States
                                </a>

                                <?php foreach ($states as $s): ?>
                                    <a href="?<?= http_build_query(array_merge($_GET, [
                                        'state_id' => $s['id'],
                                        'page' => 1,
                                        'spage' => 1,
                                        'apage' => 1
                                    ])) ?>" class="block px-4 py-2 text-sm hover:bg-primary/10
                          <?= $stateId == $s['id'] ? 'font-medium text-primary' : '' ?>">
                                        <?= htmlspecialchars($s['name']) ?>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- CLASSIFICATION (SERVICE TYPE) DROPDOWN -->
                        <div class="relative">
                            <button type="button" onclick="toggleDropdown('classificationDropdown')" class="flex items-center gap-2 h-9 px-3 text-sm font-medium
                   bg-background-light dark:bg-white/10 rounded-lg
                   hover:bg-primary/10 dark:hover:bg-primary/20">
                                <span>
                                    <?= $categoryId !== 'all'
                                        ? htmlspecialchars(
                                            array_values(array_filter($categories, fn($c) => $c['id'] == $categoryId))[0]['name']
                                        )
                                        : 'Classification' ?>
                                </span>
                                <i class="bi bi-chevron-down"></i>
                            </button>

                            <div id="classificationDropdown" class="hidden absolute z-20 mt-2 w-56 rounded-lg border
                   bg-white dark:bg-background-dark shadow-lg">

                                <a href="?<?= http_build_query(array_merge($_GET, ['category_id' => 'all', 'page' => 1])) ?>"
                                    class="block px-4 py-2 text-sm hover:bg-primary/10">
                                    All Services
                                </a>

                                <?php foreach ($categories as $c): ?>
                                    <a href="?<?= http_build_query(array_merge($_GET, [
                                        'category_id' => $c['id'],
                                        'page' => 1,
                                        'spage' => 1,
                                        'apage' => 1
                                    ])) ?>" class="block px-4 py-2 text-sm hover:bg-primary/10
                          <?= $categoryId == $c['id'] ? 'font-medium text-primary' : '' ?>">
                                        <?= htmlspecialchars($c['name']) ?>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>

                    </div>

                </div>

                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

                    <!-- Revenue Chart -->
                    <div
                        class="lg:col-span-1 flex flex-col gap-2 rounded-xl p-6 bg-white dark:bg-background-dark border border-black/10 dark:border-white/10 shadow-sm">
                        <p class="text-base font-medium">Revenue Over Time</p>

                        <p class="text-4xl font-bold">
                            ₦<?= number_format($kpi['revenue']['value']) ?>
                        </p>

                        <div class="flex items-center gap-2 text-sm">
                            <p class="text-inherit/70">Last <?= $range == '365' ? '12 Months' : '30 Days' ?></p>
                            <p class="font-medium text-green-600 dark:text-green-400">
                                <?= $kpi['revenue']['change'] >= 0 ? '+' : '' ?><?= $kpi['revenue']['change'] ?>%
                            </p>
                        </div>

                        <!-- SVG CHART (UNCHANGED) -->
                        <div class="flex-1 flex flex-col justify-end mt-4">
                            <svg class="w-full" fill="none" height="148" preserveAspectRatio="none"
                                viewBox="-3 0 478 150" xmlns="http://www.w3.org/2000/svg">
                                <path
                                    d="M0 109C18.1538 109 18.1538 21 36.3077 21C54.4615 21 54.4615 41 72.6154 41C90.7692 41 90.7692 93 108.923 93C127.077 93 127.077 33 145.231 33C163.385 33 163.385 101 181.538 101C199.692 101 199.692 61 217.846 61C236 61 236 45 254.154 45C272.308 45 272.308 121 290.462 121C308.615 121 308.615 149 326.769 149C344.923 149 344.923 1 363.077 1C381.231 1 381.231 81 399.385 81C417.538 81 417.538 129 435.692 129C453.846 129 453.846 25 472 25V149H326.769H0V109Z"
                                    fill="url(#paint0_linear_1131_5935)"></path>
                                <path
                                    d="M0 109C18.1538 109 18.1538 21 36.3077 21C54.4615 21 54.4615 41 72.6154 41C90.7692 41 90.7692 93 108.923 93C127.077 93 127.077 33 145.231 33C163.385 33 163.385 101 181.538 101C199.692 101 199.692 61 217.846 61C236 61 236 45 254.154 45C272.308 45 272.308 121 290.462 121C308.615 121 308.615 149 326.769 149C344.923 149 344.923 1 363.077 1C381.231 1 381.231 81 399.385 81C417.538 81 417.538 129 435.692 129C453.846 129 453.846 25 472 25"
                                    stroke="#1173d4" stroke-linecap="round" stroke-width="3"></path>
                                <defs>
                                    <linearGradient gradientUnits="userSpaceOnUse" id="paint0_linear_1131_5935" x1="236"
                                        x2="236" y1="1" y2="149">
                                        <stop stop-color="#1173d4" stop-opacity="0.2"></stop>
                                        <stop offset="1" stop-color="#1173d4" stop-opacity="0"></stop>
                                    </linearGradient>
                                </defs>
                            </svg>

                            <div class="flex justify-between mt-2 text-xs font-medium text-inherit/60">
                                <span>Jan</span><span>Feb</span><span>Mar</span><span>Apr</span><span>May</span><span>Jun</span><span>Jul</span>
                            </div>
                        </div>
                    </div>

                    <!-- Revenue Table -->
                    <div
                        class="lg:col-span-2 overflow-x-auto rounded-xl bg-white dark:bg-background-dark border border-black/10 dark:border-white/10 shadow-sm">

                        <table class="w-full text-sm">
                            <thead class="border-b border-black/10 dark:border-white/10">
                                <tr>
                                    <th class="px-4 py-3 text-left font-medium">Date</th>
                                    <th class="px-4 py-3 text-left font-medium">State</th>
                                    <th class="px-4 py-3 text-left font-medium">LGA</th>
                                    <th class="px-4 py-3 text-left font-medium">Agent</th>
                                    <th class="px-4 py-3 text-left font-medium">Business Name</th>
                                    <th class="px-4 py-3 text-left font-medium">Service Type</th>
                                    <th class="px-4 py-3 text-left font-medium">Category</th>
                                    <th class="px-4 py-3 text-left font-medium">Revenue (₦)</th>
                                </tr>
                            </thead>

                            <tbody class="divide-y divide-black/10 dark:divide-white/10">
                                <?php foreach ($revenueRows as $r): ?>
                                    <tr>
                                        <td class="px-4 py-3 text-inherit/80">
                                            <?= date('Y-m-d', strtotime($r['created_at'])) ?>
                                        </td>
                                        <td class="px-4 py-3 text-inherit/80"><?= $r['state'] ?></td>
                                        <td class="px-4 py-3 text-inherit/80"><?= $r['lga'] ?></td>
                                        <td class="px-4 py-3 text-inherit/80"><?= $r['agent'] ?></td>
                                        <td class="px-4 py-3 text-inherit/80"><?= $r['business_name'] ?></td>
                                        <td class="px-4 py-3 text-inherit/80"><?= $r['category'] ?></td>
                                        <td class="px-4 py-3 text-inherit/80">
                                            ₦<?= number_format($r['amount']) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>

                        <div class="flex items-center justify-center p-4 border-t border-black/10 dark:border-white/10">
                            <nav class="flex items-center gap-1">

                                <?php if ($page > 1): ?>
                                    <a class="flex size-8 items-center justify-center rounded-full hover:bg-primary/10 dark:hover:bg-primary/20"
                                        href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>">
                                        <i class="bi bi-chevron-left"></i>
                                    </a>
                                <?php endif; ?>

                                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                                    <a class="flex size-8 items-center justify-center rounded-full
                <?= $i == $page ? 'bg-primary text-white' : 'hover:bg-primary/10 dark:hover:bg-primary/20' ?>
                font-medium text-sm" href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>">
                                        <?= $i ?>
                                    </a>
                                <?php endfor; ?>

                                <?php if ($page < $totalPages): ?>
                                    <a class="flex size-8 items-center justify-center rounded-full hover:bg-primary/10 dark:hover:bg-primary/20"
                                        href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>">
                                        <i class="bi bi-chevron-right"></i>
                                    </a>
                                <?php endif; ?>

                            </nav>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Service Reports -->
            <section class="mb-12 p-4">

                <!-- Header & Filters -->
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-6">
                    <h2 class="text-2xl font-bold">Service Reports</h2>

                    <div class="flex flex-wrap items-center gap-2 relative">

                        <!-- LGA DROPDOWN -->
                        <div class="relative">
                            <button type="button" onclick="toggleDropdown('lgaDropdown')" class="flex items-center gap-2 h-9 px-3 text-sm font-medium
                   bg-background-light dark:bg-white/10 rounded-lg
                   hover:bg-primary/10 dark:hover:bg-primary/20">
                                <span>
                                    <?= $lgaId !== 'all'
                                        ? htmlspecialchars(
                                            array_values(array_filter($lgas, fn($l) => $l['id'] == $lgaId))[0]['name']
                                        )
                                        : 'LGA' ?>
                                </span>
                                <i class="bi bi-chevron-down"></i>
                            </button>

                            <div id="lgaDropdown" class="hidden absolute z-20 mt-2 w-48 rounded-lg border
                   bg-white dark:bg-background-dark shadow-lg max-h-60 overflow-y-auto">

                                <a href="?<?= http_build_query(array_merge($_GET, ['lga_id' => 'all', 'spage' => 1])) ?>"
                                    class="block px-4 py-2 text-sm hover:bg-primary/10">
                                    All LGAs
                                </a>

                                <?php foreach ($lgas as $l): ?>
                                    <a href="?<?= http_build_query(array_merge($_GET, [
                                        'lga_id' => $l['id'],
                                        'spage' => 1
                                    ])) ?>" class="block px-4 py-2 text-sm hover:bg-primary/10
                          <?= $lgaId == $l['id'] ? 'font-medium text-primary' : '' ?>">
                                        <?= htmlspecialchars($l['name']) ?>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- AGENT DROPDOWN -->
                        <div class="relative">
                            <button type="button" onclick="toggleDropdown('serviceAgentDropdown')" class="flex items-center gap-2 h-9 px-3 text-sm font-medium
                   bg-background-light dark:bg-white/10 rounded-lg
                   hover:bg-primary/10 dark:hover:bg-primary/20">
                                <span>
                                    <?= $agentId !== 'all'
                                        ? htmlspecialchars(
                                            array_values(array_filter($agents, fn($a) => $a['id'] == $agentId))[0]['full_name']
                                        )
                                        : 'Agent' ?>
                                </span>
                                <i class="bi bi-chevron-down"></i>
                            </button>

                            <div id="serviceAgentDropdown" class="hidden absolute z-20 mt-2 w-56 rounded-lg border
                   bg-white dark:bg-background-dark shadow-lg max-h-60 overflow-y-auto">

                                <a href="?<?= http_build_query(array_merge($_GET, ['agent_id' => 'all', 'spage' => 1])) ?>"
                                    class="block px-4 py-2 text-sm hover:bg-primary/10">
                                    All Agents
                                </a>

                                <?php foreach ($agents as $a): ?>
                                    <a href="?<?= http_build_query(array_merge($_GET, [
                                        'agent_id' => $a['id'],
                                        'spage' => 1
                                    ])) ?>" class="block px-4 py-2 text-sm hover:bg-primary/10
                          <?= $agentId == $a['id'] ? 'font-medium text-primary' : '' ?>">
                                        <?= htmlspecialchars($a['full_name']) ?>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- SERVICE TYPE DROPDOWN -->
                        <div class="relative">
                            <button type="button" onclick="toggleDropdown('serviceDropdown')" class="flex items-center gap-2 h-9 px-3 text-sm font-medium
                   bg-background-light dark:bg-white/10 rounded-lg
                   hover:bg-primary/10 dark:hover:bg-primary/20">
                                <span>
                                    <?= $serviceId !== 'all'
                                        ? htmlspecialchars(
                                            array_values(array_filter($categories, fn($c) => $c['id'] == $serviceId))[0]['name']
                                        )
                                        : 'Service Type' ?>
                                </span>
                                <i class="bi bi-chevron-down"></i>
                            </button>

                            <div id="serviceDropdown" class="hidden absolute z-20 mt-2 w-56 rounded-lg border
                   bg-white dark:bg-background-dark shadow-lg max-h-60 overflow-y-auto">

                                <a href="?<?= http_build_query(array_merge($_GET, ['service_id' => 'all', 'spage' => 1])) ?>"
                                    class="block px-4 py-2 text-sm hover:bg-primary/10">
                                    All Services
                                </a>

                                <?php foreach ($categories as $c): ?>
                                    <a href="?<?= http_build_query(array_merge($_GET, [
                                        'service_id' => $c['id'],
                                        'spage' => 1
                                    ])) ?>" class="block px-4 py-2 text-sm hover:bg-primary/10
                          <?= $serviceId == $c['id'] ? 'font-medium text-primary' : '' ?>">
                                        <?= htmlspecialchars($c['name']) ?>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>

                    </div>

                </div>

                <!-- KPI Cards -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-6">
                    <div class="p-4 bg-white dark:bg-background-dark border rounded-xl text-center shadow-sm">
                        <p class="text-sm text-inherit/70">Total Services</p>
                        <p class="text-2xl font-bold"><?= number_format($serviceKpi['total_services']) ?></p>
                    </div>
                    <div class="p-4 bg-white dark:bg-background-dark border rounded-xl text-center shadow-sm">
                        <p class="text-sm text-inherit/70">Avg. Services / State</p>
                        <p class="text-2xl font-bold"><?= $serviceKpi['avg_per_state'] ?></p>
                    </div>
                    <div class="p-4 bg-white dark:bg-background-dark border rounded-xl text-center shadow-sm">
                        <p class="text-sm text-inherit/70">Top Performing State</p>
                        <p class="text-2xl font-bold"><?= $serviceKpi['top_state'] ?></p>
                    </div>
                    <div class="p-4 bg-white dark:bg-background-dark border rounded-xl text-center shadow-sm">
                        <p class="text-sm text-inherit/70">Top Agent</p>
                        <p class="text-2xl font-bold"><?= $serviceKpi['top_agent'] ?></p>
                    </div>
                </div>


                <!-- Table + Chart -->
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    <!-- Chart Placeholder -->
                    <div
                        class="lg:col-span-1 flex flex-col gap-2 rounded-xl p-6 bg-white dark:bg-background-dark border border-black/10 dark:border-white/10 shadow-sm">
                        <p class="text-base font-medium">Services by Classification</p>
                        <canvas id="serviceByClassificationChart" height="250"></canvas>
                    </div>

                    <!-- Detailed Table -->
                    <div
                        class="lg:col-span-2 overflow-x-auto rounded-xl bg-white dark:bg-background-dark border border-black/10 dark:border-white/10 shadow-sm">
                        <table class="w-full text-sm">
                            <thead class="border-b border-black/10 dark:border-white/10">
                                <tr>
                                    <th class="px-4 py-3">Date</th>
                                    <th class="px-4 py-3">State</th>
                                    <th class="px-4 py-3">LGA</th>
                                    <th class="px-4 py-3">Classification</th>
                                    <th class="px-4 py-3">Agent</th>
                                    <th class="px-4 py-3">Services</th>
                                    <th class="px-4 py-3">Revenue (₦)</th>
                                    <th class="px-4 py-3">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-black/10 dark:divide-white/10">
                                <?php foreach ($serviceRows as $r): ?>
                                    <tr>
                                        <td class="px-4 py-3"><?= date('Y-m-d', strtotime($r['created_at'])) ?></td>
                                        <td class="px-4 py-3"><?= $r['state'] ?></td>
                                        <td class="px-4 py-3"><?= $r['lga'] ?></td>
                                        <td class="px-4 py-3"><?= $r['category'] ?></td>
                                        <td class="px-4 py-3"><?= $r['agent'] ?></td>
                                        <td class="px-4 py-3"><?= $r['services'] ?></td>
                                        <td class="px-4 py-3">₦<?= number_format($r['revenue']) ?></td>
                                        <td
                                            class="px-4 py-3 <?= $r['status'] === 'approved' ? 'text-green-600' : 'text-red-600' ?>">
                                            <?= ucfirst($r['status']) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>

                        <!-- Pagination -->
                        <div class="flex items-center justify-center p-4 border-t border-black/10 dark:border-white/10">
                            <nav class="flex items-center gap-1">

                                <?php if ($servicePage > 1): ?>
                                    <a class="flex size-8 items-center justify-center rounded-full hover:bg-primary/10 dark:hover:bg-primary/20"
                                        href="?<?= http_build_query(array_merge($_GET, ['spage' => $servicePage - 1])) ?>">
                                        <i class="bi bi-chevron-left"></i>
                                    </a>
                                <?php endif; ?>

                                <?php for ($i = 1; $i <= $serviceTotalPages; $i++): ?>
                                    <a class="flex size-8 items-center justify-center rounded-full
                <?= $i == $servicePage ? 'bg-primary text-white' : 'hover:bg-primary/10 dark:hover:bg-primary/20' ?>
                font-medium text-sm" href="?<?= http_build_query(array_merge($_GET, ['spage' => $i])) ?>">
                                        <?= $i ?>
                                    </a>
                                <?php endfor; ?>

                                <?php if ($servicePage < $serviceTotalPages): ?>
                                    <a class="flex size-8 items-center justify-center rounded-full hover:bg-primary/10 dark:hover:bg-primary/20"
                                        href="?<?= http_build_query(array_merge($_GET, ['spage' => $servicePage + 1])) ?>">
                                        <i class="bi bi-chevron-right"></i>
                                    </a>
                                <?php endif; ?>

                            </nav>
                        </div>

                    </div>
            </section>

            <!-- Agent Reports -->
            <section class="space-y-6 p-4">

                <!-- Header + Filters -->
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                    <h2 class="text-2xl font-bold">Agent Reports</h2>

                    <div class="flex flex-wrap items-center gap-2 relative">

                        <!-- AGENT LGA DROPDOWN -->
                        <div class="relative">
                            <button type="button" onclick="toggleDropdown('agentLgaDropdown')" class="flex items-center gap-2 h-9 px-3 text-sm font-medium
                   bg-background-light dark:bg-white/10 rounded-lg
                   hover:bg-primary/10 dark:hover:bg-primary/20">
                                <span>
                                    <?= $agentReportLgaId !== 'all'
                                        ? htmlspecialchars(
                                            array_values(array_filter($lgas, fn($l) => $l['id'] == $agentReportLgaId))[0]['name']
                                        )
                                        : 'LGA' ?>
                                </span>
                                <i class="bi bi-chevron-down"></i>
                            </button>

                            <div id="agentLgaDropdown" class="hidden absolute z-20 mt-2 w-48 rounded-lg border
                   bg-white dark:bg-background-dark shadow-lg max-h-60 overflow-y-auto">

                                <a href="?<?= http_build_query(array_merge($_GET, [
                                    'agent_lga_id' => 'all',
                                    'apage' => 1
                                ])) ?>" class="block px-4 py-2 text-sm hover:bg-primary/10">
                                    All LGAs
                                </a>

                                <?php foreach ($lgas as $l): ?>
                                    <a href="?<?= http_build_query(array_merge($_GET, [
                                        'agent_lga_id' => $l['id'],
                                        'apage' => 1
                                    ])) ?>" class="block px-4 py-2 text-sm hover:bg-primary/10
                          <?= $agentReportLgaId == $l['id'] ? 'font-medium text-primary' : '' ?>">
                                        <?= htmlspecialchars($l['name']) ?>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- AGENT DROPDOWN -->
                        <div class="relative">
                            <button type="button" onclick="toggleDropdown('agentReportDropdown')" class="flex items-center gap-2 h-9 px-3 text-sm font-medium
                   bg-background-light dark:bg-white/10 rounded-lg
                   hover:bg-primary/10 dark:hover:bg-primary/20">
                                <span>
                                    <?= $agentReportAgentId !== 'all'
                                        ? htmlspecialchars(
                                            array_values(array_filter($agents, fn($a) => $a['id'] == $agentReportAgentId))[0]['full_name']
                                        )
                                        : 'Agent' ?>
                                </span>
                                <i class="bi bi-chevron-down"></i>
                            </button>

                            <div id="agentReportDropdown" class="hidden absolute z-20 mt-2 w-56 rounded-lg border
                   bg-white dark:bg-background-dark shadow-lg max-h-60 overflow-y-auto">

                                <a href="?<?= http_build_query(array_merge($_GET, [
                                    'agent_report_id' => 'all',
                                    'apage' => 1
                                ])) ?>" class="block px-4 py-2 text-sm hover:bg-primary/10">
                                    All Agents
                                </a>

                                <?php foreach ($agents as $a): ?>
                                    <a href="?<?= http_build_query(array_merge($_GET, [
                                        'agent_report_id' => $a['id'],
                                        'apage' => 1
                                    ])) ?>" class="block px-4 py-2 text-sm hover:bg-primary/10
                          <?= $agentReportAgentId == $a['id'] ? 'font-medium text-primary' : '' ?>">
                                        <?= htmlspecialchars($a['full_name']) ?>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>

                    </div>

                </div>

                <!-- Content Grid -->
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

                    <!-- KPI + Chart -->
                    <div
                        class="lg:col-span-1 flex flex-col gap-4 rounded-xl p-6 bg-white dark:bg-background-dark border shadow-sm">
                        <div>
                            <p class="text-base font-medium">Total Inspections</p>
                            <p class="text-4xl font-bold">
                                <?= number_format($agentKpi['total_inspections']) ?>
                            </p>
                            <div class="flex items-center gap-2 text-sm">
                                <p class="text-inherit/70">
                                    <?= $rangeLabel ?>
                                </p>
                            </div>
                        </div>

                        <canvas id="agentPerformanceChart" height="200"></canvas>
                    </div>

                    <!-- Table -->
                    <div
                        class="lg:col-span-2 overflow-x-auto rounded-xl bg-white dark:bg-background-dark border shadow-sm">
                        <table class="w-full text-sm">
                            <thead class="border-b">
                                <tr>
                                    <th class="px-4 py-3">Date</th>
                                    <th class="px-4 py-3">State</th>
                                    <th class="px-4 py-3">LGA</th>
                                    <th class="px-4 py-3">Classification</th>
                                    <th class="px-4 py-3">Agent</th>
                                    <th class="px-4 py-3">Services</th>
                                    <th class="px-4 py-3">Revenue (₦)</th>
                                    <th class="px-4 py-3">Status</th>
                                </tr>
                            </thead>

                            <tbody class="divide-y">
                                <?php foreach ($agentRows as $r): ?>
                                    <tr>
                                        <td class="px-4 py-3">
                                            <?= date('Y-m-d', strtotime($r['created_at'])) ?>
                                        </td>
                                        <td class="px-4 py-3">
                                            <?= $r['state'] ?>
                                        </td>
                                        <td class="px-4 py-3">
                                            <?= $r['lga'] ?>
                                        </td>
                                        <td class="px-4 py-3">
                                            <?= $r['classification'] ?>
                                        </td>
                                        <td class="px-4 py-3">
                                            <?= $r['agent'] ?>
                                        </td>
                                        <td class="px-4 py-3">
                                            <?= $r['services'] ?>
                                        </td>
                                        <td class="px-4 py-3">₦
                                            <?= number_format($r['revenue']) ?>
                                        </td>
                                        <td
                                            class="px-4 py-3 <?= $r['status'] === 'approved' ? 'text-green-600' : 'text-red-600' ?>">
                                            <?= ucfirst($r['status']) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>

                        <!-- Pagination -->
                        <div class="flex items-center justify-center p-4 border-t border-black/10 dark:border-white/10">
                            <nav class="flex items-center gap-1">

                                <?php if ($agentPage > 1): ?>
                                    <a class="flex size-8 items-center justify-center rounded-full hover:bg-primary/10 dark:hover:bg-primary/20"
                                        href="?<?= http_build_query(array_merge($_GET, ['apage' => $agentPage - 1])) ?>">
                                        <i class="bi bi-chevron-left"></i>
                                    </a>
                                <?php endif; ?>

                                <?php for ($i = 1; $i <= $agentTotalPages; $i++): ?>
                                    <a class="flex size-8 items-center justify-center rounded-full
                <?= $i == $agentPage ? 'bg-primary text-white' : 'hover:bg-primary/10 dark:hover:bg-primary/20' ?>
                font-medium text-sm" href="?<?= http_build_query(array_merge($_GET, ['apage' => $i])) ?>">
                                        <?= $i ?>
                                    </a>
                                <?php endfor; ?>

                                <?php if ($agentPage < $agentTotalPages): ?>
                                    <a class="flex size-8 items-center justify-center rounded-full hover:bg-primary/10 dark:hover:bg-primary/20"
                                        href="?<?= http_build_query(array_merge($_GET, ['apage' => $agentPage + 1])) ?>">
                                        <i class="bi bi-chevron-right"></i>
                                    </a>
                                <?php endif; ?>

                            </nav>
                        </div>

                    </div>
                </div>
            </section>

        </div>
    </main>

<script>
    document.addEventListener('DOMContentLoaded', function () {

        const ctx = document.getElementById('serviceByClassificationChart');
        if (!ctx) return;

        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: <?= json_encode($chartLabels) ?>,
                datasets: [{
                    label: 'Services',
                    data: <?= json_encode($chartData) ?>,

                    backgroundColor: [
                        'rgba(59, 130, 246, 0.5)',
                        'rgba(16, 185, 129, 0.5)',
                        'rgba(245, 158, 11, 0.5)',
                        'rgba(239, 68, 68, 0.5)',
                        'rgba(139, 92, 246, 0.5)'
                    ],
                    borderColor: [
                        '#3b82f6',
                        '#10b981',
                        '#f59e0b',
                        '#ef4444',
                        '#8b5cf6'
                    ],
                    borderWidth: 1,
                    borderRadius: 6
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: { display: false },

                    title: {
                        display: true,
                        text: 'Services by Classification (<?= $rangeLabel ?>)',
                        font: {
                            size: 14,
                            weight: '600'
                        },
                        padding: {
                            bottom: 12
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { precision: 0 }
                    }
                }
            }
        });

    });
</script>

<script>
    new Chart(document.getElementById('agentPerformanceChart'), {
        type: 'bar',
        data: {
            labels: <?= json_encode($agentChartLabels) ?>,
            datasets: [{
                data: <?= json_encode($agentChartData) ?>,
                backgroundColor: 'rgba(59,130,246,0.5)',
                borderColor: '#3b82f6',
                borderWidth: 1,
                borderRadius: 6
            }]
        },
        options: {
            plugins: {
                legend: { display: false },
                title: {
                    display: true,
                    text: 'Agent Performance (<?= $rangeLabel ?>)'
                }
            },
            scales: { y: { beginAtZero: true } }
        }
    });
</script>

<script>
    function toggleDropdown(id) {
        document.querySelectorAll('[id$="Dropdown"]').forEach(el => {
            if (el.id !== id) el.classList.add('hidden');
        });
        document.getElementById(id).classList.toggle('hidden');
    }

    document.addEventListener('click', function (e) {
        if (!e.target.closest('.relative')) {
            document.querySelectorAll('[id$="Dropdown"]').forEach(el => el.classList.add('hidden'));
        }
    });
</script>


<?php include "../../includes/footer.php"; ?>