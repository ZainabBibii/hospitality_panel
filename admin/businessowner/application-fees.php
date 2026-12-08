<?php
$page_title = "Payments";
require_once "../../config/auth.php";
requireRole(ROLE_OWNER);
require_once "../../config/db.php";

$ownerId = $_SESSION['user_id'];

/* ==============================
   FINANCIAL SUMMARY (OWNER ONLY)
============================== */

// Total classification fees paid
$stmt = $db->prepare("
    SELECT IFNULL(SUM(amount),0)
    FROM transactions
    WHERE owner_id = :owner_id
      AND type='classification_fee'
      AND status='paid'
");
$stmt->execute(['owner_id' => $ownerId]);
$totalFees = $stmt->fetchColumn();

// Pending fees
$stmt = $db->prepare("
    SELECT IFNULL(SUM(amount),0)
    FROM transactions
    WHERE owner_id = :owner_id
      AND type='classification_fee'
      AND status='pending'
");
$stmt->execute(['owner_id' => $ownerId]);
$pendingFees = $stmt->fetchColumn();

/* ==============================
   FILTERS + PAGINATION
============================== */

$stateFilter = $_GET['state'] ?? '';
$lgaFilter = $_GET['lga'] ?? '';
$serviceFilter = $_GET['service'] ?? '';
$statusFilter = $_GET['status'] ?? '';
$referenceSearch = $_GET['reference'] ?? '';

$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

$where = "WHERE t.owner_id = :owner_id
          AND s.owner_id = :owner_id
          AND t.type = 'classification_fee'";

$params = ['owner_id' => $ownerId];

if (!empty($stateFilter)) {
    $where .= " AND s.state_id = :state";
    $params['state'] = $stateFilter;
}

if (!empty($lgaFilter)) {
    $where .= " AND s.lga_id = :lga";
    $params['lga'] = $lgaFilter;
}

if (!empty($serviceFilter)) {

    // Check if this service belongs to owner
    $checkService = $db->prepare("
        SELECT id FROM services 
        WHERE id = ? AND owner_id = ?
    ");
    $checkService->execute([$serviceFilter, $ownerId]);

    if ($checkService->fetch()) {
        $where .= " AND t.service_id = :service";
        $params['service'] = $serviceFilter;
    }
}

if (!empty($statusFilter)) {
    $where .= " AND t.status = :status";
    $params['status'] = $statusFilter;
}

if (!empty($referenceSearch)) {
    $where .= " AND t.reference LIKE :reference";
    $params['reference'] = "%$referenceSearch%";
}

/* ===== TOTAL COUNT ===== */
$countStmt = $db->prepare("
    SELECT COUNT(*)
    FROM transactions t
    LEFT JOIN services s ON s.id = t.service_id
    $where
");
$countStmt->execute($params);
$totalRecords = $countStmt->fetchColumn();
$totalPages = ceil($totalRecords / $limit);

/* ===== FETCH PAGINATED RESULTS ===== */
$stmt = $db->prepare("
    SELECT 
        t.*,
        s.business_name,
        st.name AS state_name,
        l.name AS lga_name,
        b.booking_reference
    FROM transactions t
    LEFT JOIN services s ON s.id = t.service_id
    LEFT JOIN states st ON st.id = s.state_id
    LEFT JOIN lgas l ON l.id = s.lga_id
    LEFT JOIN bookings b ON b.id = t.booking_id
    $where
    ORDER BY t.created_at DESC
    LIMIT :limit OFFSET :offset
");
foreach ($params as $key => $value) {
    $stmt->bindValue(":$key", $value);
}

$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

$stmt->execute();
$transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

include "../../includes/header.php";
include "../../includes/businessowner-sidebar.php";
?>

<main class="app-main">

        <!--begin::App Content Header-->
<div class="app-content-header">
    <div class="container-fluid">

        <div class="row">

            <div class="col-sm-6">
                <h3 class="mb-0">Payments</h3>
                <p class="mb-0 opacity-75">
                    Manage your classification & registration payments
                </p>
            </div>

            <div class="col-sm-6 text-sm-end">
                <!-- Optional buttons can go here later -->
            </div>

        </div>

    </div>
</div>
<!--end::App Content Header-->

<div class="app-content container-fluid">

        <!-- SUMMARY CARDS -->
        <section class="mb-10">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">

                <!-- Total Paid -->
                <div
                    class="flex flex-col gap-2 rounded-xl p-6 bg-white dark:bg-background-dark border border-black/10 dark:border-white/10 shadow-sm">
                    <div class="flex items-center justify-between">
                        <p class="text-base font-medium">Total Fees Paid</p>
                        <i class="bi bi-check-circle text-green-600 text-xl"></i>
                    </div>

                    <p class="text-4xl font-bold">
                        ₦<?= number_format($totalFees, 2) ?>
                    </p>

                    <span class="text-sm text-inherit/70">All completed classification payments</span>
                </div>


                <!-- Pending -->
                <div
                    class="flex flex-col gap-2 rounded-xl p-6 bg-white dark:bg-background-dark border border-black/10 dark:border-white/10 shadow-sm">
                    <div class="flex items-center justify-between">
                        <p class="text-base font-medium">Pending Fees</p>
                        <i class="bi bi-hourglass text-yellow-500 text-xl"></i>
                    </div>

                    <p class="text-4xl font-bold">
                        ₦<?= number_format($pendingFees, 2) ?>
                    </p>

                    <span class="text-sm text-inherit/70">Awaiting payment</span>
                </div>

            </div>
        </section>


        <!-- TRANSACTION HISTORY -->
        <section>
            <div
                class="rounded-xl bg-white dark:bg-background-dark border border-black/10 dark:border-white/10 shadow-sm overflow-hidden">

                <div class="p-6 border-b border-black/10 dark:border-white/10">
                    <h2 class="text-xl font-bold">Transaction History</h2>
                </div>

                <div class="overflow-x-auto">
                    <form method="GET" class="p-6 border-b border-black/10 grid grid-cols-1 md:grid-cols-6 gap-4">

                        <!-- State -->
                        <select name="state" class="rounded-lg border px-3 py-2 text-sm">
                            <option value="">All States</option>
                            <?php
                            $statesStmt = $db->prepare("
    SELECT DISTINCT st.id, st.name
    FROM services s
    JOIN states st ON st.id = s.state_id
    WHERE s.owner_id = ?
    ORDER BY st.name
");
                            $statesStmt->execute([$ownerId]);
                            $states = $statesStmt->fetchAll(PDO::FETCH_ASSOC);
                            foreach ($states as $s):
                                ?>
                                <option value="<?= $s['id'] ?>" <?= $stateFilter == $s['id'] ? 'selected' : '' ?>>
                                    <?= $s['name'] ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <!-- LGA -->
                        <select name="lga" class="rounded-lg border px-3 py-2 text-sm">
                            <option value="">All LGA</option>
                            <?php
                            $lgasStmt = $db->prepare("
    SELECT DISTINCT l.id, l.name
    FROM services s
    JOIN lgas l ON l.id = s.lga_id
    WHERE s.owner_id = ?
    ORDER BY l.name
");
                            $lgasStmt->execute([$ownerId]);
                            $lgas = $lgasStmt->fetchAll(PDO::FETCH_ASSOC);
                            foreach ($lgas as $l):
                                ?>
                                <option value="<?= $l['id'] ?>" <?= $lgaFilter == $l['id'] ? 'selected' : '' ?>>
                                    <?= $l['name'] ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <!-- Service -->
                        <select name="service" class="rounded-lg border px-3 py-2 text-sm">
                            <option value="">All Services</option>
                            <?php
                            $services = $db->prepare("
    SELECT DISTINCT s.id, s.business_name
    FROM services s
    JOIN transactions t ON t.service_id = s.id
    WHERE s.owner_id = ?
      AND t.type = 'classification_fee'
");
                            $services->execute([$ownerId]);
                            foreach ($services->fetchAll(PDO::FETCH_ASSOC) as $srv):
                                ?>
                                <option value="<?= $srv['id'] ?>" <?= $serviceFilter == $srv['id'] ? 'selected' : '' ?>>
                                    <?= $srv['business_name'] ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <!-- Status -->
                        <select name="status" class="rounded-lg border px-3 py-2 text-sm">
                            <option value="">All Status</option>
                            <option value="paid" <?= $statusFilter == 'paid' ? 'selected' : '' ?>>Paid</option>
                            <option value="pending" <?= $statusFilter == 'pending' ? 'selected' : '' ?>>Pending</option>
                            <option value="failed" <?= $statusFilter == 'failed' ? 'selected' : '' ?>>Failed</option>
                        </select>

                        <!-- Reference Search -->
                        <input type="text" name="reference" value="<?= htmlspecialchars($referenceSearch) ?>"
                            placeholder="Search Reference" class="rounded-lg border px-3 py-2 text-sm">

                        <button class="bg-primary text-white rounded-lg px-4 py-2 text-sm">
                            Apply
                        </button>

                    </form>

                    <table class="w-full text-sm">
                        <thead class="border-b border-black/10 dark:border-white/10">
                            <tr>
                                <th class="px-4 py-3 text-left">Date</th>
                                <th class="px-4 py-3 text-left">Service</th>
                                <th class="px-4 py-3 text-left">Type</th>
                                <th class="px-4 py-3 text-left">Amount</th>
                                <th class="px-4 py-3 text-left">Admin Charge</th>
                                <th class="px-4 py-3 text-left">Net</th>
                                <th class="px-4 py-3 text-left">Booking Ref</th>
                                <th class="px-4 py-3 text-left">Gateway</th>
                                <th class="px-4 py-3 text-left">Reference</th>
                                <th class="px-4 py-3 text-left">Status</th>
                                <th class="px-4 py-3 text-left">Action</th>
                            </tr>
                        </thead>

                        <tbody class="divide-y divide-black/10 dark:divide-white/10">

                            <?php if (empty($transactions)): ?>
                                <tr>
                                    <td colspan="7" class="px-4 py-6 text-center text-inherit/60">
                                        No classification payments found.
                                    </td>
                                </tr>
                            <?php endif; ?>

                            <?php foreach ($transactions as $t): ?>
                                <tr>
                                    <td class="px-4 py-3">
                                        <?= date('Y-m-d', strtotime($t['created_at'])) ?>
                                    </td>

                                    <td class="px-4 py-3">
                                        <div class="flex flex-col">
                                            <span class="font-medium">
                                                <?= htmlspecialchars($t['business_name'] ?? 'N/A') ?>
                                            </span>

                                            <span class="text-xs text-inherit/60">
                                                <?= htmlspecialchars($t['state_name'] ?? 'Unknown') ?>
                                                <?php if (!empty($t['lga_name'])): ?>
                                                    • <?= htmlspecialchars($t['lga_name']) ?>
                                                <?php endif; ?>
                                            </span>
                                        </div>
                                    </td>

                                    <td class="px-4 py-3">
                                        <span class="text-xs px-2 py-1 rounded-full bg-gray-100">
                                            <?= ucfirst(str_replace('_', ' ', $t['type'])) ?>
                                        </span>
                                    </td>

                                    <td class="px-4 py-3 font-medium">
                                        ₦<?= number_format($t['amount'], 2) ?>
                                    </td>

                                    <td class="px-4 py-3 text-red-600">
                                        ₦<?= number_format($t['admin_charge'], 2) ?>
                                    </td>

                                    <td class="px-4 py-3 text-green-600 font-medium">
                                        ₦<?= number_format($t['net_amount'], 2) ?>
                                    </td>

                                    <td class="px-4 py-3 text-xs">
                                        <?= $t['booking_reference'] ?? '-' ?>
                                    </td>

                                    <td class="px-4 py-3">
                                        <?= ucfirst($t['payment_gateway']) ?>
                                    </td>

                                    <td class="px-4 py-3 text-xs">
                                        <?= $t['reference'] ?>
                                    </td>

                                    <td class="px-4 py-3">
                                        <span class="px-2 py-1 rounded-full text-xs font-medium
        <?= $t['status'] == 'paid' ? 'bg-green-100 text-green-700'
            : ($t['status'] == 'pending' ? 'bg-yellow-100 text-yellow-700'
                : 'bg-red-100 text-red-700') ?>">
                                            <?= ucfirst($t['status']) ?>
                                        </span>
                                    </td>

                                    <td class="px-4 py-3 space-x-2">

                                        <?php if ($t['status'] == 'pending'): ?>
                                            <button
                                                onclick="openPaymentModal(<?= $t['id'] ?>,'<?= $t['reference'] ?>','<?= $t['amount'] ?>')"
                                                class="text-primary text-sm font-medium hover:underline">
                                                Pay
                                            </button>
                                        <?php endif; ?>

                                        <?php if ($t['status'] == 'paid' && $t['type'] == 'classification_fee'): ?>
                                            <button onclick="openRefundModal(<?= $t['id'] ?>,'<?= $t['reference'] ?>')"
                                                class="text-red-600 text-sm font-medium hover:underline">
                                                Refund
                                            </button>
                                        <?php endif; ?>

                                        <button onclick="openViewModal(
    '<?= $t['reference'] ?>',
    '<?= $t['type'] ?>',
    '<?= $t['amount'] ?>',
    '<?= $t['status'] ?>'
)" class="text-gray-600 text-sm hover:underline">
                                            View
                                        </button>

                                    </td>
                                </tr>
                            <?php endforeach; ?>

                        </tbody>
                    </table>
                    <?php if ($totalPages > 1): ?>
                        <div class="flex justify-center items-center gap-2 p-6 border-t border-black/10">

                            <?php if ($page > 1): ?>
                                <a class="px-3 py-1 rounded-lg bg-gray-200 dark:bg-gray-700"
                                    href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>">
                                    Prev
                                </a>
                            <?php endif; ?>

                            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                                <a class="px-3 py-1 rounded-lg 
            <?= $i == $page ? 'bg-primary text-white' : 'bg-gray-200 dark:bg-gray-700' ?>"
                                    href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>">
                                    <?= $i ?>
                                </a>
                            <?php endfor; ?>

                            <?php if ($page < $totalPages): ?>
                                <a class="px-3 py-1 rounded-lg bg-gray-200 dark:bg-gray-700"
                                    href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>">
                                    Next
                                </a>
                            <?php endif; ?>

                        </div>
                    <?php endif; ?>
                </div>

            </div>
        </section>


</div>

</main>

<div class="modal fade" id="paymentModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title">Complete Payment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <p class="mb-2">
                    <strong>Reference:</strong> <span id="payRef"></span>
                </p>

                <p class="fs-5">
                    <strong>Amount:</strong> ₦<span id="payAmount"></span>
                </p>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    Cancel
                </button>

                <a id="payNowBtn" class="btn btn-primary">
                    Proceed to Payment
                </a>
            </div>

        </div>
    </div>
</div>

<div class="modal fade" id="refundModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title text-danger">Confirm Refund</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <p>
                    Are you sure you want to request refund for:
                </p>

                <p class="fw-bold" id="refundRef"></p>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    Cancel
                </button>

                <a id="refundBtn" class="btn btn-danger">
                    Confirm Refund
                </a>
            </div>

        </div>
    </div>
</div>

<div class="modal fade" id="viewModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title">Transaction Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">

                <div class="row g-3">

                    <div class="col-6">
                        <label class="fw-bold">Reference</label>
                        <div id="viewRef"></div>
                    </div>

                    <div class="col-6">
                        <label class="fw-bold">Type</label>
                        <div id="viewType"></div>
                    </div>

                    <div class="col-6">
                        <label class="fw-bold">Amount</label>
                        <div>₦<span id="viewAmount"></span></div>
                    </div>

                    <div class="col-6">
                        <label class="fw-bold">Status</label>
                        <div id="viewStatus"></div>
                    </div>

                </div>

            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    Close
                </button>
            </div>

        </div>
    </div>
</div>

<script>
    function openPaymentModal(id, ref, amount) {
        document.getElementById('payRef').innerText = ref;
        document.getElementById('payAmount').innerText = amount;
        document.getElementById('payNowBtn').href = 'application-fees.php?id=' + id;

        new bootstrap.Modal(document.getElementById('paymentModal')).show();
    }

    function openRefundModal(id, ref) {
        document.getElementById('refundRef').innerText = ref;
        document.getElementById('refundBtn').href = 'refund.php?id=' + id;

        new bootstrap.Modal(document.getElementById('refundModal')).show();
    }

    function openViewModal(ref, type, amount, status) {
        document.getElementById('viewRef').innerText = ref;
        document.getElementById('viewType').innerText = type;
        document.getElementById('viewAmount').innerText = amount;
        document.getElementById('viewStatus').innerText = status;

        new bootstrap.Modal(document.getElementById('viewModal')).show();
    }
</script>

<?php include "../../includes/footer.php"; ?>