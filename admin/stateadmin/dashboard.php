<?php
$page_title = "State Admin Dashboard";

require_once "../../config/auth.php";
requireRole(ROLE_STATEADMIN); // role_id = 2
require_once "../../config/db.php";

$stateId = $_SESSION['state_id'] ?? null;
if (!$stateId) {
    die("State not assigned to this admin.");
}

/* =========================
| KPI QUERIES (STATE ONLY)
========================= */

$totalAgents = (int) $db->query("
    SELECT COUNT(*) FROM users 
    WHERE role = 3 AND state_id = {$stateId}
")->fetchColumn();

$totalBusinesses = (int) $db->query("
    SELECT COUNT(*) FROM services 
    WHERE state_id = {$stateId}
")->fetchColumn();

$totalRevenue = (float) $db->query("
    SELECT IFNULL(SUM(t.amount),0)
    FROM transactions t
    JOIN services s ON s.id = t.service_id
    WHERE t.status='paid'
      AND s.state_id = {$stateId}
")->fetchColumn();

$totalCommission = (float) $db->query("
    SELECT IFNULL(SUM(t.amount),0)
    FROM transactions t
    JOIN services s ON s.id = t.service_id
    WHERE t.type='commission'
      AND t.status='paid'
      AND s.state_id = {$stateId}
")->fetchColumn();

$activeLGAs = (int) $db->query("
    SELECT COUNT(*) FROM lgas 
    WHERE state_id = {$stateId} AND status = 1
")->fetchColumn();

$inactiveLGAs = (int) $db->query("
    SELECT COUNT(*) FROM lgas 
    WHERE state_id = {$stateId} AND status = 0
")->fetchColumn();

/* =========================
| MONTHLY TREND (FOR CHART)
========================= */

$monthlyRows = $db->query("
    SELECT 
        DATE_FORMAT(created_at,'%Y-%m-01') AS month,
        SUM(rating = 5) AS fiveStar,
        SUM(rating = 4) AS fourStar,
        SUM(rating = 3) AS threeStar
    FROM services
    WHERE state_id = {$stateId}
    GROUP BY YEAR(created_at), MONTH(created_at)
    ORDER BY YEAR(created_at), MONTH(created_at)
")->fetchAll(PDO::FETCH_ASSOC);

$months     = array_column($monthlyRows, 'month');
$fiveStar  = array_column($monthlyRows, 'fiveStar');
$fourStar  = array_column($monthlyRows, 'fourStar');
$threeStar = array_column($monthlyRows, 'threeStar');

include "../../includes/header.php";
include "../../includes/stateadmin-sidebar.php";
?>

<!--begin::App Main-->
<main class="app-main">
  <!--begin::App Content Header-->
  <div class="app-content-header">
    <div class="container-fluid">
      <div class="row">
        <div class="col-sm-6">
          <h3 class="mb-0" id="page-title">Sub-Admin Dashboard</h3>
        </div>
        <div class="col-sm-6">
          <ol class="breadcrumb float-sm-end">
            <li class="breadcrumb-item"><a href="#">Home</a></li>
            <li class="breadcrumb-item active" id="breadcrumb-current">Overview</li>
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
        <div id="overview-content" class="content-section">

          <!--begin::Row-->
          <div class="row">

            <!-- Total Agents -->
            <div class="col-lg-3 col-6">
              <div class="small-box text-bg-primary">
                <div class="inner">
                  <h3><?= $totalAgents ?></h3>
                  <p>Total Agents</p>
                </div>
                <i class="bi bi-person-badge small-box-icon"></i>
                <a href="#" class="small-box-footer link-light">
                  More info <i class="bi bi-link-45deg"></i>
                </a>
              </div>
            </div>

            <!-- Total Commissions -->
            <div class="col-lg-3 col-6">
              <div class="small-box text-bg-success">
                <div class="inner">
                  <h3>₦<?= number_format($totalCommission) ?></h3>
                  <p>Total Commissions</p>
                </div>
                <i class="bi bi-cash-coin small-box-icon"></i>
                <a href="#" class="small-box-footer link-light">
                  More info <i class="bi bi-link-45deg"></i>
                </a>
              </div>
            </div>

            <!-- Total Revenue -->
            <div class="col-lg-3 col-6">
              <div class="small-box text-bg-warning">
                <div class="inner">
                  <h3>₦<?= number_format($totalRevenue) ?></h3>
                  <p>Total Revenue</p>
                </div>
                <i class="bi bi-graph-up-arrow small-box-icon"></i>
                <a href="#" class="small-box-footer link-dark">
                  More info <i class="bi bi-link-45deg"></i>
                </a>
              </div>
            </div>

            <!-- Total Businesses -->
            <div class="col-lg-3 col-6">
              <div class="small-box text-bg-info">
                <div class="inner">
                  <h3><?= $totalBusinesses ?></h3>
                  <p>Total Businesses Onboard</p>
                </div>
                <i class="bi bi-building small-box-icon"></i>
                <a href="#" class="small-box-footer link-light">
                  More info <i class="bi bi-link-45deg"></i>
                </a>
              </div>
            </div>

            <!-- Active LGAs -->
            <div class="col-lg-3 col-6">
              <div class="small-box text-bg-danger">
                <div class="inner">
                  <h3><?= $activeLGAs ?></h3>
                  <p>Active LGA's</p>
                </div>
                <i class="bi bi-map-fill small-box-icon"></i>
                <a href="#" class="small-box-footer link-light">
                  More info <i class="bi bi-link-45deg"></i>
                </a>
              </div>
            </div>

            <!-- Inactive LGAs -->
            <div class="col-lg-3 col-6">
              <div class="small-box text-bg-secondary">
                <div class="inner">
                  <h3><?= $inactiveLGAs ?></h3>
                  <p>Inactive LGA's</p>
                </div>
                <i class="bi bi-map small-box-icon"></i>
                <a href="#" class="small-box-footer link-light">
                  More info <i class="bi bi-link-45deg"></i>
                </a>
              </div>
            </div>

          </div>
          <!--end::Row-->

          <!--begin::Row-->
          <div class="row">
            <div class="col-lg-9 connectedSortable">
              <div class="card mb-4">
                <div class="card-header">
                  <h3 class="card-title">Hotel Classification Trends</h3>
                </div>
                <div class="card-body container-fluid">
                  <div id="revenue-chart"></div>
                </div>
              </div>
            </div>
          </div>
          <!--end::Row-->

        </div>
      </div>
    </div>
  </div>
</main>
<!--end::App Main-->

<!-- ApexCharts -->
<script>
const sales_chart_options = {
  series: [
    { name: "5-Star Hotels", data: <?= json_encode($fiveStar) ?> },
    { name: "4-Star Hotels", data: <?= json_encode($fourStar) ?> },
    { name: "3-Star Hotels", data: <?= json_encode($threeStar) ?> },
  ],
  chart: { height: 300, type: "area", toolbar: { show: false } },
  colors: ["#0d6efd", "#20c997", "#ffc107"],
  dataLabels: { enabled: false },
  stroke: { curve: "smooth" },
  xaxis: { type: "datetime", categories: <?= json_encode($months) ?> },
  tooltip: { x: { format: "MMMM yyyy" } }
};

new ApexCharts(
  document.querySelector("#revenue-chart"),
  sales_chart_options
).render();
</script>

<?php include "../../includes/footer.php"; ?>
