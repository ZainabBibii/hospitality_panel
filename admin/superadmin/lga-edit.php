<?php
$page_title = "Edit LGA";

require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

$lgaId = (int) ($_GET['id'] ?? 0);

$stmt = $db->prepare("SELECT * FROM lgas WHERE id=?");
$stmt->execute([$lgaId]);
$lga = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$lga) die("LGA not found");

$states = $db->query("SELECT * FROM states ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (isset($_POST['update_lga'])) {
        $db->prepare("UPDATE lgas SET name=?, state_id=? WHERE id=?")
           ->execute([trim($_POST['name']), (int)$_POST['state_id'], $lgaId]);
        header("Location: lgas.php");
        exit;
    }

    if (isset($_POST['delete_lga'])) {
        $db->prepare("DELETE FROM lgas WHERE id=?")->execute([$lgaId]);
        header("Location: lgas.php");
        exit;
    }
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
    <div class="saas-header">
        <h1>Edit Local Government Area</h1>
        <small class="text-muted">
            Update LGA details or move it to another state
        </small>
    </div>

    <!-- ===== CONTENT ===== -->
    <div class="container py-4">

        <div class="row justify-content-center">
            <div class="col-lg-7">

                <!-- EDIT FORM -->
                <div class="card form-card border-0 shadow-sm">
                    <div class="card-body p-4">

                        <form method="POST" class="mb-4">
                            <input type="hidden" name="update_lga" value="1">

                            <div class="mb-4">
                                <label class="form-label fw-semibold">
                                    <i class="fa fa-map-marker-alt me-1 text-primary"></i>
                                    LGA Name
                                </label>
                                <input type="text"
                                       name="name"
                                       value="<?= htmlspecialchars($lga['name']) ?>"
                                       class="form-control form-control-lg"
                                       required>
                            </div>

                            <div class="mb-4">
                                <label class="form-label fw-semibold">
                                    <i class="fa fa-map me-1 text-primary"></i>
                                    State
                                </label>
                                <select name="state_id" class="form-select form-select-lg">
                                    <?php foreach ($states as $state): ?>
                                        <option value="<?= $state['id'] ?>"
                                            <?= $state['id'] == $lga['state_id'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($state['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="d-flex justify-content-between">
                                <a href="lgas.php" class="btn btn-light btn-lg">
                                    Cancel
                                </a>
                                <button class="btn btn-primary btn-lg">
                                    <i class="fa fa-save me-1"></i> Save Changes
                                </button>
                            </div>
                        </form>

                        <hr class="my-4">

                        <!-- DANGER ZONE -->
                        <div class="alert alert-danger rounded-3">
                            <h6 class="fw-bold mb-1">
                                <i class="fa fa-exclamation-triangle me-1"></i>
                                Danger Zone
                            </h6>
                            <p class="mb-2">
                                Deleting this LGA will permanently remove it.
                            </p>

                            <form method="POST">
                                <input type="hidden" name="delete_lga" value="1">
                                <button class="btn btn-danger"
                                        onclick="return confirm('Are you sure you want to delete this LGA?')">
                                    <i class="fa fa-trash me-1"></i> Delete LGA
                                </button>
                            </form>
                        </div>

                    </div>
                </div>

            </div>
        </div>

    </div>
</div>

<?php include "../../includes/footer.php"; ?>
