<?php
$page_title = "Override / Verify Ratings";

require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);

require_once "../../config/db.php";
require_once "../../admin/helpers/mailer.php";

/* =========================================================
   FILTERS
========================================================= */

$where = ["sv.rating IS NOT NULL"];
$params = [];

if (!empty($_GET['state'])) {
    $where[] = "sv.state_id = :state";
    $params[':state'] = $_GET['state'];
}

if (!empty($_GET['lga'])) {
    $where[] = "sv.lga_id = :lga";
    $params[':lga'] = $_GET['lga'];
}

if (!empty($_GET['category'])) {
    $where[] = "sv.category_id = :category";
    $params[':category'] = $_GET['category'];
}

if (!empty($_GET['search'])) {
    $where[] = "sv.business_name LIKE :search";
    $params[':search'] = "%" . $_GET['search'] . "%";
}

$whereSql = "WHERE " . implode(" AND ", $where);


/* =========================================================
   OVERRIDE RATING
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['service_id'])) {

    $serviceId = (int) $_POST['service_id'];
    $newRating = (int) $_POST['new_rating'];
    $reason    = trim($_POST['reason']);

    if (!$serviceId || $newRating < 1 || $newRating > 5) {
        $_SESSION['error'] = "Invalid rating value.";
        header("Location: " . $_SERVER['REQUEST_URI']);
        exit;
    }

    try {

        $db->beginTransaction();

        /* ===== FETCH SERVICE ===== */

        $stmt = $db->prepare("
            SELECT sv.rating, sv.business_name, u.email, u.full_name
            FROM services sv
            JOIN users u ON u.id = sv.owner_id
            WHERE sv.id = ?
        ");

        $stmt->execute([$serviceId]);
        $service = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$service) {
            throw new Exception("Service not found.");
        }

        $oldRating = (int)$service['rating'];

        if ($oldRating === $newRating) {
            throw new Exception("New rating must be different.");
        }

        /* ===================================================
           UPDATE SERVICES TABLE
        =================================================== */

        $update = $db->prepare("
            UPDATE services
            SET rating = ?, rating_source = 'override', updated_at = NOW()
            WHERE id = ?
        ");

        $update->execute([$newRating, $serviceId]);

        if ($update->rowCount() === 0) {
            throw new Exception("Failed to update service rating.");
        }


        /* ===================================================
           INSERT HISTORY LOG
        =================================================== */

        $history = $db->prepare("
            INSERT INTO rating_history_logs
            (service_id, rating, source, changed_by, created_at)
            VALUES (?, ?, 'override', ?, NOW())
        ");

        $history->execute([
            $serviceId,
            $newRating,
            $_SESSION['user_id']
        ]);

        if ($history->rowCount() === 0) {
            throw new Exception("Failed to insert rating history.");
        }


        /* ===================================================
           INSERT OVERRIDE RECORD
        =================================================== */

        $override = $db->prepare("
            INSERT INTO rating_overrides
            (service_id, old_rating, new_rating, reason, overridden_by, created_at)
            VALUES (?, ?, ?, ?, ?, NOW())
        ");

        $override->execute([
            $serviceId,
            $oldRating,
            $newRating,
            $reason,
            $_SESSION['user_id']
        ]);

        if ($override->rowCount() === 0) {
            throw new Exception("Failed to log override.");
        }


        $db->commit();


        /* ===================================================
           EMAIL OWNER
        =================================================== */

        sendEmailTemplate(
            $db,
            "rating",
            "Rating Updated",
            $service['email'],
            [
                "name" => $service['full_name'],
                "service_name" => $service['business_name'],
                "rating" => $newRating
            ]
        );

        $_SESSION['success'] = "Rating updated successfully.";

    } catch (Exception $e) {

        $db->rollBack();
        $_SESSION['error'] = $e->getMessage();
    }

    header("Location: " . $_SERVER['REQUEST_URI']);
    exit;
}


/* =========================================================
   AJAX DETAILS (MODAL)
========================================================= */

if (isset($_GET['action']) && $_GET['action'] === 'details') {

    header("Content-Type: application/json");

    $id = (int) $_GET['id'];

    $stmt = $db->prepare("
        SELECT 
            sv.business_name,
            sv.rating,
            c.name AS category,
            CONCAT(st.name,' → ',lg.name) AS location,
            u.full_name AS agent
        FROM services sv
        JOIN service_categories c ON c.id = sv.category_id
        LEFT JOIN states st ON st.id = sv.state_id
        LEFT JOIN lgas lg ON lg.id = sv.lga_id
        LEFT JOIN users u ON u.id = sv.agent_id
        WHERE sv.id = ?
    ");

    $stmt->execute([$id]);
    $service = $stmt->fetch(PDO::FETCH_ASSOC);


    /* ===== QUESTIONNAIRE ===== */

    $q = $db->prepare("
        SELECT 
            q.question_text,
            COALESCE(o.option_text,a.answer_text) AS answer
        FROM rating_questionnaire_answers a
        JOIN rating_questionnaire_questions q ON q.id = a.question_id
        LEFT JOIN rating_questionnaire_options o ON o.id = a.selected_option_id
        WHERE a.service_id = ?
        ORDER BY q.sort_order
    ");

    $q->execute([$id]);
    $answers = $q->fetchAll(PDO::FETCH_ASSOC);


    /* ===== HISTORY ===== */

    $h = $db->prepare("
        SELECT rating, source, created_at
        FROM rating_history_logs
        WHERE service_id = ?
        ORDER BY created_at DESC
    ");

    $h->execute([$id]);

    echo json_encode([
        "business_name"=>$service['business_name'] ?? "—",
        "category"=>$service['category'] ?? "—",
        "location"=>$service['location'] ?? "—",
        "agent"=>$service['agent'] ?? "—",
        "rating"=>$service['rating'] ?? "—",
        "questionnaire"=>$answers,
        "history"=>array_map(function($r){
            return [
                "rating"=>$r['rating'],
                "source"=>ucfirst($r['source']),
                "date"=>date("M d, Y",strtotime($r['created_at']))
            ];
        },$h->fetchAll(PDO::FETCH_ASSOC))
    ]);

    exit;
}


/* =========================================================
   PAGINATION
========================================================= */

$perPage = 5;
$page    = max(1,(int)($_GET['page'] ?? 1));
$offset  = ($page-1)*$perPage;

$countStmt = $db->prepare("
    SELECT COUNT(*)
    FROM services sv
    $whereSql
");

$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
$totalPages = max(1,ceil($total/$perPage));


/* =========================================================
   PAGE DATA
========================================================= */

include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";


$stmt = $db->prepare("
    SELECT 
        sv.id,
        sv.business_name,
        sv.rating,
        c.name AS category,
        st.name AS state,
        lg.name AS lga,
        u.full_name AS agent_name,

        COALESCE(
            (SELECT ro.created_at FROM rating_overrides ro
             WHERE ro.service_id=sv.id
             ORDER BY ro.created_at DESC LIMIT 1),

            (SELECT rh.created_at FROM rating_history_logs rh
             WHERE rh.service_id=sv.id
             ORDER BY rh.created_at DESC LIMIT 1)
        ) AS rated_date

    FROM services sv
    JOIN service_categories c ON c.id=sv.category_id
    LEFT JOIN states st ON st.id=sv.state_id
    LEFT JOIN lgas lg ON lg.id=sv.lga_id
    LEFT JOIN users u ON u.id=sv.agent_id

    $whereSql

    ORDER BY rated_date DESC
    LIMIT :limit OFFSET :offset
");

foreach($params as $k=>$v){
    $stmt->bindValue($k,$v);
}

$stmt->bindValue(":limit",$perPage,PDO::PARAM_INT);
$stmt->bindValue(":offset",$offset,PDO::PARAM_INT);

$stmt->execute();
$services=$stmt->fetchAll(PDO::FETCH_ASSOC);


/* =========================================================
   STAR RENDER
========================================================= */

function renderStars($rating){

    $out="";

    for($i=1;$i<=5;$i++){
        $out .= $i <= $rating
        ? '<i class="fa fa-star text-warning"></i>'
        : '<i class="fa fa-star text-muted"></i>';
    }

    return $out;
}


/* =========================================================
   KEEP FILTERS DURING PAGINATION
========================================================= */

$queryString=$_GET;
unset($queryString['page']);

$qs=http_build_query($queryString);
$qs=$qs ? "&".$qs : "";
?>

<style>
    .star-rating {
        color: #ffc107;
        font-size: 1rem;
    }

    .modal-lg {
        max-width: 900px;
    }

    .pagination {
        margin-top: 15px;
    }
</style>

<main class="app-main">

<!--begin::App Content Header-->
<div class="app-content-header">
    <div class="container-fluid">
        <div class="row">

            <div class="col-sm-6">
                <h3 class="mb-0">Override / Verify Ratings</h3>
                <p class="mb-0 opacity-75">
                    Review, verify and override hotel inspection ratings
                </p>
            </div>

            <div class="col-sm-6 text-sm-end">
                <!-- Optional future actions -->
            </div>

        </div>
    </div>
</div>
<!--end::App Content Header-->

<div class="app-content">
<div class="container-fluid py-4">

<?php if (isset($_SESSION['success'])) {
    echo "<div class='alert alert-success'>{$_SESSION['success']}</div>";
    unset($_SESSION['success']);
}

if (isset($_SESSION['error'])) {
    echo "<div class='alert alert-danger'>{$_SESSION['error']}</div>";
    unset($_SESSION['error']);
} ?>

<!-- ================= FILTERS ================= -->
<div class="card shadow-sm border-0 mb-4">
    <div class="card-body">

        <form class="row g-3 align-items-center" method="GET">
            <input type="hidden" name="page" value="1">

            <div class="col-md-3">
                <label class="form-label">State</label>
                <select class="form-select" name="state">
                    <option value="">All States</option>

                    <?php
                    foreach ($db->query("SELECT id, name FROM states ORDER BY name") as $st) {
                        $sel = ($_GET['state'] ?? '') == $st['id'] ? 'selected' : '';
                        echo "<option value='{$st['id']}' $sel>{$st['name']}</option>";
                    }
                    ?>

                </select>
            </div>

            <div class="col-md-3">
                <label class="form-label">LGA</label>
                <select class="form-select" name="lga">
                    <option value="">All LGAs</option>

                    <?php
                    foreach ($db->query("SELECT id, name FROM lgas ORDER BY name") as $lg) {
                        $sel = ($_GET['lga'] ?? '') == $lg['id'] ? 'selected' : '';
                        echo "<option value='{$lg['id']}' $sel>{$lg['name']}</option>";
                    }
                    ?>

                </select>
            </div>

            <div class="col-md-3">
                <label class="form-label">Category</label>
                <select class="form-select" name="category">
                    <option value="">All Categories</option>

                    <?php
                    foreach ($db->query("SELECT id, name FROM service_categories ORDER BY name") as $c) {
                        $sel = ($_GET['category'] ?? '') == $c['id'] ? 'selected' : '';
                        echo "<option value='{$c['id']}' $sel>{$c['name']}</option>";
                    }
                    ?>

                </select>
            </div>

            <div class="col-md-3">
                <label class="form-label">Business Name</label>
                <input type="text"
                       name="search"
                       class="form-control"
                       value="<?= htmlspecialchars($_GET['search'] ?? '') ?>"
                       placeholder="Search by name">
            </div>

        </form>

    </div>
</div>


<!-- ================= TABLE ================= -->

<div class="card shadow-sm border-0">

<div class="card-body table-responsive">

<table class="table table-hover align-middle">

<thead class="table-light">
<tr>
<th>Business Name</th>
<th>Category</th>
<th>Location</th>
<th>Agent</th>
<th>Current Rating</th>
<th>Date Rated</th>
<th>Actions</th>
</tr>
</thead>

<tbody>

<?php foreach ($services as $s): ?>

<tr>

<td class="fw-semibold">
<?= htmlspecialchars($s['business_name'] ?? '') ?>
</td>

<td>
<?= htmlspecialchars($s['category'] ?? '') ?>
</td>

<td>
<?= htmlspecialchars($s['state'] ?? '') ?> → <?= htmlspecialchars($s['lga'] ?? '') ?>
</td>

<td>
<?= htmlspecialchars($s['agent_name'] ?? '') ?>
</td>

<td class="star-rating">
<?= renderStars($s['rating'] ?? '') ?>
</td>

<td>
<?= $s['rated_date'] ? date('M d, Y', strtotime($s['rated_date'])) : '—' ?>
</td>

<td>

<button class="btn btn-sm btn-warning"
        data-id="<?= $s['id'] ?>"
        data-rating="<?= $s['rating'] ?>"
        onclick="openOverride(this)">

<i class="bi bi-pencil-square"></i> Override

</button>

<button class="btn btn-sm btn-info"
        data-id="<?= $s['id'] ?>"
        onclick="openDetails(this)">

<i class="fa fa-eye"></i> View Details

</button>

</td>

</tr>

<?php endforeach; ?>

</tbody>

</table>

</div>


<div class="card-footer d-flex justify-content-center">

<nav>

<ul class="pagination mb-0">

<li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
<a class="page-link" href="?page=<?= $page - 1 ?><?= $qs ?>">
&laquo;
</a>
</li>

<?php for ($p = 1; $p <= $totalPages; $p++): ?>

<li class="page-item <?= $p === $page ? 'active' : '' ?>">
<a class="page-link" href="?page=<?= $p ?><?= $qs ?>">
<?= $p ?>
</a>
</li>

<?php endfor; ?>

<li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
<a class="page-link" href="?page=<?= $page + 1 ?><?= $qs ?>">
&raquo;
</a>
</li>

</ul>

</nav>

</div>

</div>

</div>
</div>

</main>
<!-- ================= DETAILS MODAL ================= -->
<div class="modal fade" id="detailsModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">

            <div class="modal-header bg-info text-white">
                <h5 class="modal-title">Business Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">

                <h6>Business Information</h6>
                <p><strong>Name:</strong> <span id="d_name"></span></p>
                <p><strong>Category:</strong> <span id="d_category"></span></p>
                <p><strong>State / LGA:</strong> <span id="d_location"></span></p>
                <p><strong>Submitted By:</strong> <span id="d_agent"></span></p>
                <p><strong>Current Rating:</strong> <span id="d_rating"></span></p>
                <hr>
                <h6>Questionnaire Responses</h6>
                <ul id="d_questionnaire"></ul>

                <hr>

                <h6>Rating History</h6>
                <ul id="d_history"></ul>

            </div>

        </div>
    </div>
</div>

<!-- ================= OVERRIDE MODAL ================= -->
<div class="modal fade" id="overrideModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">

            <form method="POST">
                <div class="modal-header bg-warning text-dark">
                    <h5 class="modal-title">Override Rating</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <input type="hidden" name="service_id" id="service_id">

                    <div class="mb-3">
                        <label class="form-label">New Rating</label>
                        <select name="new_rating" id="new_rating" class="form-select">
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <option value="<?= $i ?>"><?= $i ?> Star<?= $i > 1 ? 's' : '' ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Justification / Notes</label>
                        <textarea name="reason" class="form-control" rows="3"
                            placeholder="Explain why you are overriding this rating" required></textarea>
                    </div>

                    <button type="submit" class="btn btn-warning">
                        Save Override
                    </button>
                </div>

            </form>

        </div>
    </div>
</div>

<script>
    function openDetails(btn) {
        fetch('?action=details&id=' + btn.dataset.id)
            .then(r => r.json())
            .then(d => {
                d_name.innerText = d.business_name;
                d_category.innerText = d.category;
                d_location.innerText = d.location;
                d_agent.innerText = d.agent;
                d_rating.innerText = d.rating + ' Stars';
                if (d.questionnaire.length) {

                    d_questionnaire.innerHTML = d.questionnaire
                        .map(a => `<li>${a.question_text} → <strong>${a.answer}</strong></li>`)
                        .join('');

                } else {

                    d_questionnaire.innerHTML = '<li>No questionnaire data available</li>';

                }


                d_history.innerHTML = d.history.length
                    ? d.history.map(h => `<li>${h.date} → ${h.rating} Stars (${h.source})</li>`).join('')
                    : '<li>No history available</li>';

                new bootstrap.Modal(detailsModal).show();
            });
    }

    /* Open Override */
    function openOverride(btn) {
        document.getElementById('service_id').value = btn.dataset.id;
        document.getElementById('new_rating').value = btn.dataset.rating;

        new bootstrap.Modal(document.getElementById('overrideModal')).show();
    }
</script>

<?php include "../../includes/footer.php"; ?>