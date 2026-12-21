<?php
$page_title = "LGAs | Role Management";

require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";

/* ===============================
   GET STATE ID
================================ */
$state_id = $_GET['state'] ?? null;
if (!$state_id) {
    header("Location: lgas.php");
    exit;
}

/* ===============================
   FETCH STATE INFO
================================ */
$state = $db->prepare("SELECT * FROM states WHERE id = :id LIMIT 1");
$state->execute(['id' => $state_id]);
$state = $state->fetch(PDO::FETCH_ASSOC);

if (!$state) {
    echo "<h3 class='text-center mt-5'>State not found.</h3>";
    exit;
}

/* ===============================
   FETCH LGAs FOR STATE
   State inactive => LGAs inactive
================================ */
$lgas = $db->prepare("
    SELECT 
        l.id, l.name, 
        CASE WHEN :state_status = 0 THEN 0 ELSE l.status END AS status,
        (SELECT COUNT(*) FROM services WHERE lga_id = l.id) AS total_services,
        (SELECT COUNT(*) FROM users WHERE lga_id = l.id AND role=3) AS total_agents,
        (SELECT COUNT(*) FROM users WHERE lga_id = l.id) AS total_users,
        (SELECT COALESCE(SUM(revenue),0) FROM lga_revenue WHERE lga_id = l.id) AS revenue
    FROM lgas l
    WHERE l.state_id = :state_id
    ORDER BY l.name ASC
");
$lgas->execute([
    'state_id' => $state_id,
    'state_status' => $state['status']
]);
$lgas = $lgas->fetchAll(PDO::FETCH_ASSOC);

/* ===============================
   CALCULATE STATS
================================ */
$totalLGAs = count($lgas);
$activeLGAs = count(array_filter($lgas, fn($l) => $l['status'] == 1));
$totalAgents = array_sum(array_column($lgas, 'total_agents'));
$totalRevenue = array_sum(array_column($lgas, 'revenue'));

/* ===============================
   FETCH ALL STATES (for dropdown)
================================ */
$allStates = $db->query("SELECT * FROM states ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
?>
<style>
    :root {
        --primary-color: #007bff;
        --secondary-color: #6c757d;
        --success-color: #28a745;
        --danger-color: #dc3545;
        --warning-color: #ffc107;
        --info-color: #17a2b8;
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
        color: var(--secondary-color);
        font-size: 0.9rem;
    }

    .search-box {
        position: relative;
        max-width: 300px;
    }

    .search-box .form-control {
        padding-left: 40px;
    }

    .search-box i {
        position: absolute;
        left: 15px;
        top: 50%;
        transform: translateY(-50%);
        color: var(--secondary-color);
    }

    .table-wrapper {
        background: white;
        border-radius: 12px;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        padding: 20px;
        margin-bottom: 30px;
    }

    .action-btn {
        border: none;
        background: none;
        font-size: 1.2rem;
        cursor: pointer;
        padding: 5px;
        border-radius: 4px;
        transition: all 0.2s;
    }

    .action-btn.text-danger:hover {
        background-color: rgba(220, 53, 69, 0.1);
    }

    .action-btn.text-primary:hover {
        background-color: rgba(0, 123, 255, 0.1);
    }

    .action-btn.text-success:hover {
        background-color: rgba(40, 167, 69, 0.1);
    }

    .badge-status {
        padding: 6px 12px;
        border-radius: 20px;
        font-size: 0.875rem;
        font-weight: 500;
    }

    .badge-active {
        background-color: rgba(40, 167, 69, 0.1);
        color: #28a745;
    }

    .badge-inactive {
        background-color: rgba(108, 117, 125, 0.1);
        color: #6c757d;
    }

    .empty-state {
        text-align: center;
        padding: 40px 20px;
    }

    .empty-state i {
        font-size: 4rem;
        color: #dee2e6;
        margin-bottom: 20px;
    }

    .empty-state p {
        color: #6c757d;
        font-size: 1.1rem;
    }

    .pagination-sm .page-link {
        font-size: 0.875rem;
        padding: 0.25rem 0.5rem;
    }

    .revenue-cell {
        font-weight: 600;
        color: #28a745;
    }

    .table th {
        border-top: none;
        font-weight: 600;
        color: var(--secondary-color);
        background-color: rgba(0, 0, 0, 0.02);
    }

    .table-responsive {
        border-radius: 8px;
        overflow: hidden;
    }
</style>

<main class="app-main">
    <div class="container py-5">
        <!-- Page Header -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2 class="fw-bold mb-1">LGAs in <?= htmlspecialchars($state['name']) ?></h2>
                <p class="text-muted mb-0">Manage Local Government Areas in <?= htmlspecialchars($state['name']) ?></p>
            </div>
            <div class="d-flex gap-2">
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#lgaModal" id="addLgaBtn">
                    <i class="bi bi-plus-circle me-1"></i> Add LGA
                </button>
                <a href="lgas-export.php?state=<?= $state['id'] ?>" class="btn btn-success">
                    <i class="bi bi-file-earmark-excel"></i> Export LGAs
                </a>
                <a href="lgas.php" class="btn btn-secondary">
                    <i class="bi bi-arrow-left me-1"></i> Back to States
                </a>
            </div>
        </div>

        <!-- Filters and Search -->
        <div class="row mb-4">
            <div class="col-md-6">
                <div class="search-box">
                    <i class="bi bi-search"></i>
                    <input type="text" class="form-control" id="searchInput" placeholder="Search LGAs...">
                </div>
            </div>
            <div class="col-md-6 text-md-end">
                <div class="btn-group">
                    <button class="btn btn-outline-secondary" id="filterBtn" data-bs-toggle="dropdown">
                        <i class="bi bi-funnel me-2"></i> Filter
                    </button>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item filter-option" href="#" data-filter="all">All LGAs</a></li>
                        <li><a class="dropdown-item filter-option" href="#" data-filter="active">Active Only</a></li>
                        <li><a class="dropdown-item filter-option" href="#" data-filter="inactive">Inactive Only</a>
                        </li>
                        <li>
                            <hr class="dropdown-divider">
                        </li>
                        <li><a class="dropdown-item filter-option" href="#" data-filter="high-revenue">High Revenue</a>
                        </li>
                        <li><a class="dropdown-item filter-option" href="#" data-filter="low-revenue">Low Revenue</a>
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- Stats Cards -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="stats-card">
                    <div class="stats-icon text-primary"><i class="bi bi-building"></i></div>
                    <div class="stats-value"><?= $totalLGAs ?></div>
                    <div class="stats-label">Total LGAs</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-card">
                    <div class="stats-icon text-success"><i class="bi bi-check-circle"></i></div>
                    <div class="stats-value"><?= $activeLGAs ?></div>
                    <div class="stats-label">Active LGAs</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-card">
                    <div class="stats-icon text-warning"><i class="bi bi-people"></i></div>
                    <div class="stats-value"><?= number_format($totalAgents) ?></div>
                    <div class="stats-label">Total Agents</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-card">
                    <div class="stats-icon text-info"><i class="bi bi-cash-coin"></i></div>
                    <div class="stats-value">₦<?= number_format($totalRevenue) ?></div>
                    <div class="stats-label">Total Revenue</div>
                </div>
            </div>
        </div>

        <!-- Table -->
        <div class="table-wrapper">
            <div class="table-responsive">
                <table class="table table-hover align-middle" id="lgasTable" data-paginate="10">
                    <thead class="table-light">
                        <tr>
                            <th>LGA</th>
                            <th>Total Services</th>
                            <th>Total Agents</th>
                            <th>Total Users</th>
                            <th>Revenue (₦)</th>
                            <th>Status</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="lgasTableBody">
                        <?php foreach ($lgas as $lga): ?>
                            <tr data-id="<?= $lga['id'] ?? '' ?>" data-name="<?= htmlspecialchars($lga['name'] ?? '') ?>"
                                data-status="<?= $lga['status'] ?? 0 ?>" data-state="<?= $lga['state_id'] ?? '' ?>">

                                <td><?= htmlspecialchars($lga['name']) ?></td>
                                <td><?= $lga['total_services'] ?></td>
                                <td><?= $lga['total_agents'] ?></td>
                                <td><?= number_format($lga['total_users']) ?></td>
                                <td>₦<?= number_format($lga['revenue']) ?></td>
                                <td>
                                    <span class="badge-status <?= $lga['status'] ? 'badge-active' : 'badge-inactive' ?>">
                                        <?= $lga['status'] ? 'Active' : 'Inactive' ?>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <button class="btn btn-sm btn-primary editLgaBtn"><i class="bi bi-pencil"></i></button>
                                    <button class="btn btn-sm btn-danger deleteLgaBtn"><i class="bi bi-trash"></i></button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</main>
<!-- Add/Edit LGA Modal -->
<div class="modal fade" id="lgaModal" tabindex="-1" aria-labelledby="lgaModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="lgaForm" method="POST">
                <div class="modal-header">
                    <h5 class="modal-title" id="lgaModalLabel">Add / Edit LGA</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="id" id="lgaId" value="">
                    <div class="mb-3">
                        <label class="form-label">LGA Name</label>
                        <input type="text" class="form-control" name="name" id="lgaName" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">State</label>
                        <select name="state_id" id="lgaState" class="form-select" required>
                            <?php foreach ($allStates as $st): ?>
                                <option value="<?= $st['id'] ?>" <?= $st['id'] == $state_id ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($st['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" id="lgaStatus" class="form-select">
                            <option value="1">Active</option>
                            <option value="0">Inactive</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="lgaSubmitBtn">Save</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const lgaModal = new bootstrap.Modal(document.getElementById('lgaModal'));
        const lgaForm = document.getElementById('lgaForm');
        const lgaIdInput = document.getElementById('lgaId');
        const lgaNameInput = document.getElementById('lgaName');
        const lgaStateInput = document.getElementById('lgaState');
        const lgaStatusInput = document.getElementById('lgaStatus');

        // Add LGA button
        document.getElementById('addLgaBtn').addEventListener('click', () => {
            lgaForm.reset();
            lgaIdInput.value = '';
            lgaModal.show();
        });

        // Edit LGA buttons
        document.querySelectorAll('.editLgaBtn').forEach(btn => {
            btn.addEventListener('click', e => {
                const tr = e.target.closest('tr');
                lgaIdInput.value = tr.dataset.id;
                lgaNameInput.value = tr.dataset.name;
                lgaStateInput.value = tr.dataset.state;
                lgaStatusInput.value = tr.dataset.status;
                lgaModal.show();
            });
        });

        // Submit form via AJAX
        lgaForm.addEventListener('submit', e => {
            e.preventDefault();
            const formData = new FormData(lgaForm);
            fetch('lga-crud.php', { method: 'POST', body: formData })
                .then(res => res.json())
                .then(data => {
                    if (data.success) location.reload();
                    else alert(data.message || 'Something went wrong');
                });
        });

        document.querySelectorAll('.deleteLgaBtn').forEach(btn => {
            btn.addEventListener('click', e => {
                e.preventDefault();
                const tr = e.target.closest('tr');
                if (!tr) return;
                if (!confirm('Are you sure you want to delete this LGA?')) return;

                const lgaId = tr.dataset.id;
                if (!lgaId) return alert('Invalid LGA');

                fetch('lga-crud.php', {
                    method: 'POST',
                    body: new URLSearchParams({ delete_lga: 1, id: lgaId })
                })
                    .then(res => res.json())
                    .then(data => {
                        if (data.success) tr.remove(); // remove row immediately
                        else alert(data.message || 'Could not delete');
                    });
            });
        });
        lgaStatusInput.addEventListener('change', () => {
            if (lgaStateInput.value && lgaStatusInput.value == '1') {
                const selectedStateStatus = <?= $state['status'] ?>;
                if (selectedStateStatus != 1) {
                    alert('Cannot activate LGA. Please activate the state first.');
                    lgaStatusInput.value = '0';k
                }
            }
        });


    });
</script>

<script>
    const searchInput = document.getElementById('searchInput');
    const tableBody = document.getElementById('lgasTableBody');
    const filterOptions = document.querySelectorAll('.filter-option');

    function filterTable(filter) {
        tableBody.querySelectorAll('tr').forEach(row => {
            const status = row.dataset.status;
            const revenue = parseFloat(row.dataset.revenue);

            let show = true;

            if (filter === 'active' && status != 1) show = false;
            if (filter === 'inactive' && status != 0) show = false;
            if (filter === 'high-revenue' && revenue < 100000) show = false;
            if (filter === 'low-revenue' && revenue >= 100000) show = false;

            row.style.display = show ? '' : 'none';
        });
    }

    // Search functionality
    searchInput.addEventListener('input', () => {
        const filter = searchInput.value.toLowerCase();
        tableBody.querySelectorAll('tr').forEach(row => {
            const text = row.cells[0].textContent.toLowerCase();
            if (row.style.display !== 'none') {
                row.style.display = text.includes(filter) ? '' : 'none';
            }
        });
    });

    // Filter dropdown functionality
    filterOptions.forEach(option => {
        option.addEventListener('click', (e) => {
            e.preventDefault();
            filterTable(option.dataset.filter);
        });
    });
</script>

<?php include "../../includes/footer.php"; ?>