<?php
$page_title = "Commission Settings";

require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

/* =========================
   ADD / UPDATE
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $category_id = $_POST['category_id'] ?? null;
    $state_id = $_POST['state_id'] ?: null;
    $percentage = $_POST['percentage'];
    $is_default = isset($_POST['is_default']) ? 1 : 0;
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    /* ===== PREVENT DUPLICATE ===== */
    $check = $db->prepare("
        SELECT COUNT(*) FROM commission_settings
        WHERE category_id=? AND (state_id <=> ?)
        AND id != ?
    ");
    $check->execute([
        $category_id,
        $state_id,
        $_POST['id'] ?? 0
    ]);

    if ($check->fetchColumn() > 0) {
        header("Location: commission-settings.php?error=duplicate");
        exit;
    }

    /* ===== ENSURE SINGLE DEFAULT ===== */
    if ($is_default) {
        $db->query("UPDATE commission_settings SET is_default=0");
    }

    /* ===== INSERT ===== */
    if (isset($_POST['add'])) {

        $db->prepare("
            INSERT INTO commission_settings
            (category_id, state_id, percentage, is_active, is_default, created_at)
            VALUES (?, ?, ?, ?, ?, NOW())
        ")->execute([
            $category_id,
            $state_id,
            $percentage,
            1,
            $is_default
        ]);

    }

    /* ===== UPDATE ===== */
    if (isset($_POST['update'])) {

        $db->prepare("
            UPDATE commission_settings
            SET category_id=?, state_id=?, percentage=?, is_active=?, is_default=?
            WHERE id=?
        ")->execute([
            $category_id,
            $state_id,
            $percentage,
            $is_active,
            $is_default,
            $_POST['id']
        ]);

    }

    header("Location: commission-settings.php?success=1");
    exit;
}

/* =========================
   DELETE
========================= */
if (isset($_GET['delete'])) {
    $db->prepare("DELETE FROM commission_settings WHERE id=?")
        ->execute([$_GET['delete']]);

    header("Location: commission-settings.php?deleted=1");
    exit;
}

/* =========================
   FETCH DATA
========================= */
$categories = $db->query("SELECT id,name FROM service_categories WHERE status=1")->fetchAll(PDO::FETCH_ASSOC);
$states = $db->query("SELECT id,name FROM states")->fetchAll(PDO::FETCH_ASSOC);

$commissions = $db->query("
SELECT cs.*, sc.name AS category_name, st.name AS state_name
FROM commission_settings cs
JOIN service_categories sc ON sc.id = cs.category_id
LEFT JOIN states st ON st.id = cs.state_id
ORDER BY cs.id DESC
")->fetchAll(PDO::FETCH_ASSOC);

include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";
?>

<style>
.app-content-header {
    background: linear-gradient(135deg,#1173d4,#0d5cb6);
    color:#fff;
    padding:1.5rem;
    margin-bottom:1.5rem;
}
.card {
    border-radius:12px;
    box-shadow:0 2px 12px rgba(0,0,0,0.08);
}
.badge-default { background:#17a2b8; }
</style>

<main class="app-main">

<div class="app-content-header">
    <div class="container-fluid d-flex justify-content-between">
        <div>
            <h3>Commission Settings</h3>
            <p class="mb-0 opacity-75">Manage commission rules</p>
        </div>
    </div>
</div>

<div class="container-fluid">

<?php if(isset($_GET['success'])): ?>
<div class="alert alert-success">Saved successfully</div>
<?php endif; ?>

<?php if(isset($_GET['deleted'])): ?>
<div class="alert alert-danger">Deleted successfully</div>
<?php endif; ?>

<?php if(isset($_GET['error']) && $_GET['error']=="duplicate"): ?>
<div class="alert alert-warning">Duplicate category/state not allowed</div>
<?php endif; ?>

<!-- ADD FORM -->
<div class="card mb-4">
<div class="card-header"><b>Add Commission</b></div>
<div class="card-body">

<form method="POST" class="row g-3">

<div class="col-md-3">
<select name="category_id" class="form-select" required>
<option value="">Category</option>
<?php foreach($categories as $c): ?>
<option value="<?= $c['id'] ?>"><?= $c['name'] ?></option>
<?php endforeach; ?>
</select>
</div>

<div class="col-md-3">
<select name="state_id" class="form-select">
<option value="">All States</option>
<?php foreach($states as $s): ?>
<option value="<?= $s['id'] ?>"><?= $s['name'] ?></option>
<?php endforeach; ?>
</select>
</div>

<div class="col-md-2">
<input type="number" step="0.01" name="percentage" class="form-control" placeholder="%" required>
</div>

<div class="col-md-2">
<div class="form-check mt-2">
<input type="checkbox" name="is_default">
<label>Default</label>
</div>
</div>

<div class="col-md-2">
<button class="btn btn-primary w-100" name="add">Add</button>
</div>

</form>

</div>
</div>

<!-- TABLE -->
<div class="card">
<div class="card-header"><b>Commission List</b></div>
<div class="card-body table-responsive">

<table class="table align-middle">
<thead class="table-light">
<tr>
<th>ID</th>
<th>Category</th>
<th>State</th>
<th>%</th>
<th>Type</th>
<th>Status</th>
<th class="text-center">Actions</th>
</tr>
</thead>

<tbody>

<?php foreach($commissions as $c): ?>
<tr>

<td><?= $c['id'] ?></td>
<td><?= $c['category_name'] ?></td>
<td><?= $c['state_name'] ?: 'Global' ?></td>
<td><?= $c['percentage'] ?>%</td>

<td>
<?php if($c['is_default']): ?>
<span class="badge badge-default">Default</span>
<?php else: ?>
<span class="badge bg-secondary">Custom</span>
<?php endif; ?>
</td>

<td>
<span class="badge <?= $c['is_active'] ? 'bg-success':'bg-danger' ?>">
<?= $c['is_active'] ? 'Active':'Inactive' ?>
</span>
</td>

<td class="text-center">

<button class="btn btn-sm btn-primary"
onclick='editCommission(<?= json_encode($c) ?>)'>
<i class="bi bi-pencil"></i>
</button>

<a href="?delete=<?= $c['id'] ?>"
class="btn btn-sm btn-danger"
onclick="return confirm('Delete?')">
<i class="bi bi-trash"></i>
</a>

</td>

</tr>
<?php endforeach; ?>

</tbody>
</table>

</div>
</div>

</div>
</main>

<!-- EDIT MODAL -->
<div class="modal fade" id="editModal">
<div class="modal-dialog">
<div class="modal-content">

<form method="POST">

<div class="modal-header">
<h5>Edit Commission</h5>
<button class="btn-close" data-bs-dismiss="modal"></button>
</div>

<div class="modal-body">

<input type="hidden" name="id" id="edit_id">

<div class="mb-2">
<label>Category</label>
<select name="category_id" id="edit_category" class="form-select">
<?php foreach($categories as $c): ?>
<option value="<?= $c['id'] ?>"><?= $c['name'] ?></option>
<?php endforeach; ?>
</select>
</div>

<div class="mb-2">
<label>State</label>
<select name="state_id" id="edit_state" class="form-select">
<option value="">Global</option>
<?php foreach($states as $s): ?>
<option value="<?= $s['id'] ?>"><?= $s['name'] ?></option>
<?php endforeach; ?>
</select>
</div>

<div class="mb-2">
<label>%</label>
<input type="number" step="0.01" name="percentage" id="edit_percentage" class="form-control">
</div>

<div class="form-check">
<input type="checkbox" name="is_default" id="edit_default">
<label>Default</label>
</div>

<div class="form-check">
<input type="checkbox" name="is_active" id="edit_active">
<label>Active</label>
</div>

</div>

<div class="modal-footer">
<button class="btn btn-primary" name="update">Update</button>
</div>

</form>

</div>
</div>
</div>

<script>
function editCommission(c){

    document.getElementById('edit_id').value = c.id;
    document.getElementById('edit_category').value = c.category_id;
    document.getElementById('edit_state').value = c.state_id ?? "";
    document.getElementById('edit_percentage').value = c.percentage;
    document.getElementById('edit_default').checked = c.is_default == 1;
    document.getElementById('edit_active').checked = c.is_active == 1;

    new bootstrap.Modal(document.getElementById('editModal')).show();
}
</script>

<?php include "../../includes/footer.php"; ?>