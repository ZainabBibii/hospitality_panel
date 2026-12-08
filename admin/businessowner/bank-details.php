<?php
$page_title = "Bank & Payout Settings";
require_once "../../config/auth.php";
requireRole(ROLE_OWNER);
require_once "../../config/db.php";

$ownerId = $_SESSION['user_id'];

/* =====================================================
   HANDLE BANK UPDATE
===================================================== */
if (isset($_POST['save_bank'])) {

    $bank_name = trim($_POST['bank_name']);
    $account_name = trim($_POST['account_name']);
    $account_number = trim($_POST['account_number']);

    $exists = $db->prepare("SELECT id FROM owner_bank_accounts WHERE owner_id=?");
    $exists->execute([$ownerId]);

    if ($exists->fetch()) {
        $db->prepare("
            UPDATE owner_bank_accounts
            SET bank_name=?, account_name=?, account_number=?, updated_at=NOW()
            WHERE owner_id=?
        ")->execute([$bank_name, $account_name, $account_number, $ownerId]);
    } else {
        $db->prepare("
            INSERT INTO owner_bank_accounts (owner_id,bank_name,account_name,account_number)
            VALUES (?,?,?,?)
        ")->execute([$ownerId, $bank_name, $account_name, $account_number]);
    }

    header("Location: bank-details.php?success=bank");
    exit;
}

/* =====================================================
   FETCH DATA
===================================================== */

$bank = $db->prepare("SELECT * FROM owner_bank_accounts WHERE owner_id=?");
$bank->execute([$ownerId]);
$bank = $bank->fetch(PDO::FETCH_ASSOC);

/* Wallet Calculation */
$earnedStmt = $db->prepare("
    SELECT COALESCE(SUM(net_amount),0)
    FROM transactions
    WHERE owner_id=? AND status='paid'
");
$earnedStmt->execute([$ownerId]);
$totalEarned = $earnedStmt->fetchColumn();

$paidStmt = $db->prepare("
    SELECT COALESCE(SUM(amount),0)
    FROM payouts
    WHERE owner_id=?
");
$paidStmt->execute([$ownerId]);
$totalPaid = $paidStmt->fetchColumn();

$balance = $totalEarned - $totalPaid;

/* Payout History */
$payouts = $db->prepare("
    SELECT * FROM payouts
    WHERE owner_id=?
    ORDER BY created_at DESC
");
$payouts->execute([$ownerId]);
$payouts = $payouts->fetchAll(PDO::FETCH_ASSOC);

include "../../includes/header.php";
include "../../includes/businessowner-sidebar.php";
?>
<style>
    .table-wrapper {
        background: white;
        border-radius: 12px;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        padding: 20px;
    }

    .action-btn {
        border: none;
        background: none;
        font-size: 1.2rem;
        cursor: pointer;
    }

    .action-btn.text-danger:hover {
        color: #a71d2a;
    }

    .action-btn.text-primary:hover {
        color: #0b5ed7;
    }

    .stats-card {
        text-align: center;
        padding: 20px;
        border-radius: 12px;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        margin-bottom: 20px;
        background: white;
    }

    .stats-card .stats-icon {
        font-size: 2.5rem;
        margin-bottom: 15px;
        opacity: 0.8;
    }

    .stats-card .stats-value {
        font-size: 2rem;
        font-weight: 700;
        margin-bottom: 5px;
    }

    .stats-card .stats-label {
        color: #6c757d;
        font-size: 0.9rem;
    }

    .company-logo {
        width: 50px;
        height: 50px;
        border-radius: 8px;
        object-fit: cover;
        border: 2px solid #dee2e6;
    }

    .pagination-container {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-top: 20px;
    }

    .page-info {
        color: #6c757d;
        font-size: 0.9rem;
    }

    .business-info {
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .business-details {
        line-height: 1.4;
    }
</style>
<main class="app-main">

   <!--begin::App Content Header-->
<div class="app-content-header">
    <div class="container-fluid">

        <div class="row">

            <div class="col-sm-6">
                <h3 class="mb-0">Bank & Payout Settings</h3>
                <p class="mb-0 opacity-75">
                    Manage your earnings and withdrawal activity
                </p>
            </div>

            <div class="col-sm-6 text-sm-end">
                <!-- Optional actions like Add Bank / Withdraw can go here -->
            </div>

        </div>

    </div>
</div>
<!--end::App Content Header-->

    <?php if (isset($_GET['success'])): ?>
        <div class="alert alert-success">Action completed successfully.</div>
    <?php endif; ?>

<div class="app-content">

    <!-- Wallet Stats Cards -->
    <div class="row mb-4">

        <div class="col-md-4">
            <div class="stats-card">
                <div class="stats-icon text-success">
                    <i class="bi bi-cash-stack"></i>
                </div>
                <h4>₦<?= number_format($totalEarned, 2) ?></h4>
                <small>Total Earned</small>
            </div>
        </div>

        <div class="col-md-4">
            <div class="stats-card">
                <div class="stats-icon text-danger">
                    <i class="bi bi-arrow-down-circle"></i>
                </div>
                <h4>₦<?= number_format($totalPaid, 2) ?></h4>
                <small>Total Withdrawn</small>
            </div>
        </div>

        <div class="col-md-4">
            <div class="stats-card">
                <div class="stats-icon text-primary">
                    <i class="bi bi-wallet2"></i>
                </div>
                <h4>₦<?= number_format($balance, 2) ?></h4>
                <small>Available Balance</small>
            </div>
        </div>

    </div>


    <div class="row g-4">

        <!-- BANK DETAILS -->
        <div class="w-full col-lg-6">
            <div class="card shadow-sm border-0">
                <div class="card-header fw-bold">Bank Account Details</div>
                <div class="card-body">

                    <form method="POST">

                        <input type="hidden" name="save_bank" value="1">

                        <div class="mb-3">
                            <label>Bank Name</label>
                            <input type="text" name="bank_name" class="form-control"
                                value="<?= $bank['bank_name'] ?? '' ?>" required>
                        </div>

                        <div class="mb-3">
                            <label>Account Name</label>
                            <input type="text" name="account_name" class="form-control"
                                value="<?= $bank['account_name'] ?? '' ?>" required>
                        </div>

                        <div class="mb-3">
                            <label>Account Number</label>
                            <input type="text" name="account_number" class="form-control"
                                value="<?= $bank['account_number'] ?? '' ?>" required>
                        </div>

                        <button class="btn btn-primary w-100">
                            Save Bank Details
                        </button>

                    </form>
                </div>
            </div>
        </div>
    </div>


    <!-- PAYOUT HISTORY -->
<div class="card shadow-sm border-0 mt-4">

    <div class="card-header fw-bold">
        Payout History
    </div>

    <div class="card-body p-0">

        <div class="table-responsive">

            <table class="table table-striped align-middle mb-0">

                <thead class="table-light">
                    <tr>
                        <th>ID</th>
                        <th>Amount</th>
                        <th>Method</th>
                        <th>Date</th>
                        <th>Notes</th>
                    </tr>
                </thead>

                <tbody>

                    <?php if (empty($payouts)): ?>
                        <tr>
                            <td colspan="5" class="text-center p-3">
                                No payouts yet.
                            </td>
                        </tr>
                    <?php endif; ?>

                    <?php foreach ($payouts as $p): ?>

                        <tr>

                            <td>
                                <?= $p['id'] ?>
                            </td>

                            <td class="fw-semibold text-success">
                                ₦<?= number_format($p['amount'], 2) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($p['method']) ?>
                            </td>

                            <td>
                                <?= date('Y-m-d', strtotime($p['payout_date'])) ?>
                            </td>

                            <td class="text-muted" style="max-width:220px;">
                                <?= htmlspecialchars($p['notes'] ?? '-') ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>
</div>
</main>

<?php include "../../includes/footer.php"; ?>