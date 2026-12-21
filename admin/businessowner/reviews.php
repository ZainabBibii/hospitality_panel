<?php
$page_title = "Reviews & Ratings";
require_once "../../config/auth.php";
requireRole(ROLE_OWNER);
require_once "../../config/db.php";
$reviewsOrder = sort_order(['id' => 'r.id', 'date' => 'r.created_at', 'customer' => 'u.full_name', 'service' => 's.business_name', 'crating' => 'r.rating', 'reviews' => 's.review_count', 'sstatus' => 's.status', 'current' => 's.rating'], '-date');

$ownerId = $_SESSION['user_id'];

/* ==============================
   FILTERS + PAGINATION
============================== */

$serviceFilter = $_GET['service'] ?? '';
$ratingFilter = $_GET['rating'] ?? '';
$stateFilter = $_GET['state'] ?? '';
$lgaFilter = $_GET['lga'] ?? '';
$customerFilter = trim($_GET['customer'] ?? '');

$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

$where = "WHERE s.owner_id = :owner_id";
$params = ['owner_id' => $ownerId];

/* ---- SERVICE FILTER ---- */
if ($serviceFilter !== '') {
    $where .= " AND s.id = :service";
    $params['service'] = $serviceFilter;
}

/* ---- STAR RATING FILTER ---- */
if ($ratingFilter !== '') {
    $where .= " AND r.rating = :rating";
    $params['rating'] = $ratingFilter;
}

/* ---- STATE FILTER ---- */
if ($stateFilter !== '') {
    $where .= " AND s.state_id = :state";
    $params['state'] = $stateFilter;
}

/* ---- LGA FILTER ---- */
if ($lgaFilter !== '') {
    $where .= " AND s.lga_id = :lga";
    $params['lga'] = $lgaFilter;
}

/* ---- CUSTOMER NAME SEARCH ---- */
if ($customerFilter !== '') {
    $where .= " AND u.full_name LIKE :customer";
    $params['customer'] = "%$customerFilter%";
}

/* ==============================
   KPI CALCULATIONS
============================== */

[$searchSql, $searchParams] = search_sql(['u.full_name', 's.business_name', 'r.review'], 'q');
if ($searchSql) {
    $where .= " AND $searchSql";
    $params = array_merge($params, $searchParams);
}
$kpiStmt = $db->prepare("
    SELECT 
        COUNT(r.id) AS total_reviews,
        ROUND(AVG(r.rating),2) AS avg_rating,
        SUM(CASE WHEN r.rating = 5 THEN 1 ELSE 0 END) AS five_star,
        SUM(CASE WHEN r.rating <= 2 THEN 1 ELSE 0 END) AS low_ratings
    FROM service_reviews r
    JOIN services s ON s.id = r.service_id
    JOIN users u ON u.id = r.user_id
    $where
");

$kpiStmt->execute($params);
$kpi = $kpiStmt->fetch(PDO::FETCH_ASSOC);

$totalReviews = $kpi['total_reviews'] ?? 0;
$avgRating = $kpi['avg_rating'] ?? 0;
$fiveStar = $kpi['five_star'] ?? 0;
$lowRatings = $kpi['low_ratings'] ?? 0;

/* ===== COUNT TOTAL ===== */
$countStmt = $db->prepare("
    SELECT COUNT(*)
    FROM service_reviews r
    JOIN services s ON s.id = r.service_id
    JOIN users u ON u.id = r.user_id
    $where
");
$countStmt->execute($params);
$totalRecords = $countStmt->fetchColumn();
$totalPages = ceil($totalRecords / $limit);
$pager = paginate((int) $totalRecords, (int) $limit);

/* ===== FETCH DATA ===== */
$stmt = $db->prepare("
    SELECT 
        r.id AS review_id,
        r.service_id,
        r.user_id,
        r.rating AS customer_rating,
        r.review,
        r.created_at AS review_date,

        u.full_name,
        u.email,
        u.phone,
        u.profile_image,

        s.business_name,
        s.rating AS service_current_rating,
        s.review_count,
        s.status AS service_status,

        st.name AS state_name,
        l.name AS lga_name,

        ro.old_rating,
        ro.new_rating,
        ro.reason AS override_reason,
        ro.created_at AS override_date

    FROM service_reviews r

    JOIN services s ON s.id = r.service_id
    JOIN users u ON u.id = r.user_id

    LEFT JOIN states st ON st.id = s.state_id
    LEFT JOIN lgas l ON l.id = s.lga_id

    LEFT JOIN rating_overrides ro 
        ON ro.service_id = r.service_id

    $where

    ORDER BY {$reviewsOrder}
    LIMIT :limit OFFSET :offset
");

foreach ($params as $key => $value) {
    $stmt->bindValue(":$key", $value);
}

$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();

$reviews = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ==============================
// AJAX VIEW REVIEW DETAILS
// ==============================
if (isset($_GET['ajax']) && $_GET['ajax'] === 'view_details') {

    header('Content-Type: application/json');

    $serviceId = intval($_GET['service_id'] ?? 0);

    // OWNER VALIDATION (SECURITY CRITICAL)
    $check = $db->prepare("SELECT id FROM services WHERE id=? AND owner_id=?");
    $check->execute([$serviceId, $ownerId]);

    if (!$check->fetch()) {
        echo json_encode(['error' => 'Unauthorized']);
        exit;
    }

    /* SERVICE INFO */
    $serviceStmt = $db->prepare("
        SELECT s.business_name,
               s.rating AS current_rating,
               s.review_count,
               s.status,
               st.name AS state,
               l.name AS lga,
        FROM services s
        LEFT JOIN states st ON st.id = s.state_id
        LEFT JOIN lgas l ON l.id = s.lga_id
        LEFT JOIN rating_calculations rc ON rc.service_id = s.id
        WHERE s.id = ?
    ");
    $serviceStmt->execute([$serviceId]);
    $service = $serviceStmt->fetch(PDO::FETCH_ASSOC);

    /* ALL REVIEWS */
    $reviewsStmt = $db->prepare("
        SELECT r.rating, r.review, r.created_at,
               u.full_name, u.email
        FROM service_reviews r
        JOIN users u ON u.id = r.user_id
        WHERE r.service_id = ?
        ORDER BY r.created_at DESC
    ");
    $reviewsStmt->execute([$serviceId]);
    $reviews = $reviewsStmt->fetchAll(PDO::FETCH_ASSOC);

    /* RATING OVERRIDES */
    $overrideStmt = $db->prepare("
        SELECT old_rating, new_rating, reason, created_at
        FROM rating_overrides
        WHERE service_id = ?
        ORDER BY created_at DESC
    ");
    $overrideStmt->execute([$serviceId]);
    $overrides = $overrideStmt->fetchAll(PDO::FETCH_ASSOC);

    /* QUESTIONNAIRE */
    $questionStmt = $db->prepare("
        SELECT question, answer, source, created_at
        FROM rating_questionnaire_answers
        WHERE service_id = ?
    ");
    $questionStmt->execute([$serviceId]);
    $questions = $questionStmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'service' => $service,
        'reviews' => $reviews,
        'overrides' => $overrides,
        'questions' => $questions
    ]);
    exit;
}

include "../../includes/header.php";
include "../../includes/businessowner-sidebar.php";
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



    .business-info {
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .business-details {
        line-height: 1.4;
    }
</style>
<main class="app-main">

   <!--begin::App Content Header-->
<div class="app-content-header">
    <div class="container-fluid">

        <div class="row">

            <div class="col-sm-6">
                <h3 class="mb-0">Reviews & Ratings</h3>
                <p class="mb-0 opacity-75">
                    Monitor customer feedback and performance insights
                </p>
            </div>

            <div class="col-sm-6 text-sm-end">
                <!-- Optional actions (Export / Filter etc.) -->
            </div>

        </div>

    </div>
</div>
<!--end::App Content Header-->
<div class="app-content">
    
    <!-- Stats Cards -->
    <div class="row mb-4">

        <div class="col-md-3">
            <div class="stats-card">
                <div class="stats-icon text-primary">
                    <i class="bi bi-chat-dots"></i>
                </div>
                <h4><?= $totalReviews ?></h4>
                <small>Total Reviews</small>
            </div>
        </div>

        <div class="col-md-3">
            <div class="stats-card">
                <div class="stats-icon text-warning">
                    <i class="bi bi-star-fill"></i>
                </div>
                <h4><?= $avgRating ?> ★</h4>
                <small>Average Rating</small>
            </div>
        </div>

        <div class="col-md-3">
            <div class="stats-card">
                <div class="stats-icon text-success">
                    <i class="bi bi-hand-thumbs-up"></i>
                </div>
                <h4><?= $fiveStar ?></h4>
                <small>5-Star Reviews</small>
            </div>
        </div>

        <div class="col-md-3">
            <div class="stats-card">
                <div class="stats-icon text-danger">
                    <i class="bi bi-emoji-frown"></i>
                </div>
                <h4><?= $lowRatings ?></h4>
                <small>Low Ratings (1-2★)</small>
            </div>
        </div>

    </div>

    <!-- FILTERS -->
    <form method="GET" class="card p-4 mb-6 shadow-sm">
        <div class="row g-3">

            <!-- Service -->
            <div class="col-md-3">
                <select name="service" class="form-select">
                    <option value="">All Services</option>
                    <?php
                    $services = $db->prepare("SELECT id, business_name FROM services WHERE owner_id=?");
                    $services->execute([$ownerId]);
                    foreach ($services->fetchAll(PDO::FETCH_ASSOC) as $srv):
                        ?>
                        <option value="<?= $srv['id'] ?>" <?= $serviceFilter == $srv['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($srv['business_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Rating -->
            <div class="col-md-2">
                <select name="rating" class="form-select">
                    <option value="">All Stars</option>
                    <?php for ($i = 5; $i >= 1; $i--): ?>
                        <option value="<?= $i ?>" <?= $ratingFilter == $i ? 'selected' : '' ?>>
                            <?= $i ?> Star<?= $i > 1 ? 's' : '' ?>
                        </option>
                    <?php endfor; ?>
                </select>
            </div>

            <!-- State -->
            <div class="col-md-2">
                <select name="state" class="form-select">
                    <option value="">All States</option>
                    <?php
                    $states = $db->prepare("
    SELECT DISTINCT st.id, st.name
    FROM services s
    JOIN states st ON st.id = s.state_id
    WHERE s.owner_id = ?
    ORDER BY st.name ASC
");
                    $states->execute([$ownerId]);
                    foreach ($states as $st):
                        ?>
                        <option value="<?= $st['id'] ?>" <?= $stateFilter == $st['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($st['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- LGA -->
            <div class="col-md-2">
                <select name="lga" class="form-select">
                    <option value="">All LGAs</option>
                    <?php
                    $lgas = $db->prepare("
    SELECT DISTINCT l.id, l.name
    FROM services s
    JOIN lgas l ON l.id = s.lga_id
    WHERE s.owner_id = ?
    ORDER BY l.name ASC
");
                    $lgas->execute([$ownerId]);
                    foreach ($lgas as $lg):
                        ?>
                        <option value="<?= $lg['id'] ?>" <?= $lgaFilter == $lg['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($lg['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Customer Name -->
            <div class="col-md-2">
                <input type="text" name="customer" value="<?= htmlspecialchars($customerFilter) ?>" class="form-control"
                    placeholder="Customer name">
            </div>

            <!-- Button -->
            <div class="col-md-1 d-grid">
                <button class="btn btn-primary">Apply</button>
            </div>

        </div>
    </form>

    <!-- REVIEWS TABLE -->
    <div class="card shadow-sm">
        <div class="card-body p-0">

            <div class="table-responsive">
                <table data-sort-default="-date" data-search-param="q" class="table table-striped table-hover align-middle mb-0">

                    <thead class="table-light">
                        <tr>
                            <th data-sort-key="id">ID</th>
                            <th data-sort-key="date">Date</th>
                            <th data-sort-key="customer">Customer</th>
                            <th data-sort-key="service">Service</th>
                            <th data-sort-key="crating">Customer Rating</th>
                            <th>Service Rating</th>
                            <th data-sort-key="reviews">Review Count</th>
                            <th data-sort-key="sstatus">Service Status</th>
                            <th data-sort-key="current">Current Rating</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (empty($reviews)): ?>
                            <tr>
                                <td colspan="9" class="text-center p-4">No reviews found.</td>
                            </tr>
                        <?php endif; ?>

                        <?php foreach ($reviews as $r): ?>
                            <tr>

                                <td><?= $r['review_id'] ?></td>

                                <td><?= date('Y-m-d H:i', strtotime($r['review_date'])) ?></td>

                                <td>
                                    <strong><?= htmlspecialchars($r['full_name']) ?></strong><br>
                                    <small class="text-muted">
                                        <?= htmlspecialchars($r['email']) ?><br>
                                        <?= htmlspecialchars($r['phone']) ?>
                                    </small>
                                </td>

                                <td>
                                    <strong><?= htmlspecialchars($r['business_name']) ?></strong><br>
                                    <small><?= htmlspecialchars($r['state_name'] ?? 'Unknown') ?> - </small>
                                    <small><?= htmlspecialchars($r['lga_name'] ?? '-') ?></small>
                                </td>
                                <td>
                                    <?= $r['customer_rating'] ?>
                                </td>
                                <td>
                                    <?= $r['service_current_rating'] ?>
                                </td>

                                <td>
                                    <?= $r['review_count'] ?>
                                </td>

                                <td>
                                    <span class="badge bg-secondary">
                                        <?= $r['service_status'] ?>
                                    </span>
                                </td>
                                <td>
                                    <?= $r['service_current_rating'] ?? '-' ?>
                                </td>

                                <td>
                                    <button class="btn btn-sm btn-outline-info"
                                        onclick="openViewModal(<?= $r['service_id'] ?>)">
                                        View
                                    </button>

                                    <button class="btn btn-sm btn-outline-primary" onclick="openRespondModal(
    <?= $r['review_id'] ?>,
    <?= $r['service_id'] ?>,
    '<?= htmlspecialchars($r['full_name'], ENT_QUOTES) ?>',
    '<?= htmlspecialchars($r['email'], ENT_QUOTES) ?>',
    '<?= htmlspecialchars($r['business_name'], ENT_QUOTES) ?>',
    '<?= $r['customer_rating'] ?>',
    '<?= date('Y-m-d', strtotime($r['review_date'])) ?>',
    '<?= htmlspecialchars($r['review'], ENT_QUOTES) ?>'
)">
                                        Respond
                                    </button>
                                </td>

                            </tr>
                        <?php endforeach; ?>

                    </tbody>
                </table>
            </div>

        </div>
    </div>

    <?= pagination_links($pager) ?>

</div>
</main>

<div class="modal fade" id="viewReviewModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">

            <div class="modal-header border-0 pb-0">
                <div>
                    <h4 class="modal-title fw-bold">Review & Rating Overview</h4>
                    <small class="text-muted">Complete service review analytics</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">

                <!-- ================= SERVICE SUMMARY ================= -->
                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-body">

                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h6 class="fw-bold mb-0">Service Summary</h6>
                            <span class="badge bg-primary" id="v_service_status"></span>
                        </div>

                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="fw-semibold">Service Name</div>
                                <div id="v_service_name" class="text-muted"></div>
                            </div>

                            <div class="col-md-6">
                                <div class="fw-semibold">Location</div>
                                <div id="v_service_location" class="text-muted"></div>
                            </div>

                            <div class="col-md-3">
                                <div class="fw-semibold">Current Rating</div>
                                <div id="v_current_rating" class="fs-5 fw-bold"></div>
                            </div>

                            <div class="col-md-3">
                                <div class="fw-semibold">Total Reviews</div>
                                <div id="v_review_count"></div>
                            </div>
                        </div>

                    </div>
                </div>

                <!-- ================= RATING OVERRIDE ================= -->
                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-body">

                        <h6 class="fw-bold mb-3">Rating Override History</h6>

                        <div class="row g-3">
                            <div class="col-md-3">
                                <div class="fw-semibold">Previous Rating</div>
                                <div id="v_old_rating"></div>
                            </div>

                            <div class="col-md-3">
                                <div class="fw-semibold">New Rating</div>
                                <div id="v_new_rating"></div>
                            </div>

                            <div class="col-md-3">
                                <div class="fw-semibold">Override Date</div>
                                <div id="v_override_date"></div>
                            </div>

                            <div class="col-md-3">
                                <div class="fw-semibold">Reason</div>
                                <div id="v_override_reason"></div>
                            </div>
                        </div>

                    </div>
                </div>

                <!-- ================= CUSTOMER REVIEWS ================= -->
                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-body">

                        <h6 class="fw-bold mb-3">Customer Reviews History</h6>

                        <div id="v_reviews_container" class="border rounded p-3"
                            style="max-height:250px; overflow-y:auto;">
                        </div>

                    </div>
                </div>

                <!-- ================= QUESTIONNAIRE ================= -->
                <div class="card border-0 shadow-sm">
                    <div class="card-body">

                        <h6 class="fw-bold mb-3">Inspection / Questionnaire Answers</h6>

                        <div id="v_questionnaire_container" class="border rounded p-3"
                            style="max-height:200px; overflow-y:auto;">
                        </div>

                    </div>
                </div>

            </div>

        </div>
    </div>
</div>

<div class="modal fade" id="respondModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">

            <div class="modal-header border-0 pb-0">
                <div>
                    <h5 class="modal-title fw-bold">Respond to Customer Review</h5>
                    <small class="text-muted">Reply publicly to this review</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">

                <!-- REVIEW INFO CARD -->
                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-body">

                        <div class="row g-3">

                            <div class="col-md-6">
                                <div class="fw-semibold">Customer Name</div>
                                <div id="modal_customer_name" class="text-muted"></div>
                            </div>

                            <div class="col-md-6">
                                <div class="fw-semibold">Customer Email</div>
                                <div id="modal_customer_email" class="text-muted"></div>
                            </div>

                            <div class="col-md-6">
                                <div class="fw-semibold">Service</div>
                                <div id="modal_service_name" class="text-muted"></div>
                            </div>

                            <div class="col-md-3">
                                <div class="fw-semibold">Stars Given</div>
                                <div id="modal_customer_rating" class="text-warning fs-5"></div>
                            </div>

                            <div class="col-md-3">
                                <div class="fw-semibold">Review Date</div>
                                <div id="modal_review_date" class="text-muted"></div>
                            </div>

                            <div class="col-12">
                                <div class="fw-semibold">Original Review</div>
                                <div id="modal_review_text" class="border rounded p-2 bg-light"></div>
                            </div>

                        </div>

                    </div>
                </div>

                <!-- RESPONSE FORM -->
                <form method="POST" action="save-review-response.php">

                    <input type="hidden" name="review_id" id="modal_review_id">
                    <input type="hidden" name="service_id" id="modal_service_id">

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Your Response</label>
                        <textarea name="response" class="form-control" rows="4"
                            placeholder="Write your professional response..." required></textarea>
                    </div>

                    <button class="btn btn-primary w-100">
                        Submit Response
                    </button>

                </form>

            </div>

        </div>
    </div>
</div>

<script>
    function openViewModal(serviceId) {

        fetch('?ajax=view_details&service_id=' + serviceId)
            .then(response => response.json())
            .then(data => {

                if (data.error) {
                    alert("Unauthorized");
                    return;
                }

                // ===== SERVICE SUMMARY =====
                document.getElementById('v_service_name').textContent =
                    data.service.business_name ?? '-';

                document.getElementById('v_service_location').textContent =
                    (data.service.state ?? '-') + ' - ' + (data.service.lga ?? '-');

                document.getElementById('v_current_rating').textContent =
                    (data.service.current_rating ?? '-') + " / 5";


                document.getElementById('v_review_count').textContent =
                    data.service.review_count ?? '-';

                document.getElementById('v_service_status').textContent =
                    data.service.status ?? '';

                // ===== OVERRIDE =====
                if (data.overrides.length > 0) {

                    const o = data.overrides[0];

                    document.getElementById('v_old_rating').textContent =
                        o.old_rating ?? '-';

                    document.getElementById('v_new_rating').textContent =
                        o.new_rating ?? '-';

                    document.getElementById('v_override_reason').textContent =
                        o.reason ?? '-';

                    document.getElementById('v_override_date').textContent =
                        o.created_at ?? '-';
                }

                // ===== REVIEWS HISTORY =====
                const reviewContainer = document.getElementById('v_reviews_container');
                reviewContainer.innerHTML = '';

                data.reviews.forEach(r => {

                    reviewContainer.innerHTML +=
                        "<div class='mb-3 border-bottom pb-2'>" +
                        "<strong>" + r.full_name + "</strong>" +
                        " <span class='text-muted small'>(" + r.created_at + ")</span><br>" +
                        "<span class='text-warning'>" + "★".repeat(r.rating) + "</span><br>" +
                        "<div>" + r.review + "</div>" +
                        "</div>";
                });

                // ===== QUESTIONNAIRE =====
                const qContainer = document.getElementById('v_questionnaire_container');
                qContainer.innerHTML = '';

                data.questions.forEach(q => {

                    qContainer.innerHTML +=
                        "<div class='mb-3 border-bottom pb-2'>" +
                        "<strong>" + q.question + "</strong><br>" +
                        "<div>" + q.answer + "</div>" +
                        "<small class='text-muted'>" + q.source + " | " + q.created_at + "</small>" +
                        "</div>";
                });

                new bootstrap.Modal(document.getElementById('viewReviewModal')).show();
            });
    }
</script>

<script>
    function openRespondModal(
        reviewId,
        serviceId,
        customerName,
        customerEmail,
        serviceName,
        rating,
        reviewDate,
        reviewText
    ) {

        document.getElementById('modal_review_id').value = reviewId;
        document.getElementById('modal_service_id').value = serviceId;

        document.getElementById('modal_customer_name').textContent = customerName;
        document.getElementById('modal_customer_email').textContent = customerEmail;
        document.getElementById('modal_service_name').textContent = serviceName;

        document.getElementById('modal_customer_rating').textContent =
            "★".repeat(rating);

        document.getElementById('modal_review_date').textContent = reviewDate;
        document.getElementById('modal_review_text').textContent = reviewText;

        new bootstrap.Modal(document.getElementById('respondModal')).show();
    }
</script>

<?php include "../../includes/footer.php"; ?>