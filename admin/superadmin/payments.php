<?php
$page_title = "Payments & Finance";
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";
include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";

/* ===== FINANCIAL SUMMARY ===== */

// total classification fees
$classFees = $db->query("
    SELECT IFNULL(SUM(amount),0)
    FROM transactions
    WHERE type='classification_fee' AND status='paid'
")->fetchColumn();

// total commissions
$commissions = $db->query("
    SELECT IFNULL(SUM(amount),0)
    FROM transactions
    WHERE type='commission' AND status='paid'
")->fetchColumn();

// total payouts
$payouts = $db->query("
    SELECT IFNULL(SUM(amount),0)
    FROM transactions
    WHERE type='payout' AND status='paid'
")->fetchColumn();
?>

<div class="app-content">
<div class="container-fluid py-4">

<h3>Payments & Finance</h3>

<!-- SUMMARY CARDS -->
<div class="row mb-4">

<div class="col-md-4">
<div class="small-box bg-success">
<div class="inner">
<h4>₦<?= number_format($classFees) ?></h4>
<p>Classification Fees</p>
</div>
</div>
</div>

<div class="col-md-4">
<div class="small-box bg-primary">
<div class="inner">
<h4>₦<?= number_format($commissions) ?></h4>
<p>Commissions Earned</p>
</div>
</div>
</div>

<div class="col-md-4">
<div class="small-box bg-warning">
<div class="inner">
<h4>₦<?= number_format($payouts) ?></h4>
<p>Payouts to Owners</p>
</div>
</div>
</div>

</div>

<!-- NAVIGATION -->
<div class="row">

<div class="col-md-3">
<div class="card text-center">
<div class="card-body">
<h5>Transactions</h5>
<a href="services-payments.php" class="btn btn-primary btn-sm">View</a>
</div>
</div>
</div>

<div class="col-md-3">
<div class="card text-center">
<div class="card-body">
<h5>Classification Fees</h5>
<a href="service-charges.php" class="btn btn-primary btn-sm">Manage</a>
</div>
</div>
</div>

<div class="col-md-3">
<div class="card text-center">
<div class="card-body">
<h5>Commission Settings</h5>
<a href="commission-settings.php" class="btn btn-primary btn-sm">Configure</a>
</div>
</div>
</div>

<div class="col-md-3">
<div class="card text-center">
<div class="card-body">
<h5>Payout Requests</h5>
<a href="payouts.php" class="btn btn-primary btn-sm">View</a>
</div>
</div>
</div>

</div>

</div>
</div>

<?php include "../../includes/footer.php"; ?>
