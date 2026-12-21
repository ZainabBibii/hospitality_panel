<?php
$page_title = "Classification Fees";

require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

/* ================= AJAX HANDLERS ================= */
if (isset($_GET['action'])) {
    header('Content-Type: application/json');

    /* ADD / UPDATE */
    if ($_GET['action'] === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {

        $id = $_POST['id'] ?? null;
        $stateId = $_POST['state_id'] ?: null;
        $categoryId = (int) $_POST['category_id'];
        $chargeType = $_POST['charge_type'];
        $amount = (float) $_POST['amount'];

        if ($id) {
            // UPDATE
            $stmt = $db->prepare("
                UPDATE application_fees
                SET state_id = ?, category_id = ?, charge_type = ?, amount = ?
                WHERE id = ?
            ");
            $stmt->execute([$stateId, $categoryId, $chargeType, $amount, $id]);
        } else {
            // INSERT
            $stmt = $db->prepare("
                INSERT INTO application_fees
                (state_id, category_id, charge_type, amount)
                VALUES (?, ?, ?, ?)
            ");
            $stmt->execute([$stateId, $categoryId, $chargeType, $amount]);
        }

        echo json_encode(['success' => true]);
        exit;
    }

    /* FETCH SINGLE (EDIT) */
    if ($_GET['action'] === 'get') {
        $id = (int) $_GET['id'];

        $stmt = $db->prepare("
            SELECT * FROM application_fees WHERE id = ?
        ");
        $stmt->execute([$id]);

        echo json_encode($stmt->fetch(PDO::FETCH_ASSOC));
        exit;
    }

    /* DELETE */
    if ($_GET['action'] === 'delete') {
        $id = (int) $_POST['id'];

        $db->prepare("DELETE FROM application_fees WHERE id = ?")
            ->execute([$id]);

        echo json_encode(['success' => true]);
        exit;
    }
}


/* ================= DATA ================= */
$charges = $db->query("
    SELECT
        f.id,
        f.amount,
        f.charge_type,
        f.created_at,
        c.name AS category,
        s.name AS state
    FROM application_fees f
    JOIN service_categories c ON c.id = f.category_id
    LEFT JOIN states s ON s.id = f.state_id
    ORDER BY f.created_at DESC
")->fetchAll(PDO::FETCH_ASSOC);


$total = count($charges);

$statesCovered = count(array_unique(
    array_filter(array_column($charges, 'state'))
));

$categoriesCount = count(array_unique(
    array_column($charges, 'category')
));

$totalValue = array_sum(array_column($charges, 'amount'));
include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";
?>
<style>
    .page-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 30px;
        padding-bottom: 15px;
        border-bottom: 1px solid #e9ecef;
    }

    .page-title {
        color: #2c3e50;
        font-weight: 700;
        margin: 0;
    }

    .stats-card {
        background: white;
        padding: 20px;
        border-radius: 10px;
        box-shadow: 0 2px 10px rgba(0, 0, 0, 0.08);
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

    .search-container {
        background: white;
        padding: 20px;
        border-radius: 10px;
        box-shadow: 0 2px 10px rgba(0, 0, 0, 0.08);
        margin-bottom: 25px;
    }

    .charge-card {
        transition: all 0.3s ease;
        border-left: 4px solid #28a745;
    }

    .charge-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
    }

    .action-buttons {
        display: flex;
        gap: 8px;
        justify-content: center;
    }

    .percentage-badge {
        background: #e7f3ff;
        color: #0066cc;
        padding: 4px 8px;
        border-radius: 4px;
        font-weight: 600;
    }

    .flat-badge {
        background: #fff3cd;
        color: #856404;
        padding: 4px 8px;
        border-radius: 4px;
        font-weight: 600;
    }
</style>

<!--begin::App Main-->
<main class="app-main">
    <div class="container py-4">

       <!--begin::App Content Header-->
<div class="app-content-header">
    <div class="container-fluid">

        <div class="row">

            <div class="col-sm-6">
                <h3 class="mb-0">Classification Fees</h3>
                <p class="mb-0 opacity-75">
                    Manage classification fees across states, categories and star levels
                </p>
            </div>

            <div class="col-sm-6 text-sm-end">
                <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addFeeModal">
                    <i class="bi bi-plus-lg me-2"></i>Add New Fee
                </button>
            </div>

        </div>

    </div>
</div>
<!--end::App Content Header-->

        <!-- Stats Cards -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="stats-card">
                    <div class="stats-value">₦<?= number_format($totalValue) ?></div>

                    <div class="stats-label">Total Fees</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-card">
                    <div class="stats-value"><?= $categoriesCount ?></div>
                    <div class="stats-label">Categories</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-card">
                    <div class="stats-value"><?= $statesCovered ?></div>
                    <div class="stats-label">States Covered</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-card">
                    <div class="stats-value">₦<?= number_format(array_sum(array_column($charges, 'amount'))) ?></div>
                    <div class="stats-label">Total Value</div>
                </div>
            </div>
        </div>

        <!-- Filters -->
        <div class="search-container">
            <form class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">State</label>
                    <select class="form-select" id="stateFilter">
                        <option value="">All States</option>
                        <?php foreach ($db->query("SELECT name FROM states ORDER BY name")->fetchAll(PDO::FETCH_COLUMN) as $s): ?>
                            <option><?= $s ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Category</label>
                    <select class="form-select" id="categoryFilter">
                        <option value="">All Categories</option>
                        <?php foreach ($db->query("SELECT name FROM service_categories ORDER BY name")->fetchAll(PDO::FETCH_COLUMN) as $c): ?>
                            <option><?= $c ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4 d-flex align-items-end">
                    <div class="btn-group w-100">
                        <button type="button" class="btn btn-primary" onclick="applyFilters()">
                            <i class="bi bi-funnel me-1"></i>Filter
                        </button>
                        <button type="button" class="btn btn-outline-secondary" onclick="resetFilters()">
                            <i class="bi bi-arrow-clockwise"></i>
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <!-- Fees Table -->
        <div class="card shadow-sm border-0">
            <div class="card-header bg-white d-flex justify-content-between">
                <h1 class="page-title">Service Charges</h1>
                <span class="badge bg-primary"><?= $total ?> Records</span>
            </div>

            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" data-paginate="10">
                        <thead class="table-light">
                            <tr>
                                <th>State</th>
                                <th>Category</th>
                                <th>Charge Type</th>
                                <th>Value</th>
                                <th>Last Updated</th>
                                <th class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="feesTableBody">
                            <?php foreach ($charges as $c): ?>
                                <tr data-state="<?= strtolower($c['state'] ?? '') ?>"
                                    data-category="<?= strtolower($c['category']) ?>">

                                    <td>
                                        <strong><?= htmlspecialchars($c['state'] ?? 'All States') ?></strong>
                                    </td>
                                    <td><?= htmlspecialchars($c['category']) ?></td>
                                    <td>
                                        <?= $c['charge_type'] === 'percentage'
                                            ? 'Percentage (%)'
                                            : 'Flat (₦)' ?>
                                    </td>
                                    <td>
                                        <?php if ($c['charge_type'] === 'percentage'): ?>
                                            <span class="badge bg-primary">
                                                <?= (float) $c['amount'] ?>%
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-warning text-dark">
                                                ₦<?= number_format($c['amount']) ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= date('Y-m-d', strtotime($c['created_at'])) ?></td>
                                    <td class="text-center">
                                        <div class="action-buttons">
                                            <button class="btn btn-sm btn-warning" onclick="editCharge(<?= $c['id'] ?>)">
                                                <i class="bi bi-pencil"></i>
                                            </button>

                                            <button class="btn btn-sm btn-danger" onclick="deleteCharge(<?= $c['id'] ?>)">
                                                <i class="bi bi-trash"></i>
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
</main>

<!-- ADD SERVICE CHARGE MODAL -->
<div class="modal fade" id="addFeeModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">

            <div class="modal-header bg-success text-white">
                <h5 class="modal-title">
                    <i class="bi bi-plus-lg me-2"></i>Add Service Charge
                </h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <form id="addFeeForm">

                    <!-- State -->
                    <div class="mb-3">
                        <label class="form-label">State</label>
                        <select class="form-select" name="state_id">
                            <option value="">All States</option>
                            <?php foreach ($db->query("SELECT id, name FROM states ORDER BY name")->fetchAll(PDO::FETCH_ASSOC) as $s): ?>
                                <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Category -->
                    <div class="mb-3">
                        <label class="form-label">Category *</label>
                        <select class="form-select" name="category_id" required>
                            <option value="">Select Category</option>
                            <?php foreach ($db->query("SELECT id, name FROM service_categories ORDER BY name")->fetchAll(PDO::FETCH_ASSOC) as $c): ?>
                                <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Charge Type -->
                    <div class="mb-3">
                        <label class="form-label">Charge Type *</label>
                        <select class="form-select add-charge-type" name="charge_type" required>
                            <option value="">Select Type</option>
                            <option value="percentage">Percentage (%)</option>
                            <option value="flat">Flat (₦)</option>
                        </select>
                    </div>

                    <!-- Amount -->
                    <div class="mb-3">
                        <label class="form-label">Amount *</label>
                        <div class="input-group">
                            <input type="number" class="form-control" name="amount" required>
                            <span class="input-group-text add-suffix">₦</span>
                        </div>
                    </div>

                </form>
            </div>

            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-success" id="addFeeBtn">
                    <i class="bi bi-check-circle me-1"></i>Save Charge
                </button>
            </div>

        </div>
    </div>
</div>

<!-- EDIT SERVICE CHARGE MODAL -->
<div class="modal fade" id="editFeeModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">

            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title">
                    <i class="bi bi-pencil me-2"></i>Edit Service Charge
                </h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <form id="editFeeForm">
                    <input type="hidden" name="id" id="editFeeId">

                    <!-- State -->
                    <div class="mb-3">
                        <label class="form-label">State</label>
                        <select class="form-select" name="state_id">
                            <option value="">All States</option>
                            <?php foreach ($db->query("SELECT id, name FROM states ORDER BY name")->fetchAll(PDO::FETCH_ASSOC) as $s): ?>
                                <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Category -->
                    <div class="mb-3">
                        <label class="form-label">Category *</label>
                        <select class="form-select" name="category_id" required>
                            <?php foreach ($db->query("SELECT id, name FROM service_categories ORDER BY name")->fetchAll(PDO::FETCH_ASSOC) as $c): ?>
                                <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Charge Type -->
                    <div class="mb-3">
                        <label class="form-label">Charge Type *</label>
                        <select class="form-select edit-charge-type" name="charge_type" required>
                            <option value="percentage">Percentage (%)</option>
                            <option value="flat">Flat (₦)</option>
                        </select>
                    </div>

                    <!-- Amount -->
                    <div class="mb-3">
                        <label class="form-label">Amount *</label>
                        <div class="input-group">
                            <input type="number" class="form-control" name="amount" required>
                            <span class="input-group-text edit-suffix">₦</span>
                        </div>
                    </div>

                </form>
            </div>

            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-warning" id="updateFeeBtn">
                    <i class="bi bi-check-circle me-1"></i>Update Charge
                </button>
            </div>

        </div>
    </div>
</div>


<script>
    function applyFilters() {
        const s = document.getElementById('stateFilter').value.toLowerCase();
        const c = document.getElementById('categoryFilter').value.toLowerCase();

        document.querySelectorAll('#feesTableBody tr').forEach(row => {
            const ok =
                (!s || row.dataset.state === s) &&
                (!c || row.dataset.category === c);
            row.style.display = ok ? '' : 'none';
        });
    }
    function resetFilters() {
        document.getElementById('stateFilter').value = '';
        document.getElementById('categoryFilter').value = '';
        applyFilters();
    }
</script>

<script>
    document.addEventListener('DOMContentLoaded', () => {

        const addModal = new bootstrap.Modal(document.getElementById('addFeeModal'));
        const editModal = new bootstrap.Modal(document.getElementById('editFeeModal'));

        /* ADD */
        document.getElementById('addFeeBtn').onclick = () => {
            fetch('?action=save', {
                method: 'POST',
                body: new FormData(document.getElementById('addFeeForm'))
            })
                .then(r => r.json())
                .then(res => res.success && location.reload());
        };

        /* EDIT */
        window.editCharge = id => {
            fetch('?action=get&id=' + id)
                .then(r => r.json())
                .then(d => {
                    document.getElementById('editFeeId').value = d.id;
                    document.querySelector('#editFeeForm [name="state_id"]').value = d.state_id ?? '';
                    document.querySelector('#editFeeForm [name="category_id"]').value = d.category_id;
                    document.querySelector('#editFeeForm [name="charge_type"]').value = d.charge_type;
                    document.querySelector('#editFeeForm [name="amount"]').value = d.amount;

                    document.querySelector('.edit-suffix').textContent =
                        d.charge_type === 'percentage' ? '%' : '₦';

                    editModal.show();
                });
        };

        document.getElementById('updateFeeBtn').onclick = () => {
            fetch('?action=save', {
                method: 'POST',
                body: new FormData(document.getElementById('editFeeForm'))
            })
                .then(r => r.json())
                .then(res => res.success && location.reload());
        };

        /* SUFFIX TOGGLE */
        document.querySelectorAll('.add-charge-type').forEach(el =>
            el.onchange = () =>
                document.querySelector('.add-suffix').textContent =
                el.value === 'percentage' ? '%' : '₦'
        );

        document.querySelectorAll('.edit-charge-type').forEach(el =>
            el.onchange = () =>
                document.querySelector('.edit-suffix').textContent =
                el.value === 'percentage' ? '%' : '₦'
        );

    });
</script>

<?php include "../../includes/footer.php"; ?>