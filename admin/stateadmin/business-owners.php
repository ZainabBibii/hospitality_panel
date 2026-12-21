<?php
$page_title = "Business Owner Management";

require_once "../../config/auth.php";
requireRole(ROLE_STATEADMIN);
require_once "../../config/db.php";

$stateId = $_SESSION['state_id'] ?? null;
if (!$stateId) {
    die("State not assigned.");
}

/* ============================
| HANDLE ACTIONS (POST)
============================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax'])) {
    header('Content-Type: application/json');

    try {
        $action = (string) ($_POST['action'] ?? '');

        // Every action except "add" works on an existing owner: it must be a
        // business owner (role 4) who belongs to THIS state. Without this
        // check any user id – even the Super Admin – could be edited,
        // deleted or have its password reset.
        if ($action !== 'add_owner') {
            $targetId = (int) ($_POST['owner_id'] ?? 0);
            $check = $db->prepare("
                SELECT COUNT(*) FROM users u
                WHERE u.id = ? AND u.role = 4
                  AND (u.state_id = ? OR EXISTS (
                        SELECT 1 FROM services s WHERE s.owner_id = u.id AND s.state_id = ?))
            ");
            $check->execute([$targetId, $stateId, $stateId]);
            if (!$targetId || !$check->fetchColumn()) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Business owner not found in your state.']);
                exit;
            }
            $_POST['owner_id'] = $targetId;
        }

        switch ($action) {

            case 'add_owner':
                $username = strtolower(substr($_POST['firstName'], 0, 3)) . rand(100, 999);
                $passwordPlain = 'amenahospitality123';

                $stmt = $db->prepare("
                    INSERT INTO users 
                    (full_name,email,phone,username,password,role,state_id,lga_id,status,approved)
                    VALUES (?,?,?,?,?,4,?,?,1,0)
                ");
                $stmt->execute([
                    $_POST['firstName'] . ' ' . $_POST['lastName'],
                    $_POST['email'],
                    $_POST['phone'],
                    $username,
                    password_hash($passwordPlain, PASSWORD_BCRYPT),
                    $_SESSION['state_id'],
                    $_POST['lga']
                ]);

                $ownerId = $db->lastInsertId();

                $db->prepare("
                    INSERT INTO services
                    (business_name, owner_id, category_id, state_id, lga_id, address)
                    VALUES (?,?,?,?,?,?)
                ")->execute([
                            $_POST['businessName'],
                            $ownerId,
                            $_POST['businessType'],
                            $_SESSION['state_id'],
                            $_POST['lga'],
                            $_POST['address']
                        ]);

                echo json_encode(['success' => true]);
                break;

            case 'edit_owner':
                $status = 1;
                $approved = 1;

                if ($_POST['status'] === 'Suspended') {
                    $status = 0;
                }
                if ($_POST['status'] === 'Pending') {
                    $approved = 0;
                }
                if ($_POST['status'] === 'Inactive') {
                    $status = 0;
                    $approved = 0;
                }

                $db->prepare("
    UPDATE users SET
    full_name=?, email=?, phone=?, username=?, status=?, approved=?
    WHERE id=?
")->execute([
                            $_POST['firstName'] . ' ' . $_POST['lastName'],
                            $_POST['email'],
                            $_POST['phone'],
                            $_POST['username'],
                            $status,
                            $approved,
                            $_POST['owner_id']
                        ]);


                if (!empty($_POST['password'])) {
                    $db->prepare("UPDATE users SET password=? WHERE id=?")
                        ->execute([
                            password_hash($_POST['password'], PASSWORD_BCRYPT),
                            $_POST['owner_id']
                        ]);
                }

                $db->prepare("
                    UPDATE services SET
                    business_name=?, category_id=?, lga_id=?, address=?
                    WHERE owner_id=? AND state_id=?
                ")->execute([
                            $_POST['businessName'],
                            $_POST['businessType'],
                            $_POST['lga'],
                            $_POST['address'],
                            $_POST['owner_id'],
                            $stateId
                        ]);

                echo json_encode(['success' => true]);
                break;

            case 'suspend_owner':
                $db->prepare("UPDATE users SET status=0 WHERE id=?")
                    ->execute([$_POST['owner_id']]);
                echo json_encode(['success' => true]);
                break;

            case 'activate_owner':
                $db->prepare("UPDATE users SET status=1, approved=1 WHERE id=?")
                    ->execute([$_POST['owner_id']]);
                echo json_encode(['success' => true]);
                break;

            case 'verify_owner':
                $db->prepare("UPDATE users SET approved=1 WHERE id=?")
                    ->execute([$_POST['owner_id']]);
                echo json_encode(['success' => true]);
                break;

            case 'delete_owner':
                $db->prepare("DELETE FROM users WHERE id=?")
                    ->execute([$_POST['owner_id']]);
                echo json_encode(['success' => true]);
                break;
            case 'reveal_password':

                $plain = bin2hex(random_bytes(4)) . '!A1'; // strong temp password
                $hash = password_hash($plain, PASSWORD_BCRYPT);

                $db->prepare("
        UPDATE users SET password = ?
        WHERE id = ?
    ")->execute([
                            $hash,
                            $_POST['owner_id']
                        ]);

                echo json_encode([
                    'success' => true,
                    'password' => $plain
                ]);
                break;

            case 'filter_owners':

                $page = max(1, (int) ($_POST['page'] ?? 1));
                $limit = 5;
                $offset = ($page - 1) * $limit;

                $params = [$stateId];
                $where = "u.role=4 AND u.state_id=?";

                /* SEARCH */
                if (!empty($_POST['search'])) {
                    $where .= " AND (
            u.full_name LIKE ? OR
            u.email LIKE ? OR
            s.business_name LIKE ?
        )";
                    $search = '%' . $_POST['search'] . '%';
                    array_push($params, $search, $search, $search);
                }

                /* STATUS */
                if (!empty($_POST['status'])) {
                    match ($_POST['status']) {
                        'active' => $where .= " AND u.status=1 AND u.approved=1",
                        'pending' => $where .= " AND u.approved=0",
                        'suspended' => $where .= " AND u.status=0 AND u.approved=1",
                        'inactive' => $where .= " AND u.status=0 AND u.approved=0",
                        default => null
                    };
                }

                /* BUSINESS TYPE */
                if (!empty($_POST['businessType'])) {
                    $where .= " AND s.category_id=?";
                    $params[] = $_POST['businessType'];
                }

                /* LGA */
                if (!empty($_POST['lga'])) {
                    $where .= " AND s.lga_id=?";
                    $params[] = $_POST['lga'];
                }

                /* COUNT */
                $countStmt = $db->prepare("
        SELECT COUNT(*)
        FROM users u
        LEFT JOIN services s ON s.owner_id=u.id
        WHERE $where
    ");
                $countStmt->execute($params);
                $total = (int) $countStmt->fetchColumn();

                /* DATA */
                $stmt = $db->prepare("
        SELECT 
            u.id,u.full_name,u.email,u.username,u.status,u.approved,u.last_login,u.profile_image,
            s.business_name,
            c.name AS category,
            l.name AS lga
        FROM users u
        LEFT JOIN services s ON s.owner_id=u.id
        LEFT JOIN service_categories c ON c.id=s.category_id
        LEFT JOIN lgas l ON l.id=s.lga_id
        WHERE $where
        ORDER BY u.created_at DESC
        LIMIT $limit OFFSET $offset
    ");
                $stmt->execute($params);

                echo json_encode([
                    'success' => true,
                    'data' => $stmt->fetchAll(PDO::FETCH_ASSOC),
                    'total' => $total,
                    'pages' => ceil($total / $limit)
                ]);
                break;

            case 'export_owners':

                $params = [$stateId];
                $where = "u.role=4 AND u.state_id=?";

                /* SEARCH */
                if (!empty($_POST['search'])) {
                    $where .= " AND (
            u.full_name LIKE ? OR
            u.email LIKE ? OR
            s.business_name LIKE ?
        )";
                    $search = '%' . $_POST['search'] . '%';
                    array_push($params, $search, $search, $search);
                }

                /* STATUS */
                if (!empty($_POST['status'])) {
                    match ($_POST['status']) {
                        'active' => $where .= " AND u.status=1 AND u.approved=1",
                        'pending' => $where .= " AND u.approved=0",
                        'suspended' => $where .= " AND u.status=0 AND u.approved=1",
                        'inactive' => $where .= " AND u.status=0 AND u.approved=0",
                        default => null
                    };
                }

                /* BUSINESS TYPE */
                if (!empty($_POST['businessType'])) {
                    $where .= " AND s.category_id=?";
                    $params[] = $_POST['businessType'];
                }

                /* LGA */
                if (!empty($_POST['lga'])) {
                    $where .= " AND s.lga_id=?";
                    $params[] = $_POST['lga'];
                }

                $stmt = $db->prepare("
        SELECT
            u.full_name,
            u.email,
            u.phone,
            u.username,
            s.business_name,
            c.name AS category,
            l.name AS lga,
            s.address,
            u.status,
            u.approved,
            u.last_login,
            u.created_at
        FROM users u
        LEFT JOIN services s ON s.owner_id=u.id
        LEFT JOIN service_categories c ON c.id=s.category_id
        LEFT JOIN lgas l ON l.id=s.lga_id
        WHERE $where
        ORDER BY u.created_at DESC
    ");
                $stmt->execute($params);

                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

                header('Content-Type: text/csv');
                header('Content-Disposition: attachment; filename="business-owners.csv"');

                $out = fopen('php://output', 'w');

                // CSV HEADERS
                fputcsv($out, [
                    'Owner Name',
                    'Email',
                    'Phone',
                    'Username',
                    'Business Name',
                    'Business Type',
                    'LGA',
                    'Address',
                    'Status',
                    'Last Login',
                    'Created At'
                ]);

                foreach ($rows as $r) {

                    if ($r['status'] == 1 && $r['approved'] == 1) {
                        $status = 'Active';
                    } elseif ($r['status'] == 0 && $r['approved'] == 1) {
                        $status = 'Suspended';
                    } elseif ($r['status'] == 0 && $r['approved'] == 0) {
                        $status = 'Inactive';
                    } else {
                        $status = 'Pending';
                    }

                    fputcsv($out, [
                        $r['full_name'],
                        $r['email'],
                        $r['phone'],
                        $r['username'],
                        $r['business_name'],
                        $r['category'],
                        $r['lga'],
                        $r['address'],
                        $status,
                        $r['last_login'],
                        $r['created_at']
                    ]);
                }

                fclose($out);
                break;

            default:
                throw new Exception("Invalid action.");
                break;
        }
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

/* ============================
| STATS
============================ */

$totalOwners = (int) $db->query("
    SELECT COUNT(*) FROM users
    WHERE role=4 AND state_id={$stateId}
")->fetchColumn();

$activeOwners = (int) $db->query("
    SELECT COUNT(*) FROM users
    WHERE role=4 AND state_id={$stateId}
    AND status=1 AND approved=1
")->fetchColumn();

$suspendedOwners = (int) $db->query("
    SELECT COUNT(*) FROM users
    WHERE role=4 AND state_id={$stateId}
    AND status=0
")->fetchColumn();

$pendingOwners = (int) $db->query("
    SELECT COUNT(*) FROM users
    WHERE role=4 AND state_id={$stateId}
    AND approved=0
")->fetchColumn();

/* ============================
| FILTER DATA
============================ */

$categories = $db->query("SELECT id,name FROM service_categories WHERE status=1")->fetchAll();
$lgas = $db->query("SELECT id,name FROM lgas WHERE state_id={$stateId}")->fetchAll();

/* ============================
| OWNERS LIST
============================ */
$owners = $db->query("
    SELECT 
        u.*, 
        s.business_name,
        s.address,
        s.category_id,
        s.lga_id,
        c.name AS category,
        l.name AS lga
    FROM users u
    LEFT JOIN services s ON s.owner_id = u.id
    LEFT JOIN service_categories c ON c.id = s.category_id
    LEFT JOIN lgas l ON l.id = s.lga_id
    WHERE u.role=4 AND u.state_id={$stateId}
    ORDER BY u.created_at DESC
")->fetchAll(PDO::FETCH_ASSOC);


/* ============================
| STATS EXTRA INFO (DB-BASED)
============================ */

// New owners this month
$newThisMonth = (int) $db->query("
    SELECT COUNT(*) FROM users
    WHERE role=4 
    AND state_id={$stateId}
    AND MONTH(created_at)=MONTH(CURRENT_DATE())
    AND YEAR(created_at)=YEAR(CURRENT_DATE())
")->fetchColumn();

// Active rate %
$activeRate = $totalOwners > 0
    ? round(($activeOwners / $totalOwners) * 100)
    : 0;

// Status helper texts
$suspendedText = $suspendedOwners > 0 ? 'Requires attention' : 'All clear';
$pendingText = $pendingOwners > 0 ? 'Awaiting approval' : 'No pending owners';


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

    .status-pending {
        background-color: #fef3cd;
        color: #856404;
    }

    .status-active {
        background-color: #d1fae5;
        color: #065f46;
    }

    .status-suspended {
        background-color: #fee2e2;
        color: #991b1b;
    }

    .status-inactive {
        background-color: #e5e7eb;
        color: #374151;
    }

    .stats-card {
        border-left: 4px solid var(--amenaprimary);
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

    .credentials-box {
        background-color: #f8f9fa;
        border: 1px solid #dee2e6;
        border-radius: 6px;
        padding: 0.75rem;
        font-family: monospace;
    }

    .owner-avatar {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        object-fit: cover;
    }

    .password-field {
        position: relative;
    }

    .password-toggle {
        position: absolute;
        right: 10px;
        top: 50%;
        transform: translateY(-50%);
        background: none;
        border: none;
        color: #6c757d;
        cursor: pointer;
    }
</style>

<!--begin::App Main-->
<main class="app-main">
    <div class="container-fluid py-4">

        <!-- Page Header -->
        <div class="page-header">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h1 class="h2 fw-bold text-primary">Business Owner Management</h1>
                    <p class="text-muted">Manage business owner accounts, credentials, and access permissions</p>
                </div>
                <div>
                    <button class="btn btn-outline-primary" id="exportOwnersBtn">
                        <i class="bi bi-download"></i> Export Owners
                    </button>
                </div>
            </div>
        </div>

        <!-- Stats Cards -->
        <div class="row mb-4">
            <!-- Total Owners -->
            <div class="col-md-3">
                <div class="card stats-card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h5 class="card-title text-muted">Total Owners</h5>
                                <h2 class="mb-0"><?= $totalOwners ?></h2>
                            </div>
                            <div class="align-self-center">
                                <span class="text-primary fs-1">
                                    <i class="bi bi-people-fill"></i>
                                </span>
                            </div>
                        </div>
                        <p class="text-muted mb-0">
                            <span class="text-success">+<?= $newThisMonth ?></span> this month
                        </p>
                    </div>
                </div>
            </div>

            <!-- Active Owners -->
            <div class="col-md-3">
                <div class="card stats-card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h5 class="card-title text-muted">Active Owners</h5>
                                <h2 class="mb-0"><?= $activeOwners ?></h2>
                            </div>
                            <div class="align-self-center">
                                <span class="text-success fs-1">
                                    <i class="bi bi-person-check"></i>
                                </span>
                            </div>
                        </div>
                        <p class="text-muted mb-0"><?= $activeRate ?>% active rate</p>
                    </div>
                </div>
            </div>

            <!-- Suspended -->
            <div class="col-md-3">
                <div class="card stats-card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h5 class="card-title text-muted">Suspended</h5>
                                <h2 class="mb-0"><?= $suspendedOwners ?></h2>
                            </div>
                            <div class="align-self-center">
                                <span class="text-danger fs-1">
                                    <i class="bi bi-person-x"></i>
                                </span>
                            </div>
                        </div>
                        <p class="text-muted mb-0"><?= $suspendedText ?></p>
                    </div>
                </div>
            </div>

            <!-- Pending -->
            <div class="col-md-3">
                <div class="card stats-card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h5 class="card-title text-muted">Pending Verification</h5>
                                <h2 class="mb-0"><?= $pendingOwners ?></h2>
                            </div>
                            <div class="align-self-center">
                                <span class="text-warning fs-1">
                                    <i class="bi bi-clock-history"></i>
                                </span>
                            </div>
                        </div>
                        <p class="text-muted mb-0"><?= $pendingText ?></p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filters -->
        <div class="card mb-4 p-4">
                <h5 class="card-title">Filter Owners</h5>
            <div class="card-body">
                <form class="row g-3" onsubmit="return false">

                    <div class="col-md-3">
                        <label class="form-label">Search</label>
                        <input type="text" class="form-control" placeholder="Owner name, email or business"
                            id="searchInput">
                    </div>

                    <div class="col-md-2">
                        <label class="form-label">Status</label>
                        <select class="form-select" id="statusFilter">
                            <option value="">All Status</option>
                            <option value="active">Active</option>
                            <option value="pending">Pending</option>
                            <option value="suspended">Suspended</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">Business Type</label>
                        <select class="form-select" id="businessTypeFilter">
                            <option value="">All Types</option>
                            <?php foreach ($categories as $c): ?>
                                <option value="<?= $c['id'] ?>">
                                    <?= esc($c['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-2">
                        <label class="form-label">Local Government (LGA)</label>
                        <select class="form-select" id="lgaFilter">
                            <option value="">All LGAs</option>
                            <?php foreach ($lgas as $l): ?>
                                <option value="<?= $l['id'] ?>">
                                    <?= esc($l['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-2 d-flex align-items-end">
                        <button type="button" class="btn btn-primary w-100" id="searchBtn">
                            Search
                        </button>
                    </div>

                </form>
            </div>
        </div>

        <!-- Owners Table -->
        <div class="card">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover" id="ownersTable">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Owner</th>
                                <th>Business</th>
                                <th>Credentials</th>
                                <th>Status</th>
                                <th>Last Login</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($owners as $i => $o):

                                $avatar = !empty($o['profile_image'])
                                    ? $o['profile_image']
                                    : 'https://ui-avatars.com/api/?name=' . urlencode($o['full_name']);

                                if ($o['status'] == 1 && $o['approved'] == 1) {
                                    $statusClass = 'status-active';
                                    $statusText = 'Active';
                                } elseif ($o['status'] == 0 && $o['approved'] == 1) {
                                    $statusClass = 'status-suspended';
                                    $statusText = 'Suspended';
                                } elseif ($o['status'] == 0 && $o['approved'] == 0) {
                                    $statusClass = 'status-inactive';
                                    $statusText = 'Inactive';
                                } else {
                                    $statusClass = 'status-pending';
                                    $statusText = 'Pending';
                                }
                                ?>
                                <tr>
                                    <td><?= $i + 1 ?></td>

                                    <td>
                                        <div class="d-flex align-items-center">
                                            <img src="<?= $avatar ?>" class="owner-avatar me-3">
                                            <div>
                                                <div class="fw-bold"><?= esc($o['full_name']) ?></div>
                                                <small class="text-muted"><?= esc($o['email']) ?></small>
                                            </div>
                                        </div>
                                    </td>

                                    <td>
                                        <div class="fw-bold"><?= esc($o['business_name']) ?></div>
                                        <small class="text-muted"><?= esc($o['category']) ?> •
                                            <?= esc($o['lga']) ?></small>
                                    </td>

                                    <td>
                                        <div class="credentials-box">
                                            <div><strong>Username:</strong> <?= esc($o['username']) ?></div>
                                            <div class="password-field">
                                                <strong>Password:</strong>
                                                <span id="password-<?= $o['id'] ?>">••••••••</span>
                                                <button class="password-toggle" data-owner-id="<?= $o['id'] ?>"
                                                    data-target="password-<?= $o['id'] ?>">
                                                    <i class="bi bi-eye"></i>
                                                </button>
                                            </div>
                                        </div>
                                    </td>

                                    <td>
                                        <span class="status-badge <?= $statusClass ?>"><?= $statusText ?></span>
                                    </td>

                                    <td>
                                        <div>
                                            <?= $o['last_login'] ? date('d M Y', strtotime($o['last_login'])) : 'Never' ?>
                                        </div>
                                        <small class="text-muted">
                                            <?= $o['last_login'] ? 'Last login recorded' : 'Account not activated' ?>
                                        </small>
                                    </td>

                                    <td>
                                        <div class="btn-group">
                                            <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal"
                                                data-bs-target="#editOwnerModal"
                                                data-owner='<?= htmlspecialchars(json_encode($o), ENT_QUOTES, "UTF-8") ?>'>
                                                <i class="bi bi-pencil"></i> Edit
                                            </button>

                                            <?php if ($o['status'] == 1): ?>
                                                <button class="btn btn-sm btn-outline-warning" data-bs-toggle="modal"
                                                    data-bs-target="#suspendOwnerModal" data-id="<?= $o['id'] ?>">
                                                    <i class="bi bi-pause-circle"></i> Suspend
                                                </button>
                                            <?php else: ?>
                                                <button class="btn btn-sm btn-outline-success" data-bs-toggle="modal"
                                                    data-bs-target="#activateOwnerModal" data-id="<?= $o['id'] ?>">
                                                    <i class="bi bi-play-circle"></i> Activate
                                                </button>
                                            <?php endif; ?>

                                            <button class="btn btn-sm btn-outline-danger" data-bs-toggle="modal"
                                                data-bs-target="#deleteOwnerModal" data-id="<?= $o['id'] ?>">
                                                <i class="bi bi-trash"></i> Delete
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>

                    </table>
                    <nav>
                        <ul class="pagination justify-content-end mt-3" id="pagination"></ul>
                    </nav>

                </div>
            </div>
        </div>
    </div>
</main>
<!--end::App Main-->

<!-- Add Owner Modal -->
<div class="modal fade" id="addOwnerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add Business Owner</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="addOwnerForm">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">First Name</label>
                            <input type="text" class="form-control" name="firstName" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Last Name</label>
                            <input type="text" class="form-control" name="lastName" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Email</label>
                            <input type="email" class="form-control" name="email" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Phone</label>
                            <input type="tel" class="form-control" name="phone" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Business Name</label>
                            <input type="text" class="form-control" name="businessName" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Business Type</label>
                            <select class="form-select" name="businessType" required>
                                <option value="">Select Type</option>
                                <?php foreach ($categories as $c): ?>
                                    <option value="<?= $c['id'] ?>">
                                        <?= esc($c['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Local Government (LGA)</label>
                            <select class="form-select" name="lga" required>
                                <option value="">Select LGA</option>
                                <?php foreach ($lgas as $l): ?>
                                    <option value="<?= $l['id'] ?>">
                                        <?= esc($l['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Address</label>
                            <input type="text" class="form-control" name="address" required>
                        </div>
                        <div class="col-12">
                            <div class="alert alert-info">
                                <strong>Generated Credentials:</strong><br>
                                <strong>Username:</strong> <span id="generatedUsername">Will be generated
                                    automatically</span><br>
                                <strong>Default Password:</strong> <span id="defaultPassword">amenahospitality123</span>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary" type="submit" form="addOwnerForm">Add Owner</button>
            </div>
        </div>
    </div>
</div>

<!-- Edit Owner Modal -->
<div class="modal fade" id="editOwnerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Edit Business Owner</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="editOwnerForm">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">First Name</label>
                            <input type="text" class="form-control" name="firstName" value="John" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Last Name</label>
                            <input type="text" class="form-control" name="lastName" value="Doe" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Email</label>
                            <input type="email" class="form-control" name="email" value="john@royalsuites.com" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Phone</label>
                            <input type="tel" class="form-control" name="phone" value="08012345678" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Username</label>
                            <input type="text" class="form-control" name="username" value="joh042" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Reset Password</label>
                            <div class="input-group">
                                <input type="password" class="form-control" name="password"
                                    placeholder="Leave blank to keep current">
                                <button class="btn btn-outline-secondary" type="button" id="generatePassword">
                                    <i class="bi bi-arrow-repeat"></i> Generate
                                </button>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Business Name</label>
                            <input type="text" class="form-control" name="businessName" value="Royal Suites Hotel"
                                required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Business Type</label>
                            <select class="form-select" name="businessType" required>
                                <option>Hotel</option>
                                <option>Restaurant</option>
                                <option>Lounge</option>
                                <option>Event Center</option>
                                <option>Resort</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Local Government (LGA)</label>
                            <select class="form-select" name="lga" required>
                                <option>Ikeja</option>
                                <option>Surulere</option>
                                <option>Lagos Island</option>
                                <option>Alimosho</option>
                                <option>Kosofe</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Address</label>
                            <input type="text" class="form-control" name="address" value="123 Luxury Street, Ikeja"
                                required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Status</label>
                            <select class="form-select" name="status" required>
                                <option>Active</option>
                                <option>Pending</option>
                                <option>Suspended</option>
                                <option>Inactive</option>
                            </select>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary" type="submit" form="editOwnerForm">Save Changes</button>
            </div>
        </div>
    </div>
</div>

<!-- Suspend Owner Modal -->
<div class="modal fade" id="suspendOwnerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Suspend Owner Account</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to suspend this owner's account?</p>
                <div class="mb-3">
                    <label class="form-label">Reason for Suspension</label>
                    <textarea class="form-control" rows="3" placeholder="Enter reason..."></textarea>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="notifyOwner">
                    <label class="form-check-label" for="notifyOwner">
                        Notify owner via email
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-warning">Suspend Account</button>
            </div>
        </div>
    </div>
</div>

<!-- Activate Owner Modal -->
<div class="modal fade" id="activateOwnerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Activate Owner Account</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to activate this owner's account?</p>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="sendCredentials">
                    <label class="form-check-label" for="sendCredentials">
                        Send account credentials via email
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-success">Activate Account</button>
            </div>
        </div>
    </div>
</div>

<!-- Delete Owner Modal -->
<div class="modal fade" id="deleteOwnerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Delete Owner Account</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i>
                    <strong>Warning:</strong> This action cannot be undone. All owner data will be permanently deleted.
                </div>
                <p>Are you sure you want to delete this owner's account?</p>
                <div class="mb-3">
                    <label class="form-label">Reason for Deletion</label>
                    <textarea class="form-control" rows="3" placeholder="Enter reason..." required></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-danger">Delete Account</button>
            </div>
        </div>
    </div>
</div>

<!-- Verify Owner Modal -->
<div class="modal fade" id="verifyOwnerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Verify Owner Account</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to verify this owner's account?</p>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="sendWelcomeEmail" checked>
                    <label class="form-check-label" for="sendWelcomeEmail">
                        Send welcome email with login credentials
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-success">Verify Account</button>
            </div>
        </div>
    </div>
</div>

<script>
    /* ============================
       GLOBALS
    ============================ */
    let currentOwnerId = null;

    /* ============================
       AJAX HELPER
    ============================ */
    function postAjax(data) {
        return fetch(location.href, {
            method: "POST",
            headers: { "Content-Type": "application/x-www-form-urlencoded" },
            body: new URLSearchParams(data)
        }).then(r => r.json());
    }

    /* ============================
       PASS OWNER ID INTO ACTION MODALS
    ============================ */
    document.querySelectorAll('[data-id]').forEach(btn => {
        btn.addEventListener('click', () => {
            currentOwnerId = btn.dataset.id;
        });
    });

    /* ============================
       ADD OWNER
    ============================ */
    const addOwnerForm = document.getElementById('addOwnerForm');
    if (addOwnerForm) {
        addOwnerForm.addEventListener('submit', e => {
            e.preventDefault();

            postAjax({
                ajax: 1,
                action: 'add_owner',
                ...Object.fromEntries(new FormData(addOwnerForm))
            }).then(r => {
                if (r.success) {
                    bootstrap.Modal.getInstance(
                        document.getElementById('addOwnerModal')
                    ).hide();
                    location.reload();
                }
            });
        });
    }

    /* ============================
       EDIT OWNER – PREFILL
    ============================ */
    document.querySelectorAll('[data-owner]').forEach(btn => {
        btn.addEventListener('click', () => {
            const o = JSON.parse(btn.dataset.owner);
            const f = document.getElementById('editOwnerForm');

            currentOwnerId = o.id;
            f.dataset.ownerId = o.id;

            const names = (o.full_name || '').split(' ');
            f.firstName.value = names.shift() || '';
            f.lastName.value = names.join(' ') || '';

            f.email.value = o.email || '';
            f.phone.value = o.phone || '';
            f.username.value = o.username || '';
            f.businessName.value = o.business_name || '';
            f.businessType.value = o.category_id || '';
            f.lga.value = o.lga_id || '';
            f.address.value = o.address || '';

            if (o.status == 1 && o.approved == 1) f.status.value = 'Active';
            else if (o.status == 0 && o.approved == 1) f.status.value = 'Suspended';
            else if (o.status == 0 && o.approved == 0) f.status.value = 'Inactive';
            else f.status.value = 'Pending';
        });
    });

    /* ============================
       EDIT OWNER – SUBMIT
    ============================ */
    const editOwnerForm = document.getElementById('editOwnerForm');
    if (editOwnerForm) {
        editOwnerForm.addEventListener('submit', e => {
            e.preventDefault();

            postAjax({
                ajax: 1,
                action: 'edit_owner',
                owner_id: currentOwnerId,
                ...Object.fromEntries(new FormData(editOwnerForm))
            }).then(r => {
                if (r.success) {
                    bootstrap.Modal.getInstance(
                        document.getElementById('editOwnerModal')
                    ).hide();
                    location.reload();
                }
            });
        });
    }

    /* ============================
       ACTION MODALS
    ============================ */
    function bindAction(modalId, btnSelector, action) {
        const btn = document.querySelector(`#${modalId} ${btnSelector}`);
        if (!btn) return;

        btn.addEventListener('click', () => {
            postAjax({
                ajax: 1,
                action: action,
                owner_id: currentOwnerId
            }).then(r => {
                if (r.success) {
                    bootstrap.Modal.getInstance(
                        document.getElementById(modalId)
                    ).hide();
                    location.reload();
                }
            });
        });
    }

    bindAction('suspendOwnerModal', '.btn-warning', 'suspend_owner');
    bindAction('activateOwnerModal', '.btn-success', 'activate_owner');
    bindAction('deleteOwnerModal', '.btn-danger', 'delete_owner');
    bindAction('verifyOwnerModal', '.btn-success', 'verify_owner');

    /* ============================
       PASSWORD GENERATOR (EDIT ONLY)
    ============================ */
    const genPassBtn = document.getElementById('generatePassword');
    if (genPassBtn) {
        genPassBtn.addEventListener('click', () => {
            const charset = "abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*()_+";
            let password = "";
            for (let i = 0; i < 12; i++) {
                password += charset[Math.floor(Math.random() * charset.length)];
            }
            document.querySelector('#editOwnerForm input[name="password"]').value = password;
        });
    }

    /* ============================
       GENERATED USERNAME (ADD FORM UI ONLY)
    ============================ */
    const firstNameInput = document.querySelector('#addOwnerForm input[name="firstName"]');
    const generatedUsername = document.getElementById('generatedUsername');

    if (firstNameInput && generatedUsername) {
        firstNameInput.addEventListener('input', () => {
            const v = firstNameInput.value.trim().toLowerCase();
            if (!v) {
                generatedUsername.textContent = 'Will be generated automatically';
                return;
            }
            const rand = Math.floor(100 + Math.random() * 900);
            generatedUsername.textContent = v.substring(0, 3) + rand;
        });
    }

    /* ============================
       PASSWORD TOGGLE (CREDENTIALS BOX)
    ============================ */
    document.querySelectorAll('.password-toggle').forEach(btn => {
        btn.addEventListener('click', () => {

            const ownerId = btn.dataset.ownerId;
            const targetId = btn.dataset.target;
            const field = document.getElementById(targetId);

            if (!ownerId || !field) return;

            // If already revealed, re-hide
            if (field.dataset.revealed === '1') {
                field.textContent = '••••••••';
                field.dataset.revealed = '0';
                btn.innerHTML = '<i class="bi bi-eye"></i>';
                return;
            }

            // Fetch new password
            postAjax({
                ajax: 1,
                action: 'reveal_password',
                owner_id: ownerId
            }).then(r => {
                if (r.success) {
                    field.textContent = r.password;
                    field.dataset.revealed = '1';
                    btn.innerHTML = '<i class="bi bi-eye-slash"></i>';
                }
            });
        });
    });

    /* ============================
            CLIENT-SIDE FILTER + PAGINATION
    ============================ */

    const rowsPerPage = 5;
    let currentPage = 1;

    const tbody = document.querySelector('#ownersTable tbody');
    const allRows = Array.from(tbody.querySelectorAll('tr'));

    const searchInput = document.getElementById('searchInput');
    const statusFilter = document.getElementById('statusFilter');
    const businessTypeFilter = document.getElementById('businessTypeFilter');
    const lgaFilter = document.getElementById('lgaFilter');
    const pagination = document.getElementById('pagination');

    /* ============================
       FILTER LOGIC
    ============================ */
    function getFilteredRows() {
        const search = searchInput.value.toLowerCase();
        const status = statusFilter.value;
        const businessType = businessTypeFilter.options[businessTypeFilter.selectedIndex]?.text.toLowerCase();
        const lga = lgaFilter.options[lgaFilter.selectedIndex]?.text.toLowerCase();

        return allRows.filter(row => {
            const text = row.innerText.toLowerCase();

            // STATUS
            if (status) {
                const badge = row.querySelector('.status-badge');
                if (!badge || !badge.innerText.toLowerCase().includes(status)) {
                    return false;
                }
            }

            // BUSINESS TYPE
            if (businessTypeFilter.value && !text.includes(businessType)) {
                return false;
            }

            // LGA
            if (lgaFilter.value && !text.includes(lga)) {
                return false;
            }

            // SEARCH
            if (search && !text.includes(search)) {
                return false;
            }

            return true;
        });
    }

    function renderTable() {
        const filtered = getFilteredRows();
        const totalPages = Math.ceil(filtered.length / rowsPerPage);

        allRows.forEach(r => r.style.display = 'none');

        const start = (currentPage - 1) * rowsPerPage;
        const end = start + rowsPerPage;

        filtered.slice(start, end).forEach(r => {
            r.style.display = '';
        });

        renderPagination(totalPages);
    }

    /* ============================
       PAGINATION
    ============================ */
    function renderPagination(totalPages) {
        pagination.innerHTML = '';
        if (totalPages <= 1) return;

        for (let i = 1; i <= totalPages; i++) {
            const li = document.createElement('li');
            li.className = 'page-item ' + (i === currentPage ? 'active' : '');
            li.innerHTML = `<a href="#" class="page-link">${i}</a>`;
            li.onclick = e => {
                e.preventDefault();
                currentPage = i;
                renderTable();
            };
            pagination.appendChild(li);
        }
    }

    /* ============================
       EVENTS
    ============================ */
    document.getElementById('searchBtn').onclick = () => {
        currentPage = 1;
        renderTable();
    };

    [searchInput, statusFilter, businessTypeFilter, lgaFilter].forEach(el => {
        el.addEventListener('change', () => {
            currentPage = 1;
            renderTable();
        });
    });

    searchInput.addEventListener('keyup', e => {
        if (e.key === 'Enter') {
            currentPage = 1;
            renderTable();
        }
    });

    /* ============================
       INIT
    ============================ */
    renderTable();

    document.getElementById('exportOwnersBtn').addEventListener('click', () => {

        const form = document.createElement('form');
        form.method = 'POST';
        form.action = location.href;

        const data = {
            ajax: 1,
            action: 'export_owners',
            search: searchInput.value,
            status: statusFilter.value,
            businessType: businessTypeFilter.value,
            lga: lgaFilter.value
        };

        for (const k in data) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = k;
            input.value = data[k];
            form.appendChild(input);
        }

        document.body.appendChild(form);
        form.submit();
        document.body.removeChild(form);
    });

</script>


<?php include "../../includes/footer.php"; ?>