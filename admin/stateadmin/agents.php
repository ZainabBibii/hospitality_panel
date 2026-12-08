<?php
$page_title = "Agents Management";
require_once "../../config/auth.php";
requireRole(ROLE_STATEADMIN);
require_once "../../config/db.php";
require_once __DIR__ . "/../../admin/helpers/mailer.php";
require_once __DIR__ . "/../../vendor/tcpdf/tcpdf.php";

$stateId = $_SESSION['state_id'] ?? null;
if (!$stateId) {
    die("State not assigned.");
}

/* =========================
|  DELETE AGENT
========================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_agent'])) {

    try {

        $agentId = (int) $_POST['agent_id'];

        if (!$agentId) {
            throw new Exception("Invalid agent ID.");
        }

        // Delete agent only if belongs to this state
        $stmt = $db->prepare("
            DELETE FROM users
            WHERE id = :id
            AND role = 3
            AND state_id = :state_id
        ");

        $stmt->execute([
            ':id' => $agentId,
            ':state_id' => $stateId
        ]);

        header("Location: " . $_SERVER['PHP_SELF'] . "?deleted=1");
        exit;

    } catch (Exception $e) {

        header("Location: " . $_SERVER['PHP_SELF'] . "?error=delete_failed");
        exit;

    }
}

/* =========================
|  EDIT AGENT
========================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_agent'])) {

    try {

        $agentId = (int) $_POST['agent_id'];
        $fullName = trim($_POST['full_name']);
        $email = trim($_POST['email']);
        $phone = trim($_POST['phone']);
        $lgaId = (int) $_POST['lga_id'];
        $status = (int) $_POST['status'];
        $password = $_POST['password'] ?? '';

        if (!$agentId) {
            throw new Exception("Invalid agent ID.");
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new Exception("Invalid email.");
        }

        // Update basic info
        $stmt = $db->prepare("
            UPDATE users 
            SET full_name = :full_name,
                email = :email,
                phone = :phone,
                lga_id = :lga_id,
                status = :status
            WHERE id = :id AND state_id = :state_id
        ");

        $stmt->execute([
            ':full_name' => $fullName,
            ':email' => $email,
            ':phone' => $phone,
            ':lga_id' => $lgaId,
            ':status' => $status,
            ':id' => $agentId,
            ':state_id' => $stateId
        ]);
        

        // ✅ OPTIONAL password update
        if (!empty($password)) {
            if (strlen($password) < 8) {
                throw new Exception("Password must be at least 8 characters.");
            }

            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

            $db->prepare("UPDATE users SET password = ? WHERE id = ?")
               ->execute([$hashedPassword, $agentId]);
        }

        header("Location: " . $_SERVER['PHP_SELF'] . "?updated=1");
        exit;

    } catch (Exception $e) {

        header("Location: " . $_SERVER['PHP_SELF'] . "?error=" . urlencode($e->getMessage()));
        exit;

    }
}

/* =========================
|  ADD AGENT (POST HANDLER)
========================= */

$addSuccess = false;
$addError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['full_name'], $_POST['email'], $_POST['phone'], $_POST['password'])) {

    try {
        // Clean inputs
$fullName = trim($_POST['full_name']);
$usernameInput = $_POST['username'] ?? '';

if (empty($usernameInput)) {
    throw new Exception("Username is required.");
}

$usernameBase = strtolower(preg_replace('/\s+/', '', $usernameInput));
$email = trim($_POST['email']);
$phone = trim($_POST['phone']);
$password = $_POST['password'];
$lgaId = (int) $_POST['lga_id'];
$stateId = $_SESSION['state_id']; // ✅ ALWAYS TRUST SESSION
$role = 3;


// =========================
// GENERATE USERNAME ✅
// =========================
do {
    $randomDigits = rand(100, 999);
    $username = $usernameBase . $randomDigits;

    $check = $db->prepare("SELECT id FROM users WHERE username = ?");
    $check->execute([$username]);

} while ($check->fetch());

// =========================
// VALIDATIONS
// =========================
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    throw new Exception("Invalid email address.");
}

if (strlen($password) < 8) {
    throw new Exception("Password must be at least 8 characters.");
}

if (empty($_POST['lga_id'])) {
    throw new Exception("Please select LGA.");
}

// Check duplicate email
$checkEmail = $db->prepare("SELECT id FROM users WHERE email = ?");
$checkEmail->execute([$email]);

if ($checkEmail->fetch()) {
    throw new Exception("This email already exists.");
}

// Hash password
$hashedPassword = password_hash($password, PASSWORD_DEFAULT);

// =========================
// INSERT (UPDATED)
// =========================
$stmt = $db->prepare("
    INSERT INTO users 
    (full_name, username, email, phone, password, role, state_id, lga_id, status, created_at)
    VALUES 
    (:full_name, :username, :email, :phone, :password, :role, :state_id, :lga_id, 1, NOW())
");

$stmt->execute([
    ':full_name' => $fullName,
    ':username' => $username, // ✅ NEW
    ':email' => $email,
    ':phone' => $phone,
    ':password' => $hashedPassword,
    ':role' => $role,
    ':state_id' => $stateId,
    ':lga_id' => $lgaId
]);
// SEND EMAIL AFTER ADD ✅ (NEW FUNCTION)
$result = sendAgentCredentials(
    $db,
    $email,
    $fullName,
    $username,
    $password
);

// Optional debug (remove in production)
if (!$result) {
    error_log("❌ Agent credentials email failed for: " . $email);
}
        $addSuccess = true;

    } catch (Exception $e) {
        $addError = $e->getMessage();
    }
}


/* =========================
|  FILTERS
========================= */

$search = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status'] ?? '';
$lgaFilter = $_GET['lga'] ?? '';

$where = [];
$where[] = "u.role = 3";
$where[] = "u.state_id = {$stateId}";

/* Search filter */
if ($search !== '') {
    $searchEscaped = $db->quote("%{$search}%");
    $where[] = "(u.full_name LIKE $searchEscaped 
              OR u.email LIKE $searchEscaped 
              OR u.phone LIKE $searchEscaped)";
}

/* Status filter */
if ($statusFilter !== '') {
    $where[] = "u.status = " . (int) $statusFilter;
}

/* LGA filter */
if ($lgaFilter !== '') {
    $where[] = "u.lga_id = " . (int) $lgaFilter;
}

$whereSQL = implode(' AND ', $where);

/* =========================
|  PAGINATION SETUP
========================= */

$perPage = 10;
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int) $_GET['page'] : 1;
$page = max($page, 1);
$offset = ($page - 1) * $perPage;

/* Total agents count (for pagination) */
$totalRows = (int) $db->query("
    SELECT COUNT(DISTINCT u.id)
    FROM users u
    WHERE $whereSQL
")->fetchColumn();

$totalPages = (int) ceil($totalRows / $perPage);

/* =========================
|  STATS
========================= */

$totalAgents = (int) $db->query("
    SELECT COUNT(*) 
    FROM users 
    WHERE role = 3 AND state_id = {$stateId}
")->fetchColumn();

$activeAgents = (int) $db->query("
    SELECT COUNT(*) 
    FROM users 
    WHERE role = 3 AND state_id = {$stateId} AND status = 1
")->fetchColumn();

$totalBusinesses = (int) $db->query("
    SELECT COUNT(*) 
    FROM services 
    WHERE agent_id IS NOT NULL AND state_id = {$stateId}
")->fetchColumn();

$averageRating = (float) $db->query("
    SELECT IFNULL(AVG(rating),0)
    FROM services
    WHERE agent_id IS NOT NULL AND state_id = {$stateId}
")->fetchColumn();

$totalReviews = (int) $db->query("
    SELECT COUNT(rating)
    FROM services
    WHERE rating IS NOT NULL AND state_id = {$stateId}
")->fetchColumn();

/* =========================
|  LGAs (FILTER + MODAL)
========================= */

$lgas = $db->query("
    SELECT id, name
    FROM lgas
    WHERE state_id = {$stateId} AND status = 1
    ORDER BY name
")->fetchAll(PDO::FETCH_ASSOC);

/* =========================
|  AGENTS LIST
========================= */
$agents = $db->query("
    SELECT 
        u.id,
        u.full_name,
        u.username,
        u.email,
        u.phone,
        u.status,
        u.profile_image,
        u.last_login,
        l.name AS lga_name,
        l.id AS lga_id,
        COUNT(s.id) AS businesses_count,
        MAX(s.created_at) AS last_activity,
        ROUND(AVG(s.rating),1) AS avg_rating
    FROM users u
    LEFT JOIN lgas l ON l.id = u.lga_id
    LEFT JOIN services s ON s.agent_id = u.id
    WHERE $whereSQL
    GROUP BY u.id
    ORDER BY u.created_at DESC
    LIMIT {$perPage} OFFSET {$offset}
")->fetchAll(PDO::FETCH_ASSOC);


include "../../includes/header.php";
include "../../includes/stateadmin-sidebar.php";
?>
<style>
    :root {
        --amenaprimary: #0d5c63;
        --amenaprimary-light: #1a7a83;
        --amenaprimary-dark: #094147;
        --amenasecondary: #c9a96e;
        --amenalight: #f8f9fa;
        --amenadark: #1a2a2e;
    }

    body {
        background-color: #f8f9fa;
    }

    .container {
        margin-top: 40px;
    }

    .card {
        border-radius: 12px;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        border: none;
    }

    .chart-container {
        position: relative;
        height: 400px;
        width: 100%;
    }

    .btn-primary {
        background-color: var(--amenaprimary);
        border-color: var(--amenaprimary);
    }

    .btn-primary:hover {
        background-color: var(--amenaprimary-dark);
        border-color: var(--amenaprimary-dark);
    }

    .btn-outline-primary {
        color: var(--amenaprimary);
        border-color: var(--amenaprimary);
    }

    .btn-outline-primary:hover {
        background-color: var(--amenaprimary);
        border-color: var(--amenaprimary);
    }

    .table thead th {
        background-color: var(--amenaprimary);
        color: white;
        font-weight: 600;
    }

    .navbar {
        background-color: white;
        box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
    }

    .sidebar {
        background-color: var(--amenadark);
    }

    .sidebar .nav-link {
        color: rgba(255, 255, 255, 0.8);
    }

    .sidebar .nav-link:hover,
    .sidebar .nav-link.active {
        color: white;
        background-color: rgba(255, 255, 255, 0.1);
    }

    .status-badge {
        padding: 0.35em 0.65em;
        font-size: 0.75em;
        font-weight: 600;
        border-radius: 0.375rem;
    }

    .status-active {
        background-color: #d1fae5;
        color: #065f46;
    }

    .status-inactive {
        background-color: #fee2e2;
        color: #991b1b;
    }

    .stats-card {
        border-left: 4px solid var(--amenaprimary);
    }

    .performance-chart {
        height: 200px;
    }

    .page-header {
        border-bottom: 1px solid #dee2e6;
        padding-bottom: 1rem;
        margin-bottom: 2rem;
    }

    .filter-card {
        background-color: white;
        border-radius: 8px;
        padding: 1.5rem;
        box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
    }
</style>

<!--begin::App Main-->
<main class="app-main">
    <div class="container-fluid py-4">
        <?php if ($addSuccess): ?>
    <div class="alert alert-success alert-dismissible fade show">
        Agent added successfully. Username: <b><?= htmlspecialchars($username) ?></b>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

        <?php if ($addError): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <?= htmlspecialchars($addError) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (isset($_GET['deleted'])): ?>
            <div class="alert alert-success alert-dismissible fade show">
                Agent deleted successfully.
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if (isset($_GET['updated'])): ?>
    <div class="alert alert-success">Agent updated successfully.</div>
<?php endif; ?>
        

        <!-- Page Header -->
        <div class="page-header">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h1 class="h2 fw-bold text-primary">Agents Management</h1>
                    <p class="text-muted">Manage agents and monitor their performance in your state</p>
                </div>
                <div>
                    <a href="export-agents.php" class="btn btn-success me-2">
                        <i class="bi bi-file-earmark-excel-fill me-2"></i> Export
                    </a>
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addAgentModal">
                        <i class="bi bi-person-plus-fill me-2"></i> Add Agent
                    </button>
                </div>
            </div>
        </div>

        <!-- Stats Cards -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="card stats-card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h5 class="card-title text-muted">Total Agents</h5>
                                <h2 class="mb-0"><?= $totalAgents ?></h2>
                            </div>
                            <div class="align-self-center">
                                <span class="text-primary fs-1">
                                    <i class="bi bi-people-fill"></i>
                                </span>
                            </div>
                        </div>
                        <p class="text-muted mb-0"><span class="text-success">+3</span> from last month</p>
                    </div>
                </div>
            </div>

            <div class="col-md-3">
                <div class="card stats-card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h5 class="card-title text-muted">Active Agents</h5>
                                <h2 class="mb-0"><?= $activeAgents ?></h2>
                            </div>
                            <div class="align-self-center">
                                <span class="text-success fs-1">
                                    <i class="bi bi-person-check-fill"></i>
                                </span>
                            </div>
                        </div>
                        <p class="text-muted mb-0">
                            <?= $totalAgents ? round(($activeAgents / $totalAgents) * 100) : 0 ?>% of total agents
                        </p>
                    </div>
                </div>
            </div>

            <div class="col-md-3">
                <div class="card stats-card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h5 class="card-title text-muted">Businesses Classified</h5>
                                <h2 class="mb-0"><?= $totalBusinesses ?></h2>
                            </div>
                            <div class="align-self-center">
                                <span class="text-info fs-1">
                                    <i class="bi bi-building-fill"></i>
                                </span>
                            </div>
                        </div>
                        <p class="text-muted mb-0"><span class="text-success">+42</span> this month</p>
                    </div>
                </div>
            </div>

            <div class="col-md-3">
                <div class="card stats-card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h5 class="card-title text-muted">Avg. Rating</h5>
                                <h2 class="mb-0"><?= number_format($averageRating, 1) ?></h2>
                            </div>
                            <div class="align-self-center">
                                <span class="text-warning fs-1">
                                    <i class="bi bi-star-fill"></i>
                                </span>
                            </div>
                        </div>
                        <p class="text-muted mb-0">Based on <?= $totalReviews ?> reviews</p>
                    </div>
                </div>
            </div>
        </div>


        <!-- Filters -->
        <div class="card mb-4 p-4">
                <h5 class="card-title">Filter Agents</h5>
            <div class="card-body">

                <form class="row g-3" method="GET">

                    <!-- Search -->
                    <div class="col-md-3">
                        <label class="form-label">Search</label>
                        <input type="text" class="form-control" placeholder="Agent name, email or phone"
                            id="searchInput" name="search" value="<?= htmlspecialchars($search) ?>" />
                    </div>

                    <!-- Status -->
                    <div class="col-md-2">
                        <label class="form-label">Status</label>
                        <select class="form-select" id="statusFilter" name="status">
                            <option value="">All Status</option>
                            <option value="1" <?= $statusFilter === '1' ? 'selected' : '' ?>>Active</option>
                            <option value="0" <?= $statusFilter === '0' ? 'selected' : '' ?>>Inactive</option>
                        </select>
                    </div>

                    <!-- LGA -->
                    <div class="col-md-3">
                        <label class="form-label">Local Government (LGA)</label>
                        <select class="form-select" id="lgaFilter" name="lga">
                            <option value="">All LGAs</option>
                            <?php foreach ($lgas as $lga): ?>
                                <option value="<?= $lga['id'] ?>" <?= $lgaFilter == $lga['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($lga['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Performance (UI ONLY – preserved exactly) -->
                    <div class="col-md-2">
                        <label class="form-label">Performance</label>
                        <select class="form-select" id="performanceFilter">
                            <option value="">All</option>
                            <option value="high">High</option>
                            <option value="medium">Medium</option>
                            <option value="low">Low</option>
                        </select>
                    </div>

                    <!-- Reset page on filter -->
                    <input type="hidden" name="page" value="1">

                    <!-- Submit -->
                    <div class="col-md-2 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary w-100" id="searchBtn">
                            Search
                        </button>
                    </div>

                </form>
            </div>
        </div>

        <!-- Agents Table -->
        <div class="card">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover" id="agentsTable">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Agent Name</th>
                                <th>UserName</th>
                                <th>Contact</th>
                                <th>LGA</th>
                                <th>Businesses</th>
                                <th>Status</th>
                                <th>Performance</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($agents as $index => $agent):
                                $performance = $agent['avg_rating']
                                    ? min(100, round(($agent['avg_rating'] / 5) * 100))
                                    : 0;

                                $barClass = $performance >= 80
                                    ? 'bg-success'
                                    : ($performance >= 60 ? 'bg-warning' : 'bg-danger');
                                ?>
                                <tr>
                                    <td><?= $index + 1 ?></td>

                                    <!-- Agent Name -->
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <?php
                                            $avatar = !empty($agent['profile_image'])
                                                ? htmlspecialchars($agent['profile_image'])
                                                : "https://ui-avatars.com/api/?name=" . urlencode($agent['full_name']) . "&background=0d6efd&color=fff";
                                            ?>
                                            <img src="<?= $avatar ?>" alt="Agent Avatar" class="rounded-circle me-2"
                                                width="32" height="32">
                                            <div>
                                                <div class="fw-bold"><?= htmlspecialchars($agent['full_name']) ?></div>
                                                <small class="text-muted">
                                                    ID: AGT<?= str_pad($agent['id'], 3, '0', STR_PAD_LEFT) ?>
                                                </small>
                                            </div>
                                        </div>
                                    </td>
                                    
                                    <td><div class="fw-bold"><?= htmlspecialchars($agent['username']) ?></div></td>

                                    <!-- Contact -->
                                    <td>
                                        <div><?= htmlspecialchars($agent['email']) ?></div>
                                        <small class="text-muted"><?= htmlspecialchars($agent['phone']) ?></small>
                                    </td>

                                    <!-- LGA -->
                                    <td><?= htmlspecialchars($agent['lga_name'] ?? '-') ?></td>

                                    <!-- Businesses -->
                                    <td>
                                        <div class="fw-bold"><?= (int) $agent['businesses_count'] ?></div>
                                        <small class="text-muted">
                                            Last:
                                            <?= $agent['last_activity']
                                                ? date('j M Y', strtotime($agent['last_activity']))
                                                : 'N/A' ?>
                                        </small>
                                    </td>

                                    <!-- Status -->
                                    <td>
                                        <span
                                            class="status-badge <?= $agent['status'] ? 'status-active' : 'status-inactive' ?>">
                                            <?= $agent['status'] ? 'Active' : 'Inactive' ?>
                                        </span>
                                    </td>

                                    <!-- Performance -->
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <div class="progress flex-grow-1 me-2" style="height: 6px;">
                                                <div class="progress-bar <?= $barClass ?>" role="progressbar"
                                                    style="width: <?= $performance ?>%">
                                                </div>
                                            </div>
                                            <small><?= $performance ?>%</small>
                                        </div>
                                    </td>

                                    <!-- Actions -->
                                    <td>
                                        <div class="btn-group">
                                            <button class="btn btn-sm btn-outline-primary view-performance"
                                                data-bs-toggle="modal" data-bs-target="#performanceModal"
                                                data-name="<?= htmlspecialchars($agent['full_name']) ?>"
                                                data-businesses="<?= (int) $agent['businesses_count'] ?>"
                                                data-rating="<?= (float) $agent['avg_rating'] ?>"
                                                data-performance="<?= $performance ?>"
                                                data-last="<?= $agent['last_activity'] ? date('j M Y', strtotime($agent['last_activity'])) : 'N/A' ?>">
                                                <i class="bi bi-graph-up"></i>
                                            </button>

                                         
                                         <button class="btn btn-sm btn-outline-secondary edit-agent"
    data-bs-toggle="modal" data-bs-target="#editAgentModal"
    data-id="<?= $agent['id'] ?>"
    data-name="<?= htmlspecialchars($agent['full_name']) ?>"
    data-username="<?= htmlspecialchars($agent['username']) ?>"
    data-email="<?= htmlspecialchars($agent['email']) ?>"
    data-phone="<?= htmlspecialchars($agent['phone']) ?>"
    data-lga="<?= (int) $agent['lga_id'] ?>"
    data-status="<?= (int) $agent['status'] ?>">
    Edit
</button>
    
                                            <button class="btn btn-sm btn-outline-danger delete-agent"
                                                data-bs-toggle="modal" data-bs-target="#deleteAgentModal"
                                                data-id="<?= $agent['id'] ?>"
                                                data-name="<?= htmlspecialchars($agent['full_name']) ?>">
                                                <i class="bi bi-trash"></i>
                                            </button>

                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php
                $queryParams = $_GET;
                ?>

                <nav aria-label="Agent pagination">
                    <ul class="pagination justify-content-end mt-3">

                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link"
                                href="?<?= http_build_query(array_merge($queryParams, ['page' => $page - 1])) ?>">
                                Previous
                            </a>
                        </li>

                        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                            <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                                <a class="page-link"
                                    href="?<?= http_build_query(array_merge($queryParams, ['page' => $i])) ?>">
                                    <?= $i ?>
                                </a>
                            </li>
                        <?php endfor; ?>

                        <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                            <a class="page-link"
                                href="?<?= http_build_query(array_merge($queryParams, ['page' => $page + 1])) ?>">
                                Next
                            </a>
                        </li>

                    </ul>
                </nav>

            </div>
        </div>

    </div>
</main>

<!-- Delete Agent Modal -->
<div class="modal fade" id="deleteAgentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-md modal-dialog-centered">
        <div class="modal-content border-0 shadow">

            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i>
                    Delete Agent
                </h5>
                <button class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body text-center">
                <p class="fs-5 mb-2">
                    Are you sure you want to delete
                </p>

                <p class="fw-bold text-danger fs-5" id="deleteAgentName">—</p>

                <p class="text-muted mb-0">
                    This action cannot be undone.
                </p>
            </div>

            <div class="modal-footer justify-content-center">
                <form method="post">
                    <input type="hidden" name="delete_agent" value="1">
                    <input type="hidden" name="agent_id" id="deleteAgentId">

                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        Cancel
                    </button>

                    <button type="submit" class="btn btn-danger">
                        <i class="bi bi-trash me-1"></i> Delete
                    </button>
                </form>
            </div>

        </div>
    </div>
</div>


<!-- Edit Agent Modal -->
<div class="modal fade" id="editAgentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="bi bi-pencil-square me-2"></i>Edit Agent
                </h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <form id="editAgentForm" method="post">

                    <input type="hidden" name="edit_agent" value="1">
                    <input type="hidden" name="agent_id" id="editAgentId">

                    <div class="row g-3">

                        <!-- Name -->
                        <div class="col-md-6">
                            <label class="form-label">Full Name</label>
                            <input type="text" class="form-control" name="full_name" id="editFullName" required>
                        </div>
                        
                        <div class="col-md-6">
    <label class="form-label">Username</label>
    <input type="text" class="form-control" id="editUsername" readonly>
</div>

                        <!-- Email -->
                        <div class="col-md-6">
                            <label class="form-label">Email</label>
                            <input type="email" class="form-control" name="email" id="editEmail" required>
                        </div>

                        <!-- Phone -->
                        <div class="col-md-6">
                            <label class="form-label">Phone</label>
                            <input type="text" class="form-control" name="phone" id="editPhone" required>
                        </div>

                        <!-- LGA -->
                        <div class="col-md-6">
                            <label class="form-label">Local Government (LGA)</label>
                            <select class="form-select" name="lga_id" id="editLga" required>
                                <?php foreach ($lgas as $lga): ?>
                                    <option value="<?= $lga['id'] ?>">
                                        <?= htmlspecialchars($lga['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Status -->
                        <div class="col-md-6">
                            <label class="form-label">Status</label>
                            <select class="form-select" name="status" id="editStatus">
                                <option value="1">Active</option>
                                <option value="0">Inactive</option>
                            </select>
                        </div>

                        <!-- Password (optional) -->
                        <div class="col-md-6">
                            <label class="form-label">New Password (optional)</label>
                            <input type="password" class="form-control" name="password">
                            <div class="form-text">Leave blank to keep current password</div>
                        </div>

                    </div>

                </form>
            </div>

            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary" type="submit" form="editAgentForm">
                    Save Changes
                </button>
            </div>

        </div>
    </div>
</div>


<!-- Performance Report Modal -->
<div class="modal fade" id="performanceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="bi bi-speedometer2 me-2"></i>Agent Performance Report
                </h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">

                <!-- Top Info -->
                <div class="row mb-4">
                    <div class="col-md-6">
                        <p><strong>Agent:</strong> <span id="modalAgentName">—</span></p>
                        <p><strong>Businesses Classified:</strong> <span id="modalBusinessCount">0</span></p>
                    </div>
                    <div class="col-md-6">
                        <p>
                            <strong>Average Rating Accuracy:</strong>
                            <span id="modalAccuracy">0%</span>
                            <i id="performanceIcon" class="bi ms-1"></i>
                        </p>
                        <p><strong>Last Active:</strong> <span id="modalLastActive">—</span></p>
                    </div>
                </div>

                <!-- Metrics -->
                <div class="card">
                    <div class="card-header">
                        <h6 class="card-title mb-0">Performance Metrics</h6>
                    </div>

                    <div class="card-body">
                        <div class="row text-center">

                            <div class="col-md-3">
                                <div class="border rounded p-3">
                                    <h4 class="text-primary" id="metricTotal">0</h4>
                                    <p class="mb-0 text-muted">Total Classifications</p>
                                </div>
                            </div>

                            <div class="col-md-3">
                                <div class="border rounded p-3">
                                    <h4 class="text-success" id="metricAccuracy">0%</h4>
                                    <p class="mb-0 text-muted">Accuracy Rate</p>
                                </div>
                            </div>

                            <div class="col-md-3">
                                <div class="border rounded p-3">
                                    <h4 class="text-info" id="metricRating">0.0</h4>
                                    <p class="mb-0 text-muted">Avg. Rating</p>
                                </div>
                            </div>

                            <div class="col-md-3">
                                <div class="border rounded p-3">
                                    <h4 class="text-warning" id="metricMonth">—</h4>
                                    <p class="mb-0 text-muted">This Month</p>
                                </div>
                            </div>

                        </div>

                        <div class="mt-4">
                            <h6>Performance Level</h6>
                            <div class="bg-light border rounded p-3">
                                <canvas id="performanceChart" height="120"></canvas>
                            </div>
                        </div>

                    </div>
                </div>

            </div>

            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button class="btn btn-primary" id="exportCsvBtn">
                    <i class="bi bi-download me-1"></i> Export Report
                </button>
            </div>

        </div>
    </div>
</div>


<!-- Add Agent Modal -->
<div class="modal fade" id="addAgentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title">Add New Agent</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <form id="addAgentForm" method="post">

                    <div class="row g-3">

                        <!-- Agent Name -->
                        <div class="col-md-6">
    <label class="form-label">Full Name</label>
    <input type="text" class="form-control" name="full_name" required />
</div>

<div class="col-md-6">
    <label class="form-label">Username</label>
    <input type="text" class="form-control" name="username" required placeholder="e.g. zainab" />
    <small class="text-muted">3 digits will be added automatically</small>
</div>

                        <!-- Email -->
                        <div class="col-md-6">
                            <label class="form-label">Email</label>
                            <input type="email" class="form-control" name="email" required />
                        </div>

                        <!-- Phone -->
                        <div class="col-md-6">
                            <label class="form-label">Phone</label>
                            <input type="tel" class="form-control" name="phone" required />
                        </div>

                        <!-- State (locked to admin state) -->
                        <?php
                        // Get logged in state id
                        $stateId = $_SESSION['state_id'] ?? null;
                        $stateName = 'Selected State';

                        if ($stateId) {
                            $stmtState = $db->prepare("SELECT name FROM states WHERE id = ?");
                            $stmtState->execute([$stateId]);
                            $state = $stmtState->fetch(PDO::FETCH_ASSOC);

                            if ($state) {
                                $stateName = $state['name'];
                            }
                        }
                        ?>

                        <div class="col-md-6">
                            <label class="form-label">State</label>

                            <!-- Display state name (not editable) -->
                            <input type="text" class="form-control" value="<?= htmlspecialchars($stateName) ?>"
                                readonly>

                            <!-- Hidden field for actual state id -->
                            <input type="hidden" name="state_id" id="stateAdd"
                                value="<?= htmlspecialchars($stateId) ?>">
                        </div>

                        <!-- LGA -->
                        <div class="col-md-6">
                            <label class="form-label">Local Government (LGA)</label>
                            <select class="form-select" name="lga_id" required>
                                <option value="" selected disabled>Choose LGA</option>
                                <?php foreach ($lgas as $lga): ?>
                                    <option value="<?= $lga['id'] ?>">
                                        <?= htmlspecialchars($lga['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Password -->
                        <div class="col-md-6">
                            <label class="form-label">Password</label>

                            <div class="input-group">
                                <input type="password" class="form-control" name="password" id="passwordField"
                                    minlength="8" required />
                                <button class="btn btn-outline-secondary" type="button" id="togglePassword">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>

                            <div class="form-text">
                                Password must be at least 8 characters
                            </div>
                        </div>

                        <!-- Hidden role -->
                        <input type="hidden" name="role" value="3">

                    </div>

                </form>
            </div>

            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">
                    Cancel
                </button>
                <button class="btn btn-primary" type="submit" form="addAgentForm">
                    Add Agent
                </button>
            </div>

        </div>
    </div>
</div>

<script>
    let performanceChart = null;

    document.querySelectorAll('.view-performance').forEach(btn => {
        btn.addEventListener('click', () => {

            const performance = parseInt(btn.dataset.performance || 0);

            const ctx = document.getElementById('performanceChart').getContext('2d');

            // Destroy old chart (important!)
            if (performanceChart) {
                performanceChart.destroy();
            }

            let color = '#dc3545'; // red
            let label = 'Low';

            if (performance >= 80) {
                color = '#198754'; // green
                label = 'High';
            } else if (performance >= 60) {
                color = '#ffc107'; // yellow
                label = 'Medium';
            }

            performanceChart = new Chart(ctx, {
                type: 'doughnut',
                data: {
                    labels: ['Performance', 'Remaining'],
                    datasets: [{
                        data: [performance, 100 - performance],
                        backgroundColor: [color, '#e9ecef'],
                        borderWidth: 0
                    }]
                },
                options: {
                    cutout: '70%',
                    plugins: {
                        legend: { display: false },
                        tooltip: { enabled: false }
                    }
                }
            });

        });
    });
</script>


<script>
    document.querySelectorAll('.view-performance').forEach(btn => {
        btn.addEventListener('click', () => {

            const name = btn.dataset.name;
            const businesses = btn.dataset.businesses;
            const rating = parseFloat(btn.dataset.rating || 0);
            const performance = parseInt(btn.dataset.performance || 0);
            const lastActive = btn.dataset.last;

            // Text updates
            document.getElementById('modalAgentName').innerText = name;
            document.getElementById('modalBusinessCount').innerText = businesses;
            document.getElementById('modalAccuracy').innerText = performance + '%';
            document.getElementById('modalLastActive').innerText = lastActive;

            document.getElementById('metricTotal').innerText = businesses;
            document.getElementById('metricAccuracy').innerText = performance + '%';
            document.getElementById('metricRating').innerText = rating.toFixed(1);
            document.getElementById('metricMonth').innerText = Math.floor(businesses / 2);

            // Progress bar
            const bar = document.getElementById('modalProgressBar');
            bar.style.width = performance + '%';
            bar.className = 'progress-bar';

            const icon = document.getElementById('performanceIcon');
            icon.className = 'bi ms-1';

            if (performance >= 80) {
                bar.classList.add('bg-success');
                icon.classList.add('bi-emoji-smile', 'text-success');
            } else if (performance >= 60) {
                bar.classList.add('bg-warning');
                icon.classList.add('bi-emoji-neutral', 'text-warning');
            } else {
                bar.classList.add('bg-danger');
                icon.classList.add('bi-emoji-frown', 'text-danger');
            }
        });
    });
</script>

<script>
    document.querySelectorAll('.edit-agent').forEach(btn => {
        btn.addEventListener('click', () => {

            document.getElementById('editAgentId').value = btn.dataset.id;
            document.getElementById('editFullName').value = btn.dataset.name;
            document.getElementById('editUsername').value = btn.dataset.username;
            document.getElementById('editEmail').value = btn.dataset.email;
            document.getElementById('editPhone').value = btn.dataset.phone;
            document.getElementById('editLga').value = btn.dataset.lga;
            document.getElementById('editStatus').value = btn.dataset.status;

        });
    });
</script>

<script>
    document.getElementById('togglePassword')?.addEventListener('click', function () {
        const field = document.getElementById('passwordField');
        const icon = this.querySelector('i');

        if (field.type === 'password') {
            field.type = 'text';
            icon.classList.replace('bi-eye', 'bi-eye-slash');
        } else {
            field.type = 'password';
            icon.classList.replace('bi-eye-slash', 'bi-eye');
        }
    });
</script>

<script>
    document.querySelectorAll('.delete-agent').forEach(btn => {
        btn.addEventListener('click', () => {
            document.getElementById('deleteAgentId').value = btn.dataset.id;
            document.getElementById('deleteAgentName').innerText = btn.dataset.name;
        });
    });
</script>

<script>
    document.getElementById('exportCsvBtn')?.addEventListener('click', () => {
        const rows = [
            ["Agent", document.getElementById('modalAgentName').innerText],
            ["Businesses", document.getElementById('metricTotal').innerText],
            ["Accuracy", document.getElementById('metricAccuracy').innerText],
            ["Rating", document.getElementById('metricRating').innerText],
            ["Last Active", document.getElementById('modalLastActive').innerText],
        ];

        let csv = rows.map(r => `"${r[0]}","${r[1]}"`).join("\n");

        const blob = new Blob([csv], { type: "text/csv" });
        const url = URL.createObjectURL(blob);

        const a = document.createElement('a');
        a.href = url;
        a.download = "agent_performance_report.csv";
        a.click();

        URL.revokeObjectURL(url);
    });
</script>



<?php include "../../includes/footer.php"; ?>