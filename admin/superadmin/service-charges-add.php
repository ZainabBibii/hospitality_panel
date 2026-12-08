<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

$categories = $db->query("SELECT * FROM service_categories")->fetchAll(PDO::FETCH_ASSOC);
$states = $db->query("SELECT * FROM states")->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD']=='POST') {
    $db->prepare("
        INSERT INTO application_fees (category_id,state_id,star_rating,amount)
        VALUES (?,?,?,?)
    ")->execute([
        $_POST['category_id'],
        $_POST['state_id'] ?: null,
        $_POST['star_rating'],
        $_POST['amount']
    ]);
    header("Location: service-charges.php");
    exit;
}

include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";
?>

<div class="container py-4">
<h3>Add Classification Fee</h3>

<form method="POST" class="col-md-6">
<select name="category_id" class="form-control mb-3" required>
<?php foreach ($categories as $c): ?>
<option value="<?= $c['id'] ?>"><?= $c['name'] ?></option>
<?php endforeach; ?>
</select>

<select name="state_id" class="form-control mb-3">
<option value="">All States</option>
<?php foreach ($states as $s): ?>
<option value="<?= $s['id'] ?>"><?= $s['name'] ?></option>
<?php endforeach; ?>
</select>

<select name="star_rating" class="form-control mb-3">
<?php for($i=1;$i<=5;$i++): ?>
<option value="<?= $i ?>"><?= $i ?> Star</option>
<?php endfor; ?>
</select>

<input type="number" name="amount" class="form-control mb-3" placeholder="Amount">

<button class="btn btn-primary">Save</button>
</form>
</div>
