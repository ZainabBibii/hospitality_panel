<?php
$page_title = "Edit Classification Rule";

require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

$id = $_GET['id'] ?? null;
if (!$id || !is_numeric($id)) {
    die("Invalid rule ID");
}

/* Fetch rule */
$stmt = $db->prepare("SELECT * FROM classification_rules WHERE id = ?");
$stmt->execute([$id]);
$rule = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$rule) die("Rule not found");

/* Fetch categories and states */
$categories = $db->query("SELECT * FROM service_categories ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
$states = $db->query("SELECT * FROM states ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $category_id = $_POST['category_id'];
    $state_id = $_POST['state_id'] ?: null;
    $title = trim($_POST['title']);
    $max_score = (int) $_POST['max_score'];
    $weight = (int) $_POST['weight'];
    $status = isset($_POST['status']) ? 1 : 0;

    $stmt = $db->prepare("
        UPDATE classification_rules
        SET category_id=?, state_id=?, title=?, max_score=?, weight=?, status=?
        WHERE id=?
    ");
    $stmt->execute([
        $category_id, $state_id, $title, $max_score, $weight, $status, $id
    ]);

    header("Location: rating-rules.php");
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
                <i class="fa fa-sliders-h me-1 text-primary"></i>
                Edit Classification Rule
            </h1>
            <small class="text-muted">
                Adjust scoring logic and weight distribution
            </small>
        </div>

        <a href="rating-rules.php" class="btn btn-light">
            ← Back to Rules
        </a>
    </div>

    <!-- ===== CONTENT ===== -->
    <div class="container py-4">

        <div class="row justify-content-center">
            <div class="col-lg-8">

                <div class="card form-card border-0 shadow-sm">
                    <div class="card-body p-4">

                        <form method="POST">

                            <!-- Category & State -->
                            <div class="row g-3 mb-4">
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold">
                                        <i class="fa fa-layer-group me-1 text-primary"></i>
                                        Category
                                    </label>
                                    <select name="category_id" class="form-select form-select-lg" required>
                                        <?php foreach ($categories as $c): ?>
                                            <option value="<?= $c['id'] ?>" <?= $c['id']==$rule['category_id']?'selected':'' ?>>
                                                <?= htmlspecialchars($c['name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label fw-semibold">
                                        <i class="fa fa-map-marker-alt me-1 text-primary"></i>
                                        State (optional)
                                    </label>
                                    <select name="state_id" class="form-select form-select-lg">
                                        <option value="">All States</option>
                                        <?php foreach ($states as $s): ?>
                                            <option value="<?= $s['id'] ?>" <?= $s['id']==$rule['state_id']?'selected':'' ?>>
                                                <?= htmlspecialchars($s['name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <!-- Rule Title -->
                            <div class="mb-4">
                                <label class="form-label fw-semibold">
                                    <i class="fa fa-tag me-1 text-primary"></i>
                                    Rule Title
                                </label>
                                <input type="text"
                                       name="title"
                                       class="form-control form-control-lg"
                                       value="<?= htmlspecialchars($rule['title']) ?>"
                                       required>
                            </div>

                            <!-- Scoring -->
                            <div class="row g-3 mb-4">
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold">
                                        <i class="fa fa-star me-1 text-warning"></i>
                                        Max Score
                                    </label>
                                    <input type="number"
                                           id="maxScore"
                                           name="max_score"
                                           class="form-control form-control-lg"
                                           min="1"
                                           max="5"
                                           value="<?= $rule['max_score'] ?>"
                                           required>

                                    <!-- Star preview -->
                                    <div class="mt-2" id="starPreview">
                                        <?php for ($i=1; $i<=5; $i++): ?>
                                            <i class="fa fa-star <?= $i <= $rule['max_score'] ? 'text-warning' : 'text-muted' ?>"></i>
                                        <?php endfor; ?>
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label fw-semibold">
                                        <i class="fa fa-balance-scale me-1 text-primary"></i>
                                        Weight
                                    </label>
                                    <input type="number"
                                           name="weight"
                                           class="form-control form-control-lg"
                                           min="1"
                                           value="<?= $rule['weight'] ?>"
                                           required>
                                </div>
                            </div>

                            <!-- Status -->
                            <div class="mb-4">
                                <div class="form-check form-switch">
                                    <input class="form-check-input"
                                           type="checkbox"
                                           name="status"
                                           id="statusCheck"
                                           <?= $rule['status'] ? 'checked' : '' ?>>
                                    <label class="form-check-label fw-semibold" for="statusCheck">
                                        Active Rule
                                    </label>
                                </div>

                                <div class="mt-2">
                                    <span id="statusPreview"
                                          class="status-pill <?= $rule['status'] ? 'status-active' : 'status-inactive' ?>">
                                        <?= $rule['status'] ? 'Active' : 'Inactive' ?>
                                    </span>
                                </div>
                            </div>

                            <!-- Actions -->
                            <div class="d-flex justify-content-between">
                                <a href="rating-rules.php" class="btn btn-light btn-lg">
                                    Cancel
                                </a>
                                <button class="btn btn-primary btn-lg">
                                    <i class="fa fa-save me-1"></i> Update Rule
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
/* Star preview */
document.getElementById('maxScore').addEventListener('input', function () {
    const stars = document.querySelectorAll('#starPreview i');
    stars.forEach((star, index) => {
        star.className = 'fa fa-star ' + (index < this.value ? 'text-warning' : 'text-muted');
    });
});

/* Status pill preview */
document.getElementById('statusCheck').addEventListener('change', function () {
    const pill = document.getElementById('statusPreview');
    if (this.checked) {
        pill.className = 'status-pill status-active';
        pill.innerText = 'Active';
    } else {
        pill.className = 'status-pill status-inactive';
        pill.innerText = 'Inactive';
    }
});
</script>

<?php include "../../includes/footer.php"; ?>
