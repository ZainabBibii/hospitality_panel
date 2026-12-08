<?php
$page_title = "Rating History Logs";

require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);

require_once "../../config/db.php";
require_once "../../admin/helpers/mailer.php";

$perPage = 10;
$page = max(1, (int) ($_GET['page'] ?? 1));
$offset = ($page - 1) * $perPage;

/* ================= TOTAL ROWS ================= */

$totalRows = (int) $db->query("
    SELECT COUNT(DISTINCT service_id)
    FROM rating_history_logs
")->fetchColumn();

$totalPages = ceil($totalRows / $perPage);


/* =====================================================
   AJAX
===================================================== */

if (isset($_GET['action'])) {
    header('Content-Type: application/json');


    /* =====================================================
       DETAILS MODAL
    ===================================================== */

    if ($_GET['action'] === 'details') {
        $serviceId = (int) $_GET['service_id'];

        /* SERVICE INFO */

        $info = $db->prepare("
        SELECT
            s.id,
            s.business_name,
            s.rating,
            s.owner_id,
            u.email,
            u.full_name,
            c.name AS category,
            st.name AS state,
            ag.full_name AS agent
        FROM services s
        LEFT JOIN users u ON u.id = s.owner_id
        LEFT JOIN users ag ON ag.id = s.agent_id
        LEFT JOIN service_categories c ON c.id = s.category_id
        LEFT JOIN states st ON st.id = s.state_id
        WHERE s.id = ?
    ");

        $info->execute([$serviceId]);
        $service = $info->fetch(PDO::FETCH_ASSOC);


        /* RATING HISTORY */

        $history = $db->prepare("
        SELECT rating,source,created_at
        FROM rating_history_logs
        WHERE service_id = ?
        ORDER BY created_at DESC
    ");

        $history->execute([$serviceId]);


        /* QUESTIONNAIRE */

        $questions = $db->prepare("
        SELECT 
            q.question_text AS question,
            COALESCE(o.option_text,a.answer_text) AS answer
        FROM rating_questionnaire_answers a
        JOIN rating_questionnaire_questions q 
            ON q.id = a.question_id
        LEFT JOIN rating_questionnaire_options o 
            ON o.id = a.selected_option_id
        WHERE a.service_id = ?
        ORDER BY q.sort_order
    ");

        $questions->execute([$serviceId]);


        echo json_encode([
            'info' => $service,
            'history' => $history->fetchAll(PDO::FETCH_ASSOC),
            'questionnaire' => $questions->fetchAll(PDO::FETCH_ASSOC)
        ]);

        exit;
    }


    /* =====================================================
       SINGLE OVERRIDE
    ===================================================== */

    if ($_GET['action'] === 'override' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $serviceId = (int) $_POST['service_id'];
        $newRating = (int) $_POST['new_rating'];
        $reason = trim($_POST['justification']);
        $adminId = $_SESSION['user_id'];

        if (!$serviceId || !$newRating) {
            echo json_encode(['success' => false]);
            exit;
        }

        try {

            $db->beginTransaction();

            /* GET CURRENT SERVICE */

            $serviceStmt = $db->prepare("
            SELECT s.rating,s.business_name,u.email,u.full_name
            FROM services s
            LEFT JOIN users u ON u.id = s.owner_id
            WHERE s.id = ?
        ");

            $serviceStmt->execute([$serviceId]);
            $service = $serviceStmt->fetch(PDO::FETCH_ASSOC);

            if (!$service) {
                throw new Exception("Service not found");
            }

            $oldRating = (int) $service['rating'];

            /* UPDATE SERVICE TABLE */

            $update = $db->prepare("
            UPDATE services
            SET rating = ?, rating_source = 'override', updated_at = NOW()
            WHERE id = ?
        ");

            $update->execute([$newRating, $serviceId]);


            /* HISTORY LOG */

            $history = $db->prepare("
            INSERT INTO rating_history_logs
            (service_id,rating,source,changed_by,created_at)
            VALUES (?,?,?,?,NOW())
        ");

            $history->execute([
                $serviceId,
                $newRating,
                'override',
                $adminId
            ]);


            /* OVERRIDE TABLE */

            $override = $db->prepare("
            INSERT INTO rating_overrides
            (service_id,old_rating,new_rating,reason,overridden_by,created_at)
            VALUES (?,?,?,?,?,NOW())
        ");

            $override->execute([
                $serviceId,
                $oldRating,
                $newRating,
                $reason,
                $adminId
            ]);

            $db->commit();


            /* ================= EMAIL ================= */

            if (!empty($service['email'])) {
                sendEmailTemplate(
                    $db,
                    "rating",
                    "Your Business Rating Updated",
                    $service['email'],
                    [
                        "name" => $service['full_name'],
                        "service_name" => $service['business_name'],
                        "rating" => $newRating,
                        "reason" => $reason
                    ]
                );
            }

            echo json_encode(['success' => true]);

        } catch (Exception $e) {

            $db->rollBack();

            echo json_encode([
                'success' => false,
                'error' => $e->getMessage()
            ]);
        }

        exit;
    }



    /* =====================================================
       BULK OVERRIDE
    ===================================================== */

    if ($_GET['action'] === 'bulk_override' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $ids = $_POST['service_ids'] ?? [];
        $newRating = (int) $_POST['new_rating'];
        $reason = trim($_POST['justification']);
        $adminId = $_SESSION['user_id'];

        if (!$ids) {
            echo json_encode(['success' => false]);
            exit;
        }

        try {

            $db->beginTransaction();

            foreach ($ids as $serviceId) {
                $serviceStmt = $db->prepare("
                SELECT rating FROM services WHERE id=?
            ");

                $serviceStmt->execute([$serviceId]);
                $oldRating = (int) $serviceStmt->fetchColumn();


                $db->prepare("
                UPDATE services
                SET rating=?,rating_source='override',updated_at=NOW()
                WHERE id=?
            ")->execute([$newRating, $serviceId]);


                $db->prepare("
                INSERT INTO rating_history_logs
                (service_id,rating,source,changed_by)
                VALUES (?,?, 'override',?)
            ")->execute([$serviceId, $newRating, $adminId]);


                $db->prepare("
                INSERT INTO rating_overrides
                (service_id,old_rating,new_rating,reason,overridden_by)
                VALUES (?,?,?,?,?)
            ")->execute([$serviceId, $oldRating, $newRating, $reason, $adminId]);
            }

            $db->commit();

            echo json_encode(['success' => true]);

        } catch (Exception $e) {

            $db->rollBack();
            echo json_encode(['success' => false]);
        }

        exit;
    }



    /* =====================================================
       EXPORT CSV
    ===================================================== */

    if ($_GET['action'] === 'export') {
        header('Content-Type:text/csv');
        header('Content-Disposition: attachment; filename=rating_history_' . date('Y-m-d') . '.csv');

        $stmt = $db->query("
        SELECT
            s.id,
            s.business_name,
            c.name category,
            st.name state,
            h.rating,
            h.source,
            h.created_at
        FROM services s
        JOIN rating_history_logs h ON h.service_id = s.id
        LEFT JOIN service_categories c ON c.id = s.category_id
        LEFT JOIN states st ON st.id = s.state_id
        ORDER BY h.created_at DESC
    ");

        $out = fopen('php://output', 'w');

        fputcsv($out, [
            'Service ID',
            'Business',
            'Category',
            'State',
            'Rating',
            'Source',
            'Date'
        ]);

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            fputcsv($out, $row);
        }

        fclose($out);
        exit;
    }

}



/* =====================================================
   PAGE DATA
===================================================== */

$stmt = $db->prepare("
SELECT
s.id service_id,
s.business_name,
s.rating,
c.name category,
st.name state,
u.full_name agent,
h.source,
h.created_at,

CASE
WHEN h.source='override' THEN 'overridden'
WHEN h.source='auto' THEN 'verified'
ELSE 'pending'
END AS status

FROM services s
JOIN rating_history_logs h ON h.service_id=s.id
LEFT JOIN service_categories c ON c.id=s.category_id
LEFT JOIN states st ON st.id=s.state_id
LEFT JOIN users u ON u.id=s.agent_id

WHERE h.created_at = (
SELECT MAX(created_at)
FROM rating_history_logs
WHERE service_id=s.id
)

ORDER BY h.created_at DESC
LIMIT :limit OFFSET :offset
");

$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$ratings = $stmt->fetchAll(PDO::FETCH_ASSOC);

$total = count($ratings);

$overridden = 0;
$verified = 0;
$pending = 0;

foreach ($ratings as $r) {

    if (($r['status'] ?? '') === 'overridden') {
        $overridden++;
    } elseif (($r['status'] ?? '') === 'verified') {
        $verified++;
    } else {
        $pending++;
    }

}

/* =====================================================
   HELPERS
===================================================== */

function stars($rating)
{
    $out = '';
    for ($i = 1; $i <= 5; $i++) {
        $out .= $i <= $rating
            ? '<i class="fa fa-star text-warning"></i>'
            : '<i class="fa fa-star text-muted"></i>';
    }
    return $out;
}


/* FILTER DATA */

$categories = $db->query("
SELECT id,name FROM service_categories ORDER BY name
")->fetchAll(PDO::FETCH_ASSOC);

$states = $db->query("
SELECT id,name FROM states ORDER BY name
")->fetchAll(PDO::FETCH_ASSOC);

$detailsData = [];

foreach ($ratings as $r) {

    $serviceId = $r['service_id'];

    /* SERVICE INFO */
    $info = $db->prepare("
        SELECT
            s.id,
            s.business_name,
            s.rating,
            c.name AS category,
            st.name AS state,
            ag.full_name AS agent,
            s.updated_at AS created_at,
            'auto' AS source
        FROM services s
        LEFT JOIN service_categories c ON c.id = s.category_id
        LEFT JOIN states st ON st.id = s.state_id
        LEFT JOIN users ag ON ag.id = s.agent_id
        WHERE s.id = ?
    ");
    $info->execute([$serviceId]);

    /* HISTORY */
    $history = $db->prepare("
        SELECT rating,source,created_at
        FROM rating_history_logs
        WHERE service_id = ?
        ORDER BY created_at DESC
    ");
    $history->execute([$serviceId]);

    /* QUESTIONNAIRE */
    $questions = $db->prepare("
        SELECT 
            q.question_text AS question,
            COALESCE(o.option_text,a.answer_text) AS answer
        FROM rating_questionnaire_answers a
        JOIN rating_questionnaire_questions q 
            ON q.id = a.question_id
        LEFT JOIN rating_questionnaire_options o 
            ON o.id = a.selected_option_id
        WHERE a.service_id = ?
        ORDER BY q.sort_order
    ");
    $questions->execute([$serviceId]);

    $detailsData[$serviceId] = [
        'info' => $info->fetch(PDO::FETCH_ASSOC),
        'history' => $history->fetchAll(PDO::FETCH_ASSOC),
        'questionnaire' => $questions->fetchAll(PDO::FETCH_ASSOC)
    ];
}

include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";
?>

<style>
    .page-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 30px;
        padding-bottom: 15px;
        border-bottom: 1px solid #e9ecef;
    }

    .page-title {
        color: #2c3e50;
        font-weight: 700;
        margin: 0;
    }

    .star-rating {
        color: #ffc107;
        font-size: 1rem;
    }

    .modal-lg {
        max-width: 900px;
    }

    .stats-card {
        background: white;
        padding: 20px;
        border-radius: 10px;
        box-shadow: 0 2px 10px rgba(0, 0, 0, 0.08);
        text-align: center;
        margin-bottom: 20px;
    }

    .stats-value {
        font-size: 2rem;
        font-weight: 700;
        color: #007bff;
        margin-bottom: 5px;
    }

    .stats-label {
        color: #6c757d;
        font-size: 0.9rem;
    }

    .search-container {
        background: white;
        padding: 20px;
        border-radius: 10px;
        box-shadow: 0 2px 10px rgba(0, 0, 0, 0.08);
        margin-bottom: 25px;
    }

    .rating-card {
        transition: all 0.3s ease;
        border-left: 4px solid #007bff;
    }

    .rating-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
    }

    .rating-overridden {
        border-left-color: #ffc107;
    }

    .rating-pending {
        border-left-color: #6c757d;
    }

    .action-buttons {
        display: flex;
        gap: 8px;
        justify-content: center;
    }

    .status-badge {
        font-size: 0.75rem;
        padding: 4px 8px;
    }
</style>

<!-- ================= UI ================= -->
<main class="app-main">
    <div class="container-fluid py-4">

       <!--begin::App Content Header-->
<div class="app-content-header">
    <div class="container-fluid">

        <div class="row">

            <div class="col-sm-6">
                <h3 class="mb-0">Rating History Logs</h3>
                <p class="mb-0 opacity-75">
                    View and manage rating history with override capabilities
                </p>
            </div>

            <div class="col-sm-6 text-sm-end">
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#bulkOverrideModal">
                    <i class="bi bi-lightning me-2"></i> Bulk Override
                </button>
            </div>

        </div>

    </div>
</div>
<!--end::App Content Header-->

        <!-- Stats Cards -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="stats-card">
                    <div class="stats-value"><?= $total ?></div>
                    <div class="stats-label">Total Ratings</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-card">
                    <div class="stats-value"><?= $overridden ?></div>
                    <div class="stats-label">Overridden</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-card">
                    <div class="stats-value"><?= $pending ?></div>
                    <div class="stats-label">Pending</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-card">
                    <div class="stats-value"><?= $verified ?></div>
                    <div class="stats-label">Verified</div>
                </div>
            </div>
        </div>

        <!-- Search and Filters -->
        <div class="search-container">
            <form class="row g-3 align-items-center">
                <div class="col-md-3">
                    <label for="businessFilter" class="form-label">Business Name</label>
                    <input type="text" class="form-control" id="businessFilter" placeholder="Search by name" />
                </div>
                <div class="col-md-2">
                    <label for="categoryFilter" class="form-label">Category</label>
                    <select class="form-select" id="categoryFilter">
                        <option value="">All Categories</option>
                        <?php foreach ($categories as $c): ?>
                            <option value="<?= strtolower($c['name']) ?>">
                                <?= htmlspecialchars($c['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                </div>
                <div class="col-md-2">
                    <label for="stateFilter" class="form-label">State</label>
                    <select class="form-select" id="stateFilter">
                        <option value="">All States</option>
                        <?php foreach ($states as $s): ?>
                            <option value="<?= strtolower($s['name']) ?>">
                                <?= htmlspecialchars($s['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                </div>
                <div class="col-md-2">
                    <label for="ratingFilter" class="form-label">Rating Level</label>
                    <select class="form-select" id="ratingFilter">
                        <option value="">All Ratings</option>
                        <option value="1">1 Star</option>
                        <option value="2">2 Stars</option>
                        <option value="3">3 Stars</option>
                        <option value="4">4 Stars</option>
                        <option value="5">5 Stars</option>
                    </select>

                </div>
                <div class="col-md-2">
                    <label for="statusFilter" class="form-label">Status</label>
                    <select class="form-select" id="statusFilter">
                        <option value="">All Status</option>
                        <option>Verified</option>
                        <option>Overridden</option>
                        <option>Pending</option>
                    </select>
                </div>
                <div class="col-md-1 d-flex align-items-end">
                    <div class="btn-group w-100">
                        <button type="button" class="btn btn-outline-success" id="exportBtn">
                            <i class="bi bi-download"></i> Export
                        </button>

                        <button type="button" class="btn btn-outline-secondary" id="resetFilters">
                            <i class="bi bi-arrow-clockwise"></i>
                        </button>
                    </div>
                </div>
            </form>
        </div>


        <!-- Rating History Table -->
        <div class="card shadow-sm border-0">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h5 class="mb-0">Rating History</h5>
                <span class="badge bg-primary"><?= count($ratings) ?> Records</span>
            </div>

            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>
                                    <input type="checkbox" id="checkAll">
                                </th>
                                <th>Business Name</th>
                                <th>Category</th>
                                <th>Location</th>
                                <th>Agent</th>
                                <th>Rating Given</th>
                                <th>Date of Rating</th>
                                <th>Status</th>
                                <th class="text-center">Actions</th>
                            </tr>
                        </thead>

                        <tbody id="ratingsTableBody">
                            <?php foreach ($ratings as $r): ?>
                                <tr data-business="<?= strtolower($r['business_name'] ?? '') ?>"
                                    data-category="<?= strtolower($r['category'] ?? '') ?>"
                                    data-state="<?= strtolower($r['state'] ?? '') ?>"
                                    data-rating="<?= (int) ($r['rating'] ?? 0) ?>"
                                    data-status="<?= strtolower($r['status'] ?? '') ?>">
                                    <td>
                                        <input type="checkbox" class="row-check" value="<?= $r['service_id'] ?>">
                                    </td>

                                    <td>
                                        <div class="fw-semibold">
                                            <?= htmlspecialchars($r['business_name'] ?? '') ?>
                                        </div>
                                    </td>

                                    <td><?= htmlspecialchars($r['category'] ?? '') ?></td>

                                    <td><?= htmlspecialchars($r['state'] ?? '') ?></td>

                                    <td><?= htmlspecialchars($r['agent'] ?? '—') ?></td>

                                    <td>
                                        <?= stars($r['rating']) ?>
                                        <div class="small text-muted">
                                            <?= $r['rating'] ?> Stars
                                        </div>
                                    </td>

                                    <td><?= date('d M Y', strtotime($r['created_at'])) ?></td>

                                    <td>
                                        <?php if ($r['status'] === 'verified'): ?>
                                            <span class="badge bg-success">Verified</span>
                                        <?php elseif ($r['status'] === 'overridden'): ?>
                                            <span class="badge bg-warning text-dark">Overridden</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">Pending</span>
                                        <?php endif; ?>
                                    </td>

                                    <td class="text-center">
                                        <div class="d-flex justify-content-center gap-1">
                                            <button class="btn btn-sm btn-info"
                                                onclick="openDetails(<?= $r['service_id'] ?>)">
                                                <i class="bi bi-eye"></i>
                                            </button>

                                            <button class="btn btn-sm btn-warning"
                                                onclick="openOverride(<?= $r['service_id'] ?>)">
                                                <i class="bi bi-gear"></i>
                                            </button>

                                            <button class="btn btn-sm btn-outline-secondary"
                                                onclick="viewRatingHistory(<?= $r['service_id'] ?>)">
                                                <i class="bi bi-clock-history"></i>
                                            </button>

                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>

                            <?php if (empty($ratings)): ?>
                                <tr>
                                    <td colspan="9" class="text-center text-muted py-4">
                                        No rating records found
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Pagination (UI only for now, same UX) -->
            <div class="card-footer bg-white">
                <nav>
                    <ul class="pagination justify-content-center mb-0">

                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=<?= $page - 1 ?>">Previous</a>
                        </li>

                        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                            <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                                <a class="page-link" href="?page=<?= $i ?>">
                                    <?= $i ?>
                                </a>
                            </li>
                        <?php endfor; ?>

                        <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=<?= $page + 1 ?>">Next</a>
                        </li>

                    </ul>
                </nav>
            </div>

        </div>

    </div>
</main>

<!-- Rating History Modal -->
<div class="modal fade" id="historyModal" tabindex="-1" aria-labelledby="historyModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-secondary text-white">
                <h5 class="modal-title" id="historyModalLabel">
                    <i class="bi bi-clock-history me-2"></i>Rating History Timeline
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">

                <?php foreach (($detailsData ?? []) as $serviceId => $d): ?>
                    <div class="history-block d-none" data-service="<?= $serviceId ?>">

                        <?php if (!empty($d['history'])): ?>
                            <ul class="list-group">

                                <?php foreach ($d['history'] as $index => $h): ?>
                                    <li class="list-group-item d-flex justify-content-between align-items-center">
                                        <div>
                                            <div class="fw-semibold">
                                                <?= $h['rating'] ?> Stars
                                                <?php if ($h['source'] === 'override'): ?>
                                                    <span class="badge bg-warning text-dark ms-2">Override</span>
                                                <?php elseif ($h['source'] === 'auto'): ?>
                                                    <span class="badge bg-success ms-2">Auto</span>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary ms-2">
                                                        <?= ucfirst($h['source']) ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>

                                            <div class="text-muted small">
                                                <?= date('d M Y, h:i A', strtotime($h['created_at'])) ?>
                                            </div>
                                        </div>

                                        <span class="badge bg-primary">
                                            #<?= count($d['history']) - $index ?>
                                        </span>
                                    </li>
                                <?php endforeach; ?>

                            </ul>
                        <?php else: ?>
                            <div class="text-muted text-center py-4">
                                No rating history available.
                            </div>
                        <?php endif; ?>

                    </div>
                <?php endforeach; ?>

            </div>

        </div>
    </div>
</div>


<!-- View Details Modal -->
<div class="modal fade" id="detailsModal" tabindex="-1" aria-labelledby="detailsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-info text-white">
                <h5 class="modal-title" id="detailsModalLabel">
                    <i class="bi bi-building me-2"></i>Business Rating Details
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">


                <div class="details-block d-none" data-service="<?= $serviceId ?>">

                    <div class="row">
                        <div class="col-md-6">
                            <h6>Business Information</h6>
                            <div class="card mb-3">
                                <div class="card-body">
                                    <p><strong>Name:</strong>
                                        <?= htmlspecialchars($d['info']['business_name']) ?>
                                    </p>
                                    <p><strong>Category:</strong>
                                        <?= htmlspecialchars($d['info']['category']) ?>
                                    </p>
                                    <p><strong>Location:</strong>
                                        <?= htmlspecialchars($d['info']['state']) ?>
                                    </p>
                                    <p><strong>Agent:</strong>
                                        <?= htmlspecialchars($d['info']['agent'] ?? '—') ?>
                                    </p>
                                    <p><strong>Current Rating:</strong>
                                        <?= $d['info']['rating'] ?> Stars
                                    </p>
                                    <p><strong>Status:</strong>
                                        <?= htmlspecialchars($d['info']['source']) ?>
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <h6>Rating Information</h6>
                            <div class="card">
                                <div class="card-body">
                                    <p><strong>Date Rated:</strong>
                                        <?= $d['info']['created_at'] ?>
                                    </p>
                                    <p><strong>Service ID:</strong>
                                        <?= $serviceId ?>
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <hr>

                    <h6>Questionnaire Responses</h6>
                    <ul class="list-group mb-3">
                        <?php if (!empty($d['questionnaire'])): ?>
                            <?php foreach ($d['questionnaire'] as $q): ?>
                                <li class="list-group-item">
                                    <strong>
                                        <?= htmlspecialchars($q['question']) ?>:
                                    </strong>
                                    <?= htmlspecialchars($q['answer']) ?>
                                </li>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <li class="list-group-item text-muted">No questionnaire data</li>
                        <?php endif; ?>
                    </ul>

                    <hr>

                    <h6>Rating History</h6>
                    <ul class="list-group">
                        <?php foreach ($d['history'] as $h): ?>
                            <li class="list-group-item">
                                <?= $h['created_at'] ?> →
                                <?= $h['rating'] ?> Stars (
                                <?= $h['source'] ?>)
                            </li>
                        <?php endforeach; ?>
                    </ul>

                </div>


            </div>

        </div>
    </div>
</div>

<!-- Override Rating Modal -->
<div class="modal fade" id="overrideModal" tabindex="-1" aria-labelledby="overrideModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">

            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title" id="overrideModalLabel">
                    <i class="bi bi-gear-fill me-2"></i>Override Rating
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">

                <?php foreach ($detailsData as $serviceId => $d): ?>
                    <div class="override-block d-none" data-service="<?= $serviceId ?>">

                        <form class="override-form" data-service="<?= $serviceId ?>">


                            <input type="hidden" name="service_id" value="<?= $serviceId ?>">

                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <label class="form-label">Business</label>
                                    <input type="text" class="form-control"
                                        value="<?= htmlspecialchars($d['info']['business_name']) ?>" readonly>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label">Current Rating</label>
                                    <input type="text" class="form-control" value="<?= $d['info']['rating'] ?> Stars"
                                        readonly>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">New Rating *</label>
                                <select name="new_rating" class="form-select" required>
                                    <option value="">Select New Rating</option>
                                    <?php for ($i = 5; $i >= 1; $i--): ?>
                                        <option value="<?= $i ?>">
                                            <?= $i ?> Star<?= $i > 1 ? 's' : '' ?>
                                        </option>
                                    <?php endfor; ?>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Justification *</label>
                                <textarea name="justification" class="form-control" rows="4" required
                                    placeholder="Explain why you are overriding this rating..."></textarea>
                            </div>

                            <div class="alert alert-warning">
                                <i class="bi bi-exclamation-triangle me-1"></i>
                                This action will be logged and cannot be undone.
                            </div>

                            <div class="d-flex justify-content-end gap-2">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                                    Cancel
                                </button>
                                <button type="submit" class="btn btn-warning">
                                    <i class="bi bi-check-circle me-1"></i>Apply Override
                                </button>
                            </div>

                        </form>

                    </div>
                <?php endforeach; ?>

            </div>

        </div>
    </div>
</div>


<!-- Bulk Override Modal -->
<div class="modal fade" id="bulkOverrideModal" tabindex="-1" aria-labelledby="bulkOverrideModalLabel"
    aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title" id="bulkOverrideModalLabel">
                    <i class="bi bi-lightning me-2"></i>Bulk Override Ratings
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="bulkOverrideForm">
                    <div class="alert alert-info">
                        <i class="bi bi-info-circle me-2"></i>
                        Select hotels from the table and apply bulk rating overrides with justification.
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">New Rating *</label>
                            <select class="form-select" name="newRating" required>
                                <option value="">Select Rating</option>
                                <option value="5">5 Stars - Excellent</option>
                                <option value="4">4 Stars - Very Good</option>
                                <option value="3">3 Stars - Good</option>
                                <option value="2">2 Stars - Fair</option>
                                <option value="1">1 Star - Poor</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Priority Level</label>
                            <select class="form-select" name="priority">
                                <option value="low">Low Priority</option>
                                <option value="medium" selected>Medium Priority</option>
                                <option value="high">High Priority</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Justification *</label>
                            <textarea class="form-control" name="justification" rows="4" required
                                placeholder="Provide detailed justification for this rating override..."></textarea>
                        </div>
                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="notifyAgents" id="notifyAgents"
                                    checked />
                                <label class="form-check-label" for="notifyAgents">
                                    Notify assigned agents about rating changes
                                </label>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="applyBulkOverride">
                    <i class="bi bi-check-circle me-1"></i>Apply Override
                </button>
            </div>
        </div>
    </div>
</div>

<script>
    /* ================= CHECK ALL ================= */
    document.getElementById('checkAll').onclick = e =>
        document.querySelectorAll('.row-check').forEach(c => c.checked = e.target.checked);

    /* ================= FILTER LOGIC ================= */
    const filters = {
        business: document.getElementById('businessFilter'),
        category: document.getElementById('categoryFilter'),
        state: document.getElementById('stateFilter'),
        rating: document.getElementById('ratingFilter'),
        status: document.getElementById('statusFilter')
    };

    const rows = document.querySelectorAll('tbody tr');

    function applyFilters() {
        const business = filters.business.value.toLowerCase();
        const category = filters.category.value.toLowerCase();
        const state = filters.state.value.toLowerCase();
        const rating = filters.rating.value ? parseInt(filters.rating.value) : '';
        const status = filters.status.value.toLowerCase();

        rows.forEach(row => {
            const match =
                (!business || row.dataset.business.includes(business)) &&
                (!category || row.dataset.category === category) &&
                (!state || row.dataset.state === state) &&
                (!rating || parseInt(row.dataset.rating) === rating) &&
                (!status || row.dataset.status === status);

            row.style.display = match ? '' : 'none';
        });
    }

    /* ================= EVENTS ================= */
    Object.values(filters).forEach(el =>
        el.addEventListener('input', applyFilters)
    );

    /* ================= RESET ================= */
    document.getElementById('resetFilters').onclick = () => {
        Object.values(filters).forEach(el => el.value = '');
        applyFilters();
    };

    /* ================= DETAILS ================= */
    function openDetails(id) {

        fetch('?action=details&service_id=' + id)
            .then(r => r.json())
            .then(data => {

                const modal = document.getElementById('detailsModal');

                modal.querySelector('.modal-body').innerHTML = `

<div class="row">
<div class="col-md-6">
<h6>Business Information</h6>
<p><strong>Name:</strong> ${data.info.business_name}</p>
<p><strong>Category:</strong> ${data.info.category}</p>
<p><strong>Location:</strong> ${data.info.state}</p>
<p><strong>Agent:</strong> ${data.info.agent ?? '—'}</p>
<p><strong>Current Rating:</strong> ${data.info.rating} Stars</p>
</div>

<div class="col-md-6">
<h6>Questionnaire</h6>
<ul class="list-group">
${data.questionnaire.map(q => `
<li class="list-group-item">
<strong>${q.question}</strong><br>
${q.answer}
</li>
`).join('')}
</ul>
</div>
</div>

<hr>

<h6>Rating History</h6>
<ul class="list-group">
${data.history.map(h => `
<li class="list-group-item">
${h.created_at} → ${h.rating} Stars (${h.source})
</li>
`).join('')}
</ul>

`;

                bootstrap.Modal.getOrCreateInstance(modal).show();

            });
    }


</script>

<script>
    function openOverride(id) {

        document
            .querySelectorAll('#overrideModal .override-block')
            .forEach(el => el.classList.add('d-none'));

        const block = document.querySelector(
            '#overrideModal .override-block[data-service="' + id + '"]'
        );

        if (block) {
            block.classList.remove('d-none');
        }

        const modal = bootstrap.Modal.getOrCreateInstance(
            document.getElementById('overrideModal')
        );
        modal.show();
    }
</script>

<script>
    document.getElementById('applyBulkOverride').addEventListener('click', function () {

        // Collect selected services
        const ids = Array.from(document.querySelectorAll('.row-check:checked'))
            .map(cb => cb.value);

        if (ids.length === 0) {
            alert('Please select at least one service.');
            return;
        }

        const form = document.getElementById('bulkOverrideForm');
        const newRating = form.querySelector('[name="newRating"]').value;
        const justification = form.querySelector('[name="justification"]').value;

        if (!newRating || !justification) {
            alert('Please fill all required fields.');
            return;
        }

        const formData = new FormData();
        ids.forEach(id => formData.append('service_ids[]', id));
        formData.append('new_rating', newRating);
        formData.append('justification', justification);

        fetch('?action=bulk_override', {
            method: 'POST',
            body: formData
        })
            .then(r => r.json())
            .then(res => {
                if (res.success) {

                    bootstrap.Modal.getInstance(
                        document.getElementById('bulkOverrideModal')
                    ).hide();

                    alert('Bulk override applied successfully.');

                    // OPTIONAL (recommended):
                    // location.reload(); // ← only if you want refreshed data

                } else {
                    alert('Bulk override failed.');
                }
            })
            .catch(() => alert('Server error'));

    });
</script>

<script>
    function viewRatingHistory(id) {
        openDetails(id); // reuse details for now
    }
</script>

<script>
    document.addEventListener('submit', function (e) {

        if (!e.target.classList.contains('override-form')) return;

        e.preventDefault();

        const form = e.target;
        const formData = new FormData(form);

        fetch('?action=override', {
            method: 'POST',
            body: formData
        })
            .then(r => r.json())
            .then(res => {
                if (res.success) {

                    // Close modal
                    bootstrap.Modal.getInstance(
                        document.getElementById('overrideModal')
                    ).hide();

                    // Optional UX feedback
                    alert('Rating overridden successfully');

                } else {
                    alert('Override failed');
                }
            })
            .catch(() => alert('Server error'));

    });
</script>


<script>
    function viewRatingHistory(id) {

        document
            .querySelectorAll('#historyModal .history-block')
            .forEach(el => el.classList.add('d-none'));

        const block = document.querySelector(
            '#historyModal .history-block[data-service="' + id + '"]'
        );

        if (block) {
            block.classList.remove('d-none');
        }

        const modal = bootstrap.Modal.getOrCreateInstance(
            document.getElementById('historyModal')
        );
        modal.show();
    }
</script>

<script>
    document.getElementById('exportBtn').addEventListener('click', function () {

        const params = new URLSearchParams({
            action: 'export',
            business: document.getElementById('businessFilter').value,
            category: document.getElementById('categoryFilter').value,
            state: document.getElementById('stateFilter').value,
            rating: document.getElementById('ratingFilter').value,
            status: document.getElementById('statusFilter').value
        });

        window.location.href = '?' + params.toString();
    });
</script>


<?php include "../../includes/footer.php"; ?>