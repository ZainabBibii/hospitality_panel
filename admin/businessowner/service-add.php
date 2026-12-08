<?php
require_once "../config/auth.php";
requireRole(ROLE_OWNER);
require_once "../config/db.php";

$categories = $db->query("SELECT * FROM service_categories WHERE status=1")->fetchAll(PDO::FETCH_ASSOC);
$states = $db->query("SELECT * FROM states WHERE status=1")->fetchAll(PDO::FETCH_ASSOC);
$facilities = $db->query("SELECT * FROM facilities WHERE status=1")->fetchAll(PDO::FETCH_ASSOC);

if($_SERVER['REQUEST_METHOD']=='POST'){
    $stmt = $db->prepare("
        INSERT INTO services 
        (owner_id,category_id,state_id,lga_id,name,address,description)
        VALUES (?,?,?,?,?,?,?)
    ");
    $stmt->execute([
        $_SESSION['user_id'],
        $_POST['category_id'],
        $_POST['state_id'],
        $_POST['lga_id'],
        $_POST['name'],
        $_POST['address'],
        $_POST['description']
    ]);

    header("Location: my-services.php"); exit;
}

include "../includes/header.php";
include "../includes/owner-sidebar.php";
?>

<div class="container py-4">
<h3>Add New Service</h3>

<form method="POST" class="col-md-8">

<input name="name" class="form-control mb-3" placeholder="Service Name" required>

<select name="category_id" class="form-control mb-3">
<?php foreach($categories as $c): ?>
<option value="<?= $c['id'] ?>"><?= $c['name'] ?></option>
<?php endforeach; ?>
</select>

<select name="state_id" class="form-control mb-3">
<?php foreach($states as $s): ?>
<option value="<?= $s['id'] ?>"><?= $s['name'] ?></option>
<?php endforeach; ?>
</select>

<select name="lga_id" class="form-control mb-3">
<option>Select LGA</option>
</select>

<textarea name="address" class="form-control mb-3" placeholder="Address"></textarea>
<textarea name="description" class="form-control mb-3" placeholder="Description"></textarea>

<label>Facilities</label>
<?php foreach($facilities as $f): ?>
<div>
<input type="checkbox" name="facilities[]" value="<?= $f['id'] ?>"> <?= $f['name'] ?>
</div>
<?php endforeach; ?>

<button class="btn btn-primary mt-3">Submit Service</button>
</form>
</div>

<?php include "../includes/footer.php"; ?>
