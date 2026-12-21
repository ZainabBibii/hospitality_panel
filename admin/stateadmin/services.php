<?php
$page_title = "Business Management";

require_once "../../config/auth.php";
requireRole(ROLE_STATEADMIN);
require_once "../../config/db.php";
require_once __DIR__ . "/../../admin/helpers/mailer.php";
require_once __DIR__ . "/../../vendor/tcpdf/tcpdf.php";
require_once __DIR__ . "/../../admin/helpers/certificate.php";
require_once __DIR__ . "/../../config/visibility.php";





$stateId = (int) $_SESSION['state_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    ob_clean();

    try {
        $serviceId = (int) ($_POST['service_id'] ?? 0);

        // A State Admin may only act on facilities in their own state.
        if ($serviceId > 0) {
            $guard = $db->prepare("SELECT state_id FROM services WHERE id = ?");
            $guard->execute([$serviceId]);
            if ((int) $guard->fetchColumn() !== $stateId) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'This facility is not in your state.']);
                exit;
            }
        }

        switch ($_POST['action']) {

            case 'approve':
                $stmt = $db->prepare("
                    UPDATE services 
                    SET status = 'approved',
                        is_public = 1,
                        payment_status = IF(payment_status = 'paid', 'paid', 'pending')
                    WHERE id = ?
                ");
                $stmt->execute([$serviceId]);
                echo json_encode(['success' => true, 'message' => 'Business approved and now visible to end users']);
                break;

            case 'reject':
                $stmt = $db->prepare("
                    UPDATE services 
                    SET status = 'rejected', payment_status = 'rejected' 
                    WHERE id = ?
                ");
                $stmt->execute([$serviceId]);
                echo json_encode(['success' => true, 'message' => 'Business rejected']);
                break;

            case 'set_pending':
                $stmt = $db->prepare("
                    UPDATE services 
                    SET status = 'pending' 
                    WHERE id = ?
                ");
                $stmt->execute([$serviceId]);
                echo json_encode(['success' => true, 'message' => 'Moved to pending']);
                break;
                
                case 'get_dynamic_fields':

    $stmt = $db->prepare("
        SELECT
            f.field_label,
            f.field_type,
            f.field_key,

            a.answer_text,
            a.answer_value,
            a.option_id,

            o.option_label

        FROM service_form_fields f

        LEFT JOIN service_dynamic_answers a
            ON a.field_id = f.id
            AND a.service_id = ?

        LEFT JOIN service_form_field_options o
            ON o.id = a.option_id

        WHERE f.category_id = ?

        AND f.status = 1

        ORDER BY f.sort_order ASC
    ");

    $stmt->execute([
        $serviceId,
        $_POST['category_id']
    ]);

    echo json_encode([
        'success' => true,
        'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)
    ]);

    break;

            case 'confirm_payment':

                // =========================
                // UPDATE PAYMENT
                // =========================
                $stmt = $db->prepare("
        UPDATE services 
        SET payment_status = 'paid', next_payment_date = NULL 
        WHERE id = ?
    ");
                $stmt->execute([$serviceId]);

                // =========================
                // ISSUE + SEND CERTIFICATE
                // (Facility Operator + State Administrators)
                // =========================
                $service = certificate_load_service($db, $serviceId);
                [$eligible, $reason] = $service ? certificate_eligibility($service) : [false, 'Facility not found.'];

                if (!$eligible) {
                    echo json_encode([
                        'success' => true,
                        'message' => 'Payment confirmed. ' . $reason
                    ]);
                    break;
                }

                $result = certificate_send($db, $service, ['owner', 'state']);

                echo json_encode([
                    'success' => true,
                    'message' => $result['sent']
                        ? 'Payment confirmed. Certificate sent to ' . implode(', ', $result['sent']) . '.'
                        : 'Payment confirmed. The certificate could not be e-mailed – use “Send certificate” to retry.',
                    'sent' => $result['sent'],
                    'failed' => $result['failed']
                ]);

                break;


            case 'edit':

                $db->beginTransaction();

                $stmt = $db->prepare("
UPDATE services SET
business_name=?,
description=?,
address=?
WHERE id=?
");

                $stmt->execute([
                    $_POST['business_name'],
                    $_POST['description'],
                    $_POST['address'],
                    $serviceId
                ]);

                if (isset($_POST['questions'])) {

                    foreach ($_POST['questions'] as $qid => $val) {

                        $qid = (int) $qid;

                        $stmt = $db->prepare("
SELECT id FROM rating_questionnaire_answers
WHERE service_id=? AND question_id=?
LIMIT 1
");

                        $stmt->execute([$serviceId, $qid]);
                        $exists = $stmt->fetchColumn();

                        if ($exists) {

                            $stmt = $db->prepare("
UPDATE rating_questionnaire_answers
SET answer_text=?, selected_option_id=?
WHERE id=?
");

                            $stmt->execute([
                                is_numeric($val) ? null : $val,
                                is_numeric($val) ? $val : null,
                                $exists
                            ]);

                        } else {

                            $stmt = $db->prepare("
INSERT INTO rating_questionnaire_answers
(service_id,question_id,answer_text,selected_option_id,score,answered_by,created_at)
VALUES (?,?,?,?,0,'manual',NOW())
");

                            $stmt->execute([
                                $serviceId,
                                $qid,
                                is_numeric($val) ? null : $val,
                                is_numeric($val) ? $val : null
                            ]);

                        }

                    }

                }

                $db->commit();

                echo json_encode([
                    'success' => true,
                    'message' => 'Business & questionnaire updated'
                ]);

                break;


            case 'get_reviews':

                $stmt = $db->prepare("
        SELECT r.*, u.full_name 
        FROM service_reviews r
        LEFT JOIN users u ON u.id = r.user_id
        WHERE r.service_id = ?
        ORDER BY r.created_at DESC
    ");
                $stmt->execute([$serviceId]);

                $reviews = $stmt->fetchAll(PDO::FETCH_ASSOC);

                echo json_encode([
                    'success' => true,
                    'reviews' => $reviews
                ]);
                break;

            case 'send_reminder':

                $stmt = $db->prepare("
        SELECT 
            s.business_name,
            u.email,
            u.full_name
        FROM services s
        JOIN users u ON u.id = s.owner_id
        WHERE s.id = ?
        LIMIT 1
    ");
                $stmt->execute([$serviceId]);
                $data = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$data || empty($data['email'])) {
                    throw new Exception("Owner email not found");
                }

                $variables = [
                    "OWNER_NAME" => $data['full_name'],
                    "BUSINESS_NAME" => $data['business_name'],
                    "STATE" => "Your State"
                ];

                $sent = sendEmailTemplate(
                    $db,
                    'payment',
                    'Payment Reminder',
                    $data['email'],
                    $variables
                );

                if (!$sent) {
                    throw new Exception("Email sending failed");
                }

                echo json_encode([
                    'success' => true,
                    'message' => 'Reminder sent to ' . $data['email']
                ]);

                break;

            case 'get_questionnaire':

                $stmt = $db->prepare("
SELECT
sec.title section_title,
q.id question_id,
q.question_text,
q.question_type,

a.answer_text,
a.selected_option_id,

GROUP_CONCAT(
CONCAT(o.id,'|||',o.option_text)
ORDER BY o.sort_order SEPARATOR '###'
) options

FROM rating_questionnaire_questions q

JOIN rating_questionnaire_sections sec
ON sec.id=q.section_id

LEFT JOIN rating_questionnaire_answers a
ON a.question_id=q.id
AND a.service_id=?

LEFT JOIN rating_questionnaire_options o
ON o.question_id=q.id

WHERE q.service_category_id=?
GROUP BY q.id
ORDER BY sec.sort_order,q.sort_order
");

                $stmt->execute([
                    $serviceId,
                    $_POST['category_id']
                ]);

                echo json_encode([
                    'success' => true,
                    'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)
                ]);

                break;

            default:
                throw new Exception("Invalid action");
        }

    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }

    exit;
}


/* =========================
| STATS
========================= */

/* Total Businesses */
$stmt = $db->prepare("SELECT COUNT(*) FROM services WHERE state_id = ?");
$stmt->execute([$stateId]);
$totalBusinesses = (int) $stmt->fetchColumn();

/* Pending Approval */
$stmt = $db->prepare("
    SELECT COUNT(*) 
    FROM services 
    WHERE state_id = ? AND status = 'pending'
");
$stmt->execute([$stateId]);
$pendingBusinesses = (int) $stmt->fetchColumn();

/* Payment Due */
$stmt = $db->prepare("
    SELECT COUNT(*) 
    FROM services 
    WHERE state_id = ? AND payment_status = 'due'
");
$stmt->execute([$stateId]);
$paymentDue = (int) $stmt->fetchColumn();

/* Average Rating */
$stmt = $db->prepare("
    SELECT COALESCE(AVG(rating),0)
    FROM services
    WHERE state_id = ?
");
$stmt->execute([$stateId]);

$avgRating = (float) $stmt->fetchColumn();


/* =========================
| FILTER DATA
========================= */

$categories = $db->query("SELECT id, name FROM service_categories WHERE status = 1")->fetchAll();
$lgas = $db->prepare("SELECT id, name FROM lgas WHERE state_id = ?");
$lgas->execute([$stateId]);
$lgas = $lgas->fetchAll();

/* =========================
| SERVICES
========================= */

/* Filters from the form (search, status, type, LGA) – previously ignored */
$filterWhere = ["s.state_id = :state_id"];
$filterParams = ['state_id' => $stateId];

$search = trim($_GET['search'] ?? '');
if ($search !== '') {
    $filterWhere[] = "(s.business_name LIKE :q1 OR u.email LIKE :q2 OR u.phone LIKE :q3 OR s.address LIKE :q4)";
    foreach (['q1', 'q2', 'q3', 'q4'] as $k) {
        $filterParams[$k] = "%$search%";
    }
}
if (in_array($_GET['status'] ?? '', ['pending', 'submitted', 'approved', 'rejected', 'suspended', 'onboarded'], true)) {
    $filterWhere[] = "s.status = :status";
    $filterParams['status'] = $_GET['status'];
}
if (!empty($_GET['category_id']) && ctype_digit((string) $_GET['category_id'])) {
    $filterWhere[] = "s.category_id = :category_id";
    $filterParams['category_id'] = (int) $_GET['category_id'];
}
if (!empty($_GET['lga_id']) && ctype_digit((string) $_GET['lga_id'])) {
    $filterWhere[] = "s.lga_id = :lga_id";
    $filterParams['lga_id'] = (int) $_GET['lga_id'];
}
$filterSql = implode(' AND ', $filterWhere);

/* Pagination */
$perPage = 10;
$page = max(1, (int) ($_GET['page'] ?? 1));

$countStmt = $db->prepare("
    SELECT COUNT(*)
    FROM services s
    JOIN users u ON u.id = s.owner_id
    WHERE $filterSql
");
$countStmt->execute($filterParams);
$totalServices = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalServices / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$services = $db->prepare("
    SELECT 
        s.*,
        c.name AS category,
        l.name AS lga_name,
        u.full_name,
        u.email,
        u.phone,
        s.rating AS final_rating,
        COUNT(DISTINCT rqa.id) AS inspections,

       (
    SELECT image_path
    FROM service_images si
    WHERE si.service_id = s.id
    ORDER BY si.sort_order ASC, si.id ASC
    LIMIT 1
) AS service_image,

(
    SELECT JSON_ARRAYAGG(image_path)
    FROM service_images si
    WHERE si.service_id = s.id
) AS service_images

    FROM services s

    JOIN users u ON u.id = s.owner_id

    LEFT JOIN service_categories c 
        ON c.id = s.category_id

    LEFT JOIN lgas l 
        ON l.id = s.lga_id

    LEFT JOIN rating_questionnaire_answers rqa 
        ON rqa.service_id = s.id

    WHERE $filterSql

    GROUP BY s.id

    ORDER BY s.created_at DESC

    LIMIT $perPage OFFSET $offset
");

$services->execute($filterParams);

$services = $services->fetchAll(PDO::FETCH_ASSOC);

/* =========================
| PAYMENTS
========================= */

/* =========================
| PAYMENTS (CORRECTED)
========================= */

$paymentsStmt = $db->prepare("
    SELECT
        s.id AS service_id,
        s.business_name,
        s.registration_fee AS payment_amount,
        s.payment_status,
        s.next_payment_date AS payment_due_date,
        c.name AS category
    FROM services s
    LEFT JOIN service_categories c ON c.id = s.category_id
    WHERE s.state_id = ?
    ORDER BY s.next_payment_date ASC
");
$paymentsStmt->execute([$stateId]);
$payments = $paymentsStmt->fetchAll();


/* =========================
| RATINGS (USING services TABLE)
========================= */

$ratingsStmt = $db->prepare("
    SELECT
        s.id AS service_id,
        s.business_name,
        c.name AS category,
        COALESCE(s.rating, 0) AS rating,
        s.created_at AS last_review_date,
        s.review_count
    FROM services s
    LEFT JOIN service_categories c ON c.id = s.category_id
    WHERE s.state_id = ?
    ORDER BY s.rating DESC, s.created_at DESC
");
$ratingsStmt->execute([$stateId]);
$ratings = $ratingsStmt->fetchAll();

function getStatusClass($status)
{
    return match ($status) {
        'pending' => 'status-pending',
        'approved' => 'status-approved',
        'rejected' => 'status-rejected',
        default => 'status-pending'
    };
}

function getPaymentClass($status)
{
    return match ($status) {
        'paid' => 'status-paid',
        'pending' => 'status-payment-due',
        'overdue' => 'status-payment-due',
        'rejected' => 'status-rejected',
        default => 'status-payment-due'
    };
}

include_once "../../includes/header.php";
include_once "../../includes/stateadmin-sidebar.php";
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

    .status-approved {
        background-color: #d1fae5;
        color: #065f46;
    }

    .status-rejected {
        background-color: #fee2e2;
        color: #991b1b;
    }

    .status-payment-due {
        background-color: #fff3cd;
        color: #856404;
    }

    .status-paid {
        background-color: #d1fae5;
        color: #065f46;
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

    .rating-stars {
        color: #ffc107;
    }

    .tab-content {
        padding-top: 1.5rem;
    }

    .nav-tabs .nav-link.active {
        color: var(--amenaprimary);
        font-weight: 600;
        border-bottom: 3px solid var(--amenaprimary);
    }

    .payment-status {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
    }

    .business-image {
        width: 60px;
        height: 60px;
        object-fit: cover;
        border-radius: 8px;
    }
    
    /* =========================================
VIEW MODAL BEAUTIFUL DESIGN
========================================= */

.business-cover {
    position: relative;
    border-radius: 18px;
    overflow: hidden;
    height: 260px;
    background: #f1f5f9;
}

.business-cover img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.business-overlay {
    position: absolute;
    inset: 0;
    background: linear-gradient(to top,
            rgba(0, 0, 0, 0.75),
            rgba(0, 0, 0, 0.1));
}

.business-overlay-content {
    position: absolute;
    bottom: 20px;
    left: 20px;
    color: white;
}

.business-overlay-content h3 {
    margin: 0;
    font-weight: 700;
}

.business-gallery {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(120px, 1fr));
    gap: 12px;
}

.gallery-item {
    position: relative;
    overflow: hidden;
    border-radius: 14px;
    cursor: pointer;
    height: 110px;
    background: #eee;
    transition: .3s;
}

.gallery-item:hover {
    transform: scale(1.03);
}

.gallery-item img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.info-card {
    background: #f8fafc;
    border-radius: 14px;
    padding: 15px;
    height: 100%;
}

.info-title {
    font-size: 13px;
    color: #64748b;
    margin-bottom: 5px;
}

.info-value {
    font-weight: 600;
    color: #0f172a;
}

.questionnaire-box {
    background: white;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 14px;
    margin-bottom: 12px;
}
</style>

<main class="app-main">
    <div class="container-fluid py-4">

        <!-- Page Header -->
        <div class="page-header">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h1 class="h2 fw-bold text-primary">Business Management</h1>
                    <p class="text-muted">Manage hospitality businesses, ratings, and payments in your state from agent
                        data capturing</p>
                </div>
                <div>
                    <button class="btn btn-success me-2">
                        <i class="bi bi-file-earmark-excel-fill me-2"></i> Export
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
                                <h5 class="card-title text-muted">Total Businesses</h5>
                                <h2 class="mb-0">
                                    <?= $totalBusinesses ?>
                                </h2>
                            </div>
                            <span class="text-primary fs-1"><i class="bi bi-building"></i></span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-3">
                <div class="card stats-card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h5 class="card-title text-muted">Pending Approval</h5>
                                <h2 class="mb-0">
                                    <?= $pendingBusinesses ?>
                                </h2>
                            </div>
                            <span class="text-warning fs-1"><i class="bi bi-clock-history"></i></span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-3">
                <div class="card stats-card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h5 class="card-title text-muted">Payment Due</h5>
                                <h2 class="mb-0">
                                    <?= $paymentDue ?>
                                </h2>
                            </div>
                            <span class="text-danger fs-1"><i class="bi bi-currency-dollar"></i></span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-3">
                <div class="card stats-card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h5 class="card-title text-muted">Avg. Rating</h5>
                                <h2 class="mb-0">
                                    <?= number_format($avgRating, 1) ?>
                                </h2>
                            </div>
                            <span class="text-warning fs-1"><i class="bi bi-star-fill"></i></span>
                        </div>
                    </div>
                </div>
            </div>

        </div>

        <!-- Tabs Navigation -->
        <ul class="nav nav-tabs" id="businessTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" id="businesses-tab" data-bs-toggle="tab" data-bs-target="#businesses"
                    type="button" role="tab" aria-controls="businesses" aria-selected="true">
                    <i class="bi bi-building me-1"></i> All Businesses
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="payments-tab" data-bs-toggle="tab" data-bs-target="#payments" type="button"
                    role="tab" aria-controls="payments" aria-selected="false">
                    <i class="bi bi-currency-dollar me-1"></i> Payments
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" id="ratings-tab" data-bs-toggle="tab" data-bs-target="#ratings" type="button"
                    role="tab" aria-controls="ratings" aria-selected="false">
                    <i class="bi bi-star me-1"></i> Ratings & Reviews
                </button>
            </li>
        </ul>

        <!-- Tab Content -->
        <div class="tab-content" id="businessTabsContent">
            <!-- Businesses Tab -->
            <div class="tab-pane fade show active" id="businesses" role="tabpanel" aria-labelledby="businesses-tab">
                <!-- Filters --> <!-- Filters -->
                <div class="card mb-4 p-4">
                    <h5 class="card-title">Filter Businesses</h5>
                    <div class="card-body">

                        <form class="row g-3" method="get">

                            <!-- Search -->
                            <div class="col-md-3">
                                <label class="form-label">Search</label>
                                <input type="text" class="form-control" placeholder="Business name, email or phone"
                                    id="searchInput" name="search"
                                    value="<?= htmlspecialchars($_GET['search'] ?? '') ?>" />
                            </div>

                            <!-- Status -->
                            <div class="col-md-2">
                                <label class="form-label">Status</label>
                                <select class="form-select" id="statusFilter" name="status">
                                    <option value="">All Status</option>
                                    <option value="pending" <?= ($_GET['status'] ?? '') === 'pending' ? 'selected' : '' ?>>
                                        Pending</option>
                                    <option value="approved" <?= ($_GET['status'] ?? '') === 'approved' ? 'selected' : '' ?>>Approved</option>
                                    <option value="rejected" <?= ($_GET['status'] ?? '') === 'rejected' ? 'selected' : '' ?>>Rejected</option>
                                </select>
                            </div>

                            <!-- Business Type (Dynamic from DB) -->
                            <div class="col-md-3">
                                <label class="form-label">Business Type</label>
                                <select class="form-select" id="typeFilter" name="category_id">
                                    <option value="">All Types</option>
                                    <?php foreach ($categories as $cat): ?>
                                        <option value="<?= $cat['id'] ?>" <?= ((int) ($_GET['category_id'] ?? 0) === (int) $cat['id']) ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($cat['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <!-- LGA (Dynamic from DB) -->
                            <div class="col-md-2">
                                <label class="form-label">Local Government (LGA)</label>
                                <select class="form-select" id="lgaFilter" name="lga_id">
                                    <option value="">All LGAs</option>
                                    <?php foreach ($lgas as $lga): ?>
                                        <option value="<?= $lga['id'] ?>" <?= ((int) ($_GET['lga_id'] ?? 0) === (int) $lga['id']) ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($lga['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <!-- Button -->
                            <div class="col-md-2 d-flex align-items-end">
                                <button type="submit" class="btn btn-primary w-100" id="searchBtn">
                                    Search
                                </button>
                            </div>

                        </form>
                    </div>
                </div>

                <!-- Businesses Table -->
                <div class="card">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover" id="businessesTable">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Business</th>
                                        <th>Contact</th>
                                        <th>Type</th>
                                        <th>LGA</th>
                                        <th>Rating</th>
                                        <th>Status</th>
                                        <th>Payment</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php $i = $offset + 1;
                                    foreach ($services as $s): ?>
                                        <tr>
                                            <td><?= $i++ ?></td>

                                            <td>
                                                <div class="d-flex align-items-center">
                                                   <img src="<?= !empty($s['service_image'])
    ? htmlspecialchars($s['service_image'])
    : '/assets/img/default.png' ?>"
    class="business-image me-3"
    alt="Business">
                                                    <div>
                                                        <div class="fw-bold"><?= esc($s['business_name']) ?></div>
                                                        <small class="text-muted">ID: BUS<?= $s['id'] ?></small>
                                                    </div>
                                                </div>
                                            </td>

                                            <td>
                                                <div><?= esc($s['email']) ?></div>
                                                <small class="text-muted"><?= esc($s['phone']) ?></small>
                                            </td>

                                            <td><?= esc($s['category']) ?></td>
                                            <td><?= esc($s['lga_name']) ?></td>

                                            <!-- Rating -->
                                            <td>
                                                <div class="rating-stars">
                                                    <?php
                                                    $rating = (float) $s['final_rating'];
                                                    for ($x = 1; $x <= 5; $x++) {
                                                        echo '<i class="bi ' . ($rating >= $x ? 'bi-star-fill' : 'bi-star') . '"></i>';
                                                    }
                                                    ?>
                                                </div>
                                                <small><?= number_format($rating, 1) ?> (<?= $s['inspections'] ?>)</small>
                                            </td>

                                            <!-- STATUS -->
                                            <td>
                                                <span class="status-badge <?= getStatusClass($s['status']) ?>">
                                                    <?= ucfirst($s['status']) ?>
                                                </span>
                                            </td>

                                            <!-- PAYMENT -->
                                            <td>
                                                <span class="status-badge <?= getPaymentClass($s['payment_status']) ?>">
                                                    <?= ucfirst($s['payment_status']) ?>
                                                </span>
                                            </td>

                                            <!-- ACTIONS -->
                                            <td>
                                                <div class="btn-group">

                                                    <!-- VIEW -->
                                                    <button class="btn btn-sm btn-outline-primary view-business-btn"
                                                        data-bs-toggle="modal" data-bs-target="#viewBusinessModal"
                                                        data-service='<?= json_encode($s, JSON_HEX_APOS | JSON_HEX_QUOT) ?>'
                                                        title="View full facility profile">
                                                        <i class="bi bi-eye"></i>
                                                    </button>

                                                    <?php [$certOk] = certificate_eligibility($s); ?>
                                                    <?php if ($certOk): ?>
                                                        <!-- CERTIFICATE: DOWNLOAD -->
                                                        <a class="btn btn-sm btn-outline-secondary"
                                                            href="/admin/certificate.php?action=download&service_id=<?= (int) $s['id'] ?>"
                                                            title="Download certificate">
                                                            <i class="bi bi-file-earmark-arrow-down"></i>
                                                        </a>
                                                        <!-- CERTIFICATE: SEND -->
                                                        <button type="button" class="btn btn-sm btn-outline-success cert-send-btn"
                                                            data-id="<?= (int) $s['id'] ?>"
                                                            data-name="<?= esc($s['business_name']) ?>"
                                                            title="Send certificate">
                                                            <i class="bi bi-send"></i>
                                                        </button>
                                                    <?php endif; ?>

                                                    <!-- APPROVE -->
                                                    <?php if ($s['status'] !== 'approved'): ?>
                                                        <button class="btn btn-sm btn-success approve-btn"
                                                            data-bs-toggle="modal" data-bs-target="#approveModal"
                                                            data-id="<?= $s['id'] ?>" title="Approve">
                                                            <i class="bi bi-check-circle"></i>
                                                        </button>
                                                    <?php endif; ?>

                                                    <!-- REJECT -->
                                                    <?php if ($s['status'] !== 'rejected'): ?>
                                                        <button class="btn btn-sm btn-danger reject-btn" data-bs-toggle="modal"
                                                            data-bs-target="#rejectModal" data-id="<?= $s['id'] ?>"
                                                            title="Reject">
                                                            <i class="bi bi-x-circle"></i>
                                                        </button>
                                                    <?php endif; ?>

                                                    <!-- SET PENDING -->
                                                    <?php if ($s['status'] !== 'pending'): ?>
                                                        <button class="btn btn-sm btn-warning pending-btn"
                                                            data-id="<?= $s['id'] ?>" title="Set Pending">
                                                            <i class="bi bi-hourglass-split"></i>
                                                        </button>
                                                    <?php endif; ?>

                                                </div>
                                            </td>

                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
                            <small class="text-muted">
                                <?php if ($totalServices): ?>
                                    Showing <?= $offset + 1 ?>–<?= min($offset + $perPage, $totalServices) ?> of <?= $totalServices ?> businesses
                                <?php else: ?>
                                    No businesses match these filters
                                <?php endif; ?>
                            </small>
                            <?= render_pagination($page, $totalPages) ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Payments Tab -->
            <div class="tab-pane fade" id="payments" role="tabpanel" aria-labelledby="payments-tab">
                <div class="card p-4">
                    <h5 class="card-title">Payment Management</h5>
                    <div class="card-body">

                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Business</th>
                                        <th>Type</th>
                                        <th>Amount</th>
                                        <th>Due Date</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>

                                <tbody>
                                    <?php if (empty($payments)): ?>
                                        <tr>
                                            <td colspan="6" class="text-center text-muted">
                                                No payment records found
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($payments as $p): ?>
                                            <tr>
                                                <td>
                                                    <?= esc($p['business_name']) ?>
                                                </td>

                                                <td>
                                                    <?= esc($p['category']) ?>
                                                </td>

                                                <td>
                                                    ₦
                                                    <?= number_format((float) $p['payment_amount'], 2) ?>
                                                </td>

                                                <td>
                                                    <?= $p['payment_due_date']
                                                        ? date('d M Y', strtotime($p['payment_due_date']))
                                                        : '-' ?>
                                                </td>

                                                <td>
                                                    <span class="status-badge status-<?= esc($p['payment_status']) ?>">
                                                        <?= ucfirst($p['payment_status']) ?>
                                                    </span>
                                                </td>

                                                <td>
                                                    <?php if (in_array($p['payment_status'], ['pending', 'overdue'])): ?>
                                                        <button class="btn btn-sm btn-primary payment-btn" data-bs-toggle="modal"
                                                            data-bs-target="#paymentModal" data-id="<?= $p['service_id'] ?>"
                                                            data-business="<?= esc($p['business_name']) ?>"
                                                            data-amount="<?= $p['payment_amount'] ?>">
                                                            Process Payment
                                                        </button>
                                                        <button class="btn btn-sm btn-outline-secondary reminder-btn"
                                                            data-id="<?= $p['service_id'] ?>">
                                                            Send Reminder
                                                        </button>
                                                    <?php else: ?>
                                                        <button class="btn btn-sm btn-outline-primary receipt-btn"
                                                            data-business="<?= esc($p['business_name']) ?>"
                                                            data-amount="<?= $p['payment_amount'] ?>" data-bs-toggle="modal"
                                                            data-bs-target="#receiptModal">
                                                            View Receipt
                                                        </button>

                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>

                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Ratings Tab -->
            <div class="tab-pane fade" id="ratings" role="tabpanel" aria-labelledby="ratings-tab">
                <div class="card p-4">
                    <h5 class="card-title">Ratings & Reviews</h5>
                    <div class="card-body">

                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Business</th>
                                        <th>Type</th>
                                        <th>Rating</th>
                                        <th>Reviews</th>
                                        <th>Last Review</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>

                                <tbody>
                                    <?php if (empty($ratings)): ?>
                                        <tr>
                                            <td colspan="6" class="text-center text-muted">
                                                No ratings found
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($ratings as $r): ?>
                                            <tr>
                                                <td><?= esc($r['business_name']) ?></td>

                                                <td><?= esc($r['category']) ?></td>

                                                <td>
                                                    <div class="rating-stars">
                                                        <?php
                                                        $rating = (float) $r['rating'];
                                                        for ($i = 1; $i <= 5; $i++) {
                                                            echo '<i class="bi ' . ($rating >= $i ? 'bi-star-fill' : 'bi-star') . '"></i>';
                                                        }
                                                        ?>
                                                    </div>
                                                    <small><?= number_format($rating, 1) ?>/5</small>
                                                </td>

                                                <!-- Reviews count not stored → safe fallback -->
                                                <td>
                                                    <?= (int) $r['review_count'] ?>
                                                </td>


                                                <td>
                                                    <?= $r['last_review_date']
                                                        ? date('d M Y', strtotime($r['last_review_date']))
                                                        : '-' ?>
                                                </td>

                                                <td>
                                                    <button class="btn btn-sm btn-outline-primary reviews-btn"
                                                        data-id="<?= $r['service_id'] ?>" data-bs-toggle="modal"
                                                        data-bs-target="#reviewsModal">
                                                        View Reviews
                                                    </button>

                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>

                            </table>
                        </div>
                    </div>
                </div>
            </div>


        </div>

    </div>
</main>

<div class="modal fade" id="reviewsModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title">Reviews</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body" id="reviewsBody">
                <p class="text-muted">Loading reviews...</p>
            </div>

            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>

        </div>
    </div>
</div>

<div class="modal fade" id="receiptModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title">Payment Receipt</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <p><strong>Business:</strong> <span id="receiptBusiness"></span></p>
                <p><strong>Amount:</strong> ₦<span id="receiptAmount"></span></p>
                <p><strong>Status:</strong> Paid</p>
            </div>

            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>

        </div>
    </div>
</div>


<div class="modal fade" id="viewBusinessModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg">

            <div class="modal-header border-0 pb-0">
                <h4 class="modal-title fw-bold text-primary">
                    Business Details
                </h4>

                <button type="button"
                    class="btn-close"
                    data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">

                <!-- COVER -->
                <div class="business-cover mb-4">

                    <img id="vb-logo" src="">

                    <div class="business-overlay"></div>

                    <div class="business-overlay-content">
                        <span id="vb-status"
                            class="status-badge mb-2 d-inline-block"></span>

                        <h3 id="vb-name"></h3>

                        <div class="small opacity-75">
                            Registered on
                            <span id="vb-date"></span>
                        </div>
                    </div>
                </div>

                <!-- INFO -->
                <div class="row g-3 mb-4">

                    <div class="col-md-3">
                        <div class="info-card">
                            <div class="info-title">Business Type</div>
                            <div class="info-value" id="vb-type"></div>
                        </div>
                    </div>

                    <div class="col-md-3">
                        <div class="info-card">
                            <div class="info-title">LGA</div>
                            <div class="info-value" id="vb-lga"></div>
                        </div>
                    </div>

                    <div class="col-md-3">
                        <div class="info-card">
                            <div class="info-title">Email</div>
                            <div class="info-value" id="vb-email"></div>
                        </div>
                    </div>

                    <div class="col-md-3">
                        <div class="info-card">
                            <div class="info-title">Phone</div>
                            <div class="info-value" id="vb-phone"></div>
                        </div>
                    </div>

                </div>

                <!-- FULL FACILITY PROFILE (address, GPS, operator, rooms & rates, certificate …) -->
                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-body" id="vb-profile">
                        <div class="text-center text-muted py-4"><span class="spinner-border spinner-border-sm me-2"></span>Loading facility profile…</div>
                    </div>
                </div>

                <!-- legacy nodes still filled by existing script -->
                <div class="d-none">
                    <p id="vb-description"></p>
                    <div id="vb-gallery"></div>
                </div>

                <!-- QUESTIONNAIRE -->
                <div class="card border-0 shadow-sm">
                    <div class="card-body">

                        <h5 class="fw-bold mb-3">
                            Questionnaire
                        </h5>

                        <div id="viewQuestionnaireArea">
                            Loading...
                        </div>

                    </div>
                </div>
                
                <!-- DYNAMIC FIELDS -->
<div class="card border-0 shadow-sm mt-4">
    <div class="card-body">

        <h5 class="fw-bold mb-3">
            Service Dynamic Fields
        </h5>

        <div id="viewDynamicFieldsArea">
            Loading...
        </div>

    </div>
</div>

            </div>

            <div class="modal-footer border-0">

                <button class="btn btn-light"
                    data-bs-dismiss="modal">
                    Close
                </button>

                <a class="btn btn-outline-primary" id="vb-full-profile" href="#" target="_blank">
                    <i class="bi bi-box-arrow-up-right me-1"></i>
                    Open full profile
                </a>

                <button class="btn btn-warning edit-btn"
                    data-bs-toggle="modal"
                    data-bs-target="#editBusinessModal">
                    <i class="bi bi-pencil-square me-1"></i>
                    Edit Business
                </button>

            </div>

        </div>
    </div>
</div>

<div class="modal fade" id="approveModal" tabindex="-1">
    <div class="modal-dialog">
        <form id="approveForm" class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title">Approve Business</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <input type="hidden" name="service_id" id="approveServiceId">
                <p>Are you sure you want to approve this business?</p>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success">Approve</button>
            </div>

        </form>
    </div>
</div>

<div class="modal fade" id="rejectModal" tabindex="-1">
    <div class="modal-dialog">
        <form id="rejectForm" class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title">Reject Business</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <input type="hidden" name="service_id" id="rejectServiceId">

                <label class="form-label">Reason</label>
                <textarea name="reason" class="form-control" required></textarea>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger">Reject</button>
            </div>

        </form>
    </div>
</div>

<div class="modal fade" id="paymentModal" tabindex="-1">
    <div class="modal-dialog">
        <form id="paymentForm" class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title">Process Payment</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <input type="hidden" name="service_id" id="paymentServiceId">

                <p><strong>Business:</strong> <span id="paymentBusiness"></span></p>
                <p><strong>Amount:</strong> ₦<span id="paymentAmount"></span></p>

                <label class="form-label">Payment Method</label>
                <select name="method" class="form-select">
                    <option>Bank Transfer</option>
                    <option>Cash</option>
                    <option>POS</option>
                    <option>Online</option>
                </select>

                <label class="form-label mt-2">Reference</label>
                <input name="reference" class="form-control">

                <label class="form-label mt-2">Payment Date</label>
                <input type="date" name="date" class="form-control">
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success">Confirm Payment</button>
            </div>

        </form>
    </div>
</div>

<div class="modal fade" id="editBusinessModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title">Edit Business</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <input type="hidden" id="editServiceId">

                <label class="form-label">Business Name</label>
                <input class="form-control mb-2" id="editBusinessName">

                <label class="form-label">Address</label>
                <input class="form-control mb-2" id="editAddress">

                <label class="form-label">Description</label>
                <textarea class="form-control" id="editDescription"></textarea>

                <hr>
                <h5>Questionnaire Answers</h5>

                <div id="questionnaireArea">
                    Loading...
                </div>
            </div>

            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary" id="saveEditBtn">Save Changes</button>
            </div>

        </div>
    </div>
</div>

<div class="toast-container position-fixed bottom-0 end-0 p-3">
    <div id="appToast" class="toast align-items-center text-bg-primary border-0">
        <div class="d-flex">
            <div class="toast-body" id="toastMsg"></div>
            <button class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {

        /* =========================
           TOAST SETUP
        ========================= */
        const appToast = document.getElementById('appToast');
        const toastMsg = document.getElementById('toastMsg');
        const toast = new bootstrap.Toast(appToast);

        function showToast(message, success = true) {
            appToast.className = 'toast align-items-center border-0 ' +
                (success ? 'text-bg-success' : 'text-bg-danger');
            toastMsg.textContent = message;
            toast.show();
        }

        /* =========================
           CLICK EVENTS (OPEN MODALS + DATA SET)
        ========================= */
        document.addEventListener('click', function (e) {

            const approveBtn = e.target.closest('.approve-btn');
            const rejectBtn = e.target.closest('.reject-btn');
            const paymentBtn = e.target.closest('.payment-btn');
            const receiptBtn = e.target.closest('.receipt-btn');
            const reviewBtn = e.target.closest('.reviews-btn');
            const editBtn = e.target.closest('.edit-btn');
            const viewBtn = e.target.closest('.view-business-btn');

            /* APPROVE MODAL SET */
            if (approveBtn) {
                document.getElementById('approveServiceId').value = approveBtn.dataset.id;
            }

            /* REJECT MODAL SET */
            if (rejectBtn) {
                document.getElementById('rejectServiceId').value = rejectBtn.dataset.id;
            }

            /* PAYMENT MODAL SET */
            if (paymentBtn) {
                document.getElementById('paymentServiceId').value = paymentBtn.dataset.id;
                document.getElementById('paymentBusiness').textContent = paymentBtn.dataset.business;
                document.getElementById('paymentAmount').textContent = paymentBtn.dataset.amount;
            }

            /* RECEIPT */
            if (receiptBtn) {
                document.getElementById('receiptBusiness').textContent = receiptBtn.dataset.business;
                document.getElementById('receiptAmount').textContent = receiptBtn.dataset.amount;
            }

            /* REVIEWS */
            if (reviewBtn) {

                const serviceId = reviewBtn.dataset.id;

                document.getElementById('reviewsBody').innerHTML =
                    '<p class="text-muted">Loading reviews...</p>';

                fetch('', {
                    method: 'POST',
                    body: new URLSearchParams({
                        action: 'get_reviews',
                        service_id: serviceId
                    })
                })
                    .then(res => res.json())
                    .then(data => {

                        if (!data.success || data.reviews.length === 0) {
                            document.getElementById('reviewsBody').innerHTML =
                                '<p class="text-muted">No reviews found</p>';
                            return;
                        }

                        let html = '';

                        data.reviews.forEach(r => {

                            let stars = '';
                            for (let i = 1; i <= 5; i++) {
                                stars += `<i class="bi ${i <= r.rating ? 'bi-star-fill text-warning' : 'bi-star'}"></i>`;
                            }

                            html += `
                <div class="border-bottom mb-3 pb-3">
                    <div class="d-flex justify-content-between">
                        <strong>${r.full_name ?? 'Anonymous'}</strong>
                        <small>${new Date(r.created_at).toLocaleDateString()}</small>
                    </div>

                    <div>${stars}</div>
                    <p class="mb-0 mt-1">${r.review}</p>
                </div>
            `;
                        });

                        document.getElementById('reviewsBody').innerHTML = html;

                    })
                    .catch(() => {
                        document.getElementById('reviewsBody').innerHTML =
                            '<p class="text-danger">Failed to load reviews</p>';
                    });
            }

            /* EDIT */
            if (editBtn) {

                const s = JSON.parse(editBtn.dataset.service);

                document.getElementById('editServiceId').value = s.id;
                document.getElementById('editBusinessName').value = s.business_name || '';
                document.getElementById('editAddress').value = s.address || '';
                document.getElementById('editDescription').value = s.description || '';

                document.getElementById('questionnaireArea').innerHTML = 'Loading...';

                fetch('', {
                    method: 'POST',
                    body: new URLSearchParams({
                        action: 'get_questionnaire',
                        service_id: s.id,
                        category_id: s.category_id
                    })
                })
                    .then(r => r.json())
                    .then(res => {

                        let html = '';
                        let sec = '';

                        res.data.forEach(row => {

                            if (sec !== row.section_title) {
                                sec = row.section_title;
                                html += `<hr><h5>${sec}</h5>`;
                            }

                            html += `<label class="form-label">${row.question_text}</label>`;

                            if (row.question_type === 'single_choice') {

                                html += `<select class="form-select mb-2 qfield" data-id="${row.question_id}">`;

                                html += `<option value="">Select</option>`;

                                if (row.options) {

                                    row.options.split('###').forEach(op => {

                                        let p = op.split('|||');

                                        html += `<option value="${p[0]}" ${(row.selected_option_id == p[0]) ? 'selected' : ''}>${p[1]}</option>`;

                                    });

                                }

                                html += `</select>`;

                            } else {

                                html += `<input class="form-control mb-2 qfield"
data-id="${row.question_id}"
value="${row.answer_text ?? ''}">`;

                            }

                        });

                        questionnaireArea.innerHTML = html;

                    });
            }

           /* VIEW BUSINESS */
if (viewBtn) {

    const data = JSON.parse(viewBtn.dataset.service);

    /* FULL FACILITY PROFILE */
    const profileBox = document.getElementById('vb-profile');
    const profileLink = document.getElementById('vb-full-profile');
    if (profileLink) {
        profileLink.href = '/admin/facility-profile.php?id=' + encodeURIComponent(data.id);
    }
    if (profileBox) {
        profileBox.innerHTML = '<div class="text-center text-muted py-4"><span class="spinner-border spinner-border-sm me-2"></span>Loading facility profile…</div>';
        fetch('/admin/facility-profile.php?partial=1&id=' + encodeURIComponent(data.id), { credentials: 'same-origin' })
            .then(res => res.text())
            .then(html => { profileBox.innerHTML = html; })
            .catch(() => { profileBox.innerHTML = '<div class="alert alert-warning mb-0">Could not load the facility profile.</div>'; });
    }

    /* COVER IMAGE */
   document.getElementById('vb-logo').src =
    data.service_image || '/assets/img/default.png';

    /* DETAILS */
    document.getElementById('vb-name').textContent =
        data.business_name || '-';

    document.getElementById('vb-type').textContent =
        data.category || '-';

    document.getElementById('vb-lga').textContent =
        data.lga_name || '-';

    document.getElementById('vb-email').textContent =
        data.email || '-';

    document.getElementById('vb-phone').textContent =
        data.phone || '-';

    document.getElementById('vb-date').textContent =
        new Date(data.created_at).toLocaleDateString();

    document.getElementById('vb-description').textContent =
        data.description || 'No description available';

    /* STATUS */
    const status = document.getElementById('vb-status');

    status.textContent = data.status;

    status.className =
        'status-badge status-' + data.status;

    /* =====================================
       SERVICE IMAGES
    ===================================== */

    const gallery = document.getElementById('vb-gallery');

    gallery.innerHTML = '';

    let images = [];

    try {
        images = JSON.parse(data.service_images || '[]');
    } catch (e) {
        images = [];
    }

    if (images.length === 0) {

        gallery.innerHTML = `
            <div class="text-muted">
                No service images uploaded
            </div>
        `;

    } else {

        images.forEach(img => {

            let imagePath = img;

            if (!imagePath.startsWith('http')) {

                imagePath = imagePath.replace(/^\/+/, '');

                imagePath = '/' + imagePath;
            }

            gallery.innerHTML += `
                <div class="gallery-item">
                    <a href="${imagePath}"
                       target="_blank">

                        <img src="${imagePath}"
                             loading="lazy">
                    </a>
                </div>
            `;
        });

    }

    /* =====================================
       QUESTIONNAIRE
    ===================================== */

    document.getElementById(
        'viewQuestionnaireArea'
    ).innerHTML = 'Loading...';

    fetch('', {
        method: 'POST',
        body: new URLSearchParams({
            action: 'get_questionnaire',
            service_id: data.id,
            category_id: data.category_id
        })
    })
        .then(r => r.json())
        .then(res => {

            let html = '';
            let sec = '';

            res.data.forEach(row => {

                if (sec !== row.section_title) {

                    sec = row.section_title;

                    html += `
                        <div class="mt-4 mb-3">
                            <h5 class="fw-bold text-primary">
                                ${sec}
                            </h5>
                        </div>
                    `;
                }

                let ans = '-';

                if (
                    row.selected_option_id &&
                    row.options
                ) {

                    row.options
                        .split('###')
                        .forEach(op => {

                            let p = op.split('|||');

                            if (
                                p[0] == row.selected_option_id
                            ) {
                                ans = p[1];
                            }

                        });

                } else {

                    ans = row.answer_text || '-';
                }

                html += `
                    <div class="questionnaire-box">

                        <div class="fw-semibold mb-1">
                            ${row.question_text}
                        </div>

                        <div class="text-muted">
                            ${ans}
                        </div>

                    </div>
                `;
            });

            document.getElementById(
                'viewQuestionnaireArea'
            ).innerHTML = html;

        });
        
        /* =====================================
   DYNAMIC FIELDS
===================================== */

document.getElementById(
    'viewDynamicFieldsArea'
).innerHTML = 'Loading...';

fetch('', {
    method: 'POST',
    body: new URLSearchParams({
        action: 'get_dynamic_fields',
        service_id: data.id,
        category_id: data.category_id
    })
})
.then(r => r.json())
.then(res => {

    let html = '';

    if (!res.success || !res.data.length) {

        html = `
            <div class="text-muted">
                No dynamic fields found
            </div>
        `;

    } else {

        res.data.forEach(field => {

            let answer = '-';

            /* OPTION LABEL */
            if (field.option_label) {

                answer = field.option_label;

            }

            /* ANSWER TEXT */
            else if (field.answer_text) {

                answer = field.answer_text;

            }

            /* ANSWER VALUE */
            else if (field.answer_value) {

                answer = field.answer_value;

            }

            html += `
                <div class="questionnaire-box">

                    <div class="fw-semibold mb-1">
                        ${field.field_label}
                    </div>

                    <div class="text-muted">
                        ${answer}
                    </div>

                </div>
            `;
        });

    }

    document.getElementById(
        'viewDynamicFieldsArea'
    ).innerHTML = html;

})
.catch(() => {

    document.getElementById(
        'viewDynamicFieldsArea'
    ).innerHTML = `
        <div class="text-danger">
            Failed to load dynamic fields
        </div>
    `;

});

}

        });

        /* =========================
           APPROVE FORM SUBMIT
        ========================= */
        const approveForm = document.getElementById('approveForm');
        if (approveForm) {
            approveForm.onsubmit = function (e) {
                e.preventDefault();

                fetch('', {
                    method: 'POST',
                    body: new URLSearchParams({
                        action: 'approve',
                        service_id: document.getElementById('approveServiceId').value
                    })
                })
                    .then(r => r.json())
                    .then(d => {
                        showToast(d.message, d.success);
                        if (d.success) location.reload();
                    });
            };
        }

        /* =========================
           REJECT FORM SUBMIT
        ========================= */
        const rejectForm = document.getElementById('rejectForm');
        if (rejectForm) {
            rejectForm.onsubmit = function (e) {
                e.preventDefault();

                const formData = new FormData(this);
                formData.append('action', 'reject');

                fetch('', {
                    method: 'POST',
                    body: new URLSearchParams(formData)
                })
                    .then(r => r.json())
                    .then(d => {
                        showToast(d.message, d.success);
                        if (d.success) location.reload();
                    });
            };
        }

        /* =========================
           PAYMENT FORM SUBMIT
        ========================= */
        const paymentForm = document.getElementById('paymentForm');

        if (paymentForm) {
            paymentForm.onsubmit = function (e) {
                e.preventDefault();

                fetch('', {
                    method: 'POST',
                    body: new URLSearchParams({
                        action: 'confirm_payment',
                        service_id: document.getElementById('paymentServiceId').value
                    })
                })
                    .then(async (r) => {
                        const text = await r.text();
                        console.log("RAW RESPONSE:", text);

                        try {
                            return JSON.parse(text);
                        } catch (e) {
                            throw new Error(text);
                        }
                    })
                    .then(d => {

                        showToast(d.message, d.success);

                        if (d.success) {

                            const modalEl = document.getElementById('paymentModal');
                            const modal = bootstrap.Modal.getOrCreateInstance(modalEl);

                            // wait for modal to fully close, then reload
                            modalEl.addEventListener('hidden.bs.modal', function () {
                                location.reload();
                            }, { once: true });

                            modal.hide();
                        }
                    })
                    .catch(err => {
                        console.error(err);
                        showToast(err.message || 'Something went wrong', false);
                    });
            };
        }

        /* =========================
           EDIT SAVE
        ========================= */
        const saveEditBtn = document.getElementById('saveEditBtn');
        if (saveEditBtn) {
            saveEditBtn.onclick = function () {

                let fd = new URLSearchParams();

                fd.append('action', 'edit');
                fd.append('service_id', editServiceId.value);
                fd.append('business_name', editBusinessName.value);
                fd.append('address', editAddress.value);
                fd.append('description', editDescription.value);

                document.querySelectorAll('.qfield').forEach(el => {
                    fd.append(`questions[${el.dataset.id}]`, el.value);
                });

                fetch('', {
                    method: 'POST',
                    body: fd
                })
                    .then(r => r.json())
                    .then(d => {

                        showToast(d.message, d.success);

                        if (d.success) location.reload();

                    });

            }
        }

        /* =========================
           SEND REMINDER (NO MODAL)
        ========================= */
        document.addEventListener('click', function (e) {
            const reminderBtn = e.target.closest('.reminder-btn');
            if (reminderBtn) {
                fetch('', {
                    method: 'POST',
                    body: new URLSearchParams({
                        action: 'send_reminder',
                        service_id: reminderBtn.dataset.id
                    })
                })
                    .then(r => r.json())
                    .then(d => showToast(d.message, d.success));
            }
        });

    });

    document.addEventListener('click', function (e) {

        const pendingBtn = e.target.closest('.pending-btn');

        if (pendingBtn) {
            if (!confirm('Move this business to pending?')) return;

            fetch('', {
                method: 'POST',
                body: new URLSearchParams({
                    action: 'set_pending',
                    service_id: pendingBtn.dataset.id
                })
            })
                .then(r => r.json())
                .then(d => {
                    showToast(d.message, d.success);
                    if (d.success) location.reload();
                });
        }

    });
</script>


<script src="/assets/js/certificate-actions.js"></script>
<?php include_once "../../includes/footer.php"; ?>