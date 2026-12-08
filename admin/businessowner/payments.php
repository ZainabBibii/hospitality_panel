<?php
$page_title="My Payments";
require_once "../config/auth.php";
requireRole(ROLE_OWNER);
require_once "../config/db.php";
include "../includes/header.php";
include "../includes/owner-sidebar.php";

$owner_id = $_SESSION['user_id'];

$txns = $db->prepare("
SELECT * FROM transactions 
WHERE owner_id=?
ORDER BY id DESC
");
$txns->execute([$owner_id]);
$data = $txns->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="container py-4">
<h3>Payment History</h3>

<table class="table table-bordered">
<thead>
<tr>
<th>Type</th><th>Amount</th><th>Status</th><th>Date</th>
</tr>
</thead>
<tbody>
<?php foreach($data as $t): ?>
<tr>
<td><?= ucfirst($t['type']) ?></td>
<td>₦<?= number_format($t['amount']) ?></td>
<td><?= ucfirst($t['status']) ?></td>
<td><?= $t['created_at'] ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>

<?php include "../includes/footer.php"; ?>
