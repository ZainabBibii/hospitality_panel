<?php
require_once "../../config/auth.php";
requireRole(ROLE_AGENT);
require_once "../../config/db.php";
require_once __DIR__ . "/../../config/uploads.php";
require_once "../../config/visibility.php";

$agentId = (int) ($_SESSION['user_id'] ?? 0);
$stateId = (int) ($_SESSION['state_id'] ?? 0);

if (!$agentId || !$stateId) {
    http_response_code(403);
    exit("Unauthorized");
}


/* =====================================================
| AJAX: SERVICE DETAILS (SAME FILE)
===================================================== */
if (isset($_GET['action']) && $_GET['action'] === 'service_details') {
    header('Content-Type: application/json');
    ob_clean();

    $serviceId = (int) ($_GET['id'] ?? 0);

    // Core service (agent + state locked)
    $stmt = $db->prepare("
        SELECT
            s.*,
            c.name AS category,
            l.name AS lga,
            st.name AS state
        FROM services s
        JOIN service_categories c ON c.id = s.category_id
        JOIN lgas l ON l.id = s.lga_id
        JOIN states st ON st.id = s.state_id
        WHERE s.id = ? AND s.agent_id = ? AND s.state_id = ?
    ");
    $stmt->execute([$serviceId, $agentId, $stateId]);
    $service = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$service) {
        http_response_code(403);
        echo json_encode(['error' => 'Unauthorized']);
        exit;
    }

    // Images
    $service['images'] = db_column($db, "
        SELECT image_path
        FROM service_images
        WHERE service_id = ?
    ", [$serviceId]);

    // Facilities
    $service['facilities'] = db_column($db, "
        SELECT f.name
        FROM service_facilities sf
        JOIN facilities f ON f.id = sf.facility_id
        WHERE sf.service_id = ?
    ", [$serviceId]);

    // Ratings history
    $service['ratings'] = db_rows($db, "
        SELECT r.rating, r.review, r.created_at, u.full_name
        FROM service_reviews r
        JOIN users u ON u.id = r.user_id
        WHERE r.service_id = ?
        ORDER BY r.created_at DESC
    ", [$serviceId]);

    // Payment history
    $service['payments'] = db_rows($db, "
        SELECT type, amount, status, created_at
        FROM transactions
        WHERE service_id = ?
        ORDER BY created_at DESC
    ", [$serviceId]);

    echo json_encode($service);
    exit;
}


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_service'])) {

    $db->beginTransaction();

    try {

        $business_name = $_POST['business_name'] ?? '';
        $owner_id = $_POST['owner_id'] ?? null;
        $category_id = $_POST['category_id'] ?? null;
        $lga_id = $_POST['lga_id'] ?? null;

        $address = $_POST['address'] ?? '';
        $latitude = $_POST['latitude'] ?? null;
        $longitude = $_POST['longitude'] ?? null;

        $description = $_POST['description'] ?? '';
        $number_of_rooms = (int) ($_POST['number_of_rooms'] ?? 0);
        $number_of_floors = (int) ($_POST['number_of_floors'] ?? 0);
        $is_public = (int) ($_POST['is_public'] ?? 0);

        /* Upload Logo */
        $logoPath = null;
        if (upload_was_sent($_FILES['company_logo'] ?? null)) {
            try {
                $logoPath = upload_image($_FILES['company_logo'], 'logos', 'logo');
            } catch (UploadException $e) {
                error_log('[agent services] logo: ' . $e->getMessage());
            }
        }

        /* INSERT SERVICE (ALL COLUMNS) */
        $stmt = $db->prepare("
    INSERT INTO services (
        business_name,
        company_logo,
        owner_id,
        agent_id,
        category_id,
        state_id,
        lga_id,
        description,
        latitude,
        longitude,
        address,
        registration_fee,
        rating,
        review_count,
        status,
        submitted_at,
        is_public,
        duplicate_hash,
        created_at,
        updated_at,
        payment_status,
        next_payment_date,
        questionnaire_completed,
        rating_source,
        number_of_rooms,
        number_of_floors
    ) VALUES (
        ?,?,?,?,?,?,?,?,?,?,
        ?,?,?,?,
        'pending', NULL, ?,
        NULL, NOW(), NOW(),
        'due', NULL,
        0, 'none',
        ?,?
    )
");

        $stmt->execute([
            $business_name,     // 1
            $logoPath,          // 2
            $owner_id,          // 3
            $agentId,           // 4
            $category_id,       // 5
            $stateId,           // 6
            $lga_id,            // 7
            $description,       // 8
            $latitude,          // 9
            $longitude,         // 10
            $address,           // 11
            0,                  // 12 registration_fee
            0,                  // 13 rating
            0,                  // 14 review_count
            $is_public,         // 15
            $number_of_rooms,   // 16
            $number_of_floors   // 17
        ]);

        $serviceId = $db->lastInsertId();

        /* SERVICE IMAGES */
        $uploadErrors = [];
        foreach (upload_images($_FILES['service_images'] ?? null, 'services', 'service', $uploadErrors) as $k => $path) {
            $db->prepare("INSERT INTO service_images (service_id,image_path,sort_order,created_at)
                          VALUES (?,?,?,NOW())")
                ->execute([$serviceId, $path, $k + 1]);
        }

        /* ROOMS */
        if (!empty($_POST['room_name'])) {
            foreach ($_POST['room_name'] as $i => $roomName) {

                $db->prepare("
    INSERT INTO service_room_categories
    (service_id, room_name, price, description,
     room_image, max_guests, total_rooms,
     status, created_at)
    VALUES (?,?,?,?,NULL,?,?, 'active', NOW())
")->execute([
                            $serviceId,
                            $roomName,
                            $_POST['room_price'][$i] ?? 0,
                            $_POST['room_description'][$i] ?? '',
                            $_POST['max_guests'][$i] ?? 0,
                            $_POST['total_rooms'][$i] ?? 0
                        ]);

                $roomId = $db->lastInsertId();

                /* ROOM FACILITIES */
                if (!empty($_POST['room_facilities'][$i])) {
                    foreach ($_POST['room_facilities'][$i] as $fid) {
                        $db->prepare("
                            INSERT INTO room_facilities (room_id,facility_id,created_at)
                            VALUES (?,?,NOW())
                        ")->execute([$roomId, $fid]);
                    }
                }

                /* ROOM IMAGES TABLE */
                if (!empty($_FILES['room_images']['name'][$i])) {

                    foreach (upload_images($_FILES['room_images'], 'rooms', 'room', $uploadErrors, $i) as $imgPath) {
                        $db->prepare("
                            INSERT INTO room_images (room_id,image_path,created_at)
                            VALUES (?,?,NOW())
                        ")->execute([$roomId, $imgPath]);
                    }
                }
            }
        }

        $db->commit();

        echo "<script>
            var newServiceId = $serviceId;
            document.addEventListener('DOMContentLoaded',function(){
                var qModal = new bootstrap.Modal(document.getElementById('questionnaireModal'));
                qModal.show();
                loadQuestions(newServiceId);
            });
        </script>";

    } catch (Throwable $e) {
        $db->rollBack();

        echo "<pre style='background:#111;color:#0f0;padding:15px'>";
        echo "ERROR: " . $e->getMessage() . "\n\n";
        echo $e->getTraceAsString();
        echo "</pre>";
        exit;
    }
}

if (isset($_GET['action']) && $_GET['action'] === 'load_questions') {

    $serviceId = (int) $_GET['service_id'];

    $sections = $db->query("
        SELECT * FROM rating_questionnaire_sections
        WHERE status=1
        ORDER BY sort_order ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    foreach ($sections as &$section) {

        $stmt = $db->prepare("
            SELECT * FROM rating_questionnaire_questions
            WHERE section_id=? AND status=1
            ORDER BY sort_order ASC
        ");
        $stmt->execute([$section['id']]);
        $section['questions'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($section['questions'] as &$q) {

            // Load options
            $opt = $db->prepare("
                SELECT * FROM rating_questionnaire_options
                WHERE question_id=? AND status=1
                ORDER BY sort_order ASC
            ");
            $opt->execute([$q['id']]);
            $q['options'] = $opt->fetchAll(PDO::FETCH_ASSOC);

            // Load facilities mapping
            if ($q['question_type'] === 'facility') {

                $fac = $db->prepare("
                    SELECT f.id, f.name, m.score_if_available
                    FROM rating_questionnaire_facility_map m
                    JOIN facilities f ON f.id = m.facility_id
                    WHERE m.question_id=?
                ");
                $fac->execute([$q['id']]);
                $q['facilities'] = $fac->fetchAll(PDO::FETCH_ASSOC);
            }
        }
    }

    echo json_encode($sections);
    exit;
}

if (isset($_POST['submit_questionnaire'])) {
    header('Content-Type: application/json');

    $serviceId = (int) ($_POST['service_id'] ?? 0);

    // Only the agent who registered the business may rate it, and only
    // before it has been approved.
    $own = $db->prepare("
        SELECT status FROM services
        WHERE id = ? AND agent_id = ? AND state_id = ?
    ");
    $own->execute([$serviceId, $agentId, $stateId]);
    $currentStatus = $own->fetchColumn();

    if ($currentStatus === false) {
        http_response_code(403);
        echo json_encode(['error' => 'Unauthorized']);
        exit;
    }
    if (in_array($currentStatus, ['approved', 'onboarded'], true)) {
        http_response_code(409);
        echo json_encode(['error' => 'This business is already approved and cannot be re-rated.']);
        exit;
    }

    $totalScore = 0;
    $maxScore = 0;

    $questions = $db->query("
        SELECT * FROM rating_questionnaire_questions WHERE status=1
    ")->fetchAll(PDO::FETCH_ASSOC);

    foreach ($questions as $q) {

        $maxScore += $q['max_score'];

        if ($q['question_type'] === 'facility') {

            if (!empty($_POST['facility'][$q['id']])) {
                foreach (array_unique(array_map('intval', (array) $_POST['facility'][$q['id']])) as $fid) {

                    $score = $db->prepare("
                        SELECT score_if_available
                        FROM rating_questionnaire_facility_map
                        WHERE question_id=? AND facility_id=?
                    ");
                    $score->execute([$q['id'], $fid]);
                    $totalScore += (float) $score->fetchColumn();
                }
            }

        } else {
            // never trust a score above the question's maximum
            $answer = (float) ($_POST['answer'][$q['id']] ?? 0);
            $totalScore += max(0, min((float) $q['max_score'], $answer));
        }
    }

    $rating = $maxScore > 0
        ? (int) max(0, min(5, round(($totalScore / $maxScore) * 5)))
        : 0;

    $fee = $db->prepare("SELECT price FROM standard_rate_chart WHERE star_category=?");
    $fee->execute([$rating]);
    $feeAmount = $fee->fetchColumn();

    $db->prepare("
        UPDATE services SET
            rating=?,
            registration_fee=?,
            questionnaire_completed=1,
            status='submitted',
            rating_source='auto',
            next_payment_date=DATE_ADD(NOW(),INTERVAL 1 YEAR)
        WHERE id=?
    ")->execute([$rating, $feeAmount, $serviceId]);

    echo json_encode([
        "rating" => $rating,
        "fee" => $feeAmount,
        "due" => date("Y-m-d", strtotime("+1 year"))
    ]);
    exit;
}

/* ======================================================
| FILTERS
====================================================== */
$search = trim($_GET['search'] ?? '');
$status = $_GET['status'] ?? '';
$categoryId = (int) ($_GET['category_id'] ?? 0);
$lgaId = (int) ($_GET['lga_id'] ?? 0);

/* ======================================================
| STATS (AGENT + STATE)
====================================================== */
$totalBusinesses = (int) db_value($db, "
    SELECT COUNT(*) FROM services
    WHERE agent_id = ? AND state_id = ?
", [$agentId, $stateId]);

$pendingBusinesses = (int) db_value($db, "
    SELECT COUNT(*) FROM services
    WHERE agent_id = ? AND state_id = ? AND status = 'pending'
", [$agentId, $stateId]);

$paymentDue = (int) db_value($db, "
    SELECT COUNT(*) FROM services
    WHERE agent_id = ? AND state_id = ?
    AND payment_status IN ('due','overdue')
", [$agentId, $stateId]);

$avgRating = (float) db_value($db, "
    SELECT IFNULL(AVG(r.rating),0)
    FROM services s
    LEFT JOIN service_reviews r ON r.service_id = s.id
    WHERE s.agent_id = ? AND s.state_id = ?
", [$agentId, $stateId]);

/* ======================================================
| FORM DATA
====================================================== */
$categories = $db->query("SELECT id, name FROM service_categories WHERE status = 1")->fetchAll();

$lgasStmt = $db->prepare("SELECT id, name FROM lgas WHERE state_id = ?");
$lgasStmt->execute([$stateId]);
$lgas = $lgasStmt->fetchAll();

/* ======================================================
| SERVICES (AGENT TABLE)
====================================================== */
$where = ["s.agent_id = ?", "s.state_id = ?"];
$params = [$agentId, $stateId];

if ($search !== '') {
    $where[] = "(s.business_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}
if ($status !== '') {
    $where[] = "s.status = ?";
    $params[] = $status;
}
if ($categoryId) {
    $where[] = "s.category_id = ?";
    $params[] = $categoryId;
}
if ($lgaId) {
    $where[] = "s.lga_id = ?";
    $params[] = $lgaId;
}

$sql = "
SELECT
    s.id,
    s.business_name,
    s.company_logo,
    s.address,
    s.latitude,
    s.longitude,
    s.status,
    s.payment_status,

    c.name AS category,
    l.name AS lga_name,
    st.name AS state_name,

    u.email,
    u.phone,

    IFNULL(AVG(r.rating),0) AS final_rating,
    COUNT(DISTINCT r.id) AS review_count,

    GROUP_CONCAT(DISTINCT si.image_path) AS images_raw,
    GROUP_CONCAT(DISTINCT f.name) AS facilities_raw

FROM services s
LEFT JOIN users u ON u.id = s.owner_id
LEFT JOIN service_categories c ON c.id = s.category_id
LEFT JOIN lgas l ON l.id = s.lga_id
LEFT JOIN states st ON st.id = s.state_id
LEFT JOIN service_reviews r ON r.service_id = s.id
LEFT JOIN service_images si ON si.service_id = s.id
LEFT JOIN service_facilities sf ON sf.service_id = s.id
LEFT JOIN facilities f ON f.id = sf.facility_id

WHERE " . implode(" AND ", $where) . "

GROUP BY s.id
ORDER BY s.created_at DESC
LIMIT %d OFFSET %d
";

/* Pagination */
[$page, $perPage] = pagination_params(10, 50);
$countStmt = $db->prepare("
    SELECT COUNT(*)
    FROM services s
    LEFT JOIN users u ON u.id = s.owner_id
    WHERE " . implode(" AND ", $where));
$countStmt->execute($params);
$servicesTotal = (int) $countStmt->fetchColumn();
$servicesPages = max(1, (int) ceil($servicesTotal / $perPage));
$page = min($page, $servicesPages);
$offset = ($page - 1) * $perPage;

$stmt = $db->prepare(sprintf($sql, $perPage, $offset));
$stmt->execute($params);
$services = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* Parse images + facilities */
foreach ($services as &$s) {
    $s['images'] = !empty($s['images_raw'])
        ? explode(',', $s['images_raw'])
        : [];

    $s['facilities'] = !empty($s['facilities_raw'])
        ? explode(',', $s['facilities_raw'])
        : [];
}

/* ======================================================
| PAYMENTS (VIEW ONLY)
====================================================== */
$stmt = $db->prepare("
SELECT
    s.business_name,
    c.name AS category,
    s.registration_fee AS payment_amount,
    s.next_payment_date AS payment_due_date,
    s.payment_status
FROM services s
JOIN service_categories c ON c.id = s.category_id
WHERE s.agent_id = ? AND s.state_id = ?
ORDER BY s.next_payment_date
");
$stmt->execute([$agentId, $stateId]);
$payments = $stmt->fetchAll();

/* ======================================================
| RATINGS (READ-ONLY)
====================================================== */
$stmt = $db->prepare("
SELECT
    s.id AS service_id,
    s.business_name,
    c.name AS category,
    IFNULL(AVG(r.rating),0) AS rating,
    COUNT(r.id) AS review_count,
    MAX(r.created_at) AS last_review_date
FROM services s
JOIN service_categories c ON c.id = s.category_id
LEFT JOIN service_reviews r ON r.service_id = s.id
WHERE s.agent_id = ? AND s.state_id = ?
GROUP BY s.id
ORDER BY rating DESC
");
$stmt->execute([$agentId, $stateId]);
$ratings = $stmt->fetchAll();

$mapKey = null;

$stmt = $db->prepare("SELECT api_key FROM api_keys 
                      WHERE provider='google_maps' 
                      AND status=1 LIMIT 1");
$stmt->execute();
$mapKey = $stmt->fetchColumn();


include "../../includes/header.php";
include "../../includes/agent-sidebar.php";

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

    .map-container {
        position: relative;
        border-radius: 12px;
        overflow: hidden;
        height: 350px;
        box-shadow: 0 6px 20px rgba(0, 0, 0, 0.08);
    }

    #map {
        width: 100%;
        height: 100%;
    }

    .drag-indicator {
        position: absolute;
        bottom: 10px;
        left: 10px;
        background: rgba(0, 0, 0, 0.6);
        color: white;
        padding: 6px 12px;
        border-radius: 8px;
        font-size: 13px;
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

    .modern-modal {
        border-radius: 16px;
        overflow: hidden;
    }

    .modern-header {
        background: linear-gradient(135deg, #0d5c63, #1a7a83);
        color: white;
    }

    .modern-card {
        background: #ffffff;
        border-radius: 14px;
        padding: 20px;
        margin-bottom: 20px;
        box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
    }

    .modern-input {
        border-radius: 10px;
        padding: 10px;
    }

    .drop-area {
        border: 2px dashed #1a7a83;
        padding: 30px;
        text-align: center;
        border-radius: 12px;
        cursor: pointer;
        transition: 0.3s;
        background: #f9fcfd;
    }

    .drop-area:hover {
        background: #eef7f8;
    }

    .preview-grid {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
        margin-top: 15px;
    }

    .preview-item {
        position: relative;
    }

    .preview-item img {
        width: 100px;
        height: 100px;
        object-fit: cover;
        border-radius: 10px;
    }

    .remove-btn {
        position: absolute;
        top: -5px;
        right: -5px;
        background: red;
        color: white;
        border-radius: 50%;
        border: none;
        width: 22px;
        height: 22px;
        font-size: 12px;
    }
    
    /* Prevent card overflow */
.card{
    overflow:hidden;
}

/* Image container */
.image-group{
    display:flex;
    gap:6px;
    flex-wrap:wrap;
}

/* Table image */
.table-thumb{
    width:40px;
    height:40px;
    object-fit:cover;
    border-radius:6px;
    flex-shrink:0;
}

/* Prevent long text overflow */
.table td{
    white-space:nowrap;
}

/* Allow wrapping where needed */
.table td small{
    white-space:normal;
}

/* Facilities badges wrap */
.table td .badge{
    margin-bottom:3px;
}

/* Mobile table improvements */
@media (max-width:768px){

.table td{
    white-space:normal;
}

.image-group{
    gap:4px;
}

.table-thumb{
    width:32px;
    height:32px;
}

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
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addServiceModal">
                        <i class="bi bi-plus-circle me-1"></i> Add Hospitality Service
                    </button>
                </div>
            </div>
        </div>

        <!-- Stats Cards -->
        <div class="row mb-4">

            <?php
            $stats = [
                ['Total Businesses', $totalBusinesses, 'bi-building', 'text-primary'],
                ['Pending Approval', $pendingBusinesses, 'bi-clock-history', 'text-warning'],
                ['Payment Due', $paymentDue, 'bi-currency-dollar', 'text-danger'],
                ['Avg. Rating', number_format($avgRating, 1), 'bi-star-fill', 'text-warning'],
            ];
            ?>

            <?php foreach ($stats as [$title, $value, $icon, $color]): ?>
                <div class="col-md-3">
                    <div class="card stats-card">
                        <div class="card-body d-flex justify-content-between align-items-center">
                            <div>
                                <h6 class="text-muted"><?= $title ?></h6>
                                <h2 class="mb-0"><?= $value ?></h2>
                            </div>
                            <i class="bi <?= $icon ?> fs-1 <?= $color ?>"></i>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>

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
                <div class="card mb-4">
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
                            <table class="table table-hover align-middle" id="businessesTable">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Business</th>
                                        <th>Images</th>
                                        <th>Facilities</th>
                                        <th>Location</th>
                                        <th>Rating</th>
                                        <th>Status</th>
                                        <th>Payment</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>

                                <tbody>
                                    <?php foreach ($services as $i => $s): ?>
                                        <tr>

                                            <!-- # -->
                                            <td><?= $offset + $i + 1 ?></td>

                                            <!-- Business -->
                                            <td>
                                                <strong><?= esc($s['business_name']) ?></strong><br>
                                                <small class="text-muted">
                                                    <?= esc($s['category']) ?> |
                                                    <?= esc($s['state_name']) ?>, <?= esc($s['lga_name']) ?>
                                                </small>
                                            </td>

                                            <!-- Images -->
                                            <td>
<?php if (!empty($s['images'])): ?>
<div class="image-group">

<?php foreach (array_slice($s['images'],0,3) as $img): ?>

<img src="<?= esc($img) ?>" class="table-thumb">

<?php endforeach; ?>

</div>
<?php else: ?>
<span class="text-muted">No images</span>
<?php endif; ?>
</td>

                                            <!-- Facilities -->
                                            <td>
                                                <?php if (!empty($s['facilities'])): ?>
                                                    <?php foreach ($s['facilities'] as $f): ?>
                                                        <span class="badge bg-secondary me-1"><?= esc($f) ?></span>
                                                    <?php endforeach; ?>
                                                <?php else: ?>
                                                    <span class="text-muted">—</span>
                                                <?php endif; ?>
                                            </td>

                                            <!-- Location -->
                                            <td>
                                                <small>
                                                    <?= esc($s['address']) ?><br>
                                                    <span class="text-muted">
                                                        Lat: <?= esc($s['latitude']) ?> |
                                                        Lng: <?= esc($s['longitude']) ?>
                                                    </span>
                                                </small>
                                            </td>

                                            <!-- Rating -->
                                            <td>
                                                <?php for ($x = 1; $x <= 5; $x++): ?>
                                                    <i
                                                        class="bi <?= $s['final_rating'] >= $x ? 'bi-star-fill text-warning' : 'bi-star text-muted' ?>"></i>
                                                <?php endfor; ?>
                                                <br>
                                                <small class="text-muted">
                                                    <?= number_format($s['final_rating'], 1) ?>/5
                                                    (<?= (int) $s['review_count'] ?>)
                                                </small>
                                            </td>

                                            <!-- Status -->
                                            <td>
                                                <span class="status-badge status-<?= $s['status'] ?>">
                                                    <?= ucfirst($s['status']) ?>
                                                </span>
                                            </td>

                                            <!-- Payment -->
                                            <td>
                                                <span class="status-badge status-<?= $s['payment_status'] ?>">
                                                    <?= ucfirst($s['payment_status']) ?>
                                                </span>
                                            </td>

                                            <!-- Action -->
                                            <td>
                                                <button class="btn btn-sm btn-outline-primary view-business-btn"
                                                    data-id="<?= $s['id'] ?>" data-bs-toggle="modal"
                                                    data-bs-target="#serviceDetailsModal">
                                                    <i class="bi bi-eye"></i>
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <?php if (!$services): ?>
                                        <tr><td colspan="9" class="text-center text-muted py-4">No businesses match these filters.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>

                        </div>
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
                            <small class="text-muted">
                                <?php if ($servicesTotal): ?>
                                    Showing <?= $offset + 1 ?>&ndash;<?= $offset + count($services) ?> of <?= $servicesTotal ?> businesses
                                <?php endif; ?>
                            </small>
                            <?= render_pagination($page, $servicesPages) ?>
                        </div>
                    </div>
                </div>
            </div>
            <!-- Payments Tab -->
            <div class="tab-pane fade" id="payments" role="tabpanel" aria-labelledby="payments-tab">
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title">Payment Management</h5>

                        <div class="table-responsive">
                            <table class="table table-hover align-middle">
                                <thead>
                                    <tr>
                                        <th>Business</th>
                                        <th>Category</th>
                                        <th>Amount</th>
                                        <th>Due Date</th>
                                        <th>Status</th>
                                        <th class="text-end">Action</th>
                                    </tr>
                                </thead>
                                <tbody>

                                    <?php if (empty($payments)): ?>
                                        <tr>
                                            <td colspan="6" class="text-center text-muted py-4">
                                                No payment records found
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($payments as $p): ?>
                                            <tr>
                                                <td>
                                                    <strong><?= esc($p['business_name']) ?></strong>
                                                </td>

                                                <td><?= esc($p['category']) ?></td>

                                                <td>
                                                    ₦<?= number_format((float) $p['payment_amount'], 2) ?>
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

                                                <td class="text-end">
                                                    <?php if (!in_array($p['payment_status'], ['due', 'overdue'])): ?>
                                                        <button class="btn btn-sm btn-outline-primary receipt-btn"
                                                            data-business="<?= esc($p['business_name']) ?>"
                                                            data-amount="<?= number_format($p['payment_amount'], 2) ?>"
                                                            data-bs-toggle="modal" data-bs-target="#receiptModal">
                                                            <i class="bi bi-receipt"></i>
                                                        </button>
                                                    <?php else: ?>
                                                        <span class="text-muted small">—</span>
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
                <div class="card">
                    <div class="card-body">
                        <h5 class="card-title">Ratings & Reviews</h5>

                        <div class="table-responsive">
                            <table class="table table-hover align-middle">
                                <thead>
                                    <tr>
                                        <th>Business</th>
                                        <th>Category</th>
                                        <th>Rating</th>
                                        <th>Reviews</th>
                                        <th>Last Review</th>
                                        <th class="text-end">Action</th>
                                    </tr>
                                </thead>
                                <tbody>

                                    <?php if (empty($ratings)): ?>
                                        <tr>
                                            <td colspan="6" class="text-center text-muted py-4">
                                                No ratings available
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($ratings as $r): ?>
                                            <?php $rating = (float) $r['rating']; ?>
                                            <tr>
                                                <td>
                                                    <strong><?= esc($r['business_name']) ?></strong>
                                                </td>

                                                <td><?= esc($r['category']) ?></td>

                                                <td>
                                                    <div class="rating-stars mb-1">
                                                        <?php for ($i = 1; $i <= 5; $i++): ?>
                                                            <i class="bi <?= $rating >= $i ? 'bi-star-fill' : 'bi-star' ?>"></i>
                                                        <?php endfor; ?>
                                                    </div>
                                                    <small class="text-muted"><?= number_format($rating, 1) ?>/5</small>
                                                </td>

                                                <td>
                                                    <?= (int) $r['review_count'] ?>
                                                </td>

                                                <td>
                                                    <?= $r['last_review_date']
                                                        ? date('d M Y', strtotime($r['last_review_date']))
                                                        : '-' ?>
                                                </td>

                                                <td class="text-end">
                                                    <button class="btn btn-sm btn-outline-primary reviews-btn"
                                                        data-id="<?= (int) $r['service_id'] ?>" data-bs-toggle="modal"
                                                        data-bs-target="#reviewsModal">
                                                        <i class="bi bi-chat-dots"></i>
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

<div class="modal fade" id="serviceDetailsModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title" id="sd-title"></h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">

                <p>
                    <strong>Category:</strong> <span id="sd-category"></span><br>
                    <strong>Status:</strong> <span id="sd-status"></span> |
                    <strong>Payment:</strong> <span id="sd-payment"></span>
                </p>

                <p id="sd-address"></p>

                <hr>

                <h6>Images</h6>
                <div class="row" id="sd-images"></div>

                <hr>

                <h6>Location</h6>
                <iframe id="sd-map" width="100%" height="250" style="border:0"></iframe>

                <hr>

                <h6>Facilities</h6>
                <div id="sd-facilities"></div>

                <hr>

                <h6>Ratings History</h6>
                <table class="table table-sm">
                    <tbody id="sd-ratings"></tbody>
                </table>

                <hr>

                <h6>Payment History</h6>
                <table class="table table-sm">
                    <tbody id="sd-payments"></tbody>
                </table>

            </div>

        </div>
    </div>
</div>

<div class="modal fade" id="addServiceModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content modern-modal">

            <div class="modal-header modern-header">
                <h5 class="modal-title">
                    <i class="bi bi-building me-2"></i>
                    Add Hospitality Service
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            <form method="POST" enctype="multipart/form-data" style="overflow: auto;">
                <div class="modal-body">

                    <!-- BASIC INFO CARD -->
                    <div class="modern-card">
                        <h5>Basic Information</h5>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label>Business Name</label>
                                <input type="text" name="business_name" class="form-control modern-input" required>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label>Owner</label>
                                <select name="owner_id" class="form-select" required>
                                    <?php
                                    $owners = $db->query("SELECT id, full_name FROM users WHERE role = 4")->fetchAll();
                                    foreach ($owners as $o) {
                                        echo "<option value='{$o['id']}'>{$o['full_name']}</option>";
                                    }
                                    ?>
                                </select>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label>Category</label>
                                <select name="category_id" class="form-select" required>
                                    <?php foreach ($categories as $cat): ?>
                                        <option value="<?= $cat['id'] ?>">
                                            <?= esc($cat['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label>LGA</label>
                                <select name="lga_id" class="form-select" required>
                                    <?php foreach ($lgas as $lga): ?>
                                        <option value="<?= $lga['id'] ?>">
                                            <?= esc($lga['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <!-- LOGO UPLOAD -->
                            <div class="col-md-6 mb-3">
                                <label>Company Logo</label>

                                <div class="drop-area" id="logoDrop">
                                    <p>Drag & Drop Logo or Click</p>
                                    <input type="file" name="company_logo" id="logoInput" hidden>
                                </div>

                                <div id="logoPreview" class="preview-grid"></div>
                            </div>
                        </div>
                    </div>

                    <!-- LOCATION -->
                    <div class="modern-card">
                        <h5>Location</h5>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label>Address</label>
                                <input type="text" id="addressInput" name="address"
                                    placeholder="Start typing address..." class="form-control modern-input">
                            </div>

                            <div class="col-md-3 mb-3">
                                <label>Latitude</label>
                                <input type="text" id="latitudeInput" name="latitude" class="form-control modern-input">
                            </div>

                            <div class="col-md-3 mb-3">
                                <label>Longitude</label>
                                <input type="text" id="longitudeInput" name="longitude"
                                    class="form-control modern-input">
                            </div>
                        </div>

                        <!-- MAP PREVIEW -->
                        <div class="map-container mt-3">
                            <div id="map"></div>
                            <div class="drag-indicator">
                                <i class="bi bi-arrows-move"></i> Drag marker to adjust location
                            </div>
                        </div>
                    </div>

                    <!-- SERVICE IMAGES -->
                    <div class="modern-card">
                        <h5>Service Images</h5>

                        <div class="drop-area" id="serviceDrop">
                            <p>Drag & Drop Multiple Images</p>
                            <input type="file" name="service_images[]" id="serviceImagesInput" multiple hidden>
                        </div>

                        <div id="servicePreview" class="preview-grid"></div>
                    </div>

                    <!-- ROOM SECTION -->
                    <div class="modern-card">
                        <div class="d-flex justify-content-between">
                            <h5>Room Categories</h5>
                            <button type="button" class="btn btn-sm btn-primary" onclick="addRoom()">
                                + Add Room
                            </button>
                        </div>

                        <div id="roomWrapper"></div>
                    </div>

                </div>

                <div class="modal-footer modern-footer">
                    <button type="submit" name="save_service" class="btn btn-success px-4">
                        Save & Continue
                    </button>
                </div>
            </form>

        </div>
    </div>
</div>

<div class="modal fade" id="questionnaireModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content modern-modal">

            <div class="modal-header modern-header">
                <div>
                    <h5 class="modal-title mb-0">Hospitality Rating Assessment</h5>
                    <small id="sectionIndicator" class="text-white-50"></small>
                </div>
            </div>

            <div class="modal-body">

                <!-- Progress Bar -->
                <div class="progress mb-4" style="height:6px;">
                    <div class="progress-bar bg-success" id="questionProgress" style="width:0%"></div>
                </div>

                <!-- Dynamic Content -->
                <div id="questionContainer"></div>

            </div>

        </div>
    </div>
</div>

<script>
    function setupDrop(dropId, inputId, previewId, multiple = true) {

        const dropArea = document.getElementById(dropId);
        const input = document.getElementById(inputId);
        const preview = document.getElementById(previewId);

        dropArea.addEventListener('click', () => input.click());

        dropArea.addEventListener('dragover', (e) => {
            e.preventDefault();
            dropArea.style.background = "#e3f4f6";
        });

        dropArea.addEventListener('dragleave', () => {
            dropArea.style.background = "";
        });

        dropArea.addEventListener('drop', (e) => {
            e.preventDefault();
            input.files = e.dataTransfer.files;
            showPreview(input.files);
        });

        input.addEventListener('change', () => {
            showPreview(input.files);
        });

        function showPreview(files) {
            preview.innerHTML = "";
            [...files].forEach((file, index) => {
                const reader = new FileReader();
                reader.onload = function (e) {
                    const div = document.createElement("div");
                    div.classList.add("preview-item");
                    div.innerHTML = `
                    <img src="${e.target.result}">
                    <button type="button" class="remove-btn" onclick="this.parentElement.remove()">×</button>
                `;
                    preview.appendChild(div);
                };
                reader.readAsDataURL(file);
            });
        }
    }

    setupDrop("logoDrop", "logoInput", "logoPreview", false);
    setupDrop("serviceDrop", "serviceImagesInput", "servicePreview", true);
    function setupRoomDrop(index) {

        const dropArea = document.getElementById("roomDrop" + index);
        const input = document.getElementById("roomInput" + index);
        const preview = document.getElementById("roomPreview" + index);

        dropArea.addEventListener('click', () => input.click());

        dropArea.addEventListener('dragover', (e) => {
            e.preventDefault();
            dropArea.style.background = "#e3f4f6";
        });

        dropArea.addEventListener('dragleave', () => {
            dropArea.style.background = "";
        });

        dropArea.addEventListener('drop', (e) => {
            e.preventDefault();
            input.files = e.dataTransfer.files;
            showPreview(input.files);
        });

        input.addEventListener('change', () => {
            showPreview(input.files);
        });

        function showPreview(files) {
            preview.innerHTML = "";

            [...files].forEach((file) => {
                const reader = new FileReader();

                reader.onload = function (e) {
                    const div = document.createElement("div");
                    div.classList.add("preview-item");
                    div.innerHTML = `
                    <img src="${e.target.result}">
                    <button type="button" class="remove-btn"
                        onclick="this.parentElement.remove()">×</button>
                `;
                    preview.appendChild(div);
                };

                reader.readAsDataURL(file);
            });
        }
    }

    function previewRoomImages(input, index) {

        const preview = document.getElementById("roomPreview" + index);
        preview.innerHTML = "";

        [...input.files].forEach(file => {

            const reader = new FileReader();

            reader.onload = function (e) {
                const div = document.createElement("div");
                div.classList.add("preview-item");
                div.innerHTML = `
                <img src="${e.target.result}">
                <button type="button" class="remove-btn"
                    onclick="this.parentElement.remove()">×</button>
            `;
                preview.appendChild(div);
            };

            reader.readAsDataURL(file);
        });
    }

    function removeRoom(button) {

        if (!confirm("Are you sure you want to remove this room?")) return;

        const roomCard = button.closest(".room-item");
        roomCard.remove();
    }

    /* ROOM DYNAMIC ADD */
    function addRoom() {

        const wrapper = document.getElementById("roomWrapper");
        const index = wrapper.children.length;

        const div = document.createElement("div");
        div.className = "border rounded p-3 mt-3 position-relative room-item";

        div.innerHTML = `
          <!-- REMOVE BUTTON -->
        <button type="button" 
            class="btn btn-sm btn-danger position-absolute"
            style="right:50px;"
            onclick="removeRoom(this)">
            <i class="bi bi-trash"></i>
        </button>

        <div class="row">
            <div class="col-md-4">
                <input type="text" name="room_name[]" 
                    placeholder="Room Name" class="form-control mb-2">
            </div>
            <div class="col-md-2">
                <input type="number" name="room_price[]" 
                    placeholder="Price" class="form-control mb-2">
            </div>
            <div class="col-md-2">
                <input type="number" name="max_guests[]" 
                    placeholder="Max Guests" class="form-control mb-2">
            </div>
            <div class="col-md-2">
                <input type="number" name="total_rooms[]" 
                    placeholder="Total Rooms" class="form-control mb-2">
            </div>
        </div>

        <textarea name="room_description[]" 
            placeholder="Room Description" 
            class="form-control mt-2"></textarea>

        <div class="mt-3">
            <div class="drop-area" id="roomDrop${index}">
                <p>Drag & Drop Multiple Room Images</p>
                <input type="file" 
                       name="room_images[${index}][]" 
                       id="roomInput${index}" 
                       multiple hidden>
            </div>

            <div id="roomPreview${index}" class="preview-grid"></div>
        </div>
    `;

        wrapper.appendChild(div);

        setupRoomDrop(index);

    }
</script>

<script>
    let sections = [];
    let currentSection = 0;
    let currentQuestion = 0;
    let serviceIdGlobal = null;

    /* =====================================
       LOAD SECTIONS + QUESTIONS
    ===================================== */
    function loadQuestions(serviceId) {
        serviceIdGlobal = serviceId;

        fetch(`?action=load_questions&service_id=${serviceId}`)
            .then(res => res.json())
            .then(data => {
                sections = data;
                currentSection = 0;
                showSectionIntro();
            });
    }

    /* =====================================
       UPDATE PROGRESS BAR
    ===================================== */
    function updateProgress() {

        const totalSections = sections.length;
        const section = sections[currentSection];
        const totalQuestions = section.questions.length;

        const overallProgress =
            ((currentSection + (currentQuestion / totalQuestions)) / totalSections) * 100;

        document.getElementById("questionProgress").style.width = overallProgress + "%";
    }

    /* =====================================
       SECTION INTRO SCREEN
    ===================================== */
    function showSectionIntro() {

        const s = sections[currentSection];

        document.getElementById("sectionIndicator").innerText =
            `Section ${currentSection + 1} of ${sections.length}`;

        document.getElementById("questionContainer").innerHTML = `
        <div class="text-center">
            <h4 class="fw-bold">${s.title}</h4>
            <p class="text-muted">${s.description || ''}</p>
            <hr>
            <button class="btn btn-primary px-4" onclick="startSection()">Proceed</button>
            <button class="btn btn-outline-secondary ms-2" onclick="returnDashboard()">Return to Dashboard</button>
        </div>
    `;

        updateProgress();
    }

    /* =====================================
       START SECTION
    ===================================== */
    function startSection() {
        currentQuestion = 0;
        showQuestion();
    }

    /* =====================================
       SHOW QUESTION
    ===================================== */
    function showQuestion() {

        const q = sections[currentSection].questions[currentQuestion];

        document.getElementById("sectionIndicator").innerText =
            `${sections[currentSection].title}`;

        let html = `
        <div>
            <h5 class="fw-semibold">${q.question_text}</h5>
            <div class="mt-3">
    `;

        /* SINGLE + YES_NO (from DB options) */
        if (q.question_type === 'single_choice' || q.question_type === 'yes_no') {

            if (q.options && q.options.length > 0) {
                q.options.forEach(opt => {
                    html += `
                    <div class="form-check mb-2">
                        <input class="form-check-input"
                               type="radio"
                               name="answer_${q.id}"
                               value="${opt.score}">
                        <label class="form-check-label">
                            ${opt.option_text}
                        </label>
                    </div>
                `;
                });
            }
        }

        /* MULTIPLE CHOICE */
        if (q.question_type === 'multiple_choice') {
            q.options.forEach(opt => {
                html += `
                <div class="form-check mb-2">
                    <input class="form-check-input"
                           type="checkbox"
                           name="answer_${q.id}[]"
                           value="${opt.score}">
                    <label class="form-check-label">
                        ${opt.option_text}
                    </label>
                </div>
            `;
            });
        }

        /* FACILITY */
        if (q.question_type === 'facility') {
            q.facilities.forEach(f => {
                html += `
                <div class="form-check mb-2">
                    <input class="form-check-input"
                           type="checkbox"
                           name="facility_${q.id}[]"
                           value="${f.score_if_available}">
                    <label class="form-check-label">
                        ${f.name}
                    </label>
                </div>
            `;
            });
        }

        html += `</div></div>`;

        html += `
        <div class="d-flex justify-content-between mt-4">
            <button class="btn btn-light border" onclick="prevQuestion()">Back</button>
            <button class="btn btn-primary px-4" onclick="nextQuestion()">Continue</button>
        </div>
    `;

        document.getElementById("questionContainer").innerHTML = html;

        updateProgress();
    }

    /* =====================================
       NEXT QUESTION
    ===================================== */
    function nextQuestion() {

        const q = sections[currentSection].questions[currentQuestion];

        if (q == 1) {
            const checked = document.querySelectorAll("input:checked");
            if (checked.length === 0) {
                alert("Please answer this question before continuing.");
                return;
            }
        }

        const section = sections[currentSection];

        if (currentQuestion < section.questions.length - 1) {
            currentQuestion++;
            showQuestion();
        } else {
            showSectionComplete();
        }
    }

    /* =====================================
       PREVIOUS QUESTION
    ===================================== */
    function prevQuestion() {
        if (currentQuestion > 0) {
            currentQuestion--;
            showQuestion();
        } else {
            showSectionIntro();
        }
    }

    /* =====================================
       SECTION COMPLETE
    ===================================== */
    function showSectionComplete() {

        document.getElementById("questionContainer").innerHTML = `
        <div class="text-center">
            <h4 class="fw-bold">Section Completed</h4>
            <p class="text-muted">You have successfully completed this section.</p>
            <button class="btn btn-success px-4" onclick="nextSection()">Proceed to Next Section</button>
            <button class="btn btn-outline-secondary ms-2" onclick="returnDashboard()">Return to Dashboard</button>
        </div>
    `;

        updateProgress();
    }

    /* =====================================
       NEXT SECTION
    ===================================== */
    function nextSection() {

        if (currentSection < sections.length - 1) {
            currentSection++;
            showSectionIntro();
        } else {
            submitQuestionnaire();
        }
    }

    /* =====================================
       SUBMIT QUESTIONNAIRE
    ===================================== */
    function submitQuestionnaire() {

        let formData = new FormData();
        formData.append("submit_questionnaire", 1);
        formData.append("service_id", serviceIdGlobal);

        document.querySelectorAll("input:checked").forEach(el => {
            formData.append(el.name, el.value);
        });

        fetch("", {
            method: "POST",
            body: formData
        })
            .then(res => res.json())
            .then(data => {

                document.getElementById("questionContainer").innerHTML = `
            <div class="text-center">
                <h3 class="fw-bold text-success">⭐ ${data.rating} Star Rating</h3>
                <h5 class="mt-3">Registration Fee: ₦${data.fee}</h5>
                <p class="text-muted">Next Payment Due: ${data.due}</p>
                <hr>
                <button class="btn btn-success px-4">Proceed to Payment</button>
                <button class="btn btn-outline-secondary ms-2" onclick="returnDashboard()">Return to Dashboard</button>
            </div>
        `;

                document.getElementById("questionProgress").style.width = "100%";
            });
    }

    /* =====================================
       RETURN DASHBOARD
    ===================================== */
    function returnDashboard() {
        window.location.href = "services.php";
    }
</script>

<script>
    document.addEventListener('click', async (e) => {

        const btn = e.target.closest('.view-business-btn');
        if (!btn) return;

        const serviceId = btn.dataset.id;

        try {
            const res = await fetch(`?action=service_details&id=${serviceId}`);
            const s = await res.json();

            if (!s || s.error) {
                alert('Failed to load service details');
                return;
            }

            /* BASIC INFO */
            document.getElementById('sd-title').textContent = s.business_name;
            document.getElementById('sd-category').textContent = s.category;
            document.getElementById('sd-status').textContent = s.status;
            document.getElementById('sd-payment').textContent = s.payment_status;
            document.getElementById('sd-address').textContent =
                `${s.address}, ${s.lga}, ${s.state}`;

            /* IMAGES */
            const imgBox = document.getElementById('sd-images');
            imgBox.innerHTML = '';
            if (s.images.length) {
                s.images.forEach(img => {
                    imgBox.innerHTML += `
                    <div class="col-md-3 mb-2">
                        <img src="${img}" class="img-fluid rounded">
                    </div>`;
                });
            } else {
                imgBox.innerHTML = '<p class="text-muted">No images</p>';
            }

            /* MAP */
            document.getElementById('sd-map').src =
                `https://www.google.com/maps?q=${s.latitude},${s.longitude}&output=embed`;

            /* FACILITIES */
            const facBox = document.getElementById('sd-facilities');
            facBox.innerHTML = '';
            if (s.facilities.length) {
                s.facilities.forEach(f =>
                    facBox.innerHTML += `<span class="badge bg-secondary me-1">${f}</span>`
                );
            } else {
                facBox.innerHTML = '<span class="text-muted">No facilities</span>';
            }

            /* RATINGS */
            const rateBox = document.getElementById('sd-ratings');
            rateBox.innerHTML = '';
            if (s.ratings.length) {
                s.ratings.forEach(r => {
                    rateBox.innerHTML += `
                    <tr>
                        <td>${r.name}</td>
                        <td>${r.rating}/5</td>
                        <td>${r.review || '-'}</td>
                        <td>${r.created_at}</td>
                    </tr>`;
                });
            } else {
                rateBox.innerHTML =
                    '<tr><td colspan="4" class="text-muted">No reviews</td></tr>';
            }

            /* PAYMENTS */
            const payBox = document.getElementById('sd-payments');
            payBox.innerHTML = '';
            if (s.payments.length) {
                s.payments.forEach(p => {
                    payBox.innerHTML += `
                    <tr>
                        <td>${p.type}</td>
                        <td>₦${p.amount}</td>
                        <td>${p.status}</td>
                        <td>${p.created_at}</td>
                    </tr>`;
                });
            } else {
                payBox.innerHTML =
                    '<tr><td colspan="4" class="text-muted">No payments</td></tr>';
            }

        } catch (err) {
            console.error(err);
            alert('JS error while loading modal');
        }
    });
</script>

<script src="https://maps.googleapis.com/maps/api/js?key=<?= $mapKey ?>&libraries=places"></script>

<script>
    let map;
    let marker;
    let autocomplete;
    let geocoder;
    let mapInitialized = false;

    const defaultLocation = { lat: 6.5244, lng: 3.3792 }; // Default center

    /* ===============================
       INITIALIZE MAP
    =============================== */
    function initMap() {

        if (mapInitialized) return;
        mapInitialized = true;

        geocoder = new google.maps.Geocoder();

        map = new google.maps.Map(document.getElementById("map"), {
            center: defaultLocation,
            zoom: 13,
            mapTypeControl: false,
            streetViewControl: false
        });

        marker = new google.maps.Marker({
            position: defaultLocation,
            map: map,
            draggable: true,
            animation: google.maps.Animation.DROP
        });

        // Set default lat/lng
        setLatLng(defaultLocation.lat, defaultLocation.lng);

        /* ===============================
           MARKER DRAG EVENT
        =============================== */
        marker.addListener("dragend", function () {
            const pos = marker.getPosition();
            setLatLng(pos.lat(), pos.lng());

            // Reverse geocode when marker moved
            geocoder.geocode({ location: pos }, function (results, status) {
                if (status === "OK" && results[0]) {
                    document.getElementById("addressInput").value =
                        results[0].formatted_address;
                }
            });
        });

        /* ===============================
           AUTOCOMPLETE (DROPDOWN)
        =============================== */
        autocomplete = new google.maps.places.Autocomplete(
            document.getElementById("addressInput"),
            { types: ["geocode"] }
        );

        autocomplete.addListener("place_changed", function () {
            const place = autocomplete.getPlace();
            if (!place.geometry) return;

            updateMap(place.geometry.location);
        });

        /* ===============================
           MANUAL TYPING (LIVE SEARCH)
        =============================== */
        let typingTimer;
        const addressInput = document.getElementById("addressInput");

        addressInput.addEventListener("keyup", function () {

            clearTimeout(typingTimer);

            typingTimer = setTimeout(() => {

                if (addressInput.value.length < 5) return;

                geocoder.geocode(
                    { address: addressInput.value },
                    function (results, status) {
                        if (status === "OK" && results[0]) {
                            updateMap(results[0].geometry.location);
                        }
                    }
                );

            }, 800); // waits after typing stops
        });

        /* ===============================
           LAT/LNG MANUAL CHANGE
        =============================== */
        document.getElementById("latitudeInput")
            .addEventListener("change", syncFromLatLng);

        document.getElementById("longitudeInput")
            .addEventListener("change", syncFromLatLng);
    }

    /* ===============================
       UPDATE MAP POSITION
    =============================== */
    function updateMap(location) {

        map.setCenter(location);
        marker.setPosition(location);

        setLatLng(location.lat(), location.lng());
    }

    /* ===============================
       SET LAT/LNG FIELDS
    =============================== */
    function setLatLng(lat, lng) {
        document.getElementById("latitudeInput").value = lat;
        document.getElementById("longitudeInput").value = lng;
    }

    /* ===============================
       SYNC FROM MANUAL LAT/LNG INPUT
    =============================== */
    function syncFromLatLng() {

        const lat = parseFloat(
            document.getElementById("latitudeInput").value
        );

        const lng = parseFloat(
            document.getElementById("longitudeInput").value
        );

        if (!isNaN(lat) && !isNaN(lng)) {
            const newPos = { lat: lat, lng: lng };
            map.setCenter(newPos);
            marker.setPosition(newPos);
        }
    }

    /* ===============================
       INIT MAP WHEN MODAL OPENS
    =============================== */
    document.getElementById('addServiceModal')
        .addEventListener('shown.bs.modal', function () {

            initMap();

            if (map) {
                google.maps.event.trigger(map, "resize");
            }
        });
</script>

<?php include_once "../../includes/footer.php"; ?>