<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

$id = (int) ($_GET['id'] ?? 0);

$stmt = $db->prepare("SELECT * FROM facilities WHERE id = :id");
$stmt->execute(['id' => $id]);
$facility = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$facility) die("Facility not found");

if ($_SERVER['REQUEST_METHOD'] === "POST") {
    $name = trim($_POST['name']);
    $status = $_POST['status'];

    $update = $db->prepare("
        UPDATE facilities 
        SET name = :name, status = :status 
        WHERE id = :id
    ");
    $update->execute([
        'name' => $name,
        'status' => $status,
        'id' => $id
    ]);

    header("Location: facilities.php");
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
    background: #f1f3f5;
    color: #6c757d;
}
</style>

<div class="app-content">

    <!-- ===== TOP SAAS HEADER ===== -->
    <div class="saas-header d-flex justify-content-between align-items-center">
        <div>
            <h1>
                <i class="fa fa-cogs me-1 text-primary"></i>
                Edit Facility
            </h1>
            <small class="text-muted">
                Update facility name and availability
            </small>
        </div>

        <a href="facilities.php" class="btn btn-light">
            ← Back to Facilities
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
                                    Facility Name
                                </label>
                                <input type="text"
                                       name="name"
                                       class="form-control form-control-lg"
                                       value="<?= htmlspecialchars($facility['name']) ?>"
                                       required>
                                <small class="text-muted">
                                    Example: Wi-Fi, Parking, Swimming Pool
                                </small>
                            </div>

                            <!-- Status -->
                            <div class="mb-4">
                                <label class="form-label fw-semibold">
                                    <i class="fa fa-toggle-on me-1 text-primary"></i>
                                    Status
                                </label>
                                <select name="status"
                                        id="facilityStatus"
                                        class="form-select form-select-lg">
                                    <option value="1" <?= $facility['status']==1?'selected':'' ?>>Active</option>
                                    <option value="0" <?= $facility['status']==0?'selected':'' ?>>Inactive</option>
                                </select>

                                <!-- Live status preview -->
                                <div class="mt-2">
                                    <span id="statusPreview"
                                          class="status-pill <?= $facility['status'] ? 'status-active' : 'status-inactive' ?>">
                                        <?= $facility['status'] ? 'Active' : 'Inactive' ?>
                                    </span>
                                </div>
                            </div>

                            <!-- Actions -->
                            <div class="d-flex justify-content-between">
                                <a href="facilities.php" class="btn btn-light btn-lg">
                                    Cancel
                                </a>
                                <button class="btn btn-primary btn-lg">
                                    <i class="fa fa-save me-1"></i> Update Facility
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
document.getElementById('facilityStatus').addEventListener('change', function () {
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
