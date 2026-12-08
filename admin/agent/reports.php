<?php
require_once "../../config/auth.php";
requireRole(ROLE_AGENT);
require_once "../../config/db.php";

$agentId = (int) ($_SESSION['user_id'] ?? 0);
if (!$agentId)
    exit("Unauthorized");

function esc($v)
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

/* =====================================================
| FILTERS
===================================================== */

$from = $_GET['from'] ?? date('Y-m-01');
$to = $_GET['to'] ?? date('Y-m-t');
$status = $_GET['status'] ?? '';
$state = $_GET['state_id'] ?? '';

$where = "s.agent_id = ? AND DATE(s.created_at) BETWEEN ? AND ?";
$params = [$agentId, $from, $to];

if ($status) {
    $where .= " AND s.status = ?";
    $params[] = $status;
}

if ($state) {
    $where .= " AND s.state_id = ?";
    $params[] = $state;
}

/* =====================================================
| SUMMARY STATS
===================================================== */

$summaryStmt = $db->prepare("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status='approved' THEN 1 ELSE 0 END) as approved,
        SUM(CASE WHEN status='pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status='rejected' THEN 1 ELSE 0 END) as rejected,
        IFNULL(AVG(rating),0) as avg_rating
    FROM services s
    WHERE $where
");
$summaryStmt->execute($params);
$summary = $summaryStmt->fetch(PDO::FETCH_ASSOC);

/* =====================================================
| MONTHLY TREND
===================================================== */

$trendStmt = $db->prepare("
    SELECT DATE_FORMAT(created_at,'%Y-%m') as month,
           COUNT(*) as total
    FROM services s
    WHERE $where
    GROUP BY month
    ORDER BY month ASC
");
$trendStmt->execute($params);
$trendData = $trendStmt->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
| RATING DISTRIBUTION
===================================================== */

$ratingStmt = $db->prepare("
    SELECT rating, COUNT(*) as total
    FROM services s
    WHERE $where
    GROUP BY rating
");
$ratingStmt->execute($params);
$ratings = $ratingStmt->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
| EXPORT CSV
===================================================== */

if (isset($_GET['export'])) {

    header('Content-Type: text/csv');
    header('Content-Disposition: attachment;filename=agent_report.csv');

    $exportStmt = $db->prepare("
        SELECT business_name, status, rating, created_at
        FROM services s
        WHERE $where
        ORDER BY created_at DESC
    ");
    $exportStmt->execute($params);

    $output = fopen("php://output", "w");
    fputcsv($output, ['Business Name', 'Status', 'Rating', 'Date']);

    while ($row = $exportStmt->fetch(PDO::FETCH_ASSOC)) {
        fputcsv($output, $row);
    }

    fclose($output);
    exit;
}

$states = $db->query("SELECT id,name FROM states WHERE status=1")->fetchAll();

include "../../includes/header.php";
include "../../includes/agent-sidebar.php";
?>

<main class="app-main">
    <div class="container-fluid py-4">


        <div class="page-header">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h1 class="h2 fw-bold text-primary">Reports & Analytics</h1>
                    <p class="text-muted">
                        Monitor your hospitality submissions, approval rates, and overall performance metrics.
                        Generate detailed reports and export your activity data.
                    </p>

                </div>
                <!-- EXPORT -->
                <div class="mt-4 text-end">
                    <a href="?<?= http_build_query($_GET + ['export' => 1]) ?>" class="btn btn-success">
                        <i class="bi bi-download"></i> Export CSV
                    </a>
                </div>
            </div>
        </div>

        <!-- FILTER CARD -->
        <div class="card mb-4">
            <div class="card-body">
                <form class="row g-3">

                    <div class="col-md-3">
                        <label>From</label>
                        <input type="date" name="from" value="<?= esc($from) ?>" class="form-control">
                    </div>

                    <div class="col-md-3">
                        <label>To</label>
                        <input type="date" name="to" value="<?= esc($to) ?>" class="form-control">
                    </div>

                    <div class="col-md-2">
                        <label>Status</label>
                        <select name="status" class="form-select">
                            <option value="">All</option>
                            <option value="approved" <?= $status == 'approved' ? 'selected' : '' ?>>Approved</option>
                            <option value="pending" <?= $status == 'pending' ? 'selected' : '' ?>>Pending</option>
                            <option value="rejected" <?= $status == 'rejected' ? 'selected' : '' ?>>Rejected</option>
                        </select>
                    </div>

                    <div class="col-md-2">
                        <label>State</label>
                        <select name="state_id" class="form-select">
                            <option value="">All</option>
                            <?php foreach ($states as $st): ?>
                                <option value="<?= $st['id'] ?>" <?= $state == $st['id'] ? 'selected' : '' ?>>
                                    <?= esc($st['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-2 d-flex align-items-end">
                        <button class="btn btn-primary w-100">Apply</button>
                    </div>

                </form>
            </div>
        </div>

        <!-- SUMMARY CARDS -->
        <div class="row mb-4">
            <?php
            $cards = [
                ['Total', $summary['total'], 'primary', 'bi-building'],
                ['Approved', $summary['approved'], 'success', 'bi-check-circle'],
                ['Pending', $summary['pending'], 'warning', 'bi-clock'],
                ['Rejected', $summary['rejected'], 'danger', 'bi-x-circle'],
                ['Avg Rating', number_format($summary['avg_rating'], 1) . ' ★', 'info', 'bi-star']
            ];
            foreach ($cards as $c):
                ?>
                <div class="col-md-2">
                    <div class="card text-center">
                        <div class="card-body">
                            <i class="bi <?= $c[3] ?> fs-3 text-<?= $c[2] ?>"></i>
                            <h5 class="mt-2"><?= $c[0] ?></h5>
                            <h4><?= $c[1] ?></h4>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- CHARTS -->
        <div class="row">

            <div class="col-md-6">
                <div class="card">
                    <div class="card-body">
                        <h5>Monthly Submissions</h5>
                        <canvas id="trendChart"></canvas>
                    </div>
                </div>
            </div>

            <div class="col-md-6">
                <div class="card">
                    <div class="card-body">
                        <h5>Rating Distribution</h5>
                        <canvas id="ratingChart"></canvas>
                    </div>
                </div>
            </div>

        </div>

    </div>
</main>

</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
    const trendData = <?= json_encode($trendData) ?>;
    const ratingData = <?= json_encode($ratings) ?>;

    new Chart(document.getElementById('trendChart'), {
        type: 'line',
        data: {
            labels: trendData.map(x => x.month),
            datasets: [{
                label: 'Submissions',
                data: trendData.map(x => x.total),
                borderColor: '#0d5c63',
                fill: false
            }]
        }
    });

    new Chart(document.getElementById('ratingChart'), {
        type: 'bar',
        data: {
            labels: ratingData.map(x => x.rating + ' ★'),
            datasets: [{
                label: 'Count',
                data: ratingData.map(x => x.total),
                backgroundColor: '#c9a96e'
            }]
        }
    });
</script>


<?php include "../../includes/footer.php"; ?>