<?php

$page_title = "My Services";

require_once "../../config/auth.php";
requireRole(ROLE_OWNER);

require_once "../../config/db.php";
require_once "../../admin/helpers/certificate.php";

$ownerId = $_SESSION['user_id'];

/* ===============================
   PAGINATION
================================ */

$limit = 10;

$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$page = max($page, 1);

$offset = ($page - 1) * $limit;

/* ===============================
   FILTERS
================================ */

$search = $_GET['search'] ?? '';
$status = $_GET['status'] ?? '';
$category = $_GET['category'] ?? '';

$where = "WHERE s.owner_id = :owner_id";

$params = [
    'owner_id' => $ownerId
];

if ($search) {

    $where .= " AND s.business_name LIKE :search";

    $params['search'] = "%{$search}%";
}

if ($status !== '') {

    $where .= " AND s.status = :status";

    $params['status'] = $status;
}

if ($category) {

    $where .= " AND s.category_id = :category";

    $params['category'] = $category;
}

/* ===============================
   TOTAL COUNT
================================ */

$countStmt = $db->prepare("
SELECT COUNT(*)
FROM services s
$where
");

$countStmt->execute($params);

$totalServices = $countStmt->fetchColumn();

$totalPages = ceil($totalServices / $limit);

/* ===============================
   SERVICES
================================ */

$stmt = $db->prepare("
SELECT

    s.*,

    c.name AS category_name,
    st.name AS state_name,
    l.name AS lga_name,

    (
        SELECT image_path
        FROM service_images
        WHERE service_id = s.id
        ORDER BY sort_order ASC, id ASC
        LIMIT 1
    ) AS service_image,

    COALESCE(sv.total_views,0) AS total_views,

    COALESCE(b.total_bookings,0) AS total_bookings,

    COALESCE(b.total_revenue,0) AS total_revenue

FROM services s

LEFT JOIN service_categories c
ON c.id = s.category_id

LEFT JOIN states st
ON st.id = s.state_id

LEFT JOIN lgas l
ON l.id = s.lga_id

LEFT JOIN (

    SELECT
        service_id,
        COUNT(*) total_views
    FROM service_views
    GROUP BY service_id

) sv ON sv.service_id = s.id

LEFT JOIN (

    SELECT
        service_id,
        COUNT(*) total_bookings,
        SUM(
            CASE
            WHEN payment_status='paid'
            THEN total_amount
            END
        ) total_revenue

    FROM bookings
    GROUP BY service_id

) b ON b.service_id = s.id

$where

ORDER BY s.id DESC

LIMIT $limit OFFSET $offset
");

$stmt->execute($params);

$services = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ===============================
   STATS
================================ */

$stats = $db->prepare("
SELECT

COUNT(*) as total,

SUM(status='approved') as approved,
SUM(status='pending') as pending,
SUM(status='rejected') as rejected

FROM services

WHERE owner_id=?
");

$stats->execute([$ownerId]);

$stat = $stats->fetch(PDO::FETCH_ASSOC);

/* ===============================
   DELETE SERVICE
================================ */

if (isset($_POST['delete_service'])) {

    $serviceId = (int)$_POST['service_id'];

    $delete = $db->prepare("
    DELETE FROM services
    WHERE id=? AND owner_id=?
    ");

    $delete->execute([$serviceId, $ownerId]);

    header("Location: my-services.php");
    exit;
}

include "../../includes/header.php";
include "../../includes/businessowner-sidebar.php";

?>

<style>
    .table-wrapper {
        background: #fff;
        border-radius: 14px;
        padding: 20px;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
    }

    .service-img {
        width: 70px;
        height: 70px;
        object-fit: cover;
        border-radius: 10px;
        border: 1px solid #ddd;
    }

    .stats-card {
        background: #fff;
        border-radius: 14px;
        padding: 20px;
        text-align: center;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
    }

    .stats-card h4 {
        margin: 10px 0 5px;
        font-weight: 700;
    }
</style>

<main class="app-main">

    <div class="app-content-header">
        <div class="container-fluid">

            <div class="row">

                <div class="col-sm-6">
                    <h3 class="mb-0">
                        My Services
                    </h3>

                    <p class="mb-0 opacity-75">
                        Manage all your registered services
                    </p>
                </div>

            </div>

        </div>
    </div>

    <div class="container-fluid">

        <!-- STATS -->

        <div class="row mb-4">

            <div class="col-md-3 mb-3">
                <div class="stats-card">
                    <h4>
                        <?= $stat['total'] ?>
                    </h4>
                    <small>Total Services</small>
                </div>
            </div>

            <div class="col-md-3 mb-3">
                <div class="stats-card">
                    <h4 class="text-success">
                        <?= $stat['approved'] ?>
                    </h4>
                    <small>Approved</small>
                </div>
            </div>

            <div class="col-md-3 mb-3">
                <div class="stats-card">
                    <h4 class="text-warning">
                        <?= $stat['pending'] ?>
                    </h4>
                    <small>Pending</small>
                </div>
            </div>

            <div class="col-md-3 mb-3">
                <div class="stats-card">
                    <h4 class="text-danger">
                        <?= $stat['rejected'] ?>
                    </h4>
                    <small>Rejected</small>
                </div>
            </div>

        </div>

        <!-- FILTERS -->

        <form method="GET" class="row g-3 mb-4">

            <div class="col-md-4">
                <input type="text" name="search" class="form-control" placeholder="Search Service"
                    value="<?= htmlspecialchars($search) ?>">
            </div>

            <div class="col-md-3">

                <select name="status" class="form-select">

                    <option value="">All Status</option>

                    <option value="approved" <?=$status=='approved' ? 'selected' : '' ?>>
                        Approved
                    </option>

                    <option value="pending" <?=$status=='pending' ? 'selected' : '' ?>>
                        Pending
                    </option>

                    <option value="rejected" <?=$status=='rejected' ? 'selected' : '' ?>>
                        Rejected
                    </option>

                </select>

            </div>

            <div class="col-md-3">

                <select name="category" class="form-select">

                    <option value="">
                        All Categories
                    </option>

                    <?php

                $cats = $db->query("
                SELECT id,name
                FROM service_categories
                ORDER BY name
                ");

                foreach($cats as $c):

                ?>

                    <option value="<?= $c['id'] ?>" <?=$category==$c['id'] ? 'selected' : '' ?>
                        >
                        <?= htmlspecialchars($c['name']) ?>
                    </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="col-md-2">
                <button class="btn btn-primary w-100">
                    Filter
                </button>
            </div>

        </form>

        <!-- TABLE -->

        <div class="table-wrapper">

            <div class="table-responsive">

                <table class="table table-hover align-middle">

                    <thead class="table-light">

                        <tr>

                            <th>#</th>
                            <th>Services</th>
                            <th>Category</th>
                            <th>Location</th>
                            <th>Fee</th>
                            <th>Views</th>
                            <th>Bookings</th>
                            <th>Revenue</th>
                            <th>Rating</th>
                            <th>Status</th>
                            <th>Public</th>
                            <th>Payment</th>
                            <th>Created</th>
                            <th>Updated</th>
                            <th class="text-center">Actions</th>

                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($services as $i => $s): ?>

                        <tr>

                            <!-- SERIAL -->
                            <td>
                                <?= $offset + $i + 1 ?>
                            </td>

                            <!-- SERVICE -->
                            <td>

                                <div class="d-flex align-items-center gap-3">

                                    <?php if (!empty($s['service_image'])): ?>

                                    <img src="<?= htmlspecialchars($s['service_image']) ?>" class="service-img"
                                        alt="Service Image">

                                    <?php else: ?>

                                    <img src="/assets/img/no-image.png" class="service-img" alt="No Image">

                                    <?php endif; ?>

                                    <div>

                                        <strong>
                                            <?= htmlspecialchars($s['business_name']) ?>
                                        </strong>

                                        <br>

                                        <small class="text-muted">
                                            <?= htmlspecialchars($s['address'] ?? '') ?>
                                        </small>

                                    </div>

                                </div>

                            </td>

                            <!-- CATEGORY -->
                            <td>
                                <?= htmlspecialchars($s['category_name']) ?>
                            </td>

                            <!-- LOCATION -->
                            <td>

                                <?= htmlspecialchars($s['state_name'] ?? '') ?>

                                <br>

                                <small class="text-muted">
                                    <?= htmlspecialchars($s['lga_name'] ?? '') ?>
                                </small>

                            </td>

                            <!-- FEE -->
                            <td>

                                <span class="fw-bold text-primary">
                                    ₦
                                    <?= number_format($s['registration_fee'], 2) ?>
                                </span>

                            </td>

                            <!-- VIEWS -->
                            <td>

                                <span class="badge bg-info">
                                    <?= $s['total_views'] ?>
                                </span>

                            </td>

                            <!-- BOOKINGS -->
                            <td>

                                <span class="badge bg-primary">
                                    <?= $s['total_bookings'] ?>
                                </span>

                            </td>

                            <!-- REVENUE -->
                            <td>

                                <span class="fw-bold text-success">
                                    ₦
                                    <?= number_format($s['total_revenue'], 2) ?>
                                </span>

                            </td>

                            <!-- RATING -->
                            <td>

                                <span class="text-warning fw-bold">
                                    <?= number_format($s['rating'], 1) ?> ★
                                </span>

                                <br>

                                <small class="text-muted">
                                    (
                                    <?= $s['review_count'] ?> Reviews)
                                </small>

                            </td>

                            <!-- STATUS -->
                            <td>

                                <span class="badge
                        <?= $s['status'] == 'approved'
                            ? 'bg-success'
                            : (
                                $s['status'] == 'pending'
                                ? 'bg-warning'
                                : 'bg-danger'
                            ) ?>">

                                    <?= ucfirst($s['status']) ?>

                                </span>

                            </td>

                            <!-- PUBLIC -->
                            <td>

                                <span class="badge
                        <?= $s['is_public']
                            ? 'bg-success'
                            : 'bg-secondary' ?>">

                                    <?= $s['is_public']
                                ? 'Public'
                                : 'Private' ?>

                                </span>

                            </td>

                            <!-- PAYMENT -->
                            <td>

                                <span class="badge
                        <?= $s['payment_status'] == 'paid'
                            ? 'bg-success'
                            : (
                                $s['payment_status'] == 'overdue'
                                ? 'bg-danger'
                                : 'bg-warning'
                            ) ?>">

                                    <?= ucfirst($s['payment_status']) ?>

                                </span>

                            </td>

                            <!-- CREATED -->
                            <td>

                                <?= !empty($s['created_at'])
                            ? date('Y-m-d', strtotime($s['created_at']))
                            : '-' ?>

                            </td>

                            <!-- UPDATED -->
                            <td>

                                <?= !empty($s['updated_at'])
                            ? date('Y-m-d', strtotime($s['updated_at']))
                            : '-' ?>

                            </td>

                            <!-- ACTIONS -->
                            <td class="text-center">

                                <div class="d-flex gap-2 justify-content-center flex-wrap">

                                    <a href="view-service.php?id=<?= $s['id'] ?>" class="btn btn-sm btn-info">
                                        View
                                    </a>

                                    <a href="edit-service.php?id=<?= $s['id'] ?>" class="btn btn-sm btn-warning">
                                        Edit
                                    </a>

                                    <?php [$certOk, $certReason] = certificate_eligibility($s); ?>
                                    <?php if ($certOk): ?>
                                        <a href="/admin/certificate.php?action=download&service_id=<?= (int) $s['id'] ?>"
                                            class="btn btn-sm btn-success" title="Download certificate">
                                            <i class="bi bi-award"></i> Certificate
                                        </a>
                                    <?php else: ?>
                                        <button type="button" class="btn btn-sm btn-outline-secondary" disabled title="<?= htmlspecialchars($certReason) ?>">
                                            <i class="bi bi-award"></i> Certificate
                                        </button>
                                    <?php endif; ?>

                                    <form method="POST" class="d-inline"
                                        onsubmit="return confirm('Delete this service permanently?')">

                                        <input type="hidden" name="service_id" value="<?= $s['id'] ?>">

                                        <button type="submit" name="delete_service" class="btn btn-sm btn-danger">
                                            Delete
                                        </button>

                                    </form>

                                </div>

                            </td>

                        </tr>

                        <?php endforeach; ?>

                        <?php if (empty($services)): ?>

                        <tr>

                            <td colspan="15" class="text-center py-5">

                                <div class="text-muted">

                                    <i class="bi bi-inbox fs-1 d-block mb-3"></i>

                                    No services found.

                                </div>

                            </td>

                        </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

        <!-- PAGINATION -->

        <nav class="mt-4">

            <ul class="pagination justify-content-center">

                <?php for($p=1; $p <= $totalPages; $p++): ?>

                <li class="page-item <?= $p==$page ? 'active' : '' ?>">

                    <a class="page-link"
                        href="?page=<?= $p ?>&search=<?= urlencode($search) ?>&status=<?= urlencode($status) ?>&category=<?= urlencode($category) ?>">
                        <?= $p ?>
                    </a>

                </li>

                <?php endfor; ?>

            </ul>

        </nav>

    </div>

</main>

<?php include "../../includes/footer.php"; ?>