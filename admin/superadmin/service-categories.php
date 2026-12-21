<?php
$page_title = "Service Categories";

require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";
$categoriesOrder = sort_order(['name' => 'c.name', 'services' => 'total_services', 'created' => 'c.created_at'], '-created');

/* ===============================
   ADD / UPDATE / DELETE (AJAX)
================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    header('Content-Type: application/json');

    /* ADD */
    if ($_POST['action'] === 'add') {
        $name = trim($_POST['name'] ?? '');

        if ($name === '') {
            echo json_encode(['success' => false, 'message' => 'Category name required']);
            exit;
        }

        $stmt = $db->prepare("
            INSERT INTO service_categories (name, status, created_at)
            VALUES (?, 1, NOW())
        ");
        $stmt->execute([$name]);

        echo json_encode(['success' => true]);
        exit;
    }

    /* UPDATE */
    if ($_POST['action'] === 'edit') {
        $id   = (int)($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');

        if (!$id || $name === '') {
            echo json_encode(['success' => false]);
            exit;
        }

        $stmt = $db->prepare("
            UPDATE service_categories
            SET name = ?
            WHERE id = ?
        ");
        $stmt->execute([$name, $id]);

        echo json_encode(['success' => true]);
        exit;
    }

    /* DELETE */
    if ($_POST['action'] === 'delete') {
        $id = (int)($_POST['id'] ?? 0);

        if (!$id) {
            echo json_encode(['success' => false]);
            exit;
        }

        $stmt = $db->prepare("DELETE FROM service_categories WHERE id = ?");
        $stmt->execute([$id]);

        echo json_encode(['success' => true]);
        exit;
    }
}

/* ===============================
   FETCH CATEGORIES
================================ */
$categories = $db->query("
    SELECT 
        c.id,
        c.name,
        COUNT(s.id) AS total_services,
        DATE(c.created_at) AS created_at
    FROM service_categories c
    LEFT JOIN services s ON s.category_id = c.id
    GROUP BY c.id
    ORDER BY {$categoriesOrder}
")->fetchAll(PDO::FETCH_ASSOC);
$categories = search_rows($categories, ['name']);
[$categories, $pager] = paginate_array($categories);

include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";
?>

<!-- ===============================
     UI (EXACT SAME STRUCTURE)
================================ -->

<div class="container-fluid mt-4">
    <h3 class="mb-4">Service Categories</h3>

    <!-- Add New Category Button -->
    <div class="mb-3 text-end">
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addCategoryModal">
            + Add New Category
        </button>
    </div>

    <!-- Categories Table -->
    <div class="table-responsive">
        <table data-sort-default="-created" data-search-param="q" class="table table-bordered table-hover align-middle">
            <thead class="table-light">
                <tr>
                    <th data-sort-key="name">Category Name</th>
                    <th data-sort-key="services">Number of Services</th>
                    <th data-sort-key="created">Date Created</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($categories): foreach ($categories as $c): ?>
                    <tr>
                        <td><?= htmlspecialchars($c['name']) ?></td>
                        <td><?= $c['total_services'] ?></td>
                        <td><?= $c['created_at'] ?></td>
                        <td>
                            <button
                                class="btn btn-sm btn-warning"
                                onclick="openEditModal(<?= $c['id'] ?>,'<?= htmlspecialchars($c['name'], ENT_QUOTES) ?>')">
                                Edit
                            </button>
                            <button
                                class="btn btn-sm btn-danger"
                                onclick="deleteCategory(<?= $c['id'] ?>)">
                                Delete
                            </button>
                        </td>
                    </tr>
                <?php endforeach; else: ?>
                    <tr>
                        <td colspan="4" class="text-center text-muted">
                            No categories found
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

<?= pagination_links($pager) ?>
</div>

<!-- ===============================
     ADD MODAL
================================ -->
<div class="modal fade" id="addCategoryModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title">Add New Category</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Category Name</label>
                    <input type="text" id="addCategoryName" class="form-control"
                           placeholder="Enter category name">
                </div>
                <button class="btn btn-primary" onclick="addCategory()">
                    Save Category
                </button>
            </div>

        </div>
    </div>
</div>

<!-- ===============================
     EDIT MODAL
================================ -->
<div class="modal fade" id="editCategoryModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title">Edit Category</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <input type="hidden" id="editCategoryId">
                <div class="mb-3">
                    <label class="form-label">Category Name</label>
                    <input type="text" id="editCategoryName" class="form-control">
                </div>
                <button class="btn btn-primary" onclick="updateCategory()">
                    Update Category
                </button>
            </div>

        </div>
    </div>
</div>

<!-- ===============================
     JAVASCRIPT
================================ -->
<script>
function addCategory() {
    const name = document.getElementById('addCategoryName').value.trim();
    if (!name) return alert('Enter category name');

    fetch('', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action:'add', name})
    })
    .then(r => r.json())
    .then(d => d.success ? location.reload() : alert('Failed'));
}

function openEditModal(id, name) {
    document.getElementById('editCategoryId').value = id;
    document.getElementById('editCategoryName').value = name;
    new bootstrap.Modal(document.getElementById('editCategoryModal')).show();
}

function updateCategory() {
    const id = document.getElementById('editCategoryId').value;
    const name = document.getElementById('editCategoryName').value.trim();
    if (!name) return alert('Enter category name');

    fetch('', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action:'edit', id, name})
    })
    .then(r => r.json())
    .then(d => d.success ? location.reload() : alert('Failed'));
}

function deleteCategory(id) {
    if (!confirm('Delete this category?')) return;

    fetch('', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: new URLSearchParams({action:'delete', id})
    })
    .then(r => r.json())
    .then(d => d.success ? location.reload() : alert('Failed'));
}
</script>

<?php include "../../includes/footer.php"; ?>
