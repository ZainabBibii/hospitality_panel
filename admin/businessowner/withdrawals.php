<?php
$page_title = "Payouts & Withdrawals";
require_once "../../config/auth.php";
requireRole(ROLE_OWNER);
require_once "../../config/db.php";

$ownerId = $_SESSION['user_id'];

/* ==============================
   CALCULATE WALLET
============================== */

// Total Net Earnings (from bookings)
$totalEarnings = $db->prepare("
    SELECT IFNULL(SUM(net_amount),0)
    FROM bookings
    WHERE owner_id = ?
      AND payment_status = 'paid'
");
$totalEarnings->execute([$ownerId]);
$totalEarnings = $totalEarnings->fetchColumn();

// Total Commission Paid
$totalCommission = $db->prepare("
    SELECT IFNULL(SUM(admin_charge),0)
    FROM bookings
    WHERE owner_id = ?
      AND payment_status = 'paid'
");
$totalCommission->execute([$ownerId]);
$totalCommission = $totalCommission->fetchColumn();

// Total Withdrawn (approved withdrawals)
$totalWithdrawn = $db->prepare("
    SELECT IFNULL(SUM(amount),0)
    FROM withdrawals
    WHERE owner_id = ?
      AND status = 'approved'
");
$totalWithdrawn->execute([$ownerId]);
$totalWithdrawn = $totalWithdrawn->fetchColumn();

// Pending Withdrawals
$pendingWithdrawals = $db->prepare("
    SELECT IFNULL(SUM(amount),0)
    FROM withdrawals
    WHERE owner_id = ?
      AND status = 'pending'
");
$pendingWithdrawals->execute([$ownerId]);
$pendingWithdrawals = $pendingWithdrawals->fetchColumn();

// Available Balance
$availableBalance = $totalEarnings - $totalWithdrawn - $pendingWithdrawals;

/* ==============================
   HANDLE WITHDRAW REQUEST
============================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $amount = floatval($_POST['amount']);

    if ($amount <= 0) {
        $error = "Invalid withdrawal amount.";
    } elseif ($amount > $availableBalance) {
        $error = "Amount exceeds available balance.";
    } else {

        try {

            $stmt = $db->prepare("
                INSERT INTO withdrawals 
                (owner_id, amount, status, created_at)
                VALUES (:owner_id, :amount, :status, NOW())
            ");

            $stmt->execute([
                'owner_id' => $ownerId,
                'amount'   => $amount,
                'status'   => 'pending'
            ]);

            header("Location: payouts.php?success=1");
            exit;

        } catch (PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
}

/* ==============================
   FILTERS + PAGINATION
============================== */

$statusFilter = $_GET['status'] ?? '';
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

$where = "WHERE owner_id = :owner_id";
$params = ['owner_id' => $ownerId];

if (!empty($statusFilter)) {
    $where .= " AND status = :status";
    $params['status'] = $statusFilter;
}

/* ===== TOTAL COUNT ===== */
$countStmt = $db->prepare("
    SELECT COUNT(*) 
    FROM withdrawals
    $where
");
$countStmt->execute($params);
$totalRecords = $countStmt->fetchColumn();
$totalPages = ceil($totalRecords / $limit);

/* ===== FETCH PAGINATED RESULTS ===== */
$stmt = $db->prepare("
    SELECT *
    FROM withdrawals
    $where
    ORDER BY created_at DESC
    LIMIT :limit OFFSET :offset
");

foreach ($params as $key => $value) {
    $stmt->bindValue(":$key", $value);
}

$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

$stmt->execute();
$withdrawals = $stmt->fetchAll(PDO::FETCH_ASSOC);

include "../../includes/header.php";
include "../../includes/businessowner-sidebar.php";
?>

<main class="app-main">
<!--begin::App Content Header-->
<div class="app-content-header">
    <div class="container-fluid">

        <div class="row">

            <div class="col-sm-6">
                <h3 class="mb-0">Payouts & Wallet</h3>
                <p class="mb-0 opacity-75">
                    Manage your earnings and withdrawals
                </p>
            </div>

            <div class="col-sm-6 text-sm-end">
                <!-- Optional actions like Withdraw / Export can go here -->
            </div>

        </div>

    </div>
</div>
<!--end::App Content Header-->

<div class="app-content">
<!-- WALLET SUMMARY -->
<div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-10">

    <div class="rounded-xl p-6 bg-white dark:bg-background-dark border border-black/10 shadow-sm">
        <p class="text-sm text-inherit/70">Total Earnings</p>
        <p class="text-2xl font-bold mt-2">₦<?= number_format($totalEarnings,2) ?></p>
    </div>

    <div class="rounded-xl p-6 bg-white dark:bg-background-dark border border-black/10 shadow-sm">
        <p class="text-sm text-inherit/70">Total Commission</p>
        <p class="text-2xl font-bold mt-2">₦<?= number_format($totalCommission,2) ?></p>
    </div>

    <div class="rounded-xl p-6 bg-white dark:bg-background-dark border border-black/10 shadow-sm">
        <p class="text-sm text-inherit/70">Withdrawn</p>
        <p class="text-2xl font-bold mt-2">₦<?= number_format($totalWithdrawn,2) ?></p>
    </div>

    <div class="rounded-xl p-6 bg-primary text-white shadow-sm">
        <p class="text-sm opacity-80">Available Balance</p>
        <p class="text-3xl font-bold mt-2">₦<?= number_format($availableBalance,2) ?></p>
    </div>

</div>


<!-- REQUEST WITHDRAWAL -->
<div class="rounded-xl p-6 bg-white dark:bg-background-dark border border-black/10 shadow-sm mb-10">

    <h2 class="text-xl font-bold mb-4">Request Withdrawal</h2>

    <?php if(isset($_GET['success'])): ?>
        <div class="mb-4 text-green-600 font-medium">
            Withdrawal request submitted successfully.
        </div>
    <?php endif; ?>

    <?php if(isset($error)): ?>
    <div class="mb-4 text-red-600 font-medium">
        <?= $error ?>
    </div>
<?php endif; ?>

    <form method="POST" class="flex flex-col md:flex-row gap-4 md:items-end">

    <div class="flex-1 w-full">
        <label class="block text-sm font-medium mb-1">Amount (₦)</label>

        <input type="number"
               step="0.01"
               name="amount"
               class="w-full rounded-lg border border-gray-300 dark:border-gray-600 px-3 py-2 text-sm"
               required>
    </div>

    <button
        class="h-10 px-6 text-sm font-medium bg-primary text-white rounded-lg w-full md:w-auto">
        Submit Request
    </button>

</form>

</div>


<!-- WITHDRAWAL HISTORY -->
<div class="rounded-xl bg-white dark:bg-background-dark border border-black/10 shadow-sm overflow-hidden">

    <div class="p-6 border-b border-black/10">
        <h2 class="text-xl font-bold">Withdrawal History</h2>
    </div>
<form method="GET" class="p-6 border-b border-black/10 flex gap-4 items-end">

    <div>
        <label class="block text-sm font-medium mb-1">Status</label>
        <select name="status"
            class="rounded-lg border border-gray-300 dark:border-gray-600 px-3 py-2 text-sm">
            <option value="">All</option>
            <option value="approved" <?= $statusFilter=='approved'?'selected':'' ?>>Approved</option>
            <option value="pending" <?= $statusFilter=='pending'?'selected':'' ?>>Pending</option>
            <option value="rejected" <?= $statusFilter=='rejected'?'selected':'' ?>>Rejected</option>
        </select>
    </div>

    <button class="h-10 px-4 text-sm font-medium bg-primary text-white rounded-lg">
        Apply
    </button>

</form>

    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="border-b border-black/10">
                <tr>
                    <th class="px-4 py-3 text-left">Date</th>
                    <th class="px-4 py-3 text-left">Amount</th>
                    <th class="px-4 py-3 text-left">Status</th>
                </tr>
            </thead>

            <tbody class="divide-y divide-black/10">

                <?php foreach($withdrawals as $w): ?>
                <tr>
                    <td class="px-4 py-3">
                        <?= date('Y-m-d', strtotime($w['created_at'])) ?>
                    </td>

                    <td class="px-4 py-3 font-medium">
                        ₦<?= number_format($w['amount'],2) ?>
                    </td>

                    <td class="px-4 py-3">
                        <span class="px-2 py-1 rounded-full text-xs font-medium
                            <?= $w['status']=='approved' ? 'bg-green-100 text-green-700'
                                : ($w['status']=='pending' ? 'bg-yellow-100 text-yellow-700'
                                : 'bg-red-100 text-red-700') ?>">
                            <?= ucfirst($w['status']) ?>
                        </span>
                    </td>
                </tr>
                <?php endforeach; ?>

                <?php if(empty($withdrawals)): ?>
                    <tr>
                        <td colspan="3" class="text-center py-6 text-inherit/60">
                            No withdrawals yet.
                        </td>
                    </tr>
                <?php endif; ?>

            </tbody>
        </table>

        <?php if($totalPages > 1): ?>
<div class="flex justify-center items-center gap-2 p-6 border-t border-black/10">

    <?php if($page > 1): ?>
        <a class="px-3 py-1 rounded-lg bg-gray-200 dark:bg-gray-700"
           href="?<?= http_build_query(array_merge($_GET, ['page'=>$page-1])) ?>">
            Prev
        </a>
    <?php endif; ?>

    <?php for($i=1; $i <= $totalPages; $i++): ?>
        <a class="px-3 py-1 rounded-lg 
            <?= $i == $page ? 'bg-primary text-white' : 'bg-gray-200 dark:bg-gray-700' ?>"
           href="?<?= http_build_query(array_merge($_GET, ['page'=>$i])) ?>">
            <?= $i ?>
        </a>
    <?php endfor; ?>

    <?php if($page < $totalPages): ?>
        <a class="px-3 py-1 rounded-lg bg-gray-200 dark:bg-gray-700"
           href="?<?= http_build_query(array_merge($_GET, ['page'=>$page+1])) ?>">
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