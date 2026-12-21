<?php
$page_title = "Service Categories";

require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";

/* DATA */
$categories = $db->query("
    SELECT 
        c.id,
        c.name,
        c.description,
        c.status,
        COUNT(sv.id) AS total_services
    FROM service_categories c
    LEFT JOIN services sv ON sv.category_id = c.id
    GROUP BY c.id
    ORDER BY c.name ASC
")->fetchAll(PDO::FETCH_ASSOC);

/* KPIs */
$totalCategories = count($categories);
$activeCategories = count(array_filter($categories, fn($c) => $c['status']));
$inactiveCategories = $totalCategories - $activeCategories;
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

/* Cards */
.kpi-card,
.table-card {
    border-radius: 16px;
    transition: .25s ease;
}
.kpi-card:hover,
.table-card:hover {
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

/* Table UX */
.table-hover tbody tr:hover {
    background: #f8f9fa;
}
.action-btns a {
    opacity: 0;
    transition: .2s;
}
tr:hover .action-btns a {
    opacity: 1;
}
</style>

<div class="app-content">

    <!-- ===== TOP SAAS HEADER ===== -->
    <div class="saas-header d-flex justify-content-between align-items-center">
        <div>
            <h1>
                <i class="fa fa-layer-group text-primary me-1"></i>
                Service Categories
            </h1>
            <small class="text-muted">
                Manage hospitality service classifications
            </small>
        </div>

        <a href="categories-add.php" class="btn btn-primary">
            <i class="fa fa-plus me-1"></i> Add Category
        </a>
    </div>

    <!-- ===== CONTENT ===== -->
    <div class="container-fluid py-4">

        <!-- KPI -->
        <div class="row g-4 mb-4">
            <div class="col-md-4">
                <div class="card kpi-card border-0 shadow-sm">
                    <div class="card-body">
                        <i class="fa fa-layer-group text-primary"></i>
                        <h6 class="mt-2 mb-1">Total Categories</h6>
                        <h2 class="fw-bold"><?= $totalCategories ?></h2>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="card kpi-card border-0 shadow-sm">
                    <div class="card-body">
                        <i class="fa fa-check-circle text-success"></i>
                        <h6 class="mt-2 mb-1">Active</h6>
                        <h2 class="fw-bold text-success"><?= $activeCategories ?></h2>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="card kpi-card border-0 shadow-sm">
                    <div class="card-body">
                        <i class="fa fa-times-circle text-danger"></i>
                        <h6 class="mt-2 mb-1">Inactive</h6>
                        <h2 class="fw-bold text-danger"><?= $inactiveCategories ?></h2>
                    </div>
                </div>
            </div>
        </div>

        <!-- TABLE CARD -->
        <div class="card table-card border-0 shadow-sm">
            <div class="card-body">

                <!-- Search -->
                <div class="d-flex justify-content-between mb-3">
                    <div>
                        <h5 class="fw-semibold mb-0">All Categories</h5>
                        <small class="text-muted">Linked services count included</small>
                    </div>
                    <input type="text"
                           id="categorySearch"
                           class="form-control form-control-sm"
                           style="max-width:220px"
                           placeholder="Search category">
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" data-paginate="10">
                        <thead class="table-light">
                            <tr>
                                <th width="60">#</th>
                                <th>Category</th>
                                <th>Description</th>
                                <th width="120">Services</th>
                                <th width="120">Status</th>
                                <th width="160" class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="categoryTable">
                        <?php foreach ($categories as $c): ?>
                            <tr>
                                <td><?= $c['id'] ?></td>
                                <td class="fw-semibold"><?= htmlspecialchars($c['name']) ?></td>
                                <td class="text-muted">
                                    <?= htmlspecialchars($c['description'] ?: '—') ?>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark">
                                        <?= $c['total_services'] ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="status-pill <?= $c['status'] ? 'status-active' : 'status-inactive' ?>">
                                        <?= $c['status'] ? 'Active' : 'Inactive' ?>
                                    </span>
                                </td>
                                <td class="text-end action-btns">
                                    <a href="categories-edit.php?id=<?= $c['id'] ?>"
                                       class="btn btn-warning btn-sm">
                                        <i class="fa fa-edit"></i>
                                    </a>
                                    <a href="categories-delete.php?id=<?= $c['id'] ?>"
                                       class="btn btn-danger btn-sm"
                                       onclick="return confirm('Delete this category?')">
                                        <i class="fa fa-trash"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>

                        <?php if (!$categories): ?>
                            <tr>
                                <td colspan="6" class="text-center text-muted py-4">
                                    No categories found
                                </td>
                            </tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>

            </div>
        </div>

    </div>
</div>

<script>
document.getElementById('categorySearch').addEventListener('keyup', function () {
    const q = this.value.toLowerCase();
    document.querySelectorAll('#categoryTable tr').forEach(row => {
        row.style.display = row.innerText.toLowerCase().includes(q) ? '' : 'none';
    });
});
</script>

<?php include "../../includes/footer.php"; ?>
