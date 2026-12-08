<?php
$page_title = "Manage Rating Plans";

require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

/* ================= AJAX ================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax'])) {

    /* SAVE RATE PLAN */
    if ($_POST['ajax'] === 'save_rate_plan') {

        $stmt = $db->prepare("
            INSERT INTO rate_plans
            (name, price, description, star_category, features, validity_months)
            VALUES (?,?,?,?,?,?)
        ");

        $features = isset($_POST['features']) ? implode(',', $_POST['features']) : '';

        $stmt->execute([
            $_POST['name'],
            $_POST['price'],
            $_POST['description'],
            $_POST['star_category'],
            $features,
            $_POST['validity']
        ]);

        echo json_encode(['success' => true]);
        exit;
    }

    /* UPDATE PRICE */
    if ($_POST['ajax'] === 'update_price') {

        $stmt = $db->prepare("
            UPDATE standard_rate_chart
            SET price = ?
            WHERE id = ?
        ");
        $stmt->execute([$_POST['price'], $_POST['id']]);

        echo json_encode(['success' => true]);
        exit;
    }

    /* DELETE RATE PLAN */
    if ($_POST['ajax'] === 'delete_rate_plan') {
        $stmt = $db->prepare("DELETE FROM rate_plans WHERE id = ?");
        $stmt->execute([(int) $_POST['id']]);
        echo json_encode(['success' => true]);
        exit;
    }

    /* DUPLICATE RATE PLAN */
    if ($_POST['ajax'] === 'duplicate_rate_plan') {

        $stmt = $db->prepare("
        INSERT INTO rate_plans (name, price, description, star_category, features, validity_months, status)
        SELECT CONCAT(name,' (Copy)'), price, description, star_category, features, validity_months, status
        FROM rate_plans WHERE id = ?
    ");
        $stmt->execute([(int) $_POST['id']]);

        echo json_encode(['success' => true]);
        exit;
    }

    /* LOAD RATE PLAN (EDIT / VIEW) */
    if ($_POST['ajax'] === 'get_rate_plan') {

        $stmt = $db->prepare("SELECT * FROM rate_plans WHERE id = ?");
        $stmt->execute([(int) $_POST['id']]);
        echo json_encode($stmt->fetch(PDO::FETCH_ASSOC));
        exit;
    }

    /* UPDATE RATE PLAN */
    if ($_POST['ajax'] === 'update_rate_plan') {

        $features = isset($_POST['features']) ? implode(',', $_POST['features']) : '';

        $stmt = $db->prepare("
        UPDATE rate_plans
        SET name=?, price=?, description=?, star_category=?, features=?, validity_months=?
        WHERE id=?
    ");

        $stmt->execute([
            $_POST['name'],
            $_POST['price'],
            $_POST['description'],
            $_POST['star_category'],
            $features,
            $_POST['validity'],
            $_POST['id']
        ]);

        echo json_encode(['success' => true]);
        exit;
    }

    /* VIEW STANDARD RATE */
    if ($_POST['ajax'] === 'get_standard_rate') {
        $stmt = $db->prepare("
        SELECT star_category, fee_amount, description, price
        FROM standard_rate_chart
        WHERE id = ?
    ");
        $stmt->execute([(int) $_POST['id']]);
        echo json_encode($stmt->fetch(PDO::FETCH_ASSOC));
        exit;
    }


}

/* ================= DATA ================= */
$ratePlans = $db->query("
    SELECT *
    FROM rate_plans
    WHERE status = 1
    ORDER BY id DESC
")->fetchAll(PDO::FETCH_ASSOC);

$standardRates = $db->query("
    SELECT
        id,
        star_category,
        fee_amount,
        description,
        price
    FROM standard_rate_chart
    ORDER BY star_category ASC
")->fetchAll(PDO::FETCH_ASSOC);
$rateChart = $standardRates;
;

/* KPIs */
$totalPlans = count($ratePlans);
$totalRevenue = array_sum(array_column($ratePlans, 'price'));
$hotelsUsing = 12; // can be dynamic later
$customPlans = count(array_filter($ratePlans, fn($p) => $p['star_category'] == 0));

include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";
?>

<style>
    .table-container {
        background: #fff;
        padding: 25px;
        border-radius: 12px;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
        margin-top: 20px;
    }

    .btn-change {
        min-width: 120px;
    }

    .star {
        color: #ffc107;
    }

    .rate-plan-card {
        background: #f8f9fa;
        border-radius: 8px;
        padding: 15px;
        margin-bottom: 15px;
        border-left: 4px solid #007bff;
    }

    .rate-plan-header {
        display: flex;
        justify-content: between;
        align-items: center;
        margin-bottom: 10px;
    }

    .rate-plan-title {
        font-weight: 600;
        color: #2c3e50;
        margin: 0;
    }

    .rate-plan-price {
        font-size: 1.25rem;
        font-weight: 700;
        color: #28a745;
    }

    .rate-plan-description {
        color: #6c757d;
        margin-bottom: 10px;
    }

    .rate-plan-features {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin-bottom: 10px;
    }

    .feature-badge {
        background: #e9ecef;
        color: #495057;
        padding: 4px 8px;
        border-radius: 4px;
        font-size: 0.8rem;
    }

    .action-buttons {
        display: flex;
        gap: 8px;
    }

    .header-actions {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 20px;
    }

    .page-title {
        color: #2c3e50;
        font-weight: 700;
    }

    .stats-card {
        background: white;
        border-radius: 10px;
        padding: 20px;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        text-align: center;
        margin-bottom: 20px;
    }

    .stats-value {
        font-size: 2rem;
        font-weight: 700;
        color: #007bff;
        margin-bottom: 5px;
    }

    .stats-label {
        color: #6c757d;
        font-size: 0.9rem;
    }

    .rate-plan-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
        gap: 20px;
        margin-top: 20px;
    }

    .table-actions {
        display: flex;
        gap: 8px;
        justify-content: center;
    }
    
    /* GRID */
.rate-plan-grid{
    display:grid;
    grid-template-columns:repeat(auto-fit, minmax(240px,1fr));
    gap:16px;
}

/* CARD */
.rate-plan-card{
    width:100%;
    max-width:100%;
    box-sizing:border-box;
    overflow:hidden;
}

/* FEATURES */
.rate-plan-features{
    display:flex;
    flex-wrap:wrap;
    gap:6px;
}

/* BUTTONS */
.action-buttons{
    display:flex;
    flex-wrap:wrap;
    gap:6px;
}

/* MOBILE FIX */
@media (max-width:420px){

    .rate-plan-grid{
        grid-template-columns:1fr;
    }

    .rate-plan-card{
        padding:14px;
        width:100%;
    }

    .action-buttons .btn{
        flex:1 1 100%;
    }

}
    </style>

<!--begin::App Main-->
<main class="app-main">

<!--begin::App Content Header-->
<div class="app-content-header">
    <div class="container-fluid">
        <div class="row">

            <div class="col-sm-6">
                <h3 class="mb-0">Hotel Rate Plans</h3>
                <p class="mb-0 opacity-75">
                    Manage pricing and rate plans for different hotel categories
                </p>
            </div>

            <div class="col-sm-6 text-sm-end">
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addRatePlanModal">
                    <i class="fa fa-plus-circle me-2"></i> Add Rate Plan
                </button>
            </div>

        </div>
    </div>
</div>
<!--end::App Content Header-->

<div class="app-content">
<div class="container-fluid py-4">


<!-- Stats -->
<div class="row">
    <div class="col-md-3">
        <div class="stats-card">
            <div class="stats-value"><?= $totalPlans ?></div>
            <div class="stats-label">Active Rate Plans</div>
        </div>
    </div>

    <div class="col-md-3">
        <div class="stats-card">
            <div class="stats-value">₦<?= number_format($totalRevenue) ?></div>
            <div class="stats-label">Total Revenue Potential</div>
        </div>
    </div>

    <div class="col-md-3">
        <div class="stats-card">
            <div class="stats-value"><?= $hotelsUsing ?></div>
            <div class="stats-label">Hotels Using Plans</div>
        </div>
    </div>

    <div class="col-md-3">
        <div class="stats-card">
            <div class="stats-value"><?= $customPlans ?></div>
            <div class="stats-label">Custom Plans</div>
        </div>
    </div>
</div>


<!-- Rate Plans Grid -->
<div class="table-container mt-4">
<h4 class="mb-3">Rate Plans Overview</h4>

<div class="rate-plan-grid" id="ratePlansGrid">

<?php foreach ($ratePlans as $plan): ?>
<?php
$features = array_filter(array_map('trim', explode(',', $plan['features'])));
?>

<div class="rate-plan-card">

<div class="rate-plan-header">
<h5 class="rate-plan-title">
<?= htmlspecialchars($plan['name']) ?>
</h5>

<div class="rate-plan-price">
₦<?= number_format($plan['price']) ?>
</div>
</div>

<div class="rate-plan-description">
<?= htmlspecialchars($plan['description']) ?>
</div>

<div class="mb-2">
<strong>Star Category:</strong>
<?= $plan['star_category'] ?> star<?= $plan['star_category'] > 1 ? 's' : '' ?>

<?php for ($i = 0; $i < $plan['star_category']; $i++): ?>
<i class="fa fa-star text-warning ms-1"></i>
<?php endfor; ?>
</div>

<div class="rate-plan-features">
<?php foreach ($features as $feature): ?>
<span class="feature-badge">
<?= htmlspecialchars($feature) ?>
</span>
<?php endforeach; ?>
</div>

<div class="mb-2">
<small class="text-muted">
Valid for <?= (int)$plan['validity_months'] ?> months
</small>
</div>

<div class="action-buttons">

<button class="btn btn-sm btn-outline-primary"
onclick="editRatePlan(<?= $plan['id'] ?>)">
<i class="fa fa-pencil me-1"></i> Edit
</button>

<button class="btn btn-sm btn-outline-danger"
onclick="deleteRatePlan(<?= $plan['id'] ?>)">
<i class="fa fa-trash me-1"></i> Delete
</button>

<button class="btn btn-sm btn-outline-success"
onclick="duplicateRatePlan(<?= $plan['id'] ?>)">
<i class="fa fa-copy me-1"></i> Duplicate
</button>

</div>

</div>

<?php endforeach; ?>

</div>
</div>


<!-- Standard Rate Chart -->
<div class="table-container mt-4">

<h4 class="mb-3">Standard Rate Chart</h4>

<p class="text-muted mb-4">
You can configure these rates in the backend admin panel.
</p>

<div class="table-responsive">

<table class="table table-striped table-hover align-middle">

<thead class="table-dark">
<tr>
<th>Star Category</th>
<th>Fee to be Paid (₦)</th>
<th>Description</th>
<th>Price (₦)</th>
<th class="text-center">Actions</th>
</tr>
</thead>

<tbody id="rateTableBody">

<?php foreach ($standardRates as $rate): ?>

<tr data-id="<?= $rate['id'] ?>">

<td>
<?= (int)$rate['star_category'] ?> star<?= $rate['star_category'] > 1 ? 's' : '' ?>

<?php for ($i = 0; $i < $rate['star_category']; $i++): ?>
<i class="fa fa-star text-warning ms-1"></i>
<?php endfor; ?>
</td>

<td><?= number_format($rate['fee_amount']) ?></td>

<td><?= htmlspecialchars($rate['description']) ?></td>

<td><?= number_format($rate['price']) ?></td>

<td class="text-center">

<div class="table-actions">

<button class="btn btn-sm btn-primary"
data-bs-toggle="modal"
data-bs-target="#priceModal"
onclick="setEditingRow(<?= $rate['id'] ?>)">
<i class="fa fa-pencil me-1"></i> Edit
</button>

<button class="btn btn-sm btn-outline-secondary"
onclick="viewStandardRate(<?= $rate['id'] ?>)">
<i class="fa fa-eye me-1"></i> View
</button>

</div>

</td>

</tr>

<?php endforeach; ?>

</tbody>

</table>

</div>
</div>


</div>
</div>

</main><!--end::App Main-->

<!-- View Standard Rate Modal -->
<div class="modal fade" id="viewRateModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">

            <div class="modal-header bg-secondary text-white">
                <h5 class="modal-title">
                    <i class="fa fa-eye me-2"></i> Standard Rate Details
                </h5>
                <button class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">

                <div class="mb-3">
                    <label class="form-label fw-bold">Star Category</label>
                    <div id="view_star"></div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-bold">Fee to be Paid (₦)</label>
                    <div id="view_fee"></div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-bold">Price (₦)</label>
                    <div id="view_price"></div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-bold">Description</label>
                    <div id="view_description" class="text-muted"></div>
                </div>

            </div>

            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>

        </div>
    </div>
</div>


<!-- Price Modal -->
<div class="modal fade" id="priceModal">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5>Change Price</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="price_id">
                <input type="number" class="form-control" id="price_value">
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary" onclick="savePrice()">Save</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="editRatePlanModal">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 id="editModalTitle">Edit Rate Plan</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <form id="editRatePlanForm">
                    <input type="hidden" name="ajax" value="update_rate_plan">
                    <input type="hidden" name="id" id="edit_id">

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label>Plan Name</label>
                            <input name="name" id="edit_name" class="form-control">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label>Price (₦)</label>
                            <input name="price" id="edit_price" type="number" class="form-control">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label>Description</label>
                        <textarea name="description" id="edit_description" class="form-control"></textarea>
                    </div>

                    <div class="mb-3">
                        <label>Star Category</label><br>
                        <?php for ($i = 1; $i <= 5; $i++): ?>
                            <label class="me-3">
                                <input type="radio" name="star_category" value="<?= $i ?>"> <?= $i ?> Star
                            </label>
                        <?php endfor; ?>
                    </div>

                    <div class="mb-3">
                        <label>Validity (Months)</label>
                        <input name="validity" id="edit_validity" class="form-control">
                    </div>
                </form>
            </div>

            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button class="btn btn-primary" onclick="updateRatePlan()">Save Changes</button>
            </div>
        </div>
    </div>
</div>


<!-- Add Rate Plan Modal -->
<div class="modal fade" id="addRatePlanModal">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5>Add New Rate Plan</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="ratePlanForm">
                    <input name="ajax" value="save_rate_plan" type="hidden">

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label>Plan Name</label>
                            <input name="name" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label>Price (₦)</label>
                            <input name="price" type="number" class="form-control" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label>Description</label>
                        <textarea name="description" class="form-control"></textarea>
                    </div>

                    <div class="mb-3">
                        <label>Star Category</label><br>
                        <?php for ($i = 1; $i <= 5; $i++): ?>
                            <label class="me-3">
                                <input type="radio" name="star_category" value="<?= $i ?>"> <?= $i ?> Star
                            </label>
                        <?php endfor; ?>
                    </div>

                    <div class="mb-3">
                        <label>Features</label><br>
                        <?php foreach (['Priority Support', 'Extended Warranty', 'Marketing Package', 'Training Sessions'] as $f): ?>
                            <label class="d-block">
                                <input type="checkbox" name="features[]" value="<?= $f ?>"> <?= $f ?>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <div class="mb-3">
                        <label>Validity Period (Months)</label>
                        <input name="validity" type="number" value="12" class="form-control">
                    </div>

                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary" onclick="saveRatePlan()">Create Rate Plan</button>
            </div>
        </div>
    </div>
</div>

<script>
function viewStandardRate(id) {
  const fd = new FormData();
  fd.append('ajax', 'get_standard_rate');
  fd.append('id', id);

  fetch('', { method: 'POST', body: fd })
    .then(r => r.json())
    .then(rate => {

      let starsHtml = `${rate.star_category} star${rate.star_category > 1 ? 's' : ''}`;
      for (let i = 0; i < rate.star_category; i++) {
        starsHtml += ' <i class="fa fa-star text-warning"></i>';
      }

      document.getElementById('view_star').innerHTML = starsHtml;
      document.getElementById('view_fee').innerText = rate.fee_amount.toLocaleString();
      document.getElementById('view_price').innerText = rate.price.toLocaleString();
      document.getElementById('view_description').innerText = rate.description;

      new bootstrap.Modal(document.getElementById('viewRateModal')).show();
    });
}
</script>



<script>
    function editRatePlan(id) {
        const fd = new FormData();
        fd.append('ajax', 'get_rate_plan');
        fd.append('id', id);

        fetch('', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(p => {
                edit_id.value = p.id;
                edit_name.value = p.name;
                edit_price.value = p.price;
                edit_description.value = p.description;
                edit_validity.value = p.validity_months;

                document.querySelectorAll('#editRatePlanForm input[name="star_category"]').forEach(r => {
                    r.checked = (r.value == p.star_category);
                });

                document.getElementById('editModalTitle').innerText = 'Edit Rate Plan';
                new bootstrap.Modal(editRatePlanModal).show();
            });
    }

    function updateRatePlan() {
        fetch('', { method: 'POST', body: new FormData(editRatePlanForm) })
            .then(r => r.json())
            .then(() => location.reload());
    }

    function deleteRatePlan(id) {
        if (!confirm('Delete this rate plan?')) return;

        const fd = new FormData();
        fd.append('ajax', 'delete_rate_plan');
        fd.append('id', id);

        fetch('', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(() => location.reload());
    }

    function duplicateRatePlan(id) {
        const fd = new FormData();
        fd.append('ajax', 'duplicate_rate_plan');
        fd.append('id', id);

        fetch('', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(() => location.reload());
    }
</script>


<script>
    function saveRatePlan() {
        fetch('', { method: 'POST', body: new FormData(ratePlanForm) })
            .then(r => r.json())
            .then(() => location.reload());
    }

    function openPriceModal(id, price) {
        price_id.value = id;
        price_value.value = price;
        new bootstrap.Modal(priceModal).show();
    }
</script>

<script>
function savePrice() {

    const fd = new FormData();

    fd.append('ajax', 'update_price');
    fd.append('id', document.getElementById('price_id').value);
    fd.append('price', document.getElementById('price_value').value);

    fetch('', {
        method: 'POST',
        body: fd
    })
    .then(r => r.json())
    .then(res => {

        if (res.success) {

            alert('Price updated successfully');

            location.reload();

        } else {

            alert('Update failed');

        }

    })
    .catch(err => {
        console.error(err);
        alert('Something went wrong');
    });
}
</script>

<script>
let currentEditingRow = null;

function setEditingRow(rateId) {

    currentEditingRow = document.querySelector(`tr[data-id="${rateId}"]`);

    if (!currentEditingRow) return;

    // SET HIDDEN ID
    document.getElementById('price_id').value = rateId;

    // GET CURRENT PRICE
    const priceCell = currentEditingRow.cells[3];

    // REMOVE ₦ AND COMMAS
    const currentPrice = priceCell.innerText
        .replace(/₦/g, '')
        .replace(/,/g, '')
        .trim();

    // SET INPUT VALUE
    document.getElementById('price_value').value = currentPrice;
}
</script>


<?php include "../../includes/footer.php"; ?>