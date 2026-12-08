<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

$ownerId = (int) ($_GET['owner_id'] ?? 0);

if (!$ownerId) {
    echo "<div class='p-3 text-danger'>Invalid owner ID</div>";
    exit;
}

/* ===============================
   CORRECT DATA SOURCE (commission_logs)
================================ */

$stmt = $db->prepare("
SELECT 
    u.id,
    u.full_name,
    MAX(s.business_name) AS business_name,

    COALESCE(SUM(cl.commission_amount),0) AS total_commission,

    (
        SELECT COALESCE(SUM(p.amount),0)
        FROM payouts p
        WHERE p.owner_id = u.id
    ) AS paid

FROM users u
LEFT JOIN commission_logs cl ON cl.owner_id = u.id
LEFT JOIN services s ON s.id = cl.service_id

WHERE u.id = :id
GROUP BY u.id
");

$stmt->execute([':id' => $ownerId]);
$d = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$d) {
    echo "<div class='p-3 text-danger'>Owner not found</div>";
    exit;
}

/* ===============================
   CALCULATE BALANCE
================================ */

$total = (float)$d['total_commission'];
$paid  = (float)$d['paid'];
$balance = max(0, $total - $paid);

/* ===============================
   PAYMENT GATEWAYS
================================ */

$gateways = $db->query("
SELECT id, gateway, environment
FROM payment_gateways
WHERE status='active'
ORDER BY gateway
")->fetchAll(PDO::FETCH_ASSOC);

?>

<div class="modal fade" id="confirmPayoutModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">

            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">Process Commission Payout</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">

                <div class="alert alert-info">
                    Processing payout for<br>
                    <strong><?= htmlspecialchars($d['full_name']) ?></strong><br>
                    <small><?= htmlspecialchars($d['business_name'] ?? 'No Business') ?></small>
                </div>

                <p>
                    <strong>Amount Due:</strong>
                    <span class="amount text-success fw-bold">
                        ₦<?= number_format($balance, 2) ?>
                    </span>
                </p>

                <?php if ($balance <= 0): ?>
                    <div class="alert alert-warning">
                        No pending commission for this owner.
                    </div>
                <?php endif; ?>

                <div class="mb-3">
                    <label class="form-label">Payment Gateway</label>
                    <select class="form-select" id="payoutGateway">
                        <?php foreach ($gateways as $g): ?>
                            <option value="<?= $g['id'] ?>">
                                <?= ucfirst($g['gateway']) ?> (<?= $g['environment'] ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label">Payout Date</label>
                    <input type="date" class="form-control" id="payoutDate" value="<?= date('Y-m-d') ?>">
                </div>

            </div>

            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>

                <button class="btn btn-success"
                    <?= $balance <= 0 ? 'disabled' : '' ?>
                    onclick="submitPayout(<?= $ownerId ?>, <?= $balance ?>)">
                    Confirm & Process
                </button>

            </div>

        </div>
    </div>
</div>

<script>
function submitPayout(ownerId, amount) {

    if (amount <= 0) {
        alert("No payout due");
        return;
    }

    const gateway = document.getElementById("payoutGateway").value;
    const date = document.getElementById("payoutDate").value;

    fetch("process-payout-gateway.php", {
        method: "POST",
        headers: { "Content-Type": "application/x-www-form-urlencoded" },
        body: new URLSearchParams({
            owner_id: ownerId,
            amount: amount,
            gateway_id: gateway,
            payout_date: date
        })
    })
    .then(res => res.json())
    .then(data => {
        alert(data.message);
        location.reload();
    })
    .catch(() => alert("Server error"));
}
</script>