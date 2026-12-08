<?php
$page_title = "Transaction History";
require_once "../../config/auth.php";
requireRole(ROLE_OWNER);
require_once "../../config/db.php";

$ownerId = $_SESSION['user_id'];

/* ==============================
   FILTERS + PAGINATION
============================== */

$type = $_GET['type'] ?? '';
$status = $_GET['status'] ?? '';
$state = $_GET['state'] ?? '';
$lga = $_GET['lga'] ?? '';
$service = $_GET['service'] ?? '';
$gateway = $_GET['gateway'] ?? '';
$reference = $_GET['reference'] ?? '';
$bookingRef = $_GET['booking_ref'] ?? '';
$dateFrom = $_GET['date_from'] ?? '';
$dateTo = $_GET['date_to'] ?? '';
$minAmount = $_GET['min_amount'] ?? '';
$maxAmount = $_GET['max_amount'] ?? '';

$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

$where = "WHERE t.owner_id = :owner_id
          AND (s.owner_id = :owner_id OR s.owner_id IS NULL)";

$params = ['owner_id' => $ownerId];

/* ===== BASIC FILTERS ===== */

if ($type !== '') {
    $where .= " AND t.type = :type";
    $params['type'] = $type;
}

if ($status !== '') {
    $where .= " AND t.status = :status";
    $params['status'] = $status;
}

if ($gateway !== '') {
    $where .= " AND t.payment_gateway = :gateway";
    $params['gateway'] = $gateway;
}

/* ===== SERVICE FILTER (VALIDATED) ===== */
if ($service !== '') {

    $check = $db->prepare("
        SELECT id FROM services 
        WHERE id = ? AND owner_id = ?
    ");
    $check->execute([$service, $ownerId]);

    if ($check->fetch()) {
        $where .= " AND t.service_id = :service";
        $params['service'] = $service;
    }
}

/* ===== STATE & LGA ===== */
if ($state !== '') {
    $where .= " AND s.state_id = :state";
    $params['state'] = $state;
}

if ($lga !== '') {
    $where .= " AND s.lga_id = :lga";
    $params['lga'] = $lga;
}

/* ===== REFERENCE SEARCH ===== */
if ($reference !== '') {
    $where .= " AND t.reference LIKE :reference";
    $params['reference'] = "%$reference%";
}

/* ===== BOOKING REF SEARCH ===== */
if ($bookingRef !== '') {
    $where .= " AND b.booking_reference LIKE :booking_ref";
    $params['booking_ref'] = "%$bookingRef%";
}

/* ===== DATE RANGE ===== */
if ($dateFrom !== '') {
    $where .= " AND DATE(t.created_at) >= :date_from";
    $params['date_from'] = $dateFrom;
}

if ($dateTo !== '') {
    $where .= " AND DATE(t.created_at) <= :date_to";
    $params['date_to'] = $dateTo;
}

/* ===== AMOUNT RANGE ===== */
if ($minAmount !== '') {
    $where .= " AND t.amount >= :min_amount";
    $params['min_amount'] = $minAmount;
}

if ($maxAmount !== '') {
    $where .= " AND t.amount <= :max_amount";
    $params['max_amount'] = $maxAmount;
}

/* ==============================
   COUNT TOTAL
============================== */

$countStmt = $db->prepare("
    SELECT COUNT(*)
    FROM transactions t
    LEFT JOIN services s ON s.id = t.service_id
    LEFT JOIN bookings b ON b.id = t.booking_id
    $where
");

$countStmt->execute($params);
$totalRecords = $countStmt->fetchColumn();
$totalPages = ceil($totalRecords / $limit);

/* ==============================
   FETCH PAGINATED DATA
============================== */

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
                <h3 class="mb-0">Transaction History</h3>
                <p class="mb-0 opacity-75">
                    View all your payment activities
                </p>
            </div>

            <div class="col-sm-6 text-sm-end">
                <!-- Optional buttons like Export can go here -->
            </div>

        </div>

    </div>
</div>
<!--end::App Content Header-->

<div class="app-content">
        <form method="GET" class="bg-white dark:bg-background-dark rounded-xl border border-black/10 p-6 mb-8">

            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">

                <select name="type" class="form-select">
                    <option value="">All Types</option>
                    <option value="classification_fee">Classification Fee</option>
                    <option value="commission">Commission</option>
                    <option value="payout">Payout</option>
                    <option value="refund">Refund</option>
                </select>

                <select name="status" class="form-select">
                    <option value="">All Status</option>
                    <option value="paid">Paid</option>
                    <option value="pending">Pending</option>
                    <option value="failed">Failed</option>
                </select>


                <!-- STATE (OWNER SCOPED) -->
                <select name="state" class="form-select">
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
                    foreach ($statesStmt->fetchAll(PDO::FETCH_ASSOC) as $s):
                        ?>
                        <option value="<?= $s['id'] ?>" <?= $state == $s['id'] ? 'selected' : '' ?>>
                            <?= $s['name'] ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <!-- LGA (OWNER SCOPED) -->
                <select name="lga" class="form-select">
                    <option value="">All LGAs</option>
                    <?php
                    $lgaStmt = $db->prepare("
    SELECT DISTINCT l.id, l.name
    FROM services s
    JOIN lgas l ON l.id = s.lga_id
    WHERE s.owner_id = ?
    ORDER BY l.name
");
                    $lgaStmt->execute([$ownerId]);
                    foreach ($lgaStmt->fetchAll(PDO::FETCH_ASSOC) as $l):
                        ?>
                        <option value="<?= $l['id'] ?>" <?= $lga == $l['id'] ? 'selected' : '' ?>>
                            <?= $l['name'] ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <!-- SERVICE (OWNER SCOPED) -->
                <select name="service" class="form-select">
                    <option value="">All Services</option>
                    <?php
                    $serviceStmt = $db->prepare("
    SELECT id, business_name
    FROM services
    WHERE owner_id = ?
");
                    $serviceStmt->execute([$ownerId]);
                    foreach ($serviceStmt->fetchAll(PDO::FETCH_ASSOC) as $srv):
                        ?>
                        <option value="<?= $srv['id'] ?>" <?= $service == $srv['id'] ? 'selected' : '' ?>>
                            <?= $srv['business_name'] ?>
                        </option>
                    <?php endforeach; ?>
                </select>


                <select name="gateway" class="form-select">
                    <option value="">All Gateways</option>
                    <option value="paystack">Paystack</option>
                    <option value="flutterwave">Flutterwave</option>
                    <option value="stripe">Stripe</option>
                    <option value="bank">Bank</option>
                    <option value="system">System</option>
                </select>

                <input type="text" name="reference" placeholder="Reference" value="<?= htmlspecialchars($reference) ?>"
                    class="form-control">

                <input type="number" step="0.01" name="min_amount" placeholder="Min Amount" value="<?= $minAmount ?>"
                    class="form-control">

                <input type="number" step="0.01" name="max_amount" placeholder="Max Amount" value="<?= $maxAmount ?>"
                    class="form-control">

                <button class="btn btn-primary">Apply Filters</button>

            </div>
        </form>

        <!-- TABLE -->
        <div
            class="rounded-xl bg-white dark:bg-background-dark border border-black/10 dark:border-white/10 shadow-sm overflow-hidden">

            <div class="p-6 border-b border-black/10 dark:border-white/10">
                <h2 class="text-xl font-bold">Transactions</h2>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="border-b border-black/10 dark:border-white/10">
                        <tr>
                            <th class="px-4 py-3 text-left font-medium">Date</th>
                            <th class="px-4 py-3 text-left font-medium">Service</th>
                            <th class="px-4 py-3 text-left font-medium">Type</th>
                            <th class="px-4 py-3 text-left font-medium">Amount</th>
                            <th class="px-4 py-3 text-left font-medium">Admin Charge</th>
                            <th class="px-4 py-3 text-left font-medium">Net Amount</th>
                            <th class="px-4 py-3 text-left font-medium">Gateway</th>
                            <th class="px-4 py-3 text-left font-medium">Reference</th>
                            <th class="px-4 py-3 text-left font-medium">Status</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-black/10 dark:divide-white/10">

                        <?php if (empty($transactions)): ?>
                            <tr>
                                <td colspan="9" class="px-4 py-6 text-center text-inherit/60">
                                    No transactions found.
                                </td>
                            </tr>
                        <?php endif; ?>

                        <?php foreach ($transactions as $t): ?>
                            <tr>
                                <td class="px-4 py-3"><?= date('Y-m-d', strtotime($t['created_at'])) ?></td>
                                <td class="px-4 py-3"><?= htmlspecialchars($t['business_name'] ?? '-') ?></td>
                                <td class="px-4 py-3 capitalize"><?= str_replace('_', ' ', $t['type']) ?></td>
                                <td class="px-4 py-3 font-medium">₦<?= number_format($t['amount'], 2) ?></td>
                                <td class="px-4 py-3">₦<?= number_format($t['admin_charge'], 2) ?></td>
                                <td class="px-4 py-3">₦<?= number_format($t['net_amount'], 2) ?></td>
                                <td class="px-4 py-3 capitalize"><?= $t['payment_gateway'] ?></td>
                                <td class="px-4 py-3 text-xs"><?= $t['reference'] ?></td>

                                <td class="px-4 py-3">
                                    <span class="px-2 py-1 rounded-full text-xs font-medium
                            <?= $t['status'] == 'paid' ? 'bg-green-100 text-green-700'
                                : ($t['status'] == 'pending' ? 'bg-yellow-100 text-yellow-700'
                                    : 'bg-red-100 text-red-700') ?>">
                                        <?= ucfirst($t['status']) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>

                    </tbody>
                </table>
                <?php if ($totalPages > 1): ?>
                    <div class="d-flex justify-content-center p-4">

                        <?php if ($page > 1): ?>
                            <a class="btn btn-sm btn-secondary me-2"
                                href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>">
                                Prev
                            </a>
                        <?php endif; ?>

                        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                            <a class="btn btn-sm <?= $i == $page ? 'btn-primary' : 'btn-light' ?> me-1"
                                href="?<?= http_build_query(array_merge($_GET, ['page' => $i])) ?>">
                                <?= $i ?>
                            </a>
                        <?php endfor; ?>

                        <?php if ($page < $totalPages): ?>
                            <a class="btn btn-sm btn-secondary"
                                href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>">
                                Next
                            </a>
                        <?php endif; ?>

                    </div>
                <?php endif; ?>
            </div>
        </div>

    </div>

</main>

<?php include "../../includes/footer.php"; ?>