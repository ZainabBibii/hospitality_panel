<?php
$page_title = "Facilities / Features Management";

require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

/* ===============================
   AJAX HANDLERS
================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');

    if ($_POST['action'] === 'add') {
        $name = trim($_POST['name'] ?? '');
        $status = ($_POST['status'] === 'active') ? 1 : 0;
        $categories = $_POST['categories'] ?? [];

        if ($name === '' || empty($categories)) {
            echo json_encode(['success' => false, 'message' => 'Name & category required']);
            exit;
        }

        $db->beginTransaction();

        // Insert facility
        $stmt = $db->prepare("
        INSERT INTO facilities (name, status, created_at)
        VALUES (?, ?, NOW())
    ");
        $stmt->execute([$name, $status]);
        $facilityId = $db->lastInsertId();

        // Get all services for selected categories
        $svcStmt = $db->prepare("
        SELECT id FROM services
        WHERE category_id = ?
    ");

        $link = $db->prepare("
        INSERT IGNORE INTO service_facilities (service_id, facility_id)
        VALUES (?, ?)
    ");

        foreach ($categories as $catId) {
            $svcStmt->execute([$catId]);
            foreach ($svcStmt->fetchAll(PDO::FETCH_COLUMN) as $serviceId) {
                $link->execute([$serviceId, $facilityId]);
            }
        }

        $db->commit();

        echo json_encode(['success' => true]);
        exit;
    }


    if ($_POST['action'] === 'edit') {
        $id = (int) ($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $status = ($_POST['status'] === 'active') ? 1 : 0;
        $categories = $_POST['categories'] ?? [];

        if (!$id || $name === '' || empty($categories)) {
            echo json_encode(['success' => false]);
            exit;
        }

        $db->beginTransaction();

        // Update facility
        $db->prepare("
        UPDATE facilities
        SET name = ?, status = ?
        WHERE id = ?
    ")->execute([$name, $status, $id]);

        // Remove old links
        $db->prepare("
        DELETE FROM service_facilities WHERE facility_id = ?
    ")->execute([$id]);

        // Re-link via services
        $svcStmt = $db->prepare("
        SELECT id FROM services WHERE category_id = ?
    ");
        $link = $db->prepare("
        INSERT IGNORE INTO service_facilities (service_id, facility_id)
        VALUES (?, ?)
    ");

        foreach ($categories as $catId) {
            $svcStmt->execute([$catId]);
            foreach ($svcStmt->fetchAll(PDO::FETCH_COLUMN) as $serviceId) {
                $link->execute([$serviceId, $id]);
            }
        }

        $db->commit();

        echo json_encode(['success' => true]);
        exit;
    }


    /* DELETE (SAFE) */
    if ($_POST['action'] === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);

        // prevent delete if facility is used
        $chk = $db->prepare("SELECT COUNT(*) FROM service_facilities WHERE facility_id = ?");
        $chk->execute([$id]);

        if ($chk->fetchColumn() > 0) {
            echo json_encode([
                'success' => false,
                'message' => 'Facility is linked to services'
            ]);
            exit;
        }

        $stmt = $db->prepare("DELETE FROM facilities WHERE id = ?");
        $stmt->execute([$id]);

        echo json_encode(['success' => true]);
        exit;
    }
}

/* ===============================
   FETCH FACILITIES + CATEGORIES
================================ */
$facilities = $db->query("
    SELECT 
        f.id,
        f.name,
        f.status,
        GROUP_CONCAT(DISTINCT c.name ORDER BY c.name SEPARATOR ', ') AS categories
    FROM facilities f
    LEFT JOIN service_facilities sf ON sf.facility_id = f.id
    LEFT JOIN services s ON s.id = sf.service_id
    LEFT JOIN service_categories c ON c.id = s.category_id
    GROUP BY f.id
    ORDER BY f.name ASC
")->fetchAll(PDO::FETCH_ASSOC);

$facilityCategoryMap = $db->query("
    SELECT DISTINCT sf.facility_id, s.category_id
    FROM service_facilities sf
    JOIN services s ON s.id = sf.service_id
")->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_COLUMN);


$serviceCategories = $db->query("
    SELECT id, name
    FROM service_categories
    WHERE status = 1
    ORDER BY name ASC
")->fetchAll(PDO::FETCH_ASSOC);


include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";
?>

<!--begin::App Main-->
<div class="container-fluid mt-4">
    <h3 class="mb-4">Facilities / Features Management</h3>

    <div class="mb-3 text-end">
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addFacilityModal">
            + Add New Facility
        </button>
    </div>

    <div class="table-responsive">
        <table class="table table-bordered table-hover align-middle">
            <thead class="table-light">
                <tr>
                    <th>Facility Name</th>
                    <th>Category</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($facilities):
                    foreach ($facilities as $f): ?>
                        <tr>
                            <td><?= htmlspecialchars($f['name']) ?></td>
                            <td><?= htmlspecialchars($f['categories'] ?: '—') ?></td>
                            <td>
                                <?= $f['status']
                                    ? '<span class="badge bg-success">Active</span>'
                                    : '<span class="badge bg-secondary">Inactive</span>' ?>
                            </td>
                            <td>
                                <button class="btn btn-sm btn-warning" onclick="openEditModal(
                                <?= $f['id'] ?>,
                                '<?= htmlspecialchars($f['name'], ENT_QUOTES) ?>',
                                '<?= $f['status'] ? 'active' : 'inactive' ?>'
                            )">
                                    Edit
                                </button>
                                <button class="btn btn-sm btn-danger" onclick="deleteFacility(<?= $f['id'] ?>)">
                                    Delete
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; else: ?>
                    <tr>
                        <td colspan="4" class="text-center text-muted">
                            No facilities found
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="addFacilityModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add New Facility</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Facility Name</label>
                    <input type="text" id="facilityName" class="form-control">
                </div>

                <div class="mb-3">
                    <label class="form-label">Service Categories</label>
                    <select id="facilityCategories" class="form-select" required>
                        <?php foreach ($serviceCategories as $c): ?>
                            <option value="<?= (int) $c['id'] ?>">
                                <?= htmlspecialchars($c['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label">Status</label>
                    <select id="facilityStatus" class="form-select">
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>

                <button class="btn btn-primary" onclick="addFacility()">
                    Save Facility
                </button>
            </div>
        </div>
    </div>
</div>

<!-- EDIT MODAL -->
<div class="modal fade" id="editFacilityModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit Facility</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <input type="hidden" id="editFacilityId">

                <!-- Facility Name -->
                <div class="mb-3">
                    <label class="form-label">Facility Name</label>
                    <input type="text" id="editFacilityName" class="form-control">
                </div>

                <!-- ✅ Service Categories DROPDOWN -->
                <div class="mb-3">
                    <label class="form-label">Service Categories</label>
                    <select id="editFacilityCategories" class="form-select" required>
                        <?php foreach ($serviceCategories as $c): ?>
                            <option value="<?= (int) $c['id'] ?>">
                                <?= htmlspecialchars($c['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Status -->
                <div class="mb-3">
                    <label class="form-label">Status</label>
                    <select id="editFacilityStatus" class="form-select">
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>
                
                
                                <button class="btn btn-primary btn-sm btn-warning" onclick="openEditModal(
                    <?= $f['id'] ?>,
                    '<?= htmlspecialchars($f['name'], ENT_QUOTES) ?>',
                    '<?= $f['status'] ? 'active' : 'inactive' ?>',
                    <?= json_encode($facilityCategoryMap[$f['id']] ?? []) ?>
                )">
                                    Edit
                                </button>
            </div>
        </div>
    </div>
</div>


<script>
    function addFacility() {
        fetch('', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({
                action: 'add',
                name: facilityName.value,
                status: facilityStatus.value,
                categories: [...facilityCategories.selectedOptions].map(o => o.value)
            })
        })
            .then(r => r.json())
            .then(d => {
                if (d.success) {
                    const modalEl = document.getElementById('addFacilityModal');
                    const modal = bootstrap.Modal.getInstance(modalEl);
                    if (modal) modal.hide();

                    // wait for modal animation to finish
                    setTimeout(() => location.reload(), 300);
                } else {
                    alert(d.message);
                }
            });
    }



    function openEditModal(id, name, status, categories = []) {
        editFacilityId.value = id;
        editFacilityName.value = name;
        editFacilityStatus.value = status;

        // Clear previous selection
        [...editFacilityCategories.options].forEach(o => o.selected = false);

        // Pre-select existing categories
        categories.forEach(catId => {
            const opt = [...editFacilityCategories.options]
                .find(o => o.value == catId);
            if (opt) opt.selected = true;
        });

        new bootstrap.Modal(document.getElementById('editFacilityModal')).show();
    }



    function updateFacility() {
        fetch('', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({
                action: 'edit',
                id: editFacilityId.value,
                name: editFacilityName.value,
                status: editFacilityStatus.value,
                categories: [...editFacilityCategories.selectedOptions].map(o => o.value)
            })
        })
            .then(r => r.json())
            .then(d => {
                if (d.success) {
                    const modalEl = document.getElementById('editFacilityModal');
                    const modal = bootstrap.Modal.getInstance(modalEl);
                    if (modal) modal.hide();

                    setTimeout(() => location.reload(), 300);
                } else {
                    alert('Update failed');
                }
            });
    }



    function deleteFacility(id) {
        if (!confirm('Delete this facility?')) return;
        fetch('', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({ action: 'delete', id })
        }).then(r => r.json()).then(d => {
            if (d.success) location.reload();
            else alert(d.message);
        });
    }
</script>

<?php include "../../includes/footer.php"; ?>