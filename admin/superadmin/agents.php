<?php
$page_title = "Users Management";
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";
$usersOrder = sort_order(['id' => 'u.id', 'name' => 'u.full_name', 'username' => 'u.username', 'email' => 'u.email', 'phone' => 'u.phone', 'role' => 'role_name', 'state' => 'state', 'submissions' => 'total_submissions'], '-id');
include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";

// Fetch all states for dropdowns
$stmt = $db->prepare("SELECT id, name FROM states WHERE status = 1 ORDER BY name ASC");
$stmt->execute();
$states = $stmt->fetchAll(PDO::FETCH_ASSOC);
// Fetch all LGAs for JS population
$allLGAs = $db->query("SELECT id, state_id, name FROM lgas ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);

// Filters
$search = $_GET['search'] ?? '';
$state_filter = $_GET['state'] ?? '';
$lga_filter = $_GET['lga'] ?? '';

// Build WHERE conditions
$where = ["u.role = 2"]; 
$params = [];

if (!empty($search)) {
    $where[] = "u.full_name LIKE :search";
    $params['search'] = "%$search%";
}
if (!empty($state_filter)) {
    $where[] = "u.state_id = :state_id";
    $params['state_id'] = $state_filter;
}
if (!empty($lga_filter)) {
    $where[] = "u.lga_id = :lga_id";
    $params['lga_id'] = $lga_filter;
}

$where_sql = implode(" AND ", $where);

$countStmt = $db->prepare("SELECT COUNT(*) FROM users u WHERE $where_sql");
$countStmt->execute($params);
$pager = paginate((int) $countStmt->fetchColumn());

// Fetch Users with status and performance
$stmt = $db->prepare("
SELECT
    u.id,
    u.full_name,
    u.username,
    u.email,
    u.phone,
    u.status,
    u.role,
    r.name AS role_name,
    u.state_id,
    u.lga_id,
    st.name AS state,
    lg.name AS lga,

    COUNT(sv.id) AS total_submissions,

    COALESCE(SUM(CASE WHEN sv.status = 'approved' THEN 1 ELSE 0 END),0) AS approved,
    COALESCE(SUM(CASE WHEN sv.status = 'pending' THEN 1 ELSE 0 END),0) AS pending,
    COALESCE(SUM(CASE WHEN sv.status = 'rejected' THEN 1 ELSE 0 END),0) AS rejected

FROM users u
LEFT JOIN roles r ON r.id = u.role
LEFT JOIN states st ON st.id = u.state_id
LEFT JOIN lgas lg ON lg.id = u.lga_id
LEFT JOIN services sv ON sv.state_id = u.state_id
WHERE $where_sql
GROUP BY u.id
ORDER BY {$usersOrder}
LIMIT {$pager['limit']} OFFSET {$pager['offset']}
");
$stmt->execute($params);
$agents = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch LGAs if state selected
$lgas = [];
if ($state_filter) {
    $stmtLga = $db->prepare("SELECT * FROM lgas WHERE state_id = :state_id ORDER BY name ASC");
    $stmtLga->execute(['state_id' => $state_filter]);
    $lgas = $stmtLga->fetchAll(PDO::FETCH_ASSOC);
}
?>

<main class="app-main">

<div class="app-content-header">
<div class="container-fluid">

<div class="row">
<div class="col-sm-6">
<h3 class="mb-0">Users Management</h3>
<p class="mb-0 opacity-75">Manage system users and agents</p>
</div>

<div class="col-sm-6 text-sm-end">
<button class="btn btn-light" data-bs-toggle="modal" data-bs-target="#addAgentModal">
<i class="bi bi-plus-circle me-1"></i> Add State Admin
</button>
</div>
</div>

</div>
</div>


<div class="app-content">
<div class="container-fluid">

<?php if (isset($_GET['success']) && $_GET['success'] == 'added'): ?>
<div class="alert alert-success alert-dismissible fade show" role="alert">
Users added successfully.
<button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<?php if (isset($_GET['error']) && $_GET['error'] == 'email_exists'): ?>
<div class="alert alert-danger alert-dismissible fade show" role="alert">
This email already exists. Please use a different email.
<button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<?php if (isset($_GET['error']) && $_GET['error'] == 'server'): ?>
<div class="alert alert-danger alert-dismissible fade show" role="alert">
Something went wrong. Please try again.
<button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<?php if (isset($_GET['success']) && $_GET['success'] == 'deleted'): ?>
<div class="alert alert-success alert-dismissible fade show">
State Admin deleted successfully.
<button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<?php if (isset($_GET['error']) && $_GET['error'] == 'duplicate'): ?>
<div class="alert alert-danger">Username or Email already exists.</div>
<?php endif; ?>

<div class="card">

<div class="card-header">
<h5 class="mb-0">Users List</h5>
</div>

<div class="card-body">


<!-- Filters -->
<form class="row g-3 mb-4" method="GET" id="filterForm">

<div class="col-md-3">
<input type="text"
name="search"
class="form-control"
placeholder="Search Users Name"
value="<?= htmlspecialchars($search) ?>">
</div>

<div class="col-md-3">
<select name="state" id="stateSelect" class="form-select">
<option value="">Filter by State</option>

<?php foreach ($states as $s): ?>
<option value="<?= $s['id'] ?>"
<?= $state_filter == $s['id'] ? 'selected' : '' ?>>
<?= $s['name'] ?>
</option>
<?php endforeach; ?>

</select>
</div>


<div class="col-md-3" style="display: none;">
<select name="lga" id="lgaSelect" class="form-select">
<option value="">Filter by LGA</option>

<?php foreach ($lgas as $l): ?>
<option value="<?= $l['id'] ?>"
<?= $lga_filter == $l['id'] ? 'selected' : '' ?>>
<?= $l['name'] ?>
</option>
<?php endforeach; ?>

</select>
</div>


<div class="col-md-3">
<button class="btn btn-primary w-100">Search</button>
</div>

</form>


<!-- Export -->
<div class="mb-3 text-end">
<a href="agents-export.php" class="btn btn-success">
<i class="bi bi-file-earmark-excel-fill me-2"></i>
Export as Excel
</a>
</div>


<!-- Users Table -->
<div class="table-wrapper table-responsive">

<table data-sort-default="-id" class="table table-bordered table-striped align-middle">

<thead class="table-light">
<tr>
<th data-sort-key="id">#</th>
<th data-sort-key="name">Full Name</th>
<th data-sort-key="username">UserName</th>
<th data-sort-key="email">Email</th>
<th data-sort-key="phone">Phone</th>
<th data-sort-key="role">Role</th>
<th data-sort-key="state">State</th>
<th data-sort-key="submissions">Total Submissions</th>
<th>Performance</th>
<th>Actions</th>
</tr>
</thead>

<tbody>

<?php if (count($agents) > 0): ?>

<?php foreach ($agents as $agent): ?>

<tr>

<td><?= $agent['id'] ?></td>

<td><?= htmlspecialchars($agent['full_name'] ?? '') ?></td>

<td><?= htmlspecialchars($agent['username'] ?? '') ?></td>

<td><?= htmlspecialchars($agent['email'] ?? '') ?></td>

<td><?= htmlspecialchars($agent['phone'] ?? '') ?></td>

<td><?= htmlspecialchars($agent['role_name'] ?? '') ?></td>

<td><?= htmlspecialchars($agent['state'] ?? '') ?></td>

<td><?= $agent['total_submissions'] ?></td>

<td>
<button class="btn btn-sm btn-outline-info"
data-bs-toggle="modal"
data-bs-target="#agentProfileModal"
data-agent='<?= htmlspecialchars(json_encode($agent), ENT_QUOTES) ?>'>

View
</button>
</td>

<td>

<button class="btn btn-warning btn-sm"
data-bs-toggle="modal"
data-bs-target="#editAgentModal"
data-agent='<?= htmlspecialchars(json_encode($agent), ENT_QUOTES) ?>'>
Edit
</button>

<a href="agent-status.php?id=<?= $agent['id'] ?>"
class="btn btn-secondary btn-sm <?= $agent['status'] ? 'btn-secondary' : 'btn-success' ?>">
<?= $agent['status'] ? 'Deactivate' : 'Activate' ?>
</a>

<!-- DELETE BUTTON -->
<a href="delete-agent.php?id=<?= $agent['id'] ?>"
class="btn btn-danger btn-sm"
onclick="return confirm('Are you sure you want to delete this State Admin? This action cannot be undone.')">
Delete
</a>

</td>

</tr>

<?php endforeach; ?>

<?php else: ?>

<tr>
<td colspan="10" class="text-center">No Users found.</td>
</tr>

<?php endif; ?>

</tbody>

</table>

</div>

<?= pagination_links($pager) ?>


</div>
</div>

</div>
</div>

</main>

<!-- =================== ADD AGENT MODAL =================== -->
<div class="modal fade" id="addAgentModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0">
            <form method="POST" action="save-agent.php">
                <div class="modal-header border-bottom-0">
                    <h6><i class="fa-solid fa-user-plus me-2"></i>Add New User</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="role" value="2">
                    <div class="mb-2">
                        <label>User Role</label>
                        <input type="text" class="form-control form-control-sm" value="State Admin" readonly>
                    </div>
                    <div class="mb-2">
    <label>Full Name</label>
    <input type="text" name="full_name" class="form-control form-control-sm" required>
</div>

<div class="mb-2">
    <label>Username</label>
    <input type="text" name="username" class="form-control form-control-sm" required>
</div>
                    <div class="mb-2">
                        <label>Email</label>
                        <input type="email" name="email" class="form-control form-control-sm" required>
                    </div>
                    <div class="mb-2">
                        <label>Phone</label>
                        <input type="text" name="phone" class="form-control form-control-sm" required>
                    </div>
                    <div class="mb-2">
                        <label>Password</label>
                        <input type="password" name="password" class="form-control form-control-sm" required>
                    </div>
                    <div class="row g-2">
                        <div class="col-md-6">
                            <label>State</label>
                            <select name="state_id" id="stateAdd" class="form-select form-select-sm" required>
                                <option value="">Select State</option>
                                <?php foreach ($states as $s): ?>
                                    <option value="<?= $s['id'] ?>"><?= $s['name'] ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <!--<div class="col-md-6">-->
                        <!--    <label>LGA</label>-->
                        <!--    <select name="lga_id" id="lgaAdd" class="form-select form-select-sm" required>-->
                        <!--        <option value="">Select LGA</option>-->
                        <!--    </select>-->
                        <!--</div>-->
                    </div>
                </div>
                <div class="modal-footer border-top-0">
                    <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Close</button>
                    <button class="btn btn-dark btn-sm">Save</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- =================== EDIT AGENT MODAL =================== -->
<div class="modal fade" id="editAgentModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0">
            <form method="POST" action="update-agent.php">
                <div class="modal-header border-bottom-0">
                    <h6><i class="fa-solid fa-pen-to-square me-2"></i>Edit  State Admin</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="editBody"></div>
                <div class="modal-footer border-top-0">
                    <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Close</button>
                    <button class="btn btn-dark btn-sm">Update</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- =================== VIEW + PERFORMANCE MODAL =================== -->
<div class="modal fade" id="agentProfileModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content shadow rounded-4">
            <div class="modal-header bg-info text-white rounded-top">
                <h5><i class="fa-solid fa-id-card-clip me-2"></i>User Profile & Performance</h5>
                <button class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <ul class="nav nav-tabs" id="agentTab" role="tablist">
                    <li class="nav-item">
                        <button class="nav-link active" id="info-tab" data-bs-toggle="tab"
                            data-bs-target="#info">Info</button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link" id="performance-tab" data-bs-toggle="tab"
                            data-bs-target="#performance">Performance</button>
                    </li>
                </ul>
                <div class="tab-content mt-3">
                    <div class="tab-pane fade show active" id="info">
                        <div id="viewAgentContent"></div>
                    </div>
                    <div class="tab-pane fade" id="performance">
                        <p><b>Total Submissions:</b> <span id="modal-total"></span></p>
                        <p><b>Approved:</b> <span id="modal-approved"></span></p>
                        <canvas id="performanceChart" height="200"></canvas>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    let allLGAs = <?= json_encode($allLGAs) ?>;

    // Populate LGA dropdown
    function populateLGA(stateSelectId, lgaSelectId, selectedLGA = "") {
        let stateId = document.getElementById(stateSelectId).value;
        let lgaSelect = document.getElementById(lgaSelectId);
        lgaSelect.innerHTML = '<option value="">Select LGA</option>';
        if (!stateId) return;
        allLGAs.filter(l => l.state_id == stateId).forEach(l => {
            lgaSelect.innerHTML += `<option value="${l.id}" ${l.id == selectedLGA ? 'selected' : ''}>${l.name}</option>`;
        });
    }

    // Edit modal (NO LGA)
document.getElementById('editAgentModal').addEventListener('show.bs.modal', function (event) {
    let agent = JSON.parse(event.relatedTarget.dataset.agent);

    let html = `
        <input type="hidden" name="id" value="${agent.id}">

        <div class="mb-2">
            <label>Full Name</label>
            <input name="full_name" class="form-control form-control-sm" value="${agent.full_name}" required>
        </div>

        <div class="mb-2">
            <label>Phone</label>
            <input name="phone" class="form-control form-control-sm" value="${agent.phone}" required>
        </div>

        <div class="mb-2">
            <label>State</label>
            <select name="state_id" id="stateEdit" class="form-select form-select-sm" required>
                <option value="">Select State</option>
                <?php foreach ($states as $s): ?>
                    <option value="<?= $s['id'] ?>"><?= $s['name'] ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    `;

    document.getElementById('editBody').innerHTML = html;

    // Set selected state
    document.getElementById('stateEdit').value = agent.state_id;
});

    // View + Performance modal (NO LGA)
let chartInstance;

document.getElementById('agentProfileModal').addEventListener('show.bs.modal', function (event) {

    const agent = JSON.parse(event.relatedTarget.dataset.agent);

    // Info (cleaned)
    document.getElementById('viewAgentContent').innerHTML = `
        <p><b>Name:</b> ${agent.full_name}</p>
        <p><b>UserName:</b> ${agent.username}</p>
        <p><b>Email:</b> ${agent.email}</p>
        <p><b>Phone:</b> ${agent.phone}</p>
        <p><b>State:</b> ${agent.state}</p>
    `;

    document.getElementById('modal-total').textContent = agent.total_submissions;
    document.getElementById('modal-approved').textContent = agent.approved;

    const ctx = document.getElementById('performanceChart').getContext('2d');

    if (chartInstance) chartInstance.destroy();

    chartInstance = new Chart(ctx, {
        type: 'bar',
        data: {
            labels: ['Approved', 'Pending', 'Rejected'],
            datasets: [{
                label: 'Submissions',
                data: [agent.approved, agent.pending, agent.rejected],
                backgroundColor: ['#28a745', '#ffc107', '#dc3545']
            }]
        },
        options: {
            responsive: true,
            scales: {
                y: {
                    beginAtZero: true,
                    precision: 0
                }
            }
        }
    });
});

    // Filter LGA dropdown dynamically
    document.getElementById('stateSelect').addEventListener('change', function () {
        let stateId = this.value;
        let lgaSelect = document.getElementById('lgaSelect');
        lgaSelect.innerHTML = '<option value="">Select LGA</option>';
        if (!stateId) return;
        allLGAs.filter(l => l.state_id == stateId).forEach(l => {
            lgaSelect.innerHTML += `<option value="${l.id}">${l.name}</option>`;
        });
    });
</script>

<?php include "../../includes/footer.php"; ?>