<?php
$page_title = "Super Admin Dashboard";

require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";

/* =========================
|  TOP KPI STATS (DB ONLY)
========================= */

$totalSubAdmins = (int) $db->query("
    SELECT COUNT(*) FROM users WHERE role = 2
")->fetchColumn();

$totalAgents = (int) $db->query("
    SELECT COUNT(*) FROM users WHERE role = 3
")->fetchColumn();

$totalUsers = (int) $db->query("
    SELECT COUNT(*) FROM users
")->fetchColumn();

$totalStates = (int) $db->query("
    SELECT COUNT(*) FROM states
")->fetchColumn();

$totalServices = (int) $db->query("
    SELECT COUNT(*) FROM services
")->fetchColumn();

$totalRevenue = (float) $db->query("
    SELECT IFNULL(SUM(amount), 0)
    FROM transactions
    WHERE status = 'paid'
")->fetchColumn();

$totalCommission = (float) $db->query("
    SELECT IFNULL(SUM(amount), 0)
    FROM transactions
    WHERE type = 'commission' AND status = 'paid'
")->fetchColumn();

/* =========================
|  STATE BREAKDOWN (DB ONLY)
========================= */

$stateBreakdown = $db->query("
    SELECT 
        s.id,
        s.name AS label,
        COUNT(DISTINCT CASE WHEN u.role = 5 THEN u.id END) AS total_users,
        COUNT(DISTINCT CASE WHEN u.role = 3 THEN u.id END) AS total_agents,
        COUNT(DISTINCT sv.id) AS total_services
    FROM states s
    LEFT JOIN users u ON u.state_id = s.id
    LEFT JOIN services sv ON sv.state_id = s.id
    GROUP BY s.id
    ORDER BY s.name ASC
")->fetchAll(PDO::FETCH_ASSOC);

/* Safe defaults */
$stateBreakdown = $stateBreakdown ?: [];

/* For charts & map */
$stateNames = array_column($stateBreakdown, 'label');
$stateUsers = array_map('intval', array_column($stateBreakdown, 'total_users'));
$stateAgents = array_map('intval', array_column($stateBreakdown, 'total_agents'));
$stateServices = array_map('intval', array_column($stateBreakdown, 'total_services'));

/* =========================
|  CATEGORY BREAKDOWN
========================= */

$categoryBreakdown = $db->query("
    SELECT 
        c.name AS label,
        COUNT(sv.id) AS total
    FROM service_categories c
    LEFT JOIN services sv ON sv.category_id = c.id
    GROUP BY c.id
    ORDER BY c.name ASC
")->fetchAll(PDO::FETCH_ASSOC);

$categoryBreakdown = $categoryBreakdown ?: [];

/* =========================
|  MONTHLY TREND (NO STATUS / NO RATING FILTER)
|  DEBUG-SAFE VERSION
========================= */

$monthlyRows = $db->query("
    SELECT 
        DATE_FORMAT(created_at, '%b %Y') AS month,
        SUM(rating = 5) AS fiveStar,
        SUM(rating = 4) AS fourStar,
        SUM(rating = 3) AS threeStar
    FROM services
    WHERE created_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY YEAR(created_at), MONTH(created_at)
    ORDER BY YEAR(created_at), MONTH(created_at)
")->fetchAll(PDO::FETCH_ASSOC);

/* If still empty → DB schema mismatch */
$monthlyTrend = [
    'months' => array_column($monthlyRows, 'month'),
    'fiveStar' => array_map('intval', array_column($monthlyRows, 'fiveStar')),
    'fourStar' => array_map('intval', array_column($monthlyRows, 'fourStar')),
    'threeStar' => array_map('intval', array_column($monthlyRows, 'threeStar')),
];


/* =========================
|  RECENT SERVICES
========================= */

$recentServices = $db->query("
    SELECT 
        sv.business_name,
        u.full_name,
        sv.created_at
    FROM services sv
    LEFT JOIN users u ON u.id = sv.owner_id
    ORDER BY sv.created_at DESC
    LIMIT 6
")->fetchAll(PDO::FETCH_ASSOC);

$recentServices = $recentServices ?: [];
?>

<style>
    body {
        background: #f8f9fa;
    }

    .card-box {
        border-radius: 10px;
        padding: 22px;
        color: #fff;
        position: relative;
        overflow: hidden;
    }

    .card-box i {
        position: absolute;
        right: 20px;
        top: 20px;
        font-size: 42px;
        opacity: .25;
    }

    .card-link {
        color: #fff;
        text-decoration: underline;
        font-size: 13px;
    }

    .chart-container {
        background: #fff;
        border-radius: 10px;
        padding: 20px;
    }

    .horizontal-chart {
        height: 650px;
    }
</style>
<main class="app-main" id="main" tabindex="-1">
    <!--begin::App Content Header-->
    <div class="app-content-header">
        <div class="container-fluid">
            <div class="row">
                <div class="col-sm-6">
                    <h1 class="mb-0" id="title">Overview Dashboard</h1>
                </div>
                <div class="col-sm-6">
                    <ol class="breadcrumb float-sm-end">
                        <li class="breadcrumb-item"><a href="#">Home</a></li>
                        <li class="breadcrumb-item active" aria-current="page" id="breadcrumb-current">
                            Overview
                        </li>
                    </ol>
                </div>
            </div>
        </div>
    </div>
    <!--end::App Content Header-->

    <!--begin::App Content-->
    <div class="app-content">
        <div class="container-fluid">
            <div id="content-container">

                <!--begin::Row (SMALL BOXES)-->
                <div class="row">

                    <div class="col-lg-3 col-6">
                        <div class="small-box text-bg-primary">
                            <div class="inner">
                                <h3><?= $totalSubAdmins ?></h3>
                                <p>Total Sub-admins</p>
                            </div>
                            <i class="bi bi-star small-box-icon"></i>
                            <a href="#"
                                class="small-box-footer link-light link-underline-opacity-0 link-underline-opacity-50-hover">
                                More info <i class="bi bi-link-45deg"></i>
                            </a>
                        </div>
                    </div>

                    <div class="col-lg-3 col-6">
                        <div class="small-box text-bg-success">
                            <div class="inner">
                                <h3><?= $totalServices ?></h3>
                                <p>Total Services Onboarded</p>
                            </div>
                            <i class="bi bi-house small-box-icon"></i>
                            <a href="#"
                                class="small-box-footer link-light link-underline-opacity-0 link-underline-opacity-50-hover">
                                More info <i class="bi bi-link-45deg"></i>
                            </a>
                        </div>
                    </div>

                    <div class="col-lg-3 col-6">
                        <div class="small-box text-bg-warning">
                            <div class="inner">
                                <h3><?= $totalAgents ?></h3>
                                <p>Total Agents</p>
                            </div>
                            <i class="bi bi-person-plus small-box-icon"></i>
                            <a href="#"
                                class="small-box-footer link-dark link-underline-opacity-0 link-underline-opacity-50-hover">
                                More info <i class="bi bi-link-45deg"></i>
                            </a>
                        </div>
                    </div>

                    <div class="col-lg-3 col-6">
                        <div class="small-box text-bg-danger">
                            <div class="inner">
                                <h3><?= $totalStates ?></h3>
                                <p>States Onboard</p>
                            </div>
                            <i class="bi bi-map small-box-icon"></i>
                            <a href="#"
                                class="small-box-footer link-light link-underline-opacity-0 link-underline-opacity-50-hover">
                                More info <i class="bi bi-link-45deg"></i>
                            </a>
                        </div>
                    </div>

                    <div class="col-lg-3 col-6">
                        <div class="small-box text-bg-info">
                            <div class="inner">
                                <h3><?= number_format($totalUsers) ?></h3>
                                <p>Total Users</p>
                            </div>
                            <i class="bi bi-people small-box-icon"></i>
                            <a href="#"
                                class="small-box-footer link-light link-underline-opacity-0 link-underline-opacity-50-hover">
                                More info <i class="bi bi-link-45deg"></i>
                            </a>
                        </div>
                    </div>

                    <div class="col-lg-3 col-6">
                        <div class="small-box text-bg-success">
                            <div class="inner">
                                <h3>₦<?= number_format($totalRevenue) ?></h3>
                                <p>Total Revenue</p>
                            </div>
                            <i class="bi bi-cash-coin small-box-icon"></i>
                            <a href="#"
                                class="small-box-footer link-light link-underline-opacity-0 link-underline-opacity-50-hover">
                                More info <i class="bi bi-link-45deg"></i>
                            </a>
                        </div>
                    </div>

                    <div class="col-lg-3 col-6">
                        <div class="small-box text-bg-warning">
                            <div class="inner">
                                <h3>₦<?= number_format($totalCommission) ?></h3>
                                <p>Total Commissions</p>
                            </div>
                            <i class="bi bi-graph-up small-box-icon"></i>
                            <a href="#"
                                class="small-box-footer link-dark link-underline-opacity-0 link-underline-opacity-50-hover">
                                More info <i class="bi bi-link-45deg"></i>
                            </a>
                        </div>
                    </div>

                </div>
                <!--end::Row-->

                <!--begin::Row (CHART + MAP)-->
                <div class="row">
                    <div class="col-lg-7 connectedSortable">
                        <div class="card mb-4">
                            <div class="card-header">
                                <h3 class="card-title">Hospitality Trends</h3>
                            </div>
                            <div class="card-body">
                                <canvas id="trendChart"></canvas>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-5 connectedSortable">
                        <div class="card text-white bg-primary bg-gradient border-primary mb-4">
                            <div class="card-header border-0">
                                <h3 class="card-title">States Coverage</h3>
                                <div class="card-tools">
                                    <button type="button" class="btn btn-primary btn-sm"
                                        data-lte-toggle="card-collapse">
                                        <i data-lte-icon="expand" class="bi bi-plus-lg"></i>
                                        <i data-lte-icon="collapse" class="bi bi-dash-lg"></i>
                                    </button>
                                </div>
                            </div>
                            <div class="card-body">
                                <div id="world-map" style="height: 220px;"></div>
                            </div>
                            <div class="card-footer border-0">
                                <div class="row">
                                    <div class="col-4 text-center">
                                        <div id="sparkline-1"></div>
                                        <div class="text-white">Hotels</div>
                                    </div>
                                    <div class="col-4 text-center">
                                        <div id="sparkline-2"></div>
                                        <div class="text-white">Agents</div>
                                    </div>
                                    <div class="col-4 text-center">
                                        <div id="sparkline-3"></div>
                                        <div class="text-white">States</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <!--end::Row-->

                <!--begin::Row (BREAKDOWN)-->
                <div class="row">
                    <div class="col-lg-6">
                        <div class="card mb-4">
                            <div class="card-header">
                                <h3 class="card-title">Breakdown by State</h3>
                            </div>
                            <div class="card-body">
                                <canvas id="stateBreak" height="200"></canvas>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-6">
                        <div class="card mb-4">
                            <div class="card-header">
                                <h3 class="card-title">Breakdown by Category</h3>
                            </div>
                            <div class="card-body">
                                <canvas id="catBreak" height="200"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
                <!--end::Row-->

            </div>
        </div>
    </div>
    <!--end::App Content-->
</main>


<script>
    const trendChart = document.getElementById('trendChart').getContext('2d');
    const stateBreak = document.getElementById('stateBreak').getContext('2d');
    const catBreak = document.getElementById('catBreak').getContext('2d');
</script>

<!-- apexcharts -->
<script src="https://cdn.jsdelivr.net/npm/apexcharts@3.37.1/dist/apexcharts.min.js"
    integrity="sha256-+vh8GkaU7C9/wbSLIcwq82tQ2wTf44aOHA8HlBMwRI8=" crossorigin="anonymous"></script>

<!-- jsvectormap -->
<script src="https://cdn.jsdelivr.net/npm/jsvectormap@1.5.3/dist/js/jsvectormap.min.js"
    integrity="sha256-/t1nN2956BT869E6H4V1dnt0X5pAQHPytli+1nTZm2Y=" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/jsvectormap@1.5.3/dist/maps/world.js"
    integrity="sha256-XPpPaZlU8S/HWf7FZLAncLg2SAkP8ScUTII89x9D3lY=" crossorigin="anonymous"></script>

<script>
    // Multi-line trend chart (exact look)
    new Chart(trendChart, {
        type: 'line',
        data: {
            labels: <?= json_encode($monthlyTrend["months"]) ?>,
            datasets: [
                { label: "5-Star Hotels", data: <?= json_encode($monthlyTrend["fiveStar"]) ?>, borderColor: "#0d6efd", fill: false, tension: .4 },
                { label: "4-Star Hotels", data: <?= json_encode($monthlyTrend["fourStar"]) ?>, borderColor: "#20c997", fill: false, tension: .4 },
                { label: "3-Star Hotels", data: <?= json_encode($monthlyTrend["threeStar"]) ?>, borderColor: "#ffc107", fill: false, tension: .4 },
            ]
        }
    });

    // Category donut
    new Chart(catBreak, {
        type: 'doughnut',
        data: {
            labels: <?= json_encode(array_column($categoryBreakdown, 'label')) ?>,
            datasets: [{ data: <?= json_encode(array_column($categoryBreakdown, 'total')) ?>, backgroundColor: ["#198754", "#ffc107", "#0dcaf0", "#dc3545"] }]
        }
    });


    new jsVectorMap({
        selector: '#world-map',
        map: 'world',
        markers: <?= json_encode($stateNames) ?>, // Names from DB only
    });

    // SPARKLINES FROM DATABASE (NO HARD CODING)
    const sparkUsers = <?= json_encode($stateUsers) ?>;
    const sparkAgents = <?= json_encode($stateAgents) ?>;
    const sparkServices = <?= json_encode($stateServices) ?>;

    // Sparkline 1 - Hotels/Users
    new ApexCharts(document.querySelector("#sparkline-1"), {
        series: [{ data: sparkUsers }],
        chart: { type: "area", height: 50, sparkline: { enabled: true } }, stroke: { curve: "straight" }, fill: { opacity: .3 }
    }).render();

    // Sparkline 2 - Agents
    new ApexCharts(document.querySelector("#sparkline-2"), {
        series: [{ data: sparkAgents }],
        chart: { type: "area", height: 50, sparkline: { enabled: true } }, stroke: { curve: "straight" }, fill: { opacity: .3 }
    }).render();

    // Sparkline 3 - States/Services
    new ApexCharts(document.querySelector("#sparkline-3"), {
        series: [{ data: sparkServices }],
        chart: { type: "area", height: 50, sparkline: { enabled: true } }, stroke: { curve: "straight" }, fill: { opacity: .3 }
    }).render();

    new Chart(stateBreak, {
        type: 'bar',
        data: {
            labels: <?= json_encode(array_column($stateBreakdown, 'label')) ?>,
            datasets: [
                { label: "Users", data: <?= json_encode(array_column($stateBreakdown, 'total_users')) ?>, backgroundColor: "#0d6efd" },
                { label: "Agents", data: <?= json_encode(array_column($stateBreakdown, 'total_agents')) ?>, backgroundColor: "#198754" },
                { label: "Services", data: <?= json_encode(array_column($stateBreakdown, 'total_services')) ?>, backgroundColor: "#ffc107" },
            ]
        },
        options: { indexAxis: 'y' }
    });


</script>
<!-- sortablejs -->
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js" crossorigin="anonymous"></script>
<!-- sortablejs -->
<script>
    new Sortable(document.querySelector(".connectedSortable"), {
        group: "shared",
        handle: ".card-header",
    });
    const cardHeaders = document.querySelectorAll(
        ".connectedSortable .card-header"
    );
    cardHeaders.forEach((cardHeader) => {
        cardHeader.style.cursor = "move";
    });
</script>
<?php include "../../includes/footer.php"; ?>