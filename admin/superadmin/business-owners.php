<?php
$page_title = "Business Owners";

require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";

/* ===============================
   FETCH STATES
================================ */
$states = $db->query("
    SELECT id, name 
    FROM states 
    WHERE status = 1 
    ORDER BY name
")->fetchAll(PDO::FETCH_ASSOC);

/* ===============================
   FETCH BUSINESS OWNERS
================================ */
$owners = $db->query("
SELECT 
    u.id,
    u.full_name,
    u.username,
    u.email,
    u.phone,
    u.status,
    sv.company_logo,
    u.created_at,
    sv.business_name,
    s.name AS state_name,
    l.name AS lga_name,
    COUNT(DISTINCT sv.id) AS services_count,
    GROUP_CONCAT(DISTINCT cat.name ORDER BY cat.name SEPARATOR ', ') AS service_categories
FROM users u
LEFT JOIN states s ON s.id = u.state_id
LEFT JOIN lgas l ON l.id = u.lga_id
LEFT JOIN services sv ON sv.owner_id = u.id
LEFT JOIN service_categories cat ON cat.id = sv.category_id
WHERE u.role = 4
GROUP BY u.id
ORDER BY u.id DESC;

")->fetchAll(PDO::FETCH_ASSOC);



/* ===============================
   STATS
================================ */
$totalOwners = count($owners);
$activeOwners = count(array_filter($owners, fn($o) => $o['status'] == 1));
$pendingOwners = count(array_filter($owners, fn($o) => $o['status'] == 0));
$totalBusinesses = array_sum(array_map(fn($o) => max(1, $o['services_count']), $owners));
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

       <!--begin::App Content Header-->
<div class="app-content-header">
<div class="container-fluid">

<div class="row">

<div class="col-sm-6">
<h3 class="mb-0">All Registered Business Owners</h3>
<p class="mb-0 opacity-75">Manage and monitor all registered business owners</p>
</div>

<div class="col-sm-6 text-sm-end">
<a href="export-business-owners.php" class="btn btn-success">
<i class="bi bi-file-earmark-excel-fill me-2"></i>
Export
</a>
</div>

</div>

</div>
</div>
<!--end::App Content Header-->


        <!-- Stats Cards -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="stats-card">
                    <div class="stats-icon text-primary">
                        <i class="bi bi-people"></i>
                    </div>
                    <h4><?= $totalOwners ?></h4><small>Total Owners</small>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-card">
                    <div class="stats-icon text-success">
                        <i class="bi bi-check-circle"></i>
                    </div>
                    <h4><?= $activeOwners ?></h4><small>Active</small>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-card">
                    <div class="stats-icon text-warning">
                        <i class="bi bi-clock"></i>
                    </div>
                    <h4><?= $pendingOwners ?></h4><small>Pending</small>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-card">
                    <div class="stats-icon text-info">
                        <i class="bi bi-building"></i>
                    </div>
                    <h4><?= $totalBusinesses ?></h4><small>Businesses</small>
                </div>
            </div>
        </div>

        <!-- Search and Filters -->
        <!-- Filters -->
        <div class="table-wrapper mb-4">
            <div class="row g-3 align-items-end">

                <!-- Owner Name -->
                <div class="col-md-3">
                    <label class="form-label small text-muted">Owner Name</label>
                    <input type="text" class="form-control" id="filterOwner" placeholder="Search owner name">
                </div>

                <!-- Business Name -->
                <div class="col-md-3">
                    <label class="form-label small text-muted">Business Name</label>
                    <input type="text" class="form-control" id="filterBusiness" placeholder="Search business">
                </div>

                <!-- State -->
                <div class="col-md-2">
                    <label class="form-label small text-muted">State</label>
                    <select class="form-select" id="filterState">
                        <option value="">All States</option>
                        <?php foreach ($states as $s): ?>
                            <option value="<?= strtolower($s['name']) ?>">
                                <?= htmlspecialchars($s['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Service Category -->
                <div class="col-md-2">
                    <label class="form-label small text-muted">Service Category</label>
                    <select class="form-select" id="filterCategory">
                        <option value="">All Categories</option>
                        <?php
                        $cats = $db->query("SELECT name FROM service_categories WHERE status=1 ORDER BY name")
                            ->fetchAll(PDO::FETCH_COLUMN);
                        foreach ($cats as $c):
                            ?>
                            <option value="<?= strtolower($c) ?>">
                                <?= htmlspecialchars($c) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Status -->
                <div class="col-md-1">
                    <label class="form-label small text-muted">Status</label>
                    <select class="form-select" id="filterStatus">
                        <option value="">All</option>
                        <option value="active">Active</option>
                        <option value="suspended">Suspended</option>
                    </select>
                </div>

                <!-- Reset -->
                <div class="col-md-1">
                    <button class="btn btn-outline-secondary w-100" id="resetFilters">
                        <i class="bi bi-arrow-clockwise"></i>
                    </button>
                </div>

            </div>
        </div>


        <!-- TABLE -->
        <div class="table-wrapper">
<div class="table-responsive">

<table class="table table-bordered align-middle">

<thead class="table-light">
<tr>
<th>#</th>
<th>Owner</th>
<th>Username</th>
<th>Business Name</th>
<th>Company Logo</th>
<th>Contact</th>
<th>State / LGA</th>
<th>Business Type</th>
<th>Status</th>
<th>Date Registered</th>
<th>Services</th>
<th>Actions</th>
</tr>
</thead>

<tbody>

<?php foreach ($owners as $i => $o): ?>
<tr
data-owner="<?= strtolower(htmlspecialchars($o['full_name'] ?? '')) ?>"
data-business="<?= strtolower(htmlspecialchars($o['business_name'] ?? '')) ?>"
data-state="<?= strtolower($o['state_name'] ?? '') ?>"
data-category="<?= strtolower($o['service_categories'] ?? '') ?>"
data-status="<?= $o['status'] ? 'active' : 'suspended' ?>"
>

<td><?= $i + 1 ?></td>

<td>
<strong><?= htmlspecialchars($o['full_name']) ?></strong><br>
<small><?= htmlspecialchars($o['email']) ?></small>
</td>

<td class="text-primary"><?= htmlspecialchars($o['username'] ?? '') ?></td>

<td><?= htmlspecialchars($o['business_name'] ?? '') ?></td>

<td>
<img src="<?= $o['company_logo'] ?: '/assets/img/default-company.png' ?>" class="company-logo">
</td>

<td><?= htmlspecialchars($o['phone']) ?></td>

<td>
<?= $o['state_name'] ?: 'N/A' ?><br>
<small><?= $o['lga_name'] ?: 'N/A' ?></small>
</td>

<td><?= htmlspecialchars($o['service_categories'] ?? 'N/A') ?></td>

<td>
<span class="badge <?= $o['status'] ? 'bg-success' : 'bg-danger' ?>">
<?= $o['status'] ? 'Active' : 'Suspended' ?>
</span>
</td>

<td><?= date('Y-m-d', strtotime($o['created_at'])) ?></td>

<td>
<a href="approval-workflow.php?owner_id=<?= $o['id'] ?>" class="btn btn-sm btn-primary">
View Services
</a>
</td>

<td class="text-center">

<button class="action-btn text-primary viewOwnerBtn" data-id="<?= $o['id'] ?>">
<i class="bi bi-eye"></i>
</button>

<button class="action-btn text-warning toggleStatusBtn"
data-id="<?= $o['id'] ?>"
data-status="<?= $o['status'] ?>">
<i class="bi bi-pencil"></i>
</button>

<button class="action-btn text-danger deleteOwnerBtn" data-id="<?= $o['id'] ?>">
<i class="bi bi-trash"></i>
</button>

</td>

</tr>
<?php endforeach; ?>

</tbody>
</table>

</div>
</div>

    </div>
</div>

<!-- VIEW MODAL -->
<div class="modal fade" id="ownerDetailsModal">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5>Owner Details</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p><b>Name:</b> <span id="mOwnerName"></span></p>
                <p><b>Email:</b> <span id="mEmail"></span></p>
                <p><b>Business:</b> <span id="mBusiness"></span></p>

                <h6>Services</h6>
                <table class="table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Status</th>
                            <th>Rating</th>
                        </tr>
                    </thead>
                    <tbody id="mServices"></tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- STATUS MODAL -->
<div class="modal fade" id="statusModal">
    <div class="modal-dialog">
        <div class="modal-content">

            <div class="modal-header bg-warning">
                <h5 class="modal-title">Change Owner Status</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <input type="hidden" id="statusOwnerId">

                <div class="form-check mb-2">
                    <input class="form-check-input" type="radio" name="ownerStatus" id="statusActive" value="1">
                    <label class="form-check-label text-success fw-bold" for="statusActive">
                        Active
                    </label>
                </div>

                <div class="form-check">
                    <input class="form-check-input" type="radio" name="ownerStatus" id="statusSuspended" value="0">
                    <label class="form-check-label text-danger fw-bold" for="statusSuspended">
                        Suspended
                    </label>
                </div>

            </div>

            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-warning" id="confirmStatusBtn">Save Status</button>
            </div>

        </div>
    </div>
</div>


<!-- DELETE MODAL -->
<div class="modal fade" id="deleteModal">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-body">
                Delete this owner permanently?
                <input type="hidden" id="deleteOwnerId">
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-danger" id="confirmDeleteBtn">Delete</button>
            </div>
        </div>
    </div>
</div>

<script>
    const viewModal = new bootstrap.Modal('#ownerDetailsModal');
    const statusModal = new bootstrap.Modal('#statusModal');
    const deleteModal = new bootstrap.Modal('#deleteModal');

    /* VIEW */
    document.querySelectorAll('.viewOwnerBtn').forEach(b => {
        b.onclick = () => {
            fetch('business-owner-actions.php', {
                method: 'POST',
                body: new URLSearchParams({ action: 'view', id: b.dataset.id })
            }).then(r => r.json()).then(d => {
                mOwnerName.textContent = d.owner.full_name;
                mEmail.textContent = d.owner.email;
                mBusiness.textContent = d.owner.business_name;
                mServices.innerHTML = '';
                d.services.forEach(s => {
                    mServices.innerHTML += `<tr><td>${s.name}</td><td>${s.status}</td><td>${s.rating} ★</td></tr>`;
                });
                viewModal.show();
            });
        };
    });

    /* DELETE */
    document.querySelectorAll('.deleteOwnerBtn').forEach(b => {
        b.onclick = () => {
            deleteOwnerId.value = b.dataset.id;
            deleteModal.show();
        };
    });
    confirmDeleteBtn.onclick = () => {
        fetch('business-owner-actions.php', {
            method: 'POST',
            body: new URLSearchParams({ action: 'delete', id: deleteOwnerId.value })
        }).then(() => location.reload());
    };
</script>

<script>
    /* STATUS */
    document.querySelectorAll('.toggleStatusBtn').forEach(btn => {
        btn.onclick = () => {
            const ownerId = btn.dataset.id;
            const currentStatus = btn.dataset.status;

            document.getElementById('statusOwnerId').value = ownerId;

            // Pre-select current status
            if (currentStatus == 1) {
                document.getElementById('statusActive').checked = true;
            } else {
                document.getElementById('statusSuspended').checked = true;
            }

            statusModal.show();
        };
    });

    document.getElementById('confirmStatusBtn').onclick = () => {
        const ownerId = document.getElementById('statusOwnerId').value;
        const status = document.querySelector('input[name="ownerStatus"]:checked')?.value;

        if (!status) {
            alert('Please select a status');
            return;
        }

        fetch('business-owner-actions.php', {
            method: 'POST',
            body: new URLSearchParams({
                action: 'set_status',
                id: ownerId,
                status: status
            })
        }).then(() => location.reload());
    };
</script>


<script>
const ownerInput   = document.getElementById('filterOwner');
const businessInput= document.getElementById('filterBusiness');
const stateSelect  = document.getElementById('filterState');
const categorySelect = document.getElementById('filterCategory');
const statusSelect = document.getElementById('filterStatus');
const resetBtn     = document.getElementById('resetFilters');

const rows = document.querySelectorAll('tbody tr');

function applyFilters() {
    const ownerVal    = ownerInput.value.toLowerCase().trim();
    const businessVal = businessInput.value.toLowerCase().trim();
    const stateVal    = stateSelect.value.toLowerCase();
    const categoryVal = categorySelect.value.toLowerCase();
    const statusVal   = statusSelect.value.toLowerCase();

    rows.forEach(row => {
        const owner    = row.dataset.owner || '';
        const business = row.dataset.business || '';
        const state    = row.dataset.state || '';
        const category = row.dataset.category || '';
        const status   = row.dataset.status || '';

        let visible = true;

        if (ownerVal && !owner.includes(ownerVal)) visible = false;
        if (businessVal && !business.includes(businessVal)) visible = false;
        if (stateVal && state !== stateVal) visible = false;
        if (categoryVal && !category.includes(categoryVal)) visible = false;
        if (statusVal && status !== statusVal) visible = false;

        row.style.display = visible ? '' : 'none';
    });
}

// EVENTS
ownerInput.addEventListener('input', applyFilters);
businessInput.addEventListener('input', applyFilters);
stateSelect.addEventListener('change', applyFilters);
categorySelect.addEventListener('change', applyFilters);
statusSelect.addEventListener('change', applyFilters);

// RESET
resetBtn.addEventListener('click', () => {
    ownerInput.value = '';
    businessInput.value = '';
    stateSelect.value = '';
    categorySelect.value = '';
    statusSelect.value = '';

    rows.forEach(row => row.style.display = '');
});
</script>


<?php include "../../includes/footer.php"; ?>