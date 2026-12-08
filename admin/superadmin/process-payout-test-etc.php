<?php
require_once "../config/db.php";
$ownerId = (int) ($_GET['owner_id'] ?? 0);
if ($ownerId <= 0) {
  echo "<div class='alert alert-danger'>Invalid owner</div>";
  exit;
}

$owner = $pdo->prepare("
SELECT 
u.id,
u.full_name,
MAX(s.business_name) AS business_name
FROM users u
LEFT JOIN services s ON s.owner_id=u.id
WHERE u.id=? AND u.role=4
GROUP BY u.id
");
$owner->execute([$ownerId]);
$owner = $owner->fetch(PDO::FETCH_ASSOC);
if (!$owner) {
  echo "<div class='alert alert-warning'>Owner not found</div>";
  exit;
}

$totalRevenue = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM transactions WHERE owner_id=? AND type='classification_fee'");
$totalRevenue->execute([$ownerId]);
$totalRevenue = (float) $totalRevenue->fetchColumn();

$rate = $pdo->prepare("SELECT COALESCE(cs.percentage,10) FROM services s LEFT JOIN commission_settings cs ON cs.category_id=s.category_id WHERE s.owner_id=? LIMIT 1");
$rate->execute([$ownerId]);
$rate = (float) $rate->fetchColumn();

$paid = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM payouts WHERE owner_id=?");
$paid->execute([$ownerId]);
$paid = (float) $paid->fetchColumn();

$balance = ($totalRevenue * $rate / 100) - $paid;
if ($balance <= 0) {
  echo "<div class='alert alert-success'>No pending commission.</div>";
  exit;
}
?>

<div class="modal fade" id="processPayoutsModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header bg-primary text-white">
        <h5 class="modal-title">Process Commission Payout</h5>
        <button class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-info"><i class="bi bi-info-circle me-2"></i>Confirm payout for the selected owner.</div>
        <div class="mb-3">
          <strong>Owner:</strong> <?= htmlspecialchars($owner['full_name']) ?><br>
          <strong>Business:</strong> <?= htmlspecialchars($owner['business_name']) ?>
        </div>
        <div class="mb-3"><strong>Pending Commission:</strong> <span
            class="amount commission-pending"><?= "₦" . number_format($balance, 2) ?></span></div>
        <hr>
        <form id="payoutForm">
          <input type="hidden" name="owner_id" value="<?= $ownerId ?>">
          <input type="hidden" name="amount" value="<?= $balance ?>">
          <div class="mb-3">
            <label class="form-label">Payout Method</label>
            <select name="method" class="form-select" required>
              <option value="bank">Bank Transfer</option>
              <option value="wallet">Wallet</option>
              <option value="check">Check</option>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label">Payout Date</label>
            <input type="date" name="payout_date" class="form-control" required>
          </div>
          <div class="mb-3">
            <label class="form-label">Notes (Optional)</label>
            <textarea name="notes" class="form-control" rows="3"></textarea>
          </div>
        </form>
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button class="btn btn-success" id="confirmPayoutBtn">Confirm & Process</button>
      </div>
    </div>
  </div>
</div>

<script>
  document.getElementById("confirmPayoutBtn").onclick = () => {
    const form = document.getElementById("payoutForm");
    fetch("process-payout-submit.php", { method: "POST", body: new FormData(form) })
      .then(r => r.json())
      .then(res => {
        if (res.success) {
          alert("Payout processed successfully");
          bootstrap.Modal.getInstance(document.getElementById("processPayoutsModal")).hide();
          location.reload();
        } else alert(res.message || "Payout failed");
      });
  };
</script>