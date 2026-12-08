<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

$ownerId = (int) ($_GET['id'] ?? 0);

/*
|--------------------------------------------------------------------------
| OWNER + COMMISSION SUMMARY
|--------------------------------------------------------------------------
*/
$stmt = $db->prepare("
SELECT
    u.full_name,
    MAX(s.business_name) AS business_name,
    GROUP_CONCAT(DISTINCT sc.name SEPARATOR ', ') AS business_type,

    st.name AS state_name,
    lg.name AS lga_name,

    COUNT(DISTINCT s.id) AS total_services,

    COALESCE(SUM(
        CASE 
            WHEN t.type='classification_fee' AND t.status='paid'
            THEN t.amount 
            ELSE 0
        END
    ),0) AS total_revenue,

    COALESCE(MAX(cs.percentage),10) AS commission_rate,

    COALESCE(SUM(p.amount),0) AS commission_paid,

    MAX(p.payout_date) AS last_payout

FROM users u

LEFT JOIN services s 
    ON s.owner_id = u.id

LEFT JOIN service_categories sc 
    ON sc.id = s.category_id

LEFT JOIN transactions t 
    ON t.owner_id = u.id

LEFT JOIN commission_settings cs 
    ON cs.category_id = s.category_id

LEFT JOIN payouts p 
    ON p.owner_id = u.id

LEFT JOIN states st 
    ON st.id = u.state_id

LEFT JOIN lgas lg 
    ON lg.id = u.lga_id

WHERE u.id = ?

GROUP BY u.id
");
$stmt->execute([$ownerId]);
$data = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$data) {
  echo "<div class='alert alert-danger'>Owner not found.</div>";
  exit;
}

$commissionOwed = ($data['total_revenue'] * $data['commission_rate']) / 100;
$balanceDue = $commissionOwed - $data['commission_paid'];
$nextPayout = $balanceDue > 0 ? date('Y-m-d', strtotime('+30 days')) : '-';

/*
|--------------------------------------------------------------------------
| PAYOUT HISTORY
|--------------------------------------------------------------------------
*/
$payoutsStmt = $db->prepare("
    SELECT payout_date, amount
    FROM payouts
    WHERE owner_id = ?
    ORDER BY payout_date DESC
");
$payoutsStmt->execute([$ownerId]);
$payouts = $payoutsStmt->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="row">
  <div class="col-md-6">
    <h6 class="text-primary">Owner Information</h6>
    <p><strong>Owner Name:</strong> <?= htmlspecialchars($data['full_name']) ?></p>
    <p><strong>Business Name:</strong> <?= htmlspecialchars($data['business_name'] ?? '-') ?></p>
    <p><strong>Business Type:</strong> <?= htmlspecialchars($data['business_type'] ?? '-') ?></p>
    <p>
      <strong>Location:</strong>
      <?= htmlspecialchars($data['state_name'] ?? '-') ?> /
      <?= htmlspecialchars($data['lga_name'] ?? '-') ?>
    </p>
  </div>

  <div class="col-md-6">
    <h6 class="text-primary">Commission Summary</h6>
    <p><strong>Commission Rate:</strong> <?= $data['commission_rate'] ?>%</p>
    <p><strong>Total Services:</strong> <?= $data['total_services'] ?></p>
    <p>
      <strong>Total Revenue:</strong>
      <span class="amount">₦<?= number_format($data['total_revenue']) ?></span>
    </p>
    <p>
      <strong>Commission Owed:</strong>
      <span class="amount">₦<?= number_format($commissionOwed) ?></span>
    </p>
  </div>
</div>

<div class="row mt-3">
  <div class="col-md-6">
    <h6 class="text-primary">Payment Information</h6>
    <p>
      <strong>Commission Paid:</strong>
      <span class="amount commission-paid">
        ₦<?= number_format($data['commission_paid']) ?>
      </span>
    </p>
    <p>
      <strong>Balance Due:</strong>
      <span class="amount <?= $balanceDue > 0 ? 'commission-pending' : 'commission-paid' ?>">
        ₦<?= number_format(max($balanceDue, 0)) ?>
      </span>
    </p>
    <p><strong>Last Payout:</strong>
      <?= !empty($data['last_payout']) ? date('Y-m-d', strtotime($data['last_payout'])) : '-' ?>
    </p>
    <p><strong>Next Payout Date:</strong> <?= $nextPayout ?></p>
  </div>

  <div class="col-md-6">
    <h6 class="text-primary">Payout History</h6>
    <div class="payout-history">
      <?php if (!$payouts): ?>
        <div class="text-muted">No payout history</div>
      <?php else: ?>
        <?php foreach ($payouts as $p): ?>
          <div class="d-flex justify-content-between border-bottom py-2">
            <div><?= htmlspecialchars($p['payout_date']) ?></div>
            <div class="commission-paid">₦<?= number_format($p['amount']) ?></div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</div>