<?php
$page_title = "State Management";

require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";

/* ===============================
   LIVE COUNTS & STATS
================================ */
$totalStates = $db->query("SELECT COUNT(*) FROM states")->fetchColumn();
$activeStates = $db->query("SELECT COUNT(*) FROM states WHERE status = 1")->fetchColumn();
$totalUsers = $db->query("SELECT COUNT(*) FROM users")->fetchColumn();
$totalAgents = $db->query("SELECT COUNT(*) FROM users WHERE role = 3")->fetchColumn();

/* ===============================
   FETCH STATES FROM DB
================================ */
$statesQuery = $db->prepare("
    SELECT 
        s.id, s.name, s.status,
        (SELECT full_name FROM users WHERE state_id = s.id AND role = 2 LIMIT 1) AS admin_name,
        (SELECT COUNT(*) FROM lgas WHERE state_id = s.id) AS lga_count,
        (SELECT COUNT(*) FROM users WHERE state_id = s.id) AS users_count,
        (SELECT COUNT(*) FROM users WHERE state_id = s.id AND role = 3) AS agents_count
    FROM states s
    ORDER BY s.name ASC
");
$statesQuery->execute();
$states = $statesQuery->fetchAll(PDO::FETCH_ASSOC);

/* ===============================
   ADMIN DROPDOWN
================================ */
$admins = $db->query("SELECT id, full_name FROM users WHERE role = 2 ORDER BY full_name")->fetchAll(PDO::FETCH_ASSOC);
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

    .table-wrapper {
        background: white;
        border-radius: 12px;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        padding: 20px;
        margin-bottom: 30px;
    }

    .pagination-sm .page-link {
        font-size: 0.875rem;
        padding: 0.25rem 0.5rem;
    }

    .form-check-input:checked {
        background-color: var(--success-color);
        border-color: var(--success-color);
    }

    .form-check-input:focus {
        box-shadow: 0 0 0 0.25rem rgba(40, 167, 69, 0.25);
    }
</style>
<main class="app-main">

<!-- PAGE HEADER -->
<div class="app-content-header">
<div class="container-fluid">

<div class="row">
<div class="col-sm-6">
<h3 class="mb-0">State Management</h3>
<p class="mb-0 opacity-75">Manage states, admins and system coverage</p>
</div>

<div class="col-sm-6 text-sm-end">

<a href="states-export.php" class="btn btn-light me-2">
<i class="bi bi-file-earmark-excel me-1"></i> Export
</a>

<button class="btn btn-light" data-bs-toggle="modal" data-bs-target="#addStateModal">
<i class="bi bi-plus-circle me-1"></i> Add State
</button>

</div>
</div>

</div>
</div>


<div class="app-content">
<div class="container-fluid">

<?php if (isset($_SESSION['error'])): ?>
<script>
document.addEventListener("DOMContentLoaded", () => {
Swal.fire({
icon:"error",
title:"Delete Failed",
text:"<?= addslashes($_SESSION['error']) ?>",
confirmButtonColor:"#d33"
});
});
</script>
<?php unset($_SESSION['error']); endif; ?>


<?php if (isset($_SESSION['success'])): ?>
<script>
document.addEventListener("DOMContentLoaded", () => {
Swal.fire({
icon:"success",
title:"Success",
text:"<?= addslashes($_SESSION['success']) ?>",
confirmButtonColor:"#3085d6"
});
});
</script>
<?php unset($_SESSION['success']); endif; ?>


<!-- STATS -->
<div class="row mb-4">

<div class="col-md-3">
<div class="stats-card">
<div class="stats-icon text-primary"><i class="bi bi-map"></i></div>
<div class="stats-value"><?= $totalStates ?></div>
<div class="stats-label">Total States</div>
</div>
</div>

<div class="col-md-3">
<div class="stats-card">
<div class="stats-icon text-success"><i class="bi bi-check-circle"></i></div>
<div class="stats-value"><?= $activeStates ?></div>
<div class="stats-label">Active States</div>
</div>
</div>

<div class="col-md-3">
<div class="stats-card">
<div class="stats-icon text-warning"><i class="bi bi-people"></i></div>
<div class="stats-value"><?= number_format($totalUsers) ?></div>
<div class="stats-label">Total Users</div>
</div>
</div>

<div class="col-md-3">
<div class="stats-card">
<div class="stats-icon text-info"><i class="bi bi-person-badge"></i></div>
<div class="stats-value"><?= number_format($totalAgents) ?></div>
<div class="stats-label">Total Agents</div>
</div>
</div>

</div>


<!-- STATES TABLE -->
<div class="card">

<div class="card-header">
<h5 class="mb-0">States List</h5>
</div>

<div class="card-body">


<!-- SEARCH + FILTER -->
<div class="row mb-4">

<div class="col-md-6">
<div class="search-box">
<i class="bi bi-search"></i>
<input type="text" class="form-control" id="searchInput" placeholder="Search states...">
</div>
</div>

<div class="col-md-6 text-md-end">
<div class="btn-group">

<button class="btn btn-outline-secondary"
id="filterBtn"
data-bs-toggle="dropdown">

<i class="bi bi-funnel me-2"></i> Filter

</button>

<ul class="dropdown-menu">

<li><a class="dropdown-item filter-option" href="#" data-filter="all">All States</a></li>
<li><a class="dropdown-item filter-option" href="#" data-filter="active">Active Only</a></li>
<li><a class="dropdown-item filter-option" href="#" data-filter="inactive">Inactive Only</a></li>

<li><hr class="dropdown-divider"></li>

<li><a class="dropdown-item filter-option" href="#" data-filter="assigned">Assigned Admins</a></li>
<li><a class="dropdown-item filter-option" href="#" data-filter="unassigned">Unassigned Admins</a></li>

</ul>

</div>
</div>

</div>


<div class="table-wrapper">
<div class="table-responsive">

<table class="table table-hover align-middle" data-paginate="10">

<thead class="table-light">
<tr>
<th>State</th>
<th>Status</th>
<th>LGAs</th>
<th>Admin</th>
<th>Users</th>
<th>Agents</th>
<th>Actions</th>
</tr>
</thead>

<tbody id="statesTable">

<?php foreach ($states as $s): ?>

<tr>

<td class="fw-semibold"><?= htmlspecialchars($s['name']) ?></td>

<td>
<div class="form-check form-switch">
<input type="checkbox"
class="form-check-input toggle-status"
data-id="<?= $s['id'] ?>"
<?= $s['status'] ? 'checked' : '' ?>>
</div>
</td>

<td>
<a href="dynamic-lgas.php?state=<?= $s['id'] ?>">
<?= $s['lga_count'] ?>
</a>
</td>

<td>
<?= $s['admin_name'] ?: '<span class="badge badge-inactive">Unassigned</span>' ?>
</td>

<td><?= number_format($s['users_count']) ?></td>

<td><?= number_format($s['agents_count']) ?></td>

<td>

<div class="dropdown">

<button class="btn btn-sm btn-outline-secondary dropdown-toggle"
data-bs-toggle="dropdown">

Actions

</button>

<ul class="dropdown-menu dropdown-menu-end">

<li>
<a class="dropdown-item"
data-bs-toggle="modal"
data-bs-target="#assignAdminModal"
data-id="<?= $s['id'] ?>">

Assign Admin

</a>
</li>

<li>
<a class="dropdown-item editStateBtn"
href="#"
data-id="<?= $s['id'] ?>"
data-bs-toggle="modal"
data-bs-target="#editStateModal">

Edit

</a>
</li>

<li>
<a class="dropdown-item text-danger"
href="states-delete.php?id=<?= $s['id'] ?>"
onclick="return confirm('Are you sure you want to delete this state? This action cannot be undone.')">

Delete

</a>
</li>

</ul>

</div>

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
</div>

</main>
<!-- Add State Modal -->
<div class="modal fade" id="addStateModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="states-save.php" method="POST">
                <div class="modal-header">
                    <h5>Add New State</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">

                    <label class="form-label">State Name *</label>
                    <input type="text" name="name" class="form-control" required>

                    <label class="form-label mt-3">Status</label>
                    <select class="form-select" name="status">
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>

                    <label class="form-label mt-3">Assign Admin (optional)</label>
                    <select class="form-select" name="admin_id">
                        <option value="">Choose Admin</option>
                        <?php foreach ($admins as $a): ?>
                            <option value="<?= $a['id'] ?>"><?= $a['full_name'] ?></option>
                        <?php endforeach; ?>
                    </select>

                </div>
                <div class="modal-footer">
                    <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button class="btn btn-primary">Save</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Assign Admin Modal -->
<div class="modal fade" id="assignAdminModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="states-assign-admin.php" method="POST">
                <div class="modal-header">
                    <h5>Assign State Admin</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">

                    <input type="hidden" name="state_id" id="assignStateId">

                    <label class="form-label">Select Admin</label>
                    <select class="form-select" name="admin_id" required>
                        <option value="">-- Choose Admin --</option>
                        <?php foreach ($admins as $a): ?>
                            <option value="<?= $a['id'] ?>"><?= $a['full_name'] ?></option>
                        <?php endforeach; ?>
                    </select>

                </div>
                <div class="modal-footer">
                    <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button class="btn btn-primary">Assign</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- EDIT STATE MODAL -->
<div class="modal fade" id="editStateModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form id="editStateForm">
                <div class="modal-header">
                    <h5 class="modal-title">Edit State</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <input type="hidden" name="state_id" id="editStateId">
                    <label class="form-label fw-semibold">State Name</label>
                    <input type="text" class="form-control" name="name" id="editStateName" required>

                    <label class="form-label fw-semibold mt-3">Status</label>
                    <select class="form-select" name="status" id="editStateStatus">
                        <option value="1">Active</option>
                        <option value="0">Inactive</option>
                    </select>
                </div>

                <div class="modal-footer">
                    <button type="submit" class="btn btn-primary">
                        <i class="fa fa-save me-1"></i> Save Changes
                    </button>
                    <button type="button" class="btn btn-danger" id="deleteStateBtn">
                        <i class="fa fa-trash"></i> Delete
                    </button>
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    // OPEN MODAL AND LOAD DATA
    document.querySelectorAll(".editStateBtn").forEach(btn => {
        btn.addEventListener("click", () => {
            let id = btn.getAttribute("data-id");

            fetch("states-edit.php?id=" + id)
                .then(res => res.text())
                .then(data => {
                    try {
                        let obj = JSON.parse(data);

                        document.getElementById("editStateId").value = obj.id;
                        document.getElementById("editStateName").value = obj.name;
                        document.getElementById("editStateStatus").value = obj.status;
                    } catch (e) {
                        console.error("Invalid JSON, check states-edit.php");
                    }
                });
        });
    });

    // SUBMIT UPDATE
    document.getElementById("editStateForm").addEventListener("submit", e => {
        e.preventDefault();
        const formData = new FormData(e.target);

        fetch("states-save.php", {
            method: "POST",
            body: formData
        }).then(() => location.reload());
    });

    // DELETE STATE FROM MODAL
    document.getElementById("deleteStateBtn").addEventListener("click", () => {
        const id = document.getElementById("editStateId").value;

        if (!id || id === "0") {
            alert("No state selected to delete.");
            return;
        }

        if (confirm("Are you sure? This will delete this state permanently.")) {
            window.location.href = "states-delete.php?id=" + id;
        }
    });



</script>


<script>
    // assign admin modal logic
    document.querySelectorAll('[data-bs-target="#assignAdminModal"]').forEach(btn => {
        btn.addEventListener("click", () => {
            document.getElementById("assignStateId").value = btn.getAttribute("data-id");
        });
    });

    // toggle active/inactive
    document.querySelectorAll(".toggle-status").forEach(s => {
        s.addEventListener("change", () => {
            let id = s.getAttribute("data-id");
            let status = s.checked ? "active" : "inactive";

            fetch("states-toggle.php", {
                method: "POST",
                headers: { "Content-Type": "application/x-www-form-urlencoded" },
                body: `id=${id}&status=${status}`
            });
        });
    });

    document.querySelectorAll('[data-bs-target="#assignAdminModal"]').forEach(button => {
        button.addEventListener("click", function () {
            const stateId = this.getAttribute("data-id");
            document.getElementById("assignStateId").value = stateId;
        });
    });

</script>

<script>
    // Search + Filter Logic
    const searchInput = document.getElementById("searchInput");
    const filterOptions = document.querySelectorAll(".filter-option");
    const table = document.getElementById("statesTable");
    let activeFilter = "all";

    function applyFilters() {
        const keyword = searchInput.value.toLowerCase().trim();

        Array.from(table.querySelectorAll("tr")).forEach(row => {
            const name = row.cells[0].innerText.toLowerCase();
            const status = row.querySelector(".toggle-status").checked ? "active" : "inactive";
            const admin = row.cells[3].innerText.trim().toLowerCase();

            let show = true;

            // Search condition
            if (keyword && !name.includes(keyword)) {
                show = false;
            }

            // Filter conditions
            if (activeFilter === "active" && status !== "active") show = false;
            if (activeFilter === "inactive" && status !== "inactive") show = false;
            if (activeFilter === "assigned" && admin === "unassigned") show = false;
            if (activeFilter === "unassigned" && admin !== "unassigned") show = false;

            row.style.display = show ? "" : "none";
        });
    }

    // Search input event
    searchInput.addEventListener("input", applyFilters);

    // Filter dropdown events
    filterOptions.forEach(option => {
        option.addEventListener("click", function () {
            activeFilter = this.getAttribute("data-filter");
            document.getElementById("filterBtn").innerHTML =
                `<i class="bi bi-funnel me-2"></i> ${this.textContent}`;
            applyFilters();
        });
    });
</script>

<?php include "../../includes/footer.php"; ?>