<?php
$page_title = "Notifications";
require_once "../../config/auth.php";
requireRole(ROLE_OWNER);
require_once "../../config/db.php";
$notificationsOrder = sort_order(['id' => 'nl.id', 'subject' => 'nt.title', 'message' => 'nl.message', 'date' => 'nl.created_at', 'status' => 'nl.status'], '-date');

$ownerId = $_SESSION['user_id'];

/* =====================================================
   FILTERS
===================================================== */

$categoryFilter = $_GET['category'] ?? '';
$channelFilter = $_GET['channel'] ?? '';
$statusFilter = $_GET['status'] ?? '';

$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

$where = "WHERE nl.user_id = :user_id";
$params = ['user_id' => $ownerId];

if ($categoryFilter !== '') {
    $where .= " AND LOWER(nt.category) = :category";
    $params['category'] = strtolower($categoryFilter);
}

if ($channelFilter !== '') {
    $where .= " AND nl.channel = :channel";
    $params['channel'] = $channelFilter;
}

if ($statusFilter !== '') {
    $where .= " AND nl.status = :status";
    $params['status'] = $statusFilter;
}

/* =====================================================
   COUNT TOTAL
===================================================== */
[$searchSql, $searchParams] = search_sql(['nt.title', 'nl.message'], 'q');
if ($searchSql) {
    $where .= " AND $searchSql";
    $params = array_merge($params, $searchParams);
}
$countStmt = $db->prepare("
    SELECT COUNT(*)
    FROM notification_logs nl
    LEFT JOIN notification_templates nt ON nt.id = nl.template_id
    $where
");
$countStmt->execute($params);
$totalRecords = $countStmt->fetchColumn();
$totalPages = ceil($totalRecords / $limit);
$pager = paginate((int) $totalRecords, (int) $limit);

/* =====================================================
   FETCH DATA
===================================================== */
$stmt = $db->prepare("
    SELECT 
        nl.id,
        nl.channel,
        nl.message,
        nl.status,
        nl.created_at,
        nt.category,
        nt.title
    FROM notification_logs nl
    LEFT JOIN notification_templates nt ON nt.id = nl.template_id
    $where
    ORDER BY {$notificationsOrder}
    LIMIT :limit OFFSET :offset
");

foreach ($params as $key => $value) {
    $stmt->bindValue(":$key", $value);
}

$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();

$notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =====================================================
   KPI CALCULATION
===================================================== */

$kpi = $db->prepare("
    SELECT 
        COUNT(*) AS total,
        SUM(CASE WHEN status='sent' THEN 1 ELSE 0 END) AS sent,
        SUM(CASE WHEN status='pending' THEN 1 ELSE 0 END) AS pending
    FROM notification_logs
    WHERE user_id=?
");
$kpi->execute([$ownerId]);
$kpi = $kpi->fetch(PDO::FETCH_ASSOC);

include "../../includes/header.php";
include "../../includes/businessowner-sidebar.php";
?>

<style>
    .message-preview{
    display:block;
    max-width:350px;
    white-space:nowrap;
    overflow:hidden;
    text-overflow:ellipsis;
}

.expand-btn{
    color:#0d6efd;
    cursor:pointer;
    font-weight:600;
    margin-left:5px;
}
</style>

<main class="app-main">

   <!--begin::App Content Header-->
<div class="app-content-header">
    <div class="container-fluid">

        <div class="row">

            <div class="col-sm-6">
                <h3 class="mb-0">Notifications</h3>
                <p class="mb-0 opacity-75">
                    Classification updates, booking alerts & payment reminders
                </p>
            </div>

            <div class="col-sm-6 text-sm-end">
                <!-- Optional actions like Mark All Read / Settings -->
            </div>

        </div>

    </div>
</div>
<!--end::App Content Header-->

<div class="app-content">
 
    <!-- KPI CARDS -->
    <div class="row g-3 mb-4">

        <div class="col-md-4">
            <div class="card shadow-sm border-0">
                <div class="card-body">
                    <small>Total Notifications</small>
                    <h4><?= $kpi['total'] ?? 0 ?></h4>
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="card shadow-sm border-0">
                <div class="card-body">
                    <small>Sent</small>
                    <h4 class="text-success"><?= $kpi['sent'] ?? 0 ?></h4>
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="card shadow-sm border-0">
                <div class="card-body">
                    <small>Pending</small>
                    <h4 class="text-warning"><?= $kpi['pending'] ?? 0 ?></h4>
                </div>
            </div>
        </div>

    </div>

    <!-- FILTERS -->
    <form method="GET" class="card shadow-sm p-3 mb-4">
        <div class="row g-3">

            <div class="col-md-3">
                <select name="category" class="form-select">
                    <option value="">All Categories</option>
                    <option value="classification" <?= $categoryFilter == 'classification' ? 'selected' : '' ?>>Classification
                    </option>
                    <option value="booking" <?= $categoryFilter == 'booking' ? 'selected' : '' ?>>Booking</option>
                    <option value="payments" <?= $categoryFilter == 'payments' ? 'selected' : '' ?>>Payments</option>
                </select>
            </div>

            <div class="col-md-3">
                <select name="channel" class="form-select">
                    <option value="">All Channels</option>
                    <option value="email" <?= $channelFilter == 'email' ? 'selected' : '' ?>>Email</option>
                    <option value="sms" <?= $channelFilter == 'sms' ? 'selected' : '' ?>>SMS</option>
                </select>
            </div>

            <div class="col-md-3">
                <select name="status" class="form-select">
                    <option value="">All Status</option>
                    <option value="sent" <?= $statusFilter == 'sent' ? 'selected' : '' ?>>Sent</option>
                    <option value="pending" <?= $statusFilter == 'pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="failed" <?= $statusFilter == 'failed' ? 'selected' : '' ?>>Failed</option>
                </select>
            </div>

            <div class="col-md-3 d-grid">
                <button class="btn btn-primary">Apply Filters</button>
            </div>

        </div>
    </form>

   <div class="table-wrapper">
    <div class="table-responsive">

        <table data-sort-default="-date" data-search-param="q" class="table table-hover align-middle">
            <thead class="table-light">
                <tr>
                    <th data-sort-key="id">#</th>
                    <th data-sort-key="subject">Subject</th>
                    <th data-sort-key="message">Message</th>
                    <th data-sort-key="date">Date</th>
                    <th data-sort-key="status">Status</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($notifications as $i => $n): ?>

                <tr>

                    <td><?= $i + 1 ?></td>

                    <td><?= htmlspecialchars($n['title'] ?? '') ?></td>

                    <td>

                        <span class="message-preview"
                              data-full="<?= htmlspecialchars($n['message'] ?? '') ?>">

                            <?= htmlspecialchars(substr($n['message'],0,120)) ?>

                            <?php if(strlen($n['message']) > 120): ?>
                                <span class="expand-btn">...</span>
                            <?php endif; ?>

                        </span>

                    </td>

                    <td><?= date('Y-m-d', strtotime($n['created_at'])) ?></td>

                    <td>
                        <span class="badge bg-success">Read</span>
                    </td>

                </tr>

                <?php endforeach; ?>

            </tbody>

        </table>

    </div>
</div>

    <?= pagination_links($pager) ?>
   
</div>
</main>

<script>
    document.addEventListener("click", function(e){

    if(e.target.classList.contains("expand-btn")){

        let parent = e.target.closest(".message-preview");

        let full = parent.dataset.full;

        parent.innerText = full;

    }

});
</script>

<?php include "../../includes/footer.php"; ?>