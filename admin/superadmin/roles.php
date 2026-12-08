<?php
$page_title = "Rating | Role Management";
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

/* ===============================
   HANDLE POST ACTIONS
================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    /* CREATE ROLE */
    if (isset($_POST['create_role'])) {
        try {
            $db->beginTransaction();

            $stmt = $db->prepare("
                INSERT INTO roles (name, role_key, description, is_active)
                VALUES (?, ?, ?, ?)
            ");
            $stmt->execute([
                trim($_POST['name'] ?? ''),
                trim($_POST['role_key'] ?? ''),
                trim($_POST['description'] ?? ''),
                isset($_POST['is_active']) ? 1 : 0
            ]);

            $role_id = $db->lastInsertId();

            if (!empty($_POST['permissions'])) {
                $rp = $db->prepare("
                    INSERT INTO role_permissions (role_id, permission_id)
                    VALUES (?, ?)
                ");
                foreach ($_POST['permissions'] as $pid) {
                    $rp->execute([$role_id, $pid]);
                }
            }

            $db->commit();
            header("Location: roles.php?active_role={$role_id}");
            exit;
        } catch (Exception $e) {
            $db->rollBack();
            die("Error creating role: " . $e->getMessage());
        }
    }

    /* UPDATE ROLE */
    if (isset($_POST['update_role'])) {
        try {
            $db->beginTransaction();

            $stmt = $db->prepare("
                UPDATE roles
                SET name=?, role_key=?, description=?, is_active=?
                WHERE id=?
            ");
            $stmt->execute([
                trim($_POST['name'] ?? ''),
                trim($_POST['role_key'] ?? ''),
                trim($_POST['description'] ?? ''),
                isset($_POST['is_active']) ? 1 : 0,
                $_POST['role_id']
            ]);

            $db->prepare("DELETE FROM role_permissions WHERE role_id=?")
                ->execute([$_POST['role_id']]);

            if (!empty($_POST['permissions'])) {
                $rp = $db->prepare("
                    INSERT INTO role_permissions (role_id, permission_id)
                    VALUES (?, ?)
                ");
                foreach ($_POST['permissions'] as $pid) {
                    $rp->execute([$_POST['role_id'], $pid]);
                }
            }

            $db->commit();
            header("Location: roles.php?active_role={$_POST['role_id']}");
            exit;
        } catch (Exception $e) {
            $db->rollBack();
            die("Error updating role: " . $e->getMessage());
        }
    }

    /* DELETE ROLE */
    if (isset($_POST['delete_role'])) {
        try {
            $db->beginTransaction();
            $db->prepare("DELETE FROM role_permissions WHERE role_id=?")
                ->execute([$_POST['role_id']]);
            $db->prepare("DELETE FROM roles WHERE id=?")
                ->execute([$_POST['role_id']]);
            $db->commit();
            header("Location: roles.php");
            exit;
        } catch (Exception $e) {
            $db->rollBack();
            die("Error deleting role: " . $e->getMessage());
        }
    }
}

/* ===============================
   FETCH DATA
================================ */
$roles = $db->query("
    SELECT r.*,
    (SELECT COUNT(*) FROM users u WHERE u.role = r.id) AS users_count,
    (SELECT COUNT(*) FROM role_permissions rp WHERE rp.role_id = r.id) AS perms_count
    FROM roles r
    ORDER BY r.name
")->fetchAll(PDO::FETCH_ASSOC);

$permissions = $db->query("
    SELECT * FROM permissions_catalog
    ORDER BY category, perm_name
")->fetchAll(PDO::FETCH_ASSOC);

$perms_by_category = [];
foreach ($permissions as $p) {
    $perms_by_category[$p['category']][] = $p;
}

$active_role = null;
$active_permissions = [];

if (!empty($_GET['active_role'])) {
    $roleId = filter_var($_GET['active_role'], FILTER_VALIDATE_INT);
    if ($roleId) {
        $stmt = $db->prepare("SELECT * FROM roles WHERE id=?");
        $stmt->execute([$roleId]);
        $active_role = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($active_role) {
            $stmt = $db->prepare("SELECT permission_id FROM role_permissions WHERE role_id=?");
            $stmt->execute([$active_role['id']]);
            $active_permissions = array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'permission_id');
        }
    }
}

include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";
?>
    <style>
        body {
            background-color: #f8f9fa;
        }
        
        .app-content-header {
            background: linear-gradient(135deg, #1173d4 0%, #0d5cb6 100%);
            color: white;
            padding: 1.5rem 0;
            margin-bottom: 1.5rem;
        }
        
        .app-content-header h3 {
            font-weight: 600;
            margin: 0;
        }
        
        .card {
            border-radius: 12px;
            box-shadow: 0 2px 12px rgba(0, 0, 0, 0.08);
            border: 1px solid #e9ecef;
            margin-bottom: 1.5rem;
        }
        
        .card-header {
            background-color: #fff;
            border-bottom: 1px solid #e9ecef;
            padding: 1.25rem 1.5rem;
            border-radius: 12px 12px 0 0 !important;
        }
        
        .card-header h5 {
            font-weight: 600;
            color: #2c3e50;
            margin: 0;
        }
        
        .form-label {
            font-weight: 500;
            color: #2c3e50;
            margin-bottom: 0.5rem;
        }
        
        .form-control, .form-select {
            border-radius: 6px;
            padding: 0.5rem 0.75rem;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: #1173d4;
            box-shadow: 0 0 0 0.2rem rgba(17, 115, 212, 0.25);
        }
        
        .btn {
            border-radius: 6px;
            font-weight: 500;
            padding: 0.5rem 1rem;
        }
        
        .btn-primary {
            background-color: #1173d4;
            border-color: #1173d4;
        }
        
        .btn-primary:hover {
            background-color: #0d5cb6;
            border-color: #0d5cb6;
        }
        
        .permissions-section {
            margin-bottom: 2rem;
        }
        
        .permissions-section h6 {
            font-weight: 600;
            color: #2c3e50;
            margin-bottom: 1rem;
            padding-bottom: 0.5rem;
            border-bottom: 1px solid #e9ecef;
        }
        
        .permission-category {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 1rem;
            margin-bottom: 1rem;
        }
        
        .permission-category h6 {
            font-weight: 600;
            color: #2c3e50;
            margin-bottom: 0.75rem;
        }
        
        .permission-item {
            display: flex;
            align-items: center;
            padding: 0.5rem 0;
            border-bottom: 1px solid #e9ecef;
        }
        
        .permission-item:last-child {
            border-bottom: none;
        }
        
        .permission-name {
            flex: 1;
            font-weight: 500;
            color: #2c3e50;
        }
        
        .permission-description {
            font-size: 0.875rem;
            color: #6c757d;
            margin-left: 1rem;
        }
        
        .form-check-input:checked {
            background-color: #1173d4;
            border-color: #1173d4;
        }
        
        .form-check-input:focus {
            border-color: #1173d4;
            box-shadow: 0 0 0 0.2rem rgba(17, 115, 212, 0.25);
        }
        
        .role-badge {
            display: inline-flex;
            align-items: center;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 500;
            margin-right: 0.5rem;
            margin-bottom: 0.5rem;
        }
        
        .badge-admin {
            background-color: #e3f2fd;
            color: #1173d4;
        }
        
        .badge-manager {
            background-color: #e8f5e9;
            color: #2e7d32;
        }
        
        .badge-agent {
            background-color: #fff3e0;
            color: #ef6c00;
        }
        
        .badge-viewer {
            background-color: #f3e5f5;
            color: #7b1fa2;
        }

        .badge-owner {
            background-color: #212529;
            color: #e7f1ff;
        }
        
        .settings-saved-alert {
            display: none;
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 1050;
            min-width: 300px;
        }
        
        .table th {
            font-weight: 600;
            color: #2c3e50;
            background-color: #f8f9fa;
        }
        
        .action-buttons .btn {
            padding: 0.25rem 0.5rem;
            margin-right: 0.25rem;
        }
    </style>
<!-- ===============================
     MAIN CONTENT
================================ -->
<main class="app-main">
    <div class="app-content-header">
        <div class="container-fluid">
            <div class="row">
                <div class="col-sm-6">
                    <h3 class="mb-0">Role Management</h3>
                    <p class="mb-0 opacity-75">Create and manage user roles and permissions</p>
                </div>
                <div class="col-sm-6 text-sm-end">
                    <button class="btn btn-light" data-bs-toggle="modal" data-bs-target="#createRoleModal">
                        <i class="bi bi-plus-circle me-1"></i> Create New Role
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="app-content">
        <div class="container-fluid">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">Existing Roles</h5>
                </div>
                <div class="card-body">

<div class="table-responsive">
<table class="table table-hover">
<thead>
<tr>
    <th>Role Name</th>
    <th>Description</th>
    <th>Users</th>
    <th>Permissions</th>
    <th>Status</th>
    <th>Actions</th>
</tr>
</thead>

<tbody>
<?php 
$role_badges = [
    'Super Admin' => 'badge-admin',
    'State Admin' => 'badge-manager',
    'Agent'       => 'badge-agent',
    'Owner'       => 'badge-owner',
    'User'        => 'badge-viewer',
];

foreach ($roles as $r): 
$badge_class = $role_badges[$r['name']] ?? 'badge-secondary';
?>

<tr>
<td>
    <div class="d-flex align-items-center">
        <span class="role-badge <?= $badge_class ?>">
            <?= htmlspecialchars($r['name'] ?? '') ?>
        </span>
    </div>
</td>

<td><?= htmlspecialchars($r['description'] ?? '') ?></td>

<td><?= $r['users_count'] ?></td>

<td><?= $r['perms_count'] ?></td>

<td>
<span class="badge <?= $r['is_active'] ? 'bg-success' : 'bg-secondary' ?>">
    <?= $r['is_active'] ? 'Active' : 'Inactive' ?>
</span>
</td>

<td class="action-buttons">

<form method="post" class="d-inline">
<input type="hidden" name="role_id" value="<?= $r['id'] ?>">

<button name="delete_role"
class="btn btn-sm btn-outline-danger"
onclick="return confirm('Delete role?')">

<i class="bi bi-trash"></i>
</button>

</form>

<a href="?active_role=<?= $r['id'] ?>" class="btn btn-sm btn-outline-primary">
<i class="bi bi-pencil"></i>
</a>

</td>

</tr>

<?php endforeach; ?>
</tbody>

</table>
</div>

</div>
            </div>
        </div>
    </div>
</main>

<!-- ===============================
     CREATE ROLE MODAL
================================ -->
<div class="modal fade" id="createRoleModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="post">
                <div class="modal-header">
                    <h5>Create Role</h5>
                    <button class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="create_role">
                    <div class="mb-3">
                        <label class="form-label">Role Name</label>
                        <input class="form-control" name="name" placeholder="Enter role name"  required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Role Key</label>
                        <input class="form-control" name="role_key" placeholder="e.g., state_manager" required>
                                    <div class="form-text">Unique identifier for the role (lowercase, underscores)</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea class="form-control" name="description"  placeholder="Describe the role's purpose and responsibilities"></textarea>
                    </div>
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" name="is_active" checked>
                        <label class="form-check-label">Active</label>
                    </div>
                    <?php foreach ($perms_by_category as $cat => $plist): ?>
                        <div class="permission-category">
                            <h6><?= htmlspecialchars($cat) ?></h6>
                            <?php foreach ($plist as $p): ?>
                                <div class="permission-item">
                                    <div class="permission-name"><?= htmlspecialchars($p['perm_name']) ?></div>
                                    <div class="permission-description"><?= htmlspecialchars($p['description']) ?></div>
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" name="permissions[]" value="<?= $p['id'] ?>">
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button class="btn btn-primary">Create Role</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php if ($active_role): ?>
<div class="modal fade" id="editRoleModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form method="post">
                <div class="modal-header">
                    <h5>Edit Role</h5>
                    <a href="roles.php" class="btn-close"></a>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="update_role">
                    <input type="hidden" name="role_id" value="<?= $active_role['id'] ?>">

                    <div class="mb-3">
                        <label class="form-label">Role Name</label>
                        <input class="form-control" name="name" placeholder="Enter role name"  required value="<?= htmlspecialchars($active_role['name'] ?? '') ?>">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Role Key</label>
                        <input class="form-control" name="role_key" value="<?= htmlspecialchars($active_role['role_key'] ?? '') ?>" placeholder="e.g., state_manager" required>
                                    <div class="form-text">Unique identifier for the role (lowercase, underscores)</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea class="form-control" name="description" placeholder="Describe the role's purpose and responsibilities"><?= htmlspecialchars($active_role['description'] ?? '') ?></textarea>
                    </div>

                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" name="is_active" <?= $active_role['is_active'] ? 'checked' : '' ?>>
                        <label class="form-check-label">Active</label>
                    </div>

                    <?php foreach ($perms_by_category as $cat => $plist): ?>
                        <div class="permission-category">
                            <h6><?= htmlspecialchars($cat ?? '') ?></h6>
                            <?php foreach ($plist as $p): ?>
                                <div class="permission-item">
                                    <div class="permission-name"><?= htmlspecialchars($p['perm_name'] ?? '') ?></div>
                                    <div class="permission-description"><?= htmlspecialchars($p['description'] ?? '') ?></div>
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" name="permissions[]" value="<?= $p['id'] ?>" <?= in_array($p['id'], $active_permissions) ? 'checked' : '' ?>>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="modal-footer">
                    <a href="roles.php" class="btn btn-secondary">Cancel</a>
                    <button class="btn btn-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const editModalEl = document.getElementById('editRoleModal');
    if (editModalEl) {
        const editModal = new bootstrap.Modal(editModalEl);
        editModal.show();
    }
});
</script>
<?php endif; ?>


<?php include "../../includes/footer.php"; ?>
