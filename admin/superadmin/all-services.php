<?php
$page_title = "Hospitality Services";

require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";
$servicesOrder = sort_order(['name' => 'sv.business_name', 'category' => 'category_name', 'location' => 'state_name', 'rating' => 'sv.rating', 'status' => 'sv.status', 'fee' => 'sv.registration_fee', 'payment' => 'sv.payment_status', 'next' => 'next_payment', 'updated' => 'sv.created_at', 'id' => 'sv.id'], '-id');
require_once "../../admin/helpers/certificate.php";
require_once "../../config/visibility.php";

include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";

/* =========================
   FILTER LOGIC
========================= */
$where = [];
$params = [];

if (!empty($_GET['state'])) {
    $where[] = "sv.state_id = :state";
    $params['state'] = (int) $_GET['state'];
}

if (!empty($_GET['category'])) {
    $where[] = "sv.category_id = :category";
    $params['category'] = (int) $_GET['category'];
}

if (!empty($_GET['status'])) {
    $where[] = "sv.status = :status";
    $params['status'] = $_GET['status'];
}

if (isset($_GET['rating']) && $_GET['rating'] !== '') {
    $where[] = "FLOOR(COALESCE(sv.rating, 0)) = :rating";
    $params['rating'] = (int) $_GET['rating'];
}

[$searchSql, $searchParams] = search_sql(['sv.business_name', 'sv.address']);
if ($searchSql) {
    $where[] = $searchSql;
    $params = array_merge($params, $searchParams);
}
$whereSql = $where ? "WHERE " . implode(" AND ", $where) : "";

/* =========================
   PAGINATION
========================= */
$perPage = 10;
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int) $_GET['page'] : 1;
$page = max($page, 1);
$offset = ($page - 1) * $perPage;

/* =========================
   TOTAL COUNT
========================= */
$countSql = "SELECT COUNT(*) FROM services sv $whereSql";
$countStmt = $db->prepare($countSql);
$countStmt->execute($params);
$totalRecords = (int) $countStmt->fetchColumn();
$totalPages = (int) ceil($totalRecords / $perPage);
$pager = paginate($totalRecords, $perPage);

/* =========================
   DATA QUERY
========================= */
$sql = "
SELECT 
    sv.id,
    sv.business_name,
    sv.registration_fee,
    sv.rating,
    sv.status,
    sv.created_at,
    sv.payment_status,
    sv.next_payment_date AS next_payment,
    s.name AS state_name,
    l.name AS lga_name,
    c.name AS category_name
FROM services sv
LEFT JOIN states s ON s.id = sv.state_id
LEFT JOIN lgas l ON l.id = sv.lga_id
LEFT JOIN service_categories c ON c.id = sv.category_id
$whereSql
ORDER BY {$servicesOrder}
LIMIT :limit OFFSET :offset
";

$stmt = $db->prepare($sql);

foreach ($params as $k => $v) {
    $stmt->bindValue(":$k", $v);
}
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

$stmt->execute();
$services = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   KPI COUNTS
========================= */
$counts = $db->query("
    SELECT 
        SUM(status='pending') pending,
        SUM(status='approved') approved,
        SUM(status='rejected') rejected
    FROM services
")->fetch(PDO::FETCH_ASSOC);

$states = $db->query("SELECT * FROM states ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$categories = $db->query("SELECT * FROM service_categories ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   HELPERS
========================= */
function renderStars($rating)
{
    $rating = max(0, min(5, (int) round((float) $rating)));
    if (!$rating)
        return '<span class="text-muted">No rating</span>';
    return str_repeat('<i class="fas fa-star text-warning"></i>', $rating)
        . str_repeat('<i class="far fa-star text-muted"></i>', 5 - $rating);
}
?>

<style>
    :root {
        --primary-color: #007bff;
        --secondary-color: #6c757d;
        --success-color: #28a745;
        --danger-color: #dc3545;
        --warning-color: #ffc107;
        --info-color: #17a2b8;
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
        color: var(--secondary-color);
        font-size: 0.9rem;
    }

    .search-box {
        position: relative;
        max-width: 300px;
    }

    .search-box .form-control {
        padding-left: 40px;
    }

    .search-box i {
        position: absolute;
        left: 15px;
        top: 50%;
        transform: translateY(-50%);
        color: var(--secondary-color);
    }

    .table-wrapper {
        background: white;
        border-radius: 12px;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        padding: 20px;
        margin-bottom: 30px;
    }

    .action-btn {
        border: none;
        background: none;
        font-size: 1.2rem;
        cursor: pointer;
        padding: 5px;
        border-radius: 4px;
        transition: all 0.2s;
    }

    .action-btn.text-danger:hover {
        background-color: rgba(220, 53, 69, 0.1);
    }

    .action-btn.text-primary:hover {
        background-color: rgba(0, 123, 255, 0.1);
    }

    .action-btn.text-warning:hover {
        background-color: rgba(255, 193, 7, 0.1);
    }

    .action-btn.text-secondary:hover {
        background-color: rgba(108, 117, 125, 0.1);
    }

    .badge-status {
        padding: 6px 12px;
        border-radius: 20px;
        font-size: 0.875rem;
        font-weight: 500;
    }

    .badge-approved {
        background-color: rgba(40, 167, 69, 0.1);
        color: #28a745;
    }

    .badge-pending {
        background-color: rgba(255, 193, 7, 0.1);
        color: #856404;
    }

    .badge-rejected {
        background-color: rgba(220, 53, 69, 0.1);
        color: #dc3545;
    }

    .badge-paid {
        background-color: rgba(40, 167, 69, 0.1);
        color: #28a745;
    }

    .badge-overdue {
        background-color: rgba(220, 53, 69, 0.1);
        color: #dc3545;
    }

    .badge-upcoming {
        background-color: rgba(23, 162, 184, 0.1);
        color: #17a2b8;
    }

    .badge-suspended {
        background-color: rgba(108, 117, 125, 0.1);
        color: #6c757d;
    }

    .empty-state {
        text-align: center;
        padding: 40px 20px;
    }

    .empty-state i {
        font-size: 4rem;
        color: #dee2e6;
        margin-bottom: 20px;
    }

    .empty-state p {
        color: #6c757d;
        font-size: 1.1rem;
    }

    .pagination-sm .page-link {
        font-size: 0.875rem;
        padding: 0.25rem 0.5rem;
    }

    .table th {
        border-top: none;
        font-weight: 600;
        color: var(--secondary-color);
        background-color: rgba(0, 0, 0, 0.02);
    }

    .table-responsive {
        border-radius: 8px;
        overflow: hidden;
    }

    .star-rating {
        color: #ffc107;
        font-size: 1.1rem;
    }

    .business-name {
        font-weight: 600;
        color: var(--dark-color);
    }

    .location-text {
        font-size: 0.875rem;
        color: var(--secondary-color);
    }

    .fee-amount {
        font-weight: 600;
        color: var(--dark-color);
    }

    .renewal-note {
        font-size: 0.75rem;
        color: var(--secondary-color);
        margin-top: 5px;
    }

    .action-buttons {
        display: flex;
        justify-content: center;
        gap: 5px;
    }
</style>

<main class="container-fluid py-4">

    <!-- PAGE HEADER -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <?php foreach (['success' => 'success', 'error' => 'danger'] as $flashKey => $flashClass): ?>
                <?php if (!empty($_SESSION[$flashKey])): ?>
                    <div class="alert alert-<?= $flashClass ?> alert-dismissible fade show">
                        <?= htmlspecialchars($_SESSION[$flashKey]) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                    <?php unset($_SESSION[$flashKey]); ?>
                <?php endif; ?>
            <?php endforeach; ?>
            <h2 class="fw-bold mb-1">All Hospitality Services</h2>
            <p class="text-muted mb-0">Manage and monitor all hospitality businesses across Nigeria</p>
        </div>
        <a href="export-services.php" class="btn btn-success">
            <i class="bi bi-file-earmark-excel me-1"></i> Export
        </a>
    </div>

    <!-- STATS -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="stats-card">
                <div class="stats-icon text-primary"><i class="bi bi-building"></i></div>
                <div class="stats-value"><?= $totalRecords ?></div>
                <div class="stats-label">Total Services</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stats-card">
                <div class="stats-icon text-success"><i class="bi bi-check-circle"></i></div>
                <div class="stats-value"><?= $counts['approved'] ?></div>
                <div class="stats-label">Approved</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stats-card">
                <div class="stats-icon text-warning"><i class="bi bi-clock"></i></div>
                <div class="stats-value"><?= $counts['pending'] ?></div>
                <div class="stats-label">Pending</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stats-card">
                <div class="stats-icon text-danger"><i class="bi bi-x-circle"></i></div>
                <div class="stats-value"><?= $counts['rejected'] ?></div>
                <div class="stats-label">Rejected</div>
            </div>
        </div>
    </div>

    <!-- FILTERS -->
    <form method="get" class="table-wrapper mb-4">
        <div class="row g-3">
            <div class="col-md-2">
                <select name="state" class="form-select">
                    <option value="">All States</option>
                    <?php foreach ($states as $s): ?>
                        <option value="<?= $s['id'] ?>" <?= @$_GET['state'] == $s['id'] ? 'selected' : '' ?>>
                            <?= $s['name'] ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-2">
                <select name="category" class="form-select">
                    <option value="">All Categories</option>
                    <?php foreach ($categories as $c): ?>
                        <option value="<?= $c['id'] ?>" <?= @$_GET['category'] == $c['id'] ? 'selected' : '' ?>>
                            <?= $c['name'] ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-2">
                <select name="rating" class="form-select">
                    <option value="">All Ratings</option>
                    <?php for ($i = 5; $i >= 1; $i--): ?>
                        <option value="<?= $i ?>" <?= @$_GET['rating'] == $i ? 'selected' : '' ?>>
                            <?= str_repeat('★', $i) ?>
                        </option>
                    <?php endfor; ?>
                </select>
            </div>

            <div class="col-md-2">
                <select name="status" class="form-select">
                    <option value="">All Status</option>
                    <option value="approved">Approved</option>
                    <option value="pending">Pending</option>
                    <option value="suspended">Suspended</option>
                    <option value="rejected">Rejected</option>
                </select>
            </div>

            <div class="col-md-2">
                <button class="btn btn-primary w-100">Apply</button>
            </div>
        </div>
    </form>

    <!-- SERVICES -->
    <div class="table-wrapper">
        <div class="table-responsive">

            <table data-sort-default="-id" data-search-param="q" class="table table-hover align-middle">
                <thead class="table-light">
                    <tr>
                        <th data-sort-key="name">Business Name</th>
                        <th data-sort-key="category">Category</th>
                        <th data-sort-key="location">State → LGA</th>
                        <th data-sort-key="rating">Rating</th>
                        <th data-sort-key="status">Rating Status</th>
                        <th data-sort-key="fee">Registration Fee</th>
                        <th data-sort-key="payment">Payment Status</th>
                        <th data-sort-key="next">Next Payment</th>
                        <th data-sort-key="updated">Last Updated</th>
                        <th class="text-center">Actions</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($services as $sv): ?>

                        <?php
                        /* Status badges */
                        $statusBadge = match ($sv['status']) {
                            'approved' => 'badge-approved',
                            'pending' => 'badge-pending',
                            'suspended' => 'badge-suspended',
                            default => 'badge-rejected'
                        };

                        /* Payment status (empty = nothing recorded yet) */
                        $paymentStatus = certificate_is_paid($sv['payment_status'] ?? '')
                            ? 'paid'
                            : (strtolower(trim((string) ($sv['payment_status'] ?? ''))) ?: 'not paid');
                        $paymentBadge = match ($paymentStatus) {
                            'paid' => 'badge-paid',
                            'pending' => 'badge-pending',
                            default => 'badge-overdue'
                        };
                        ?>

                        <tr>
                            <!-- Business -->
                            <td>
                                <div class="business-name fw-semibold">
                                    <?= htmlspecialchars($sv['business_name']) ?>
                                </div>
                            </td>

                            <!-- Category -->
                            <td><?= $sv['category_name'] ?></td>

                            <!-- Location -->
                            <td>
                                <div><?= $sv['state_name'] ?></div>
                                <div class="location-text">→ <?= $sv['lga_name'] ?></div>
                            </td>

                            <!-- Rating -->
                            <td>
                                <span class="star-rating">
                                    <?= renderStars($sv['rating']) ?>
                                </span>
                            </td>

                            <!-- Rating Status -->
                            <td>
                                <span class="badge-status <?= $statusBadge ?>">
                                    <?= ucfirst($sv['status']) ?>
                                </span>
                            </td>

                            <!-- Registration Fee -->
                            <td>
                                <div class="fee-amount">
                                    ₦<?= number_format($sv['registration_fee'] ?? 0) ?>
                                </div>
                                <div class="renewal-note">Yearly Renewal</div>
                            </td>

                            <!-- Payment Status -->
                            <td>
                                <span class="badge-status <?= $paymentBadge ?>">
                                    <?= ucfirst($paymentStatus) ?>
                                </span>
                            </td>

                            <!-- Next Payment -->
                            <td>
                                <div><?= date('M d, Y', strtotime($sv['next_payment'] ?? '+1 year')) ?></div>
                                <div class="renewal-note">Next Renewal</div>
                            </td>

                            <!-- Updated -->
                            <td>
                                <?= date('M d, Y', strtotime($sv['updated_at'] ?? $sv['created_at'])) ?>
                            </td>

                            <!-- Actions -->
                            <td class="text-center">
                                <div class="action-buttons">
                                    <button class="action-btn text-primary" data-bs-toggle="modal"
                                        data-bs-target="#serviceViewModal" onclick="openServiceModal(<?= $sv['id'] ?>)">
                                        <i class="bi bi-eye"></i>
                                    </button>

                                    <a href="#" class="action-btn text-warning" data-bs-toggle="modal"
                                        data-bs-target="#serviceEditModal" onclick="loadServiceEdit(<?= $sv['id'] ?>)">
                                        <i class="bi bi-pencil"></i>
                                    </a>

                                    <a href="/admin/facility-profile.php?id=<?= (int) $sv['id'] ?>" class="action-btn text-info" title="Full facility profile">
                                        <i class="bi bi-file-earmark-person"></i>
                                    </a>

                                    <?php if (!certificate_is_paid($sv['payment_status'] ?? '')): ?>
                                        <form method="post" action="service-actions.php" class="d-inline"
                                            onsubmit="return confirm('Mark the registration fee for this business as paid? Its certificate becomes available once it is approved.')">
                                            <input type="hidden" name="action" value="mark_paid">
                                            <input type="hidden" name="service_id" value="<?= (int) $sv['id'] ?>">
                                            <button type="submit" class="action-btn text-success border-0 bg-transparent" title="Mark registration fee as paid">
                                                <i class="bi bi-cash-coin"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <?php [$certOk] = certificate_eligibility($sv); ?>
                                    <?php if ($certOk): ?>
                                        <a href="/admin/certificate.php?action=download&service_id=<?= (int) $sv['id'] ?>" class="action-btn text-dark" title="Download certificate">
                                            <i class="bi bi-file-earmark-arrow-down"></i>
                                        </a>
                                        <button type="button" class="action-btn text-success cert-send-btn border-0 bg-transparent" title="Send certificate"
                                            data-id="<?= (int) $sv['id'] ?>" data-name="<?= htmlspecialchars($sv['business_name'], ENT_QUOTES) ?>">
                                            <i class="bi bi-send"></i>
                                        </button>
                                    <?php endif; ?>

                                    <a href="service-suspend.php?id=<?= $sv['id'] ?>" class="action-btn text-secondary" title="Suspend"
                                        onclick="return confirm('Suspend this service? It will be hidden from end users.')">
                                        <i class="bi bi-pause-circle"></i>
                                    </a>
                                    <form method="post" action="service-delete.php" class="d-inline"
                                        onsubmit="return confirm('Permanently delete this service and its rooms, images and answers?')">
                                        <input type="hidden" name="id" value="<?= (int) $sv['id'] ?>">
                                        <button type="submit" class="action-btn text-danger border-0 bg-transparent" title="Delete">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>

                    <?php endforeach; ?>
                </tbody>
            </table>

        </div>

        <?php if (!$services): ?>
            <div class="empty-state text-center py-5">
                <i class="bi bi-building"></i>
                <h4>No Services Found</h4>
                <p>There are no services matching your criteria.</p>
            </div>
        <?php endif; ?>
    </div>

    <div class="d-flex justify-content-end">

        <?= pagination_links($pager) ?>

    </div>
    <div class="modal fade" id="serviceViewModal" tabindex="-1">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content" id="serviceViewContent">
                <div class="modal-body text-center py-5">
                    <div class="spinner-border"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- SERVICE EDIT MODAL -->
    <div class="modal fade" id="serviceEditModal" tabindex="-1">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content" id="serviceEditContent">
                <div class="modal-body text-center py-5">
                    <div class="spinner-border text-primary"></div>
                    <p class="mt-3">Loading service...</p>
                </div>
            </div>
        </div>
    </div>


</main>
<script>
    function openServiceModal(id) {
        const modalContent = document.getElementById('serviceViewContent');
        modalContent.innerHTML = `
        <div class="modal-body text-center py-5">
            <div class="spinner-border"></div>
        </div>
    `;

        fetch(`service-view.php?id=${id}`)
            .then(res => res.text())
            .then(html => {
                modalContent.innerHTML = html;
            })
            .catch(() => {
                modalContent.innerHTML = `
                <div class="modal-body text-danger text-center">
                    Failed to load service details.
                </div>
            `;
            });
    }
</script>

<script>
function loadServiceEdit(id) {
    fetch('service-edit.php?id=' + id)
        .then(res => res.text())
        .then(html => {
            document.getElementById('serviceEditContent').innerHTML = html;
        });
}

// AJAX submit
document.addEventListener('submit', function (e) {
    if (e.target.id === 'serviceEditForm') {
        e.preventDefault();

        const form = e.target;
        const btn = form.querySelector('button[type="submit"]');
        btn.disabled = true;

        fetch('service-update-ajax.php', {
            method: 'POST',
            body: new FormData(form)
        })
        .then(res => res.json())
        .then(data => {
            btn.disabled = false;
            if (data.success) {
                alert('Service updated successfully');
            } else {
                alert(data.error || 'Update failed');
            }
        });
    }
});
</script>



<script src="/assets/js/certificate-actions.js"></script>
<?php include "../../includes/footer.php"; ?>