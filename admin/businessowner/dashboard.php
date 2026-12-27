<?php
$page_title = "Business Owner Dashboard";

require_once "../../config/auth.php";
requireRole(ROLE_OWNER);
require_once "../../config/db.php";
require_once "../../admin/helpers/certificate.php";

$ownerId = (int) ($_SESSION['user_id'] ?? 0);
if (!$ownerId)
    exit("Unauthorized");

include "../../includes/header.php";
include "../../includes/businessowner-sidebar.php";

/* =========================
|  BASIC STATS
========================= */

$stmt = $db->prepare("SELECT COUNT(*) FROM services WHERE owner_id = ?");
$stmt->execute([$ownerId]);
$totalServices = (int) $stmt->fetchColumn();

/* =========================
|  CERTIFICATES
========================= */

$stmt = $db->prepare("
    SELECT s.id, s.business_name, s.status, s.payment_status, s.certificate_issued_at, s.invoice_number,
           l.name AS lga_name, st.name AS state_name
    FROM services s
    LEFT JOIN lgas l   ON l.id = s.lga_id
    LEFT JOIN states st ON st.id = s.state_id
    WHERE s.owner_id = ?
    ORDER BY s.created_at DESC
");
$stmt->execute([$ownerId]);
$certificateServices = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $db->prepare("
    SELECT COUNT(*) 
    FROM service_reviews r
    JOIN services s ON s.id = r.service_id
    WHERE s.owner_id = ?
");
$stmt->execute([$ownerId]);
$totalReviews = (int) $stmt->fetchColumn();

/* =========================
|  FINANCIALS
========================= */

$stmt = $db->prepare("
    SELECT IFNULL(SUM(amount),0)
    FROM transactions
    WHERE owner_id = ?
    AND status = 'paid'
");
$stmt->execute([$ownerId]);
$totalRevenue = (float) $stmt->fetchColumn();

$stmt = $db->prepare("
    SELECT IFNULL(SUM(admin_charge),0)
    FROM bookings
    WHERE owner_id = ?
    AND payment_status = 'paid'
");
$stmt->execute([$ownerId]);
$totalAdminCharges = (float) $stmt->fetchColumn();

$stmt = $db->prepare("
    SELECT IFNULL(SUM(net_amount),0)
    FROM bookings
    WHERE owner_id = ?
    AND payment_status = 'paid'
");
$stmt->execute([$ownerId]);
$totalNetBooking = (float) $stmt->fetchColumn();

$stmt = $db->prepare("
    SELECT IFNULL(SUM(amount),0)
    FROM payouts
    WHERE owner_id = ?
");
$stmt->execute([$ownerId]);
$totalPaidOut = (float) $stmt->fetchColumn();

$availableBalance = $totalNetBooking - $totalPaidOut;

/* =========================
| BOOKINGS
========================= */

$stmt = $db->prepare("SELECT COUNT(*) FROM bookings WHERE owner_id = ?");
$stmt->execute([$ownerId]);
$totalBookings = (int) $stmt->fetchColumn();

$stmt = $db->prepare("
    SELECT booking_status AS label, COUNT(*) AS total
    FROM bookings
    WHERE owner_id = ?
    GROUP BY booking_status
");
$stmt->execute([$ownerId]);
$bookingBreakdown = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================
| CATEGORY BREAKDOWN
========================= */

$stmt = $db->prepare("
    SELECT c.name AS label, COUNT(s.id) AS total
    FROM service_categories c
    LEFT JOIN services s ON s.category_id = c.id
    AND s.owner_id = ?
    GROUP BY c.id
");
$stmt->execute([$ownerId]);
$categoryBreakdown = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================
| MONTHLY TREND
========================= */

$stmt = $db->prepare("
    SELECT DATE_FORMAT(created_at,'%b %Y') AS month,
           SUM(amount) AS total
    FROM transactions
    WHERE owner_id = ?
    AND status = 'paid'
    AND created_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
    GROUP BY YEAR(created_at), MONTH(created_at)
    ORDER BY YEAR(created_at), MONTH(created_at)
");
$stmt->execute([$ownerId]);
$monthlyRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$monthlyTrend = [
    'months' => array_column($monthlyRows, 'month'),
    'totals' => array_map('floatval', array_column($monthlyRows, 'total'))
];

/* =========================
| RECENT WITHDRAWALS
========================= */

$stmt = $db->prepare("
    SELECT amount, status, requested_at
    FROM payout_requests
    WHERE owner_id = ?
    ORDER BY requested_at DESC
    LIMIT 5
");
$stmt->execute([$ownerId]);
$recentWithdrawals = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================
|  EARNINGS SUMMARY
========================= */

// Total Revenue (all paid transactions)
$stmt = $db->prepare("
    SELECT IFNULL(SUM(amount),0)
    FROM transactions
    WHERE owner_id = ?
    AND status = 'paid'
");
$stmt->execute([$ownerId]);
$totalRevenue = (float) $stmt->fetchColumn();

// Admin Charges Deducted
$stmt = $db->prepare("
    SELECT IFNULL(SUM(admin_charge),0)
    FROM bookings
    WHERE owner_id = ?
    AND payment_status = 'paid'
");
$stmt->execute([$ownerId]);
$totalAdminCharges = (float) $stmt->fetchColumn();

// Net Payout (owner earnings before withdrawal)
$stmt = $db->prepare("
    SELECT IFNULL(SUM(net_amount),0)
    FROM bookings
    WHERE owner_id = ?
    AND payment_status = 'paid'
");
$stmt->execute([$ownerId]);
$netPayout = (float) $stmt->fetchColumn();

/* =========================
|  SERVICE STATS
========================= */

// Total Bookings
$stmt = $db->prepare("
    SELECT COUNT(*)
    FROM bookings
    WHERE owner_id = ?
");
$stmt->execute([$ownerId]);
$totalBookings = (int) $stmt->fetchColumn();

// Average Rating
$stmt = $db->prepare("
    SELECT IFNULL(AVG(r.rating),0)
    FROM service_reviews r
    JOIN services s ON s.id = r.service_id
    WHERE s.owner_id = ?
");
$stmt->execute([$ownerId]);
$averageRating = round($stmt->fetchColumn(), 1);

// Total Reviews
$stmt = $db->prepare("
    SELECT COUNT(*)
    FROM service_reviews r
    JOIN services s ON s.id = r.service_id
    WHERE s.owner_id = ?
");
$stmt->execute([$ownerId]);
$totalReviews = (int) $stmt->fetchColumn();

$stmt = $db->prepare("
    SELECT COUNT(*)
    FROM service_views v
    JOIN services s ON s.id = v.service_id
    WHERE s.owner_id = ?
");
$stmt->execute([$ownerId]);
$totalVisits = (int) $stmt->fetchColumn();


?>

<style>
    body {
        background: #f8f9fa;
    }

    .small-box {
        border-radius: 10px;
    }
    .small-box .small-box-icon{
        height: 40px !important;
        width: 40px !important;
        font-size: 40px !important;
    }
</style>

<main class="app-main">
    <div class="app-content">
        <div class="container-fluid">

            <div class="row g-3">

                <div class="col-lg-3 col-6">
                    <div class="small-box text-bg-primary">
                        <div class="inner">
                            <h3><?= $totalServices ?></h3>
                            <p>Total Services</p>
                        </div>
                        <i class="bi bi-building small-box-icon"></i>
                    </div>
                </div>

                <div class="col-lg-3 col-6">
                    <div class="small-box text-bg-success">
                        <div class="inner">
                            <h3><?= $totalReviews ?></h3>
                            <p>Total Reviews</p>
                        </div>
                        <i class="bi bi-star small-box-icon"></i>
                    </div>
                </div>

                <div class="col-lg-3 col-6">
                    <div class="small-box text-bg-warning">
                        <div class="inner">
                            <h3>₦<?= number_format($totalRevenue, 2) ?></h3>
                            <p>Total Revenue</p>
                        </div>
                        <i class="bi bi-cash-coin small-box-icon"></i>
                    </div>
                </div>

                <div class="col-lg-3 col-6">
                    <div class="small-box text-bg-danger">
                        <div class="inner">
                            <h3>₦<?= number_format($totalAdminCharges, 2) ?></h3>
                            <p>Admin Charges</p>
                        </div>
                        <i class="bi bi-percent small-box-icon"></i>
                    </div>
                </div>

                <div class="col-lg-3 col-6">
                    <div class="small-box text-bg-dark">
                        <div class="inner">
                            <h3>₦<?= number_format($availableBalance, 2) ?></h3>
                            <p>Available Balance</p>
                        </div>
                        <i class="bi bi-bank small-box-icon"></i>
                    </div>
                </div>

                <div class="col-lg-3 col-6">
                    <div class="small-box text-bg-info">
                        <div class="inner">
                            <h3><?= $totalBookings ?></h3>
                            <p>Total Bookings</p>
                        </div>
                        <i class="bi bi-calendar-check small-box-icon"></i>
                    </div>
                </div>

            </div>

            <!-- MY CERTIFICATES -->
            <div class="card border-0 shadow-sm mt-3" id="certificates">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 fw-bold"><i class="bi bi-award me-1"></i> My Certificates</h5>
                    <small class="text-muted">Certificates are issued once a facility is approved and its registration fee is paid.</small>
                </div>
                <div class="card-body p-0">
                    <?php if (!$certificateServices): ?>
                        <p class="text-muted p-4 mb-0">You have no registered facilities yet.</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead class="table-light">
                                    <tr><th>Facility</th><th>Location</th><th>Status</th><th class="text-end">Certificate</th></tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($certificateServices as $cs):
                                        [$csOk, $csReason] = certificate_eligibility($cs); ?>
                                        <tr>
                                            <td>
                                                <div class="fw-semibold"><?= htmlspecialchars($cs['business_name']) ?></div>
                                                <?php if ($cs['invoice_number']): ?><small class="text-muted"><?= htmlspecialchars($cs['invoice_number']) ?></small><?php endif; ?>
                                            </td>
                                            <td><?= htmlspecialchars(trim(($cs['lga_name'] ?? '') . ', ' . ($cs['state_name'] ?? ''), ', ')) ?></td>
                                            <td>
                                                <span class="badge bg-<?= in_array($cs['status'], ['approved', 'onboarded'], true) ? 'success' : 'warning' ?>"><?= htmlspecialchars(ucfirst($cs['status'])) ?></span>
                                                <?php $csPaid = certificate_is_paid($cs['payment_status']); ?>
                                                <span class="badge bg-<?= $csPaid ? 'success' : 'secondary' ?>">Payment: <?= $csPaid ? 'Paid' : htmlspecialchars(ucfirst(trim((string) $cs['payment_status'])) ?: 'Not paid') ?></span>
                                            </td>
                                            <td class="text-end">
                                                <?php if ($csOk): ?>
                                                    <a class="btn btn-sm btn-outline-secondary" target="_blank"
                                                        href="/admin/certificate.php?action=download&inline=1&service_id=<?= (int) $cs['id'] ?>">
                                                        <i class="bi bi-eye me-1"></i>View
                                                    </a>
                                                    <a class="btn btn-sm btn-primary"
                                                        href="/admin/certificate.php?action=download&service_id=<?= (int) $cs['id'] ?>">
                                                        <i class="bi bi-download me-1"></i>Download
                                                    </a>
                                                <?php else: ?>
                                                    <small class="text-muted"><?= htmlspecialchars($csReason) ?></small>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="row g-3 mb-4">

                <div class="col-lg-4">
                    <div class="card shadow-sm border-0">
                        <div class="card-body">
                            <h6 class="text-muted">Total Revenue</h6>
                            <h3 class="fw-bold text-success">₦<?= number_format($totalRevenue, 2) ?></h3>
                        </div>
                    </div>
                </div>

                <div class="col-lg-4">
                    <div class="card shadow-sm border-0">
                        <div class="card-body">
                            <h6 class="text-muted">Admin Charges Deducted</h6>
                            <h3 class="fw-bold text-danger">₦<?= number_format($totalAdminCharges, 2) ?></h3>
                        </div>
                    </div>
                </div>

                <div class="col-lg-4">
                    <div class="card shadow-sm border-0">
                        <div class="card-body">
                            <h6 class="text-muted">Net Payout</h6>
                            <h3 class="fw-bold text-primary">₦<?= number_format($netPayout, 2) ?></h3>
                        </div>
                    </div>
                </div>

            </div>

            <div class="row g-3">

                <div class="col-lg-3 col-md-6">
                    <div class="card shadow-sm border-0 text-center">
                        <div class="card-body">
                            <h6 class="text-muted">Total Visits</h6>
                            <h3 class="fw-bold"><?= $totalVisits ?></h3>
                        </div>
                    </div>
                </div>

                <div class="col-lg-3 col-md-6">
                    <div class="card shadow-sm border-0 text-center">
                        <div class="card-body">
                            <h6 class="text-muted">Total Bookings</h6>
                            <h3 class="fw-bold"><?= $totalBookings ?></h3>
                        </div>
                    </div>
                </div>

                <div class="col-lg-3 col-md-6">
                    <div class="card shadow-sm border-0 text-center">
                        <div class="card-body">
                            <h6 class="text-muted">Average Rating</h6>
                            <h3 class="fw-bold text-warning"><?= $averageRating ?> ⭐</h3>
                        </div>
                    </div>
                </div>

                <div class="col-lg-3 col-md-6">
                    <div class="card shadow-sm border-0 text-center">
                        <div class="card-body">
                            <h6 class="text-muted">Total Reviews</h6>
                            <h3 class="fw-bold"><?= $totalReviews ?></h3>
                        </div>
                    </div>
                </div>

            </div>

            <hr class="my-4">

            <div class="row g-4">

                <div class="col-lg-6">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0">Revenue Trend (Last 12 Months)</h5>
                        </div>
                        <div class="card-body">
                            <canvas id="trendChart"></canvas>
                        </div>
                    </div>
                </div>

                <div class="col-lg-6">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0">Recent Withdrawal Requests</h5>
                        </div>
                        <div class="card-body">
                            <canvas id="withdrawalChart"></canvas>
                        </div>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0">Booking Status Breakdown</h5>
                        </div>
                        <div class="card-body">
                            <canvas id="bookingStatusChart"></canvas>
                        </div>
                    </div>
                </div>
                 <div class="col-lg-6">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0">Services by Category</h5>
                        </div>
                        <div class="card-body">
                            <canvas id="catBreak"></canvas>
                        </div>
                    </div>
                </div>

            </div>

        </div>
    </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
    new Chart(document.getElementById('trendChart'), {
        type: 'line',
        data: {
            labels: <?= json_encode($monthlyTrend['months']) ?>,
            datasets: [{
                label: 'Revenue',
                data: <?= json_encode($monthlyTrend['totals']) ?>,
                borderColor: '#0d6efd',
                tension: 0.4
            }]
        }
    });

    new Chart(document.getElementById('catBreak'), {
        type: 'doughnut',
        data: {
            labels: <?= json_encode(array_column($categoryBreakdown, 'label')) ?>,
            datasets: [{
                data: <?= json_encode(array_column($categoryBreakdown, 'total')) ?>,
                backgroundColor: ['#0d6efd', '#198754', '#ffc107', '#dc3545', '#6f42c1']
            }]
        }
    });

    new Chart(document.getElementById('bookingStatusChart'), {
        type: 'pie',
        data: {
            labels: <?= json_encode(array_column($bookingBreakdown, 'label')) ?>,
            datasets: [{
                data: <?= json_encode(array_column($bookingBreakdown, 'total')) ?>,
                backgroundColor: ['#198754', '#ffc107', '#dc3545', '#0dcaf0']
            }]
        }
    });
</script>

<script>
document.addEventListener("DOMContentLoaded", function () {

    const withdrawalData = <?php echo json_encode($recentWithdrawals); ?>;

    const labels = [];
    const amounts = [];
    const colors = [];

    withdrawalData.forEach(row => {
        labels.push(new Date(row.requested_at).toLocaleDateString());
        amounts.push(parseFloat(row.amount));

        if (row.status === 'approved') {
            colors.push('#28a745'); // green
        } else if (row.status === 'pending') {
            colors.push('#ffc107'); // yellow
        } else {
            colors.push('#dc3545'); // red
        }
    });

    const ctx = document.getElementById('withdrawalChart').getContext('2d');

    new Chart(ctx, {
        type: 'bar',
        data: {
            labels: labels,
            datasets: [{
                label: 'Withdrawal Amount (₦)',
                data: amounts,
                backgroundColor: colors,
                borderRadius: 8,
                barThickness: 35
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            return '₦' + context.raw.toLocaleString();
                        }
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: function(value) {
                            return '₦' + value.toLocaleString();
                        }
                    }
                }
            }
        }
    });

});
</script>


<?php include "../../includes/footer.php"; ?>