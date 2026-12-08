<?php
$page_title = "Add State";

require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $db->prepare("INSERT INTO states (name, status) VALUES (?, ?)")
       ->execute([trim($_POST['name']), $_POST['status']]);
    header("Location: states.php");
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
    font-size: 1.25rem;
    font-weight: 700;
    margin: 0;
}

.form-card {
    border-radius: 16px;
    transition: all .25s ease;
}
.form-card:hover {
    box-shadow: 0 14px 32px rgba(0,0,0,.08);
}
</style>

<div class="app-content">

    <!-- ===== TOP SAAS HEADER ===== -->
    <div class="saas-header d-flex justify-content-between align-items-center">
        <div>
            <h1>Add State</h1>
            <small class="text-muted">Create a new operational state</small>
        </div>
    </div>

    <!-- ===== CONTENT ===== -->
    <div class="container py-4">

        <div class="row justify-content-center">
            <div class="col-lg-7">

                <!-- FORM CARD -->
                <div class="card form-card border-0 shadow-sm">
                    <div class="card-body p-4">

                        <form method="POST">

                            <div class="mb-4">
                                <label class="form-label fw-semibold">
                                    <i class="fa fa-map-marker-alt me-1 text-primary"></i>
                                    State Name
                                </label>
                                <input type="text"
                                       name="name"
                                       class="form-control form-control-lg"
                                       placeholder="e.g. Lagos, Abuja"
                                       required>
                                <small class="text-muted">
                                    Use the official state name
                                </small>
                            </div>

                            <div class="mb-4">
                                <label class="form-label fw-semibold">
                                    <i class="fa fa-toggle-on me-1 text-primary"></i>
                                    Operational Status
                                </label>
                                <select name="status" class="form-select form-select-lg">
                                    <option value="1">Active (available for onboarding)</option>
                                    <option value="0">Inactive (hidden from operations)</option>
                                </select>
                            </div>

                            <div class="d-flex justify-content-between">
                                <a href="states.php" class="btn btn-light btn-lg">
                                    Cancel
                                </a>
                                <button class="btn btn-primary btn-lg">
                                    <i class="fa fa-check-circle me-1"></i> Create State
                                </button>
                            </div>

                        </form>

                    </div>
                </div>

            </div>
        </div>

    </div>
</div>

<?php include "../../includes/footer.php"; ?>
