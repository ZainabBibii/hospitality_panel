<?php
$page_title = "Add New LGA";

require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

$states = $db->query("SELECT * FROM states ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name']);
    $state_id = (int) $_POST['state_id'];

    if ($name === '') {
        $error = "LGA name cannot be empty";
    } else {
        $db->prepare("INSERT INTO lgas (name, state_id) VALUES (?, ?)")
            ->execute([$name, $state_id]);
        header("Location: lgas.php");
        exit;
    }
}

$preselectedState = isset($_GET['state']) && is_numeric($_GET['state'])
    ? (int) $_GET['state']
    : null;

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
    <div class="saas-header">
        <h1>Add Local Government Area</h1>
        <small class="text-muted">
            Create a new LGA and assign it to a state
        </small>
    </div>

    <!-- ===== CONTENT ===== -->
    <div class="container py-4">

        <div class="row justify-content-center">
            <div class="col-lg-7">

                <!-- FORM CARD -->
                <div class="card form-card border-0 shadow-sm">
                    <div class="card-body p-4">

                        <?php if (isset($error)): ?>
                            <div class="alert alert-danger">
                                <i class="fa fa-exclamation-circle me-1"></i>
                                <?= htmlspecialchars($error) ?>
                            </div>
                        <?php endif; ?>

                        <form method="POST">

                            <div class="mb-4">
                                <label class="form-label fw-semibold">
                                    <i class="fa fa-map-marker-alt me-1 text-primary"></i>
                                    LGA Name
                                </label>
                                <input type="text"
                                       name="name"
                                       class="form-control form-control-lg"
                                       placeholder="e.g. Ikeja, Surulere"
                                       required>
                                <small class="text-muted">
                                    Enter the official LGA name
                                </small>
                            </div>

                            <div class="mb-4">
                                <label class="form-label fw-semibold">
                                    <i class="fa fa-map me-1 text-primary"></i>
                                    State
                                </label>
                                <select name="state_id"
                                        class="form-select form-select-lg"
                                        required>
                                    <option value="">Select State</option>
                                    <?php foreach ($states as $state): ?>
                                        <option value="<?= $state['id'] ?>"
                                            <?= ($preselectedState == $state['id']) ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($state['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="text-muted">
                                    LGAs are always linked to a state
                                </small>
                            </div>

                            <div class="d-flex justify-content-between">
                                <a href="lgas.php" class="btn btn-light btn-lg">
                                    Cancel
                                </a>
                                <button class="btn btn-primary btn-lg">
                                    <i class="fa fa-check-circle me-1"></i> Create LGA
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
