<?php
$page_title = "Bookings";

require_once "../../config/auth.php";
requireRole(ROLE_OWNER);
require_once "../../config/db.php";

$ownerId = $_SESSION['user_id'];

/* ======================================================
   FILTERS
====================================================== */
$search = $_GET['search'] ?? '';
$status = $_GET['status'] ?? '';
$payment = $_GET['payment'] ?? '';
$dateFrom = $_GET['from'] ?? '';
$dateTo = $_GET['to'] ?? '';

$where = " WHERE b.owner_id = :owner_id ";
$params = ['owner_id' => $ownerId];

if ($search) {
    $where .= " AND b.booking_reference LIKE :search ";
    $params['search'] = "%$search%";
}

if ($status) {
    $where .= " AND b.booking_status = :status ";
    $params['status'] = $status;
}

if ($payment) {
    $where .= " AND b.payment_status = :payment ";
    $params['payment'] = $payment;
}

if ($dateFrom && $dateTo) {
    $where .= " AND b.check_in BETWEEN :from AND :to ";
    $params['from'] = $dateFrom;
    $params['to'] = $dateTo;
}

/* ======================================================
   PAGINATION
====================================================== */
$limit = 10;
$page = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;
$offset = ($page - 1) * $limit;

/* TOTAL COUNT */
$countStmt = $db->prepare("
    SELECT COUNT(*) 
    FROM bookings b
    $where
");
$countStmt->execute($params);
$totalRows = $countStmt->fetchColumn();
$totalPages = ceil($totalRows / $limit);

/* ======================================================
   FETCH BOOKINGS
====================================================== */
$stmt = $db->prepare("
    SELECT 
        b.*, 
        s.business_name,
        u.full_name,
        u.email,
        u.phone
    FROM bookings b
    LEFT JOIN services s ON s.id = b.service_id
    LEFT JOIN users u ON u.id = b.user_id
    $where
    ORDER BY b.id DESC
    LIMIT $limit OFFSET $offset
");
$stmt->execute($params);
$bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ======================================================
   STATS (Owner Only)
====================================================== */
$statsStmt = $db->prepare("
    SELECT 
        COUNT(*) total,
        SUM(booking_status='confirmed') confirmed,
        SUM(booking_status='pending') pending,
        SUM(booking_status='cancelled') cancelled,
        SUM(CASE WHEN payment_status='paid' THEN net_amount ELSE 0 END) revenue
    FROM bookings
    WHERE owner_id = ?
");
$statsStmt->execute([$ownerId]);
$stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

/* ======================================================
   AJAX
====================================================== */
if (isset($_POST['ajax'])) {

    header('Content-Type: application/json');

    /* GET SINGLE BOOKING */
    if ($_POST['ajax'] == 'get') {

        $stmt = $db->prepare("
           SELECT 
    b.*, 
    s.business_name,
    u.full_name,
    u.email,
    u.phone
FROM bookings b
LEFT JOIN services s ON s.id = b.service_id
LEFT JOIN users u ON u.id = b.user_id
WHERE b.id = ? AND b.owner_id = ?
        ");
        $stmt->execute([$_POST['id'], $ownerId]);

        echo json_encode([
            'booking' => $stmt->fetch(PDO::FETCH_ASSOC)
        ]);
        exit;
    }

    /* UPDATE STATUS */
    if ($_POST['ajax'] == 'update_status') {

        $stmt = $db->prepare("
            UPDATE bookings 
            SET booking_status=?, updated_at=NOW()
            WHERE id=? AND owner_id=?
        ");
        $stmt->execute([
            $_POST['status'],
            $_POST['id'],
            $ownerId
        ]);

        echo json_encode(['success' => true]);
        exit;
    }

    /* CALENDAR EVENTS */
    if ($_POST['ajax'] == 'calendar') {

        $stmt = $db->prepare("
            SELECT id, booking_reference, check_in, check_out, booking_status
            FROM bookings
            WHERE owner_id = ?
        ");
        $stmt->execute([$ownerId]);

        $events = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $events[] = [
                'id' => $row['id'],
                'title' => $row['booking_reference'] . " - " . ucfirst($row['booking_status']),
                'start' => $row['check_in'],
                'end' => $row['check_out']
            ];
        }

        echo json_encode($events);
        exit;
    }

    /* UPDATE BOOKING (EDIT) */
    if ($_POST['ajax'] == 'update_booking') {

        $stmt = $db->prepare("
        UPDATE bookings SET
            check_in = ?,
            check_out = ?,
            guests = ?,
            total_amount = ?,
            updated_at = NOW()
        WHERE id = ? AND owner_id = ?
    ");

        $stmt->execute([
            $_POST['check_in'],
            $_POST['check_out'],
            $_POST['guests'],
            $_POST['total_amount'],
            $_POST['id'],
            $ownerId
        ]);

        echo json_encode(['success' => true]);
        exit;
    }
}

include "../../includes/header.php";
include "../../includes/businessowner-sidebar.php";
?>

<style>
    .stats-card {
        text-align: center;
        padding: 20px;
        border-radius: 12px;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        margin-bottom: 20px;
        background: white;
    }

    .stats-icon {
        font-size: 2.5rem;
        margin-bottom: 15px;
        opacity: 0.8;
    }

    .stats-value {
        font-size: 2rem;
        font-weight: 700;
        margin-bottom: 5px;
    }

    .stats-label {
        color: #6c757d;
        font-size: 0.9rem;
    }
</style>

<main class="app-main">

<!--begin::App Content Header-->
<div class="app-content-header">
    <div class="container-fluid">

        <div class="row">

            <div class="col-sm-6">
                <h3 class="mb-0">Bookings Management</h3>
                <p class="mb-0 opacity-75">
                    View and manage all booking requests and reservations
                </p>
            </div>

            <div class="col-sm-6 text-sm-end">
                <!-- Optional buttons can go here -->
            </div>

        </div>

    </div>
</div>
<!--end::App Content Header-->

    <div class='app-container  container-fluid '>
    <!-- ================= QUICK STATS ================= -->
    <div class="row mb-4">

        <div class="col-md-3">
            <div class="stats-card">
                <div class="stats-icon text-primary">
                    <i class="bi bi-calendar-event"></i>
                </div>
                <div class="stats-value">
                    <?= $stats['total'] ?? 0 ?>
                </div>
                <div class="stats-label">Total Bookings</div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="stats-card">
                <div class="stats-icon text-success">
                    <i class="bi bi-check-circle"></i>
                </div>
                <div class="stats-value">
                    <?= $stats['confirmed'] ?? 0 ?>
                </div>
                <div class="stats-label">Confirmed</div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="stats-card">
                <div class="stats-icon text-warning">
                    <i class="bi bi-clock"></i>
                </div>
                <div class="stats-value">
                    <?= $stats['pending'] ?? 0 ?>
                </div>
                <div class="stats-label">Pending</div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="stats-card">
                <div class="stats-icon text-danger">
                    <i class="bi bi-x-circle"></i>
                </div>
                <div class="stats-value">
                    <?= $stats['cancelled'] ?? 0 ?>
                </div>
                <div class="stats-label">Cancelled</div>
            </div>
        </div>

    </div>

    <div class="row mb-4">
        <div class="col-md-4">
            <div class="stats-card">
                <div class="stats-icon text-success">
                    <i class="bi bi-cash-stack"></i>
                </div>
                <div class="stats-value">
                    ₦<?= number_format($stats['revenue'] ?? 0, 2) ?>
                </div>
                <div class="stats-label">Total Revenue (Paid)</div>
            </div>
        </div>
    </div>

    <!-- FILTER FORM -->
    <form class="row g-3 mb-4">

        <div class="col-md-3">
            <input type="text" name="search" value="<?= $search ?>" class="form-control" placeholder="Search reference">
        </div>

        <div class="col-md-2">
            <select name="status" class="form-select">
                <option value="">All Status</option>
                <option value="pending">Pending</option>
                <option value="confirmed">Confirmed</option>
                <option value="cancelled">Cancelled</option>
            </select>
        </div>

        <div class="col-md-2">
            <select name="payment" class="form-select">
                <option value="">Payment</option>
                <option value="paid">Paid</option>
                <option value="unpaid">Unpaid</option>
            </select>
        </div>

        <div class="col-md-2">
            <input type="date" name="from" value="<?= $dateFrom ?>" class="form-control">
        </div>

        <div class="col-md-2">
            <input type="date" name="to" value="<?= $dateTo ?>" class="form-control">
        </div>

        <div class="col-md-1">
            <button class="btn btn-primary w-100">Filter</button>
        </div>

    </form>

    <!-- BOOKINGS TABLE -->
    <div class="card shadow-sm mb-4">
        <div class="card-body table-responsive">

            <table class="table table-bordered align-middle">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>Reference</th>
                        <th>Customer</th>
                        <th>Phone</th>
                        <th>Service</th>
                        <th>Check In</th>
                        <th>Check Out</th>
                        <th>Guests</th>
                        <th>Payment</th>
                        <th>Total</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>

                    <?php foreach ($bookings as $i => $b): ?>
                        <tr>
                            <td><?= $offset + $i + 1 ?></td>
                            <td><?= $b['booking_reference'] ?></td>

                            <td><?= $b['full_name'] ?? 'N/A' ?></td>

                            <td><?= $b['phone'] ?? '-' ?></td>

                            <td><?= $b['business_name'] ?></td>

                            <td><?= $b['check_in'] ?></td>

                            <td><?= $b['check_out'] ?></td>

                            <td><?= $b['guests'] ?></td>

                            <td>
                                <span class="badge <?= $b['payment_status'] == 'paid' ? 'bg-success' : 'bg-warning' ?>">
                                    <?= ucfirst($b['payment_status']) ?>
                                </span>
                            </td>

                            <td>₦<?= number_format($b['total_amount'], 2) ?></td>

                            <td>
                                <span class="badge 
        <?= $b['booking_status'] == 'confirmed' ? 'bg-success' :
            ($b['booking_status'] == 'pending' ? 'bg-warning' : 'bg-danger') ?>">
                                    <?= ucfirst($b['booking_status']) ?>
                                </span>
                            </td>
                            <td>
                                <button class="btn btn-sm btn-primary manageBtn" data-id="<?= $b['id'] ?>">
                                    Manage
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                </tbody>
            </table>

        </div>
    </div>

    <!-- PAGINATION -->
    <nav>
        <ul class="pagination">
            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                <li class="page-item <?= $i == $page ? 'active' : '' ?>">
                    <a class="page-link" href="?page=<?= $i ?>">
                        <?= $i ?>
                    </a>
                </li>
            <?php endfor; ?>
        </ul>
    </nav>
</div>
</main>

<!-- UNIVERSAL BOOKING MODAL -->
<div class="modal fade" id="bookingModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title">Booking Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <form id="bookingForm">

                    <input type="hidden" name="id" id="booking_id">

                    <div class="row g-3">

                        <div class="col-md-6">
                            <label>Customer</label>
                            <input type="text" id="customer_name" class="form-control" readonly>
                        </div>

                        <div class="col-md-6">
                            <label>Email</label>
                            <input type="text" id="customer_email" class="form-control" readonly>
                        </div>

                        <div class="col-md-6">
                            <label>Check In</label>
                            <input type="date" name="check_in" id="check_in" class="form-control">
                        </div>

                        <div class="col-md-6">
                            <label>Check Out</label>
                            <input type="date" name="check_out" id="check_out" class="form-control">
                        </div>

                        <div class="col-md-4">
                            <label>Guests</label>
                            <input type="number" name="guests" id="guests" class="form-control">
                        </div>

                        <div class="col-md-4">
                            <label>Total Amount</label>
                            <input type="number" step="0.01" name="total_amount" id="total_amount" class="form-control">
                        </div>

                        <div class="col-md-4">
                            <label>Status</label>
                            <select id="booking_status" class="form-select">
                                <option value="pending">Pending</option>
                                <option value="confirmed">Confirmed</option>
                                <option value="cancelled">Cancelled</option>
                            </select>
                        </div>

                    </div>

                </form>
            </div>

            <div class="modal-footer">

                <button type="button" class="btn btn-success" id="approveBtn">
                    Approve
                </button>

                <button type="button" class="btn btn-danger" id="rejectBtn">
                    Reject
                </button>

                <button type="button" class="btn btn-warning" id="saveBtn">
                    Save Changes
                </button>

                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    Close
                </button>

            </div>

        </div>
    </div>
</div>

<script>

    let bookingModal = new bootstrap.Modal(document.getElementById('bookingModal'));

    /* OPEN MODAL */
    document.querySelectorAll('.manageBtn').forEach(btn => {

        btn.addEventListener('click', function () {

            fetch('', {
                method: 'POST',
                body: new URLSearchParams({
                    ajax: 'get',
                    id: this.dataset.id
                })
            })
                .then(res => res.json())
                .then(data => {

                    let b = data.booking;

                    document.getElementById('booking_id').value = b.id;
                    document.getElementById('customer_name').value = b.full_name ?? '';
                    document.getElementById('customer_email').value = b.email ?? '';
                    document.getElementById('check_in').value = b.check_in;
                    document.getElementById('check_out').value = b.check_out;
                    document.getElementById('guests').value = b.guests;
                    document.getElementById('total_amount').value = b.total_amount;
                    document.getElementById('booking_status').value = b.booking_status;

                    bookingModal.show();
                });

        });

    });


    /* SAVE EDIT */
    document.getElementById('saveBtn').addEventListener('click', function () {

        let formData = new FormData(document.getElementById('bookingForm'));
        formData.append('ajax', 'update_booking');

        fetch('', {
            method: 'POST',
            body: formData
        })
            .then(res => res.json())
            .then(() => location.reload());

    });


    /* APPROVE */
    document.getElementById('approveBtn').addEventListener('click', function () {

        let id = document.getElementById('booking_id').value;

        fetch('', {
            method: 'POST',
            body: new URLSearchParams({
                ajax: 'update_status',
                id: id,
                status: 'confirmed'
            })
        })
            .then(res => res.json())
            .then(() => location.reload());

    });


    /* REJECT */
    document.getElementById('rejectBtn').addEventListener('click', function () {

        let id = document.getElementById('booking_id').value;

        fetch('', {
            method: 'POST',
            body: new URLSearchParams({
                ajax: 'update_status',
                id: id,
                status: 'cancelled'
            })
        })
            .then(res => res.json())
            .then(() => location.reload());

    });

</script>
<?php include "../../includes/footer.php"; ?>