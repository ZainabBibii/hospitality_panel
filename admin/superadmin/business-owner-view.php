<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

$id = $_GET['id'];

$owner = $db->prepare("SELECT * FROM users WHERE id=? AND role=4");
$owner->execute([$id]);
$o = $owner->fetch(PDO::FETCH_ASSOC);

if(!$o) die("Owner not found");

// services
$services = $db->prepare("
    SELECT name, status, rating, created_at 
    FROM services WHERE owner_id=?
");
$services->execute([$id]);

include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";
?>

<div class="container py-4">
<h3><?= $o['full_name'] ?> — Details</h3>

<p><b>Email:</b> <?= $o['email'] ?></p>
<p><b>Phone:</b> <?= $o['phone'] ?></p>
<p><b>Status:</b> <?= $o['status'] ? 'Active' : 'Suspended' ?></p>

<hr>

<h5>Services</h5>
<table class="table table-bordered">
<thead>
<tr><th>Name</th><th>Status</th><th>Rating</th><th>Created</th></tr>
</thead>
<tbody>
<?php foreach($services as $s): ?>
<tr>
<td><?= $s['name'] ?></td>
<td><?= ucfirst($s['status']) ?></td>
<td><?= $s['rating'] ?> ★</td>
<td><?= date("d M Y",strtotime($s['created_at'])) ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>

</div>

<?php include "../../includes/footer.php"; ?>
