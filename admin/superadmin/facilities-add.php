<?php
$page_title = "Add Facility";

require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

if ($_SERVER['REQUEST_METHOD'] === "POST") {
    $name = trim($_POST['name']);
    $status = $_POST['status'];

    $stmt = $db->prepare("
        INSERT INTO facilities (name, status)
        VALUES (:name, :status)
    ");
    $stmt->execute([
        'name' => $name,
        'status' => $status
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
                <i class="fa fa-plus-circle me-1 text-primary"></i>
                Add Facility
            </h1>
            <small class="text-muted">
                Create a new facility available for services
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
                                       placeholder="e.g. Wi-Fi, Parking, Swimming Pool"
                                       required>
                                <small class="text-muted">
                                    This will be selectable when creating services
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
                                    <option value="1">Active</option>
                                    <option value="0">Inactive</option>
                                </select>

                                <!-- Live preview -->
                                <div class="mt-2">
                                    <span id="statusPreview"
                                          class="status-pill status-active">
                                        Active
                                    </span>
                                </div>
                            </div>

                            <!-- Actions -->
                            <div class="d-flex justify-content-between">
                                <a href="facilities.php" class="btn btn-light btn-lg">
                                    Cancel
                                </a>
                                <button class="btn btn-primary btn-lg">
                                    <i class="fa fa-save me-1"></i> Save Facility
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
