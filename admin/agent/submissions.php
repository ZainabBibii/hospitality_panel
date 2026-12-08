<?php
require_once "../../config/auth.php";
requireRole(ROLE_AGENT);
require_once "../../config/db.php";

$agentId = (int) ($_SESSION['user_id'] ?? 0);
$stateId = (int) ($_SESSION['state_id'] ?? 0);

if (!$agentId || !$stateId) {
    http_response_code(403);
    exit("Unauthorized");
}

function esc($v)
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

/* =====================================================
| HANDLE NEW SUBMISSION
===================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_service'])) {

    $businessName = trim($_POST['business_name']);
    $categoryId = (int) $_POST['category_id'];
    $lgaId = (int) $_POST['lga_id'];
    $address = trim($_POST['address']);
    $latitude = $_POST['latitude'];
    $longitude = $_POST['longitude'];

    $cleanliness = (int) $_POST['cleanliness'];
    $services = (int) $_POST['services_score'];
    $facilities = (int) $_POST['facilities_score'];
    $roomQuality = (int) $_POST['room_quality'];
    $sizeScore = (int) $_POST['size_score'];

    $selectedFacilities = $_POST['facilities'] ?? [];

    /* -------- AUTO RATING -------- */
    $totalScore = $cleanliness + $services + $facilities + $roomQuality + $sizeScore;
    $maxScore = 50;
    $percentage = ($totalScore / $maxScore) * 100;

    if ($percentage >= 85)
        $rating = 5;
    elseif ($percentage >= 70)
        $rating = 4;
    elseif ($percentage >= 55)
        $rating = 3;
    elseif ($percentage >= 40)
        $rating = 2;
    else
        $rating = 1;

    $stmt = $db->prepare("
        INSERT INTO services
        (business_name, category_id, lga_id, state_id,
         address, latitude, longitude,
         agent_id, rating, status, created_at)
        VALUES (?,?,?,?,?,?,?,?,?,'pending',NOW())
    ");

    $stmt->execute([
        $businessName,
        $categoryId,
        $lgaId,
        $stateId,
        $address,
        $latitude,
        $longitude,
        $agentId,
        $rating
    ]);

    $serviceId = $db->lastInsertId();

    foreach ($selectedFacilities as $fid) {
        $db->prepare("INSERT INTO service_facilities(service_id,facility_id)
                      VALUES (?,?)")->execute([$serviceId, $fid]);
    }

    /* IMAGE UPLOAD */
    if (!empty($_FILES['images']['name'][0])) {
        foreach ($_FILES['images']['tmp_name'] as $key => $tmp) {
            $fileName = time() . '_' . $key . '_' . $_FILES['images']['name'][$key];
            $path = "../../uploads/services/" . $fileName;
            move_uploaded_file($tmp, $path);

            $db->prepare("INSERT INTO service_images(service_id,image_path)
                          VALUES (?,?)")
                ->execute([$serviceId, "/uploads/services/" . $fileName]);
        }
    }

    $success = "Service submitted successfully.";
}

/* =====================================================
| FILTERS + PAGINATION
===================================================== */

$filterState = $_GET['state_id'] ?? '';

$page = max(1, (int) ($_GET['page'] ?? 1));
$limit = 5;
$offset = ($page - 1) * $limit;

$where = "s.agent_id = ?";
$params = [$agentId];

if (!empty($filterState)) {
    $where .= " AND s.state_id = ?";
    $params[] = $filterState;
}

/* COUNT */
$countStmt = $db->prepare("
    SELECT COUNT(*)
    FROM services s
    WHERE $where
");
$countStmt->execute($params);
$totalRows = (int) $countStmt->fetchColumn();
$totalPages = ceil($totalRows / $limit);

/* FETCH */
$stmt = $db->prepare("
    SELECT s.*, c.name AS category, l.name AS lga, st.name AS state
    FROM services s
    LEFT JOIN service_categories c ON c.id = s.category_id
    LEFT JOIN lgas l ON l.id = s.lga_id
    LEFT JOIN states st ON st.id = s.state_id
    WHERE $where
    ORDER BY s.created_at DESC
    LIMIT $limit OFFSET $offset
");
$stmt->execute($params);
$services = $stmt->fetchAll(PDO::FETCH_ASSOC);



/* LOAD FORM DATA */
$categories = $db->query("SELECT id,name FROM service_categories WHERE status=1")->fetchAll();
$lgas = $db->prepare("SELECT id,name FROM lgas WHERE state_id=?");
$lgas->execute([$stateId]);
$lgas = $lgas->fetchAll();
$facilities = $db->query("SELECT id,name FROM facilities WHERE status=1")->fetchAll();

$states = $db->query("SELECT id,name FROM states WHERE status=1")->fetchAll();

$statsWhere = "agent_id = ?";
$statsParams = [$agentId];

if (!empty($filterState)) {
    $statsWhere .= " AND state_id = ?";
    $statsParams[] = $filterState;
}

$statsStmt = $db->prepare("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status='pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status='approved' THEN 1 ELSE 0 END) as approved,
        SUM(CASE WHEN status='rejected' THEN 1 ELSE 0 END) as rejected,
        IFNULL(AVG(rating),0) as avg_rating
    FROM services
    WHERE $statsWhere
");

$statsStmt->execute($statsParams);
$quickStats = $statsStmt->fetch(PDO::FETCH_ASSOC);



include "../../includes/header.php";
include "../../includes/agent-sidebar.php";
?>

<style>
    .stats-card {
        border-left: 4px solid var(--amenaprimary);
        transition: 0.2s ease;
    }

    .stats-card:hover {
        transform: translateY(-4px);
        box-shadow: 0 6px 18px rgba(0, 0, 0, 0.08);
    }
</style>

<main class="app-main">
    <div class="container-fluid py-4">

        <div class="page-header">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h1 class="h2 fw-bold text-primary">My Submissions</h1>
                    <p class="text-muted">
                        Create and track your hospitality service submissions for classification and review.
                    </p>

                </div>
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addServiceModal">
                    <i class="bi bi-plus-circle me-1"></i> Add New Hospitality
                </button>
            </div>
        </div>

        <div class="row mb-4">

            <!-- Total -->
            <div class="col-md-3">
                <div class="card stats-card">
                    <div class="card-body d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-muted">Total</h6>
                            <h3 class="mb-0"><?= (int) $quickStats['total'] ?></h3>
                        </div>
                        <i class="bi bi-building fs-1 text-primary"></i>
                    </div>
                </div>
            </div>

            <!-- Pending -->
            <div class="col-md-3">
                <div class="card stats-card">
                    <div class="card-body d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-muted">Pending</h6>
                            <h3 class="mb-0"><?= (int) $quickStats['pending'] ?></h3>
                        </div>
                        <i class="bi bi-clock-history fs-1 text-warning"></i>
                    </div>
                </div>
            </div>

            <!-- Approved -->
            <div class="col-md-3">
                <div class="card stats-card">
                    <div class="card-body d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-muted">Approved</h6>
                            <h3 class="mb-0"><?= (int) $quickStats['approved'] ?></h3>
                        </div>
                        <i class="bi bi-check-circle fs-1 text-success"></i>
                    </div>
                </div>
            </div>

            <!-- Rejected -->
            <div class="col-md-3">
                <div class="card stats-card">
                    <div class="card-body d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-muted">Rejected</h6>
                            <h3 class="mb-0"><?= (int) $quickStats['rejected'] ?></h3>
                        </div>
                        <i class="bi bi-x-circle fs-1 text-danger"></i>
                    </div>
                </div>
            </div>

        </div>

        <!-- Average Rating Row -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="card stats-card">
                    <div class="card-body d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-muted">Avg Rating</h6>
                            <h3 class="mb-0">
                                <?= number_format($quickStats['avg_rating'], 1) ?> ★
                            </h3>
                        </div>
                        <i class="bi bi-star-fill fs-1 text-warning"></i>
                    </div>
                </div>
            </div>
        </div>


        <div class="card mb-3">
            <div class="card-body">
                <form method="GET" class="row align-items-end">
                    <div class="col-md-4">
                        <label>Filter by State</label>
                        <select name="state_id" class="form-select" onchange="this.form.submit()">

                            <option value="" <?= empty($filterState) ? 'selected' : '' ?>>
                                All States
                            </option>

                            <?php foreach ($states as $st): ?>
                                <option value="<?= $st['id'] ?>" <?= $filterState == $st['id'] ? 'selected' : '' ?>>
                                    <?= esc($st['name']) ?>
                                </option>
                            <?php endforeach; ?>

                        </select>

                    </div>
                </form>
            </div>
        </div>


        <?php if (!empty($success)): ?>
            <div class="alert alert-success"><?= esc($success) ?></div>
        <?php endif; ?>

<div class="card">
    <div class="card-body">

        <div class="table-responsive">

            <table class="table table-hover align-middle">
                <thead class="table-light">
                    <tr>
                        <th>ID</th>
                        <th>Business</th>
                        <th>Category</th>
                        <th>LGA</th>
                        <th>State</th>
                        <th>Rating</th>
                        <th>Status</th>
                        <th>Date</th>
                    </tr>
                </thead>

                <tbody>

                <?php foreach ($services as $s): ?>
                    <tr>

                        <td>
                            BUS-<?= str_pad($s['id'],4,'0',STR_PAD_LEFT) ?>
                        </td>

                        <td class="fw-semibold">
                            <?= esc($s['business_name']) ?>
                        </td>

                        <td>
                            <?= esc($s['category']) ?>
                        </td>

                        <td>
                            <?= esc($s['lga']) ?>
                        </td>

                        <td>
                            <?= esc($s['state']) ?>
                        </td>

                        <td>
                            <?= $s['rating'] ?> ★
                        </td>

                        <td>
                            <span class="badge bg-<?=
                                $s['status']=='approved' ? 'success' :
                                ($s['status']=='rejected' ? 'danger' : 'warning')
                            ?>">
                                <?= ucfirst($s['status']) ?>
                            </span>
                        </td>

                        <td>
                            <?= date('d M Y',strtotime($s['created_at'])) ?>
                        </td>

                    </tr>
                <?php endforeach; ?>

                </tbody>

            </table>

        </div>


        <?php if ($totalPages > 1): ?>

        <div class="d-flex justify-content-between align-items-center mt-3">

            <div class="text-muted small">
                Page <?= $page ?> of <?= $totalPages ?>
            </div>

            <nav>
                <ul class="pagination pagination-sm mb-0">

                    <?php for($i=1;$i<=$totalPages;$i++): ?>

                        <li class="page-item <?= $i==$page?'active':'' ?>">

                            <a class="page-link"
                               href="?page=<?= $i ?>&state_id=<?= $filterState ?>">

                               <?= $i ?>

                            </a>

                        </li>

                    <?php endfor; ?>

                </ul>
            </nav>

        </div>

        <?php endif; ?>

    </div>
</div>
    </div>
</main>

<div class="modal fade" id="addServiceModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">

            <form method="POST" enctype="multipart/form-data">

                <div class="modal-header">
                    <h5 class="modal-title">New Hospitality Submission</h5>
                    <button class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">

                    <input type="hidden" name="submit_service" value="1">

                    <div class="row">

                        <!-- Business Name -->
                        <div class="col-md-6 mb-3">
                            <label>Business Name</label>
                            <input type="text" name="business_name" class="form-control" required>
                        </div>

                        <!-- Category -->
                        <div class="col-md-3 mb-3">
                            <label>Category</label>
                            <select name="category_id" class="form-select" required>
                                <?php foreach ($categories as $c): ?>
                                    <option value="<?= $c['id'] ?>"><?= esc($c['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- LGA -->
                        <div class="col-md-3 mb-3">
                            <label>LGA</label>
                            <select name="lga_id" class="form-select" required>
                                <?php foreach ($lgas as $l): ?>
                                    <option value="<?= $l['id'] ?>"><?= esc($l['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Address -->
                        <div class="col-md-12 mb-3">
                            <label>Address</label>
                            <input type="text" name="address" id="addressInput" class="form-control" required>
                        </div>

                        <!-- MAP -->
                        <div class="col-md-12 mb-3">
                            <label>Location Map Preview</label>
                            <iframe id="mapPreview" width="100%" height="250" style="border:0; border-radius:10px;"
                                loading="lazy" allowfullscreen>
                            </iframe>
                        </div>

                        <input type="hidden" name="latitude" id="latitude">
                        <input type="hidden" name="longitude" id="longitude">

                        <hr>

                        <h6>Scoring (1-10)</h6>

                        <?php
                        $scores = ["cleanliness", "services_score", "facilities_score", "room_quality", "size_score"];
                        foreach ($scores as $sc):
                            ?>
                            <div class="col-md-2 mb-3">
                                <label><?= ucfirst(str_replace('_', ' ', $sc)) ?></label>
                                <input type="number" name="<?= $sc ?>" class="form-control" min="1" max="10" required>
                            </div>
                        <?php endforeach; ?>

                        <hr>

                        <h6>Facilities</h6>

                        <?php foreach ($facilities as $f): ?>
                            <div class="col-md-3">
                                <div class="form-check">
                                    <input type="checkbox" name="facilities[]" value="<?= $f['id'] ?>">
                                    <label><?= esc($f['name']) ?></label>
                                </div>
                            </div>
                        <?php endforeach; ?>

                        <hr>

                        <div class="col-md-12">
                            <label>Upload Images</label>
                            <input type="file" name="images[]" class="form-control" multiple required>
                        </div>

                    </div>
                </div>

                <!-- FOOTER OUTSIDE BODY -->
                <div class="modal-footer">
                    <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button class="btn btn-primary">Submit</button>
                </div>

            </form>

        </div>
    </div>
</div>

<script>
    const addressInput = document.getElementById('addressInput');
    const mapPreview = document.getElementById('mapPreview');

    addressInput.addEventListener('change', function () {

        const address = encodeURIComponent(this.value);

        mapPreview.src =
            `https://www.google.com/maps?q=${address}&output=embed`;

    });
</script>
<script>
    navigator.geolocation.getCurrentPosition(function (pos) {

        document.getElementById('latitude').value = pos.coords.latitude;
        document.getElementById('longitude').value = pos.coords.longitude;

        document.getElementById('mapPreview').src =
            `https://www.google.com/maps?q=${pos.coords.latitude},${pos.coords.longitude}&output=embed`;

    });
</script>

</div>
<?php include "../../includes/footer.php"; ?>