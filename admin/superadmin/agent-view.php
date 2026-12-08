<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

$id = $_GET['id'];
$agent = $db->query("SELECT * FROM users WHERE id=$id")->fetch(PDO::FETCH_ASSOC);

$services = $db->query("
    SELECT name,status,created_at 
    FROM services WHERE agent_id=$id
")->fetchAll(PDO::FETCH_ASSOC);

include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";
?>

<div class="container py-4">
<h3><?= $agent['full_name'] ?></h3>

<p><b>Email:</b> <?= $agent['email'] ?></p>
<p><b>Phone:</b> <?= $agent['phone'] ?></p>

<hr>

<h5>Submitted Services</h5>
<table class="table table-bordered">
<thead>
<tr><th>Name</th><th>Status</th><th>Date</th></tr>
</thead>
<tbody>
<?php foreach($services as $s): ?>
<tr>
<td><?= $s['name'] ?></td>
<td><?= ucfirst($s['status']) ?></td>
<td><?= date("d M Y",strtotime($s['created_at'])) ?></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>

<?php include "../../includes/footer.php"; ?>
