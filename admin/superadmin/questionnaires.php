<?php
$page_title = "Questionnaire Management";

require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

/* ======================================================
   AJAX : ADD CATEGORY ONLY
====================================================== */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['ajax'])
    && $_POST['ajax'] === 'add_category'
) {

    $stmt = $db->prepare("
        INSERT INTO service_categories
            (name, description, icon, status, created_at)
        VALUES (?,?,?,?,NOW())
    ");

    $stmt->execute([
        trim($_POST['name']),
        $_POST['description'] ?? null,
        'building',
        1
    ]);

    echo json_encode(['success' => true]);
    exit;
}

/* ======================================================
   STATS
====================================================== */

$totalIndustries = $db->query("
    SELECT COUNT(*)
    FROM service_categories
    WHERE status = 1
")->fetchColumn();

$totalQuestions = $db->query("
    SELECT COUNT(*)
    FROM rating_questionnaire_questions
    WHERE status = 1
")->fetchColumn();

/* ======================================================
   INDUSTRIES ONLY
====================================================== */

$industries = $db->query("
    SELECT
        sc.id,
        sc.name,
        sc.description,
        sc.icon,

        (
            SELECT COUNT(*)
            FROM rating_questionnaire_questions q
            WHERE q.service_category_id = sc.id
            AND q.status = 1
        ) AS question_count

    FROM service_categories sc
    WHERE sc.status = 1
    ORDER BY sc.name
")->fetchAll(PDO::FETCH_ASSOC);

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

.industry-card {
    transition: all 0.3s ease;
    border: 2px solid transparent;
    height: 100%;
}

.industry-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 8px 25px rgba(0,0,0,.15)!important;
    border-color: #007bff;
}

.card-icon {
    font-size: 2.5rem;
    margin-bottom: 15px;
    color: #007bff;
}

.card-title {
    color: #2c3e50;
    font-weight: 600;
    margin-bottom: 15px;
}

.stats-badge {
    position: absolute;
    top: 10px;
    right: 10px;
    background: #28a745;
    color: #fff;
    border-radius: 50%;
    width: 28px;
    height: 28px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: .8rem;
    font-weight: 700;
}

.search-container,
.stats-container,
.recent-categories {
    background: #fff;
    padding: 20px;
    border-radius: 10px;
    box-shadow: 0 2px 10px rgba(0,0,0,.08);
    margin-bottom: 25px;
}

.stats-value {
    font-size: 2rem;
    font-weight: 700;
    color: #007bff;
    margin-bottom: 5px;
}

.stats-label {
    color: #6c757d;
    font-size: .9rem;
}
</style>

<main class="app-main">
<div class="container py-4">

<!-- Header -->
<div class="app-content-header">
<div class="container-fluid">

<div class="row">

<div class="col-sm-6">
    <h3 class="mb-0">Questionnaire Management</h3>
    <p class="mb-0 opacity-75">
        Manage industry-specific questionnaires and categories
    </p>
</div>

<div class="col-sm-6 text-sm-end">

    <button class="btn btn-primary"
        data-bs-toggle="modal"
        data-bs-target="#addCategoryModal">
        <i class="bi bi-plus-circle me-2"></i> Add Category
    </button>

</div>

</div>
</div>
</div>

<!-- Search + Stats -->
<div class="row mb-4">

<div class="col-md-8">
<div class="search-container">

<div class="input-group">
    <span class="input-group-text">
        <i class="bi bi-search"></i>
    </span>

    <input type="text"
           id="searchBox"
           class="form-control"
           placeholder="Search categories...">

    <button class="btn btn-outline-secondary">
        Search
    </button>
</div>

</div>
</div>

<div class="col-md-4">
<div class="stats-container">

<div class="row text-center">

<div class="col-6">
    <div class="stats-value"><?= $totalIndustries ?></div>
    <div class="stats-label">Categories</div>
</div>

<div class="col-6">
    <div class="stats-value"><?= $totalQuestions ?></div>
    <div class="stats-label">Questions</div>
</div>

</div>
</div>
</div>

</div>

<!-- Cards -->
<div class="row g-4" id="industryGrid">

<?php foreach ($industries as $ind): ?>

<div class="col-md-4 col-sm-6 industry-item">

<div class="card shadow-sm industry-card position-relative">

<span class="stats-badge"><?= $ind['question_count'] ?></span>

<div class="card-body text-center">

<div class="card-icon">
    <i class="bi bi-<?= htmlspecialchars($ind['icon'] ?: 'building') ?>"></i>
</div>

<h5 class="card-title">
    <?= htmlspecialchars($ind['name']) ?>
</h5>

<?php if (!empty($ind['description'])): ?>
<p class="text-muted small mb-3">
    <?= htmlspecialchars($ind['description']) ?>
</p>
<?php endif; ?>

<div class="small text-muted mb-3">
    <?= $ind['question_count'] ?> Questions
</div>

<a href="questionnaire-builder.php?service_id=<?= $ind['id'] ?>"
   class="btn btn-primary w-75">
   Manage Questions
   <i class="bi bi-box-arrow-up-right ms-1"></i>
</a>

</div>
</div>
</div>

<?php endforeach; ?>

</div>
</div>
</main>

<!-- ======================================================
ADD CATEGORY
====================================================== -->
<div class="modal fade" id="addCategoryModal">
<div class="modal-dialog">
<div class="modal-content">

<div class="modal-header bg-primary text-white">
    <h5 class="modal-title">Add New Category</h5>
    <button class="btn-close" data-bs-dismiss="modal"></button>
</div>

<div class="modal-body">

<form id="addCategoryForm">

<input type="hidden" name="ajax" value="add_category">

<div class="mb-3">
<label class="form-label">Category Name</label>
<input name="name" class="form-control" required>
</div>

<div class="mb-3">
<label class="form-label">Description (Optional)</label>
<textarea name="description" class="form-control"></textarea>
</div>

</form>

</div>

<div class="modal-footer">
<button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>

<button class="btn btn-primary" onclick="saveCategory()">
    Create Category
</button>
</div>

</div>
</div>
</div>

<script>
function saveCategory() {
    fetch('', {
        method:'POST',
        body:new FormData(addCategoryForm)
    })
    .then(r => r.json())
    .then(() => location.reload());
}

document.getElementById('searchBox').addEventListener('keyup', function () {

    const q = this.value.toLowerCase();

    document.querySelectorAll('.industry-item').forEach(el => {
        el.style.display =
            el.innerText.toLowerCase().includes(q)
            ? ''
            : 'none';
    });
});
</script>

<?php include "../../includes/footer.php"; ?>