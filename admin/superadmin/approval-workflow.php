<?php
$page_title = "Approval Workflow";

require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";

/* ===============================
   HELPERS
================================ */
function e($v): string
{
    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
}

/* ===============================
   PAGINATION CONFIG
================================ */
$perPage = 5;
$page = max(1, (int) ($_GET['page'] ?? 1));
$offset = ($page - 1) * $perPage;

$ownerId = $_GET['owner_id'] ?? null;

/* ===============================
   TOTAL COUNT (FOR STATS + PAGES)
================================ */
$countSql = "SELECT COUNT(*) FROM services sv";
$countStmt = $db->prepare($countSql);
$countStmt->execute();
$totalServices = (int) $countStmt->fetchColumn();

$totalPages = (int) ceil($totalServices / $perPage);

/* ===============================
   FETCH SERVICES (PAGINATED)
================================ */
$params = [];
$sql = "
    SELECT 
        sv.id AS service_id,
        sv.business_name AS service_name,
        sv.description,
        sv.status AS service_status,
        sv.rating,
        u.full_name AS owner_name,
        sv.company_logo,
        s.name AS state_name,
        l.name AS lga_name,
        cat.name AS category_name,
        GROUP_CONCAT(DISTINCT f.name SEPARATOR ', ') AS facilities
    FROM services sv
    LEFT JOIN users u ON u.id = sv.owner_id
    LEFT JOIN states s ON s.id = sv.state_id
    LEFT JOIN lgas l ON l.id = sv.lga_id
    LEFT JOIN service_categories cat ON cat.id = sv.category_id
    LEFT JOIN service_facilities sf ON sf.service_id = sv.id
    LEFT JOIN facilities f ON f.id = sf.facility_id
    GROUP BY sv.id
    ORDER BY sv.created_at DESC
    LIMIT :limit OFFSET :offset
";

$stmt = $db->prepare($sql);
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();

$services = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ===============================
   STATUS STATS (GLOBAL)
================================ */
$stats = $db->query("
    SELECT 
        SUM(status='approved') AS approved,
        SUM(status='pending') AS pending,
        SUM(status='rejected') AS rejected
    FROM services
")->fetch(PDO::FETCH_ASSOC);
?>


<style>
    .table-wrapper {
        background: white;
        border-radius: 12px;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        padding: 20px;
    }

    .action-btn {
        border: none;
        background: none;
        font-size: 1.2rem;
        cursor: pointer;
    }

    .action-btn.text-danger:hover {
        color: #a71d2a;
    }

    .action-btn.text-primary:hover {
        color: #0b5ed7;
    }

    .stats-card {
        text-align: center;
        padding: 20px;
        border-radius: 12px;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        margin-bottom: 20px;
        background: white;
    }

    .stats-card .stats-icon {
        font-size: 2.5rem;
        margin-bottom: 15px;
        opacity: 0.8;
    }

    .stats-card .stats-value {
        font-size: 2rem;
        font-weight: 700;
        margin-bottom: 5px;
    }

    .stats-card .stats-label {
        color: #6c757d;
        font-size: 0.9rem;
    }

    .company-logo {
        width: 50px;
        height: 50px;
        border-radius: 8px;
        object-fit: cover;
        border: 2px solid #dee2e6;
    }

    .pagination-container {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-top: 20px;
    }

    .page-info {
        color: #6c757d;
        font-size: 0.9rem;
    }

    .business-info {
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .business-details {
        line-height: 1.4;
    }
</style>


<div class="app-main">
    <div class="container my-5">

        <h2 class="fw-bold mb-4">Service Approval Workflow</h2>

        <!-- STATS CARDS -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="stats-card">
                    <div class="stats-icon text-primary">
                        <i class="bi bi-collection"></i>
                    </div>
                    <h4><?= $totalServices ?></h4>
                    <small>Total Services</small>
                </div>
            </div>

            <div class="col-md-3">
                <div class="stats-card">
                    <div class="stats-icon text-success">
                        <i class="bi bi-check-circle"></i>
                    </div>
                    <h4><?= (int) $stats['approved'] ?></h4>
                    <small>Approved</small>
                </div>
            </div>

            <div class="col-md-3">
                <div class="stats-card">
                    <div class="stats-icon text-warning">
                        <i class="bi bi-clock"></i>
                    </div>
                    <h4><?= (int) $stats['pending'] ?></h4>
                    <small>Pending</small>
                </div>
            </div>

            <div class="col-md-3">
                <div class="stats-card">
                    <div class="stats-icon text-danger">
                        <i class="bi bi-x-circle"></i>
                    </div>
                    <h4><?= (int) $stats['rejected'] ?></h4>
                    <small>Rejected</small>
                </div>
            </div>
        </div>

        <!-- TABLE -->
        <div class="table-responsive">
            <table class="table table-bordered align-middle">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>Service</th>
                        <th>Category</th>
                        <th>Facilities</th>
                        <th>Images</th>
                        <th>Rating</th>
                        <th>Status</th>
                        <th>Owner</th>
                        <th>Location</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>

                    <?php if ($services):
                        foreach ($services as $i => $s): ?>
                            <tr>
                                <td><?= $offset + $i + 1 ?></td>

                                <td>
                                    <strong><?= e($s['service_name']) ?></strong><br>
                                    <small><?= e($s['description']) ?></small>
                                </td>

                                <td><?= e($s['category_name'] ?: 'N/A') ?></td>
                                <td><?= e($s['facilities'] ?: 'N/A') ?></td>

                                <td>
                                    <?php
                                    $imgs = $db->prepare("SELECT image_path FROM service_images WHERE service_id=? ORDER BY sort_order");
                                    $imgs->execute([$s['service_id']]);
                                    foreach ($imgs->fetchAll(PDO::FETCH_COLUMN) as $img):
                                        ?>
                                        <img src="<?= e($img) ?>" width="45" height="45" style="border-radius:4px;margin:2px">
                                    <?php endforeach; ?>
                                </td>

                                <td class="flex">
                                    <?php for ($r = 1; $r <= 5; $r++): ?>
                                        <i
                                            class="fa fa-star <?= $r <= (int) $s['rating'] ? 'text-warning' : 'text-secondary' ?>"></i>
                                    <?php endfor; ?>
                                </td>

                                <td>
                                    <span
                                        class="badge <?= $s['service_status'] == 'approved' ? 'bg-success' : ($s['service_status'] == 'pending' ? 'bg-warning' : 'bg-danger') ?>">
                                        <?= ucfirst(e($s['service_status'])) ?>
                                    </span>
                                </td>

                                <td>
                                    <strong><?= e($s['owner_name'] ?: 'N/A') ?></strong><br>
                                    <img src="<?= e($s['company_logo'] ?: '/assets/img/default-company.png') ?>" width="45"
                                        style="border-radius:4px">
                                </td>

                                <td>
                                    <?= e($s['state_name'] ?: 'N/A') ?><br>
                                    <small><?= e($s['lga_name'] ?: '') ?></small>
                                </td>

                                <td>
                                    <button class="btn btn-sm btn-primary openApprovalModal" data-id="<?= $s['service_id'] ?>"
                                        data-status="<?= e($s['service_status']) ?>">
                                        Set Status
                                    </button>
                                </td>

                            </tr>
                        <?php endforeach; else: ?>
                        <tr>
                            <td colspan="10" class="text-center">No services found</td>
                        </tr>
                    <?php endif; ?>

                </tbody>
            </table>
        </div>

        <!-- PAGINATION -->
        <nav>
            <ul class="pagination justify-content-center mt-4">
                <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                    <li class="page-item <?= $p == $page ? 'active' : '' ?>">
                        <a class="page-link" href="?page=<?= $p ?>"><?= $p ?></a>
                    </li>
                <?php endfor; ?>
            </ul>
        </nav>

    </div>
</div>

<!-- APPROVAL MODAL -->
<div class="modal fade" id="approvalModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title">Set Service Status</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <input type="hidden" id="modalServiceId">

                <label class="form-label">Status</label>
                <select id="modalServiceStatus" class="form-select">
                    <option value="approved">Approved</option>
                    <option value="pending">Pending</option>
                    <option value="rejected">Rejected</option>
                </select>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-success" id="saveStatusBtn">
                    Save Status
                </button>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    Cancel
                </button>
            </div>

        </div>
    </div>
</div>


<script>
    const approvalModalEl = document.getElementById('approvalModal');
    const approvalModal = new bootstrap.Modal(approvalModalEl);

    const modalServiceId = document.getElementById('modalServiceId');
    const modalServiceStatus = document.getElementById('modalServiceStatus');
    const saveBtn = document.getElementById('saveStatusBtn');

    let activeButton = null;

    /* OPEN MODAL */
    document.querySelectorAll('.openApprovalModal').forEach(btn => {
        btn.addEventListener('click', () => {
            activeButton = btn;

            modalServiceId.value = btn.dataset.id;
            modalServiceStatus.value = btn.dataset.status;

            approvalModal.show();
        });
    });

    /* SAVE STATUS */
    saveBtn.addEventListener('click', () => {
        const serviceId = modalServiceId.value;
        const status = modalServiceStatus.value;

        saveBtn.disabled = true;
        saveBtn.textContent = 'Saving...';

        fetch('service-actions.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({
                action: 'set_status',
                service_id: serviceId,
                status: status
            })
        })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    location.reload(); // safest (stats + pagination stay correct)
                } else {
                    alert(data.error || 'Update failed');
                }
            })
            .catch(() => {
                alert('Request failed');
            })
            .finally(() => {
                saveBtn.disabled = false;
                saveBtn.textContent = 'Save Status';
            });
    });
</script>


<?php include "../../includes/footer.php"; ?>