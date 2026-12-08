<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

$id = (int) ($_GET['id'] ?? 0);

$stmt = $db->prepare("SELECT * FROM service_categories WHERE id = :id LIMIT 1");
$stmt->execute(['id' => $id]);
$cat = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$cat) die("Category not found");

if ($_SERVER['REQUEST_METHOD'] === "POST") {
    $name = trim($_POST['name']);
    $description = trim($_POST['description']);
    $status = $_POST['status'];

    $update = $db->prepare("
        UPDATE service_categories 
        SET name = :name, description = :description, status = :status 
        WHERE id = :id
    ");
    $update->execute([
        'name' => $name,
        'description' => $description,
        'status' => $status,
        'id' => $id
    ]);

    header("Location: categories.php");
    exit;
}

include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";
?>

<style>
/* ===== SaaS Shared ===== */
.saas-header {
    position: sticky;
    top: 0;
    z-index: 999;
    background: #fff;
    border-bottom: 1px solid #eef0f3;
    padding: 16px 24px;
}
.saas-header h1 {
    font-size: 1.3rem;
    font-weight: 700;
    margin: 0;
}

/* Form card */
.form-card {
    border-radius: 16px;
    transition: .25s ease;
}
.form-card:hover {
    box-shadow: 0 14px 32px rgba(0,0,0,.08);
}

/* Status pill */
.status-pill {
    padding: 6px 14px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 600;
}
.status-active {
    background: #e6f7f0;
    color: #0f5132;
}
.status-inactive {
    background: #f8d7da;
    color: #842029;
}
</style>

<div class="app-content">

    <!-- ===== TOP SAAS HEADER ===== -->
    <div class="saas-header d-flex justify-content-between align-items-center">
        <div>
            <h1>
                <i class="fa fa-layer-group me-1 text-primary"></i>
                Edit Service Category
            </h1>
            <small class="text-muted">
                Update category details and availability
            </small>
        </div>

        <a href="categories.php" class="btn btn-light">
            ← Back to Categories
        </a>
    </div>

    <!-- ===== CONTENT ===== -->
    <div class="container py-4">

        <div class="row justify-content-center">
            <div class="col-lg-7">

                <div class="card form-card border-0 shadow-sm">
                    <div class="card-body p-4">

                        <form method="POST">

                            <!-- Name -->
                            <div class="mb-4">
                                <label class="form-label fw-semibold">
                                    <i class="fa fa-tag me-1 text-primary"></i>
                                    Category Name
                                </label>
                                <input type="text"
                                       name="name"
                                       class="form-control form-control-lg"
                                       value="<?= htmlspecialchars($cat['name']) ?>"
                                       required>
                            </div>

                            <!-- Description -->
                            <div class="mb-4">
                                <label class="form-label fw-semibold">
                                    <i class="fa fa-align-left me-1 text-primary"></i>
                                    Description
                                </label>
                                <textarea name="description"
                                          class="form-control"
                                          rows="4"
                                          placeholder="Optional description"><?= htmlspecialchars($cat['description']) ?></textarea>
                            </div>

                            <!-- Status -->
                            <div class="mb-4">
                                <label class="form-label fw-semibold">
                                    <i class="fa fa-toggle-on me-1 text-primary"></i>
                                    Status
                                </label>
                                <select name="status"
                                        id="categoryStatus"
                                        class="form-select form-select-lg">
                                    <option value="1" <?= $cat['status']==1?'selected':'' ?>>Active</option>
                                    <option value="0" <?= $cat['status']==0?'selected':'' ?>>Inactive</option>
                                </select>

                                <!-- Live status preview -->
                                <div class="mt-2">
                                    <span id="statusPreview"
                                          class="status-pill <?= $cat['status'] ? 'status-active' : 'status-inactive' ?>">
                                        <?= $cat['status'] ? 'Active' : 'Inactive' ?>
                                    </span>
                                </div>
                            </div>

                            <!-- Actions -->
                            <div class="d-flex justify-content-between">
                                <a href="categories.php" class="btn btn-light btn-lg">
                                    Cancel
                                </a>
                                <button class="btn btn-primary btn-lg">
                                    <i class="fa fa-save me-1"></i> Update Category
                                </button>
                            </div>

                        </form>

                    </div>
                </div>

            </div>
        </div>

    </div>
</div>

<script>
/* Live status preview */
document.getElementById('categoryStatus').addEventListener('change', function () {
    const pill = document.getElementById('statusPreview');
    if (this.value === '1') {
        pill.className = 'status-pill status-active';
        pill.innerText = 'Active';
    } else {
        pill.className = 'status-pill status-inactive';
        pill.innerText = 'Inactive';
    }
});
</script>

<?php include "../../includes/footer.php"; ?>
