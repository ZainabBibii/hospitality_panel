<?php
$page_title="Payout Requests";
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";
include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";

$payouts = $db->query("
SELECT p.*, u.full_name
FROM payout_requests p
JOIN users u ON u.id=p.owner_id
ORDER BY p.id DESC
")->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="container py-4">
<h3>Payout Requests</h3>

<table class="table table-bordered">
<thead>
<tr>
<th>Owner</th><th>Amount</th><th>Status</th><th>Requested</th>
</tr>
</thead>
<tbody>
<?php foreach($payouts as $p): ?>
<tr>
<td><?= $p['full_name'] ?></td>
<td>₦<?= number_format($p['amount']) ?></td>
<td><?= ucfirst($p['status']) ?></td>
<td><?= $p['requested_at'] ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>

<?php include "../../includes/footer.php"; ?>
