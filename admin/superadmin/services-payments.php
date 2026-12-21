<?php
$page_title = "Services & Payments";

require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";
$spRefundsOrder = sort_order(['id' => 't.id', 'service' => 't.service_id', 'customer' => 'customer_name', 'amount' => 't.amount', 'date' => 't.created_at', 'status' => 't.status'], '-id', 'rsort');
$spPayoutsOrder = sort_order(['id' => 'pr.id', 'business' => 'business_name', 'amount' => 'pr.amount', 'date' => 'pr.requested_at', 'status' => 'pr.status'], '-id', 'psort');
$spTransactionsOrder = sort_order(['id' => 't.id', 'type' => 't.type', 'business' => 's.business_name', 'amount' => 't.amount', 'date' => 't.created_at', 'status' => 't.status'], '-id', 'tsort');
$spServicesOrder = sort_order(['id' => 's.id', 'name' => 's.business_name', 'customer' => 'customer_name', 'date' => 's.created_at', 'amount' => 's.registration_fee', 'status' => 's.status'], '-id', 'ssort');

/* ================= AJAX ACTIONS ================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');

    /* VIEW SERVICE */
    if ($_POST['action'] === 'view_service') {
        $id = (int) $_POST['id'];

        $stmt = $db->prepare("
            SELECT 
                s.id, s.business_name, s.status, s.registration_fee, s.description,
                c.name AS category, st.name AS state, lg.name AS lga,
                u.full_name, u.email, u.phone
            FROM services s
            LEFT JOIN service_categories c ON c.id = s.category_id
            LEFT JOIN states st ON st.id = s.state_id
            LEFT JOIN lgas lg ON lg.id = s.lga_id
            LEFT JOIN users u ON u.id = s.owner_id
            WHERE s.id = ?
        ");
        $stmt->execute([$id]);

        $detailsStmt = $db->prepare("
            SELECT question, answer
            FROM rating_questionnaire_answers
            WHERE service_id = ?
        ");
        $detailsStmt->execute([$id]);

        echo json_encode([
            'service' => $stmt->fetch(PDO::FETCH_ASSOC),
            'details' => $detailsStmt->fetchAll(PDO::FETCH_ASSOC)
        ]);
        exit;
    }

    /* CANCEL SERVICE */
    if ($_POST['action'] === 'cancel_service') {
        $db->prepare("UPDATE services SET status='rejected' WHERE id=?")
            ->execute([(int) $_POST['id']]);
        echo json_encode(['success' => true]);
        exit;
    }

    /* OVERRIDE SERVICE */
    if ($_POST['action'] === 'override_service') {
        $allowed = ['approved', 'pending', 'rejected'];
        $status = in_array($_POST['status'], $allowed) ? $_POST['status'] : 'pending';

        // Approved businesses become visible to end users.
        $db->prepare("UPDATE services SET status = ?, is_public = IF(? = 'approved', 1, is_public) WHERE id = ?")
            ->execute([$status, $status, (int) $_POST['id']]);

        echo json_encode(['success' => true]);
        exit;
    }

    /* BULK PAYOUT */
    if ($_POST['action'] === 'bulk_payout') {
        foreach ($_POST['ids'] as $requestId) {

            $req = $db->prepare("
                SELECT owner_id, amount 
                FROM payout_requests 
                WHERE id=? AND status='pending'
            ");
            $req->execute([$requestId]);
            $r = $req->fetch(PDO::FETCH_ASSOC);

            if (!$r)
                continue;

            $db->prepare("
                INSERT INTO payouts (owner_id, amount, method, payout_date, notes, created_at)
                VALUES (?, ?, ?, ?, ?, NOW())
            ")->execute([
                        $r['owner_id'],
                        $r['amount'],
                        $_POST['method'],
                        $_POST['date'],
                        $_POST['notes']
                    ]);

            $db->prepare("
                UPDATE payout_requests SET status='approved' WHERE id=?
            ")->execute([$requestId]);
        }

        echo json_encode(['success' => true]);
        exit;
    }

    /* BULK REFUND */
    if ($_POST['action'] === 'bulk_refund') {
        $newStatus = $_POST['decision'] === 'approve' ? 'paid' : 'failed';

        foreach ($_POST['ids'] as $id) {
            $db->prepare("
                UPDATE transactions
                SET status=?, reference=?
                WHERE id=? AND type='refund'
            ")->execute([
                        $newStatus,
                        $_POST['reason'],
                        (int) $id
                    ]);
        }

        echo json_encode(['success' => true]);
        exit;
    }
}


/* ================= TAB DATA ================= */

// All Services (?ssearch= searches every page; typing still filters the visible rows)
$serviceSearch = trim((string) ($_GET['ssearch'] ?? ''));
$serviceWhere = $serviceSearch !== '' ? "WHERE s.business_name LIKE :q OR u.full_name LIKE :q2" : "";
$serviceParams = $serviceSearch !== '' ? ['q' => "%$serviceSearch%", 'q2' => "%$serviceSearch%"] : [];
[$services, $servicesPager] = paginate_query($db, "
    SELECT 
        s.id,
        s.business_name,
        s.created_at,
        s.registration_fee,
        s.status,
        u.full_name AS customer_name
    FROM services s
    LEFT JOIN users u ON u.id = s.owner_id
    $serviceWhere
    ORDER BY {$spServicesOrder}
", $serviceParams, PAGINATION_PER_PAGE, 'spage');

// Transactions
[$transactions, $transactionsPager] = paginate_query($db, "
    SELECT 
        t.id,
        t.type,
        t.amount,
        t.status,
        t.created_at,
        s.business_name
    FROM transactions t
    LEFT JOIN services s ON s.id = t.service_id
    ORDER BY {$spTransactionsOrder}
", [], PAGINATION_PER_PAGE, 'tpage');

[$payouts, $payoutsPager] = paginate_query($db, "
    SELECT 
        pr.id            AS request_id,
        pr.amount        AS request_amount,
        pr.status        AS request_status,
        pr.requested_at,

        p.id             AS payout_id,
        p.amount         AS payout_amount,
        p.method,
        p.payout_date,

        u.full_name      AS business_name

    FROM payout_requests pr
    LEFT JOIN payouts p 
        ON p.owner_id = pr.owner_id
        AND pr.status = 'approved'
    LEFT JOIN users u 
        ON u.id = pr.owner_id
    ORDER BY {$spPayoutsOrder}
", [], PAGINATION_PER_PAGE, 'ppage');



// Refunds (derived)
[$refunds, $refundsPager] = paginate_query($db, "
    SELECT 
        t.id,
        t.service_id,
        t.amount,
        t.created_at,
        t.status,
        u.full_name AS customer_name
    FROM transactions t
    LEFT JOIN users u ON u.id = t.owner_id
    WHERE t.type = 'refund'
    ORDER BY {$spRefundsOrder}
", [], PAGINATION_PER_PAGE, 'rpage');

$transactionTypes = $db->query("
    SELECT DISTINCT type 
    FROM transactions
    ORDER BY type ASC
")->fetchAll(PDO::FETCH_COLUMN);


include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";

?>


<main class="app-main">
    <div class="container py-5">

        <h2 class="fw-bold text-center mb-4">Services & Payments</h2>

        <ul class="nav nav-tabs mb-4">
            <li class="nav-item">
                <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#services">
                    All Services
                </button>
            </li>
            <li class="nav-item">
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#transactions">
                    Payment Transactions
                </button>
            </li>
            <li class="nav-item">
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#payouts">
                    Payouts
                </button>
            </li>
            <li class="nav-item">
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#refunds" type="button">
                    Refund Management
                </button>
            </li>

        </ul>

        <div class="tab-content">
            <div class="tab-pane fade show active" id="services" role="tabpanel">
                <div class="d-flex justify-content-between mb-3">
                    <h5>All Platform Services</h5>
                    <form method="get" class="w-25" action="#services">
                        <input type="text" class="form-control" id="serviceSearchInput" name="ssearch"
                            value="<?= esc($serviceSearch) ?>" placeholder="Search services...">
                    </form>
                </div>

                <div class="table-responsive">
                    <table data-sort-default="-id" data-sort-param="ssort" data-page-param="spage" class="table table-bordered align-middle text-center">
                        <thead class="table-light">
                            <tr>
                                <th data-sort-key="id">Service ID</th>
                                <th data-sort-key="name">Business Name</th>
                                <th data-sort-key="customer">Customer</th>
                                <th data-sort-key="date">Date</th>
                                <th data-sort-key="amount">Amount</th>
                                <th data-sort-key="status">Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($services as $s): ?>
                                <tr>
                                    <td>#SRV<?= $s['id'] ?></td>
                                    <td><?= htmlspecialchars($s['business_name']) ?></td>
                                    <td><?= htmlspecialchars($s['customer_name'] ?? '-') ?></td>
                                    <td><?= date('Y-m-d', strtotime($s['created_at'])) ?></td>
                                    <td>₦<?= number_format($s['registration_fee'], 2) ?></td>
                                    <td>
                                        <?php
                                        $status = strtolower(trim($s['status'] ?? 'pending'));

                                        $badge = match ($status) {
                                            'approved' => 'success',
                                            'pending' => 'warning',
                                            'rejected' => 'danger',
                                            default => 'dark'
                                        };
                                        ?>
                                        <span class="badge bg-<?= $badge ?>">
                                            <?= ucfirst($status) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <button class="btn btn-sm btn-outline-primary viewService"
                                            data-id="<?= $s['id'] ?>">
                                            View
                                        </button>

                                        <button class="btn btn-sm btn-warning overrideService" data-id="<?= $s['id'] ?>">
                                            Override
                                        </button>

                                        <button class="btn btn-sm btn-danger cancelService" data-id="<?= $s['id'] ?>">
                                            Cancel
                                        </button>
                                    </td>

                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                    <?= pagination_links($servicesPager, 'services') ?>
            </div>


            <div class="tab-pane fade" id="transactions" role="tabpanel">
                <div class="d-flex justify-content-between mb-3">
                    <h5>Payment Transactions</h5>
                    <select class="form-select w-25" id="transactionTypeFilter">
                        <option value="all">All</option>

                        <?php foreach ($transactionTypes as $type): ?>
                            <option value="<?= htmlspecialchars($type) ?>">
                                <?= ucwords(str_replace('_', ' ', $type)) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="table-responsive">
                    <table data-sort-default="-id" data-sort-param="tsort" data-page-param="tpage" class="table table-bordered align-middle text-center">
                        <thead class="table-light">
                            <tr>
                                <th data-sort-key="id">Transaction ID</th>
                                <th data-sort-key="type">Type</th>
                                <th data-sort-key="business">Business</th>
                                <th data-sort-key="amount">Amount</th>
                                <th data-sort-key="date">Date</th>
                                <th data-sort-key="status">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($transactions as $t): ?>
                                <tr data-type="<?= strtolower($t['type']) ?>">
                                    <td>TXN-<?= $t['id'] ?></td>
                                    <td><?= ucwords(str_replace('_', ' ', $t['type'])) ?></td>
                                    <td><?= htmlspecialchars($t['business_name'] ?? '-') ?></td>
                                    <td>₦<?= number_format($t['amount'], 2) ?></td>
                                    <td><?= date('Y-m-d', strtotime($t['created_at'])) ?></td>
                                    <td>
                                        <span class="badge bg-success"><?= ucfirst($t['status']) ?></span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                    <?= pagination_links($transactionsPager, 'transactions') ?>
            </div>


            <div class="tab-pane fade" id="payouts" role="tabpanel">
                <div class="d-flex justify-content-between mb-3">
                    <h5>Payouts to Business Owners</h5>
                    <button class="btn btn-success btn-sm" id="openPayoutModal">
                        Initiate Payout
                    </button>

                </div>

                <div class="table-responsive">
                    <table data-sort-default="-id" data-sort-param="psort" data-page-param="ppage" class="table table-bordered align-middle text-center">
                        <thead class="table-light">
                            <tr>
                                <th>
                                    <input type="checkbox" id="selectAllPayouts">
                                </th>
                                <th data-sort-key="id">Payout ID</th>
                                <th data-sort-key="business">Business</th>
                                <th data-sort-key="amount">Amount</th>
                                <th>Bank Details</th>
                                <th data-sort-key="date">Date</th>
                                <th data-sort-key="status">Status</th>
                            </tr>
                        </thead>

                        <?php foreach ($payouts as $p): ?>
                            <tr>
                                <td>
                                    <?php if ($p['request_status'] === 'pending'): ?>
                                        <input type="checkbox" class="payoutCheckbox" value="<?= $p['request_id'] ?>">
                                    <?php endif; ?>
                                </td>

                                <td>PO-<?= $p['request_id'] ?></td>
                                <td><?= htmlspecialchars($p['business_name']) ?></td>

                                <td>
                                    ₦<?= number_format($p['request_amount'], 2) ?>
                                </td>

                                <td><?= $p['request_status'] === 'approved' ? ucfirst($p['method']) : '-' ?></td>
                                <td><?= $p['request_status'] === 'approved' ? $p['payout_date'] : '-' ?></td>

                                <td>
                                    <?php
                                    $badge = match ($p['request_status']) {
                                        'approved' => 'success',
                                        'pending' => 'warning',
                                        'rejected' => 'danger',
                                        default => 'secondary'
                                    };
                                    ?>
                                    <span class="badge bg-<?= $badge ?>">
                                        <?= ucfirst($p['request_status']) ?>
                                    </span>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    </table>
                </div>
                    <?= pagination_links($payoutsPager, 'payouts') ?>
            </div>


            <div class="tab-pane fade" id="refunds" role="tabpanel">
                <div class="d-flex justify-content-between mb-3">
                    <h5>Refund Requests</h5>
                    <button class="btn btn-primary btn-sm" id="openRefundModal">
                        Process Refund
                    </button>
                </div>

                <div class="table-responsive">
                    <table data-sort-default="-id" data-sort-param="rsort" data-page-param="rpage" class="table table-bordered align-middle text-center">
                        <thead class="table-light">
                            <tr>
                                <th>
                                    <input type="checkbox" id="selectAllRefunds">
                                </th>
                                <th data-sort-key="id">Refund ID</th>
                                <th data-sort-key="service">Service ID</th>
                                <th data-sort-key="customer">Customer</th>
                                <th data-sort-key="amount">Amount</th>
                                <th data-sort-key="date">Date Requested</th>
                                <th data-sort-key="status">Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($refunds as $r): ?>
                                <tr>
                                    <td>
                                        <?php if ($r['status'] === 'pending'): ?>
                                            <input type="checkbox" class="refundCheckbox" value="<?= $r['id'] ?>">
                                        <?php endif; ?>
                                    </td>
                                    <td>RF-<?= $r['id'] ?></td>
                                    <td>#SRV<?= $r['service_id'] ?></td>
                                    <td><?= htmlspecialchars($r['customer_name']) ?></td>
                                    <td>₦<?= number_format($r['amount'], 2) ?></td>
                                    <td><?= date('Y-m-d', strtotime($r['created_at'])) ?></td>
                                    <td>
                                        <?php
                                        $status = strtolower(trim($r['status'] ?? 'pending'));

                                        $label = match ($status) {
                                            'paid' => 'Completed',
                                            'pending' => 'Pending',
                                            'failed' => 'Failed',
                                            default => ucfirst($status)
                                        };

                                        $badge = match ($status) {
                                            'paid' => 'success',
                                            'pending' => 'warning',
                                            'failed' => 'danger',
                                            default => 'secondary'
                                        };
                                        ?>
                                        <span class="badge bg-<?= $badge ?>">
                                            <?= $label ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?php if ($r['status'] === 'pending'): ?>
                                            <button class="btn btn-sm btn-success refundAction" data-id="<?= $r['id'] ?>"
                                                data-action="approve">
                                                Approve
                                            </button>

                                            <button class="btn btn-sm btn-danger refundAction" data-id="<?= $r['id'] ?>"
                                                data-action="reject">
                                                Reject
                                            </button>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>

                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                    <?= pagination_links($refundsPager, 'refunds') ?>
            </div>

        </div> <!-- tab-content -->
    </div>
</main>


<!-- Override Modal -->
<div class="modal fade" id="overrideModal">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5>Override Status</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <select id="overrideStatus" class="form-select">
                    <option value="approved">Approved</option>
                    <option value="pending">Pending</option>
                    <option value="rejected">Reject</option>
                </select>
                <input type="hidden" id="overrideServiceId">
                <button class="btn btn-warning mt-3" id="saveOverride">Save</button>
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
                    Service Details
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="serviceDetailsBody">
                <div class="text-center text-muted">Loading…</div>
            </div>


        </div>
    </div>
</div>

<div class="modal fade" id="bulkPayoutModal">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="bi bi-cash-stack me-2"></i>
                    Bulk Initiate Payout
                </h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <div class="alert alert-info">
                    Selected payout requests will be approved and paid.
                </div>

                <div class="mb-3">
                    <label>Method</label>
                    <select class="form-select" id="bulkPayoutMethod">
                        <option value="bank">Bank</option>
                        <option value="wallet">Wallet</option>
                    </select>
                </div>

                <div class="mb-3">
                    <label>Payout Date</label>
                    <input type="date" class="form-control" id="bulkPayoutDate">
                </div>

                <div class="mb-3">
                    <label>Notes</label>
                    <textarea class="form-control" id="bulkPayoutNotes"></textarea>
                </div>
            </div>

            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-success" id="submitBulkPayout">
                    Process Selected
                </button>
            </div>

        </div>
    </div>
</div>


<div class="modal fade" id="bulkRefundModal">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="bi bi-arrow-counterclockwise me-2"></i>
                    Bulk Refund Processing
                </h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <div class="mb-3">
                    <label>Decision</label>
                    <select class="form-select" id="bulkRefundDecision">
                        <option value="approve">Approve</option>
                        <option value="reject">Reject</option>
                    </select>
                </div>

                <div class="mb-3">
                    <label>Reason</label>
                    <textarea class="form-control" id="bulkRefundReason"></textarea>
                </div>
            </div>

            <div class="modal-footer">
                <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary" id="submitRefund">
                    Process Refund
                </button>
            </div>

        </div>
    </div>
</div>

<script>
    const detailsModal = new bootstrap.Modal(document.getElementById('detailsModal'));
    const overrideModal = new bootstrap.Modal(document.getElementById('overrideModal'));

    /* ================= VIEW SERVICE ================= */
    document.querySelectorAll('.viewService').forEach(btn => {
        btn.addEventListener('click', () => {
            fetch('', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `action=view_service&id=${btn.dataset.id}`
            })
                .then(res => res.json())
                .then(res => {
                    const s = res.service;
                    const details = res.details;

                    let detailsList = '';
                    if (details.length) {
                        details.forEach(d => {
                            detailsList += `<li>${d.question}: ${d.answer}</li>`;
                        });
                    } else {
                        detailsList = '<li class="text-muted">No additional details provided</li>';
                    }

                    document.getElementById('serviceDetailsBody').innerHTML = `
        <h6>Service Information</h6>
        <p><strong>Service ID:</strong> #SRV${s.id}</p>
        <p><strong>Business Name:</strong> ${s.business_name}</p>
        <p><strong>Category:</strong> ${s.category}</p>
        <p><strong>State / LGA:</strong> ${s.state} → ${s.lga}</p>
        <p><strong>Service Type:</strong> ${s.description ?? '-'}</p>
        <p><strong>Status:</strong> ${s.status}</p>
        <p><strong>Amount:</strong> ₦${Number(s.registration_fee).toLocaleString()}</p>

        <hr />

        <h6>Service Details</h6>
        <ul>${detailsList}</ul>

        <hr />

        <h6>Customer Information</h6>
        <p><strong>Name:</strong> ${s.full_name}</p>
        <p><strong>Contact:</strong> ${s.email}</p>
        <p><strong>Phone:</strong> ${s.phone}</p>
      `;

                    detailsModal.show();
                });
        });
    });

    /* ================= CANCEL SERVICE ================= */
    document.querySelectorAll('.cancelService').forEach(btn => {
        btn.onclick = () => {
            if (!confirm('Cancel this service?')) return;
            fetch('', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `action=cancel_service&id=${btn.dataset.id}`
            }).then(() => location.reload());
        };
    });

    /* ================= OPEN OVERRIDE ================= */
    document.querySelectorAll('.overrideService').forEach(btn => {
        btn.onclick = () => {
            document.getElementById('overrideServiceId').value = btn.dataset.id;
            overrideModal.show();
        };
    });

    /* ================= SAVE OVERRIDE ================= */
    document.getElementById('saveOverride').onclick = () => {
        const id = document.getElementById('overrideServiceId').value;
        const status = document.getElementById('overrideStatus').value;

        fetch('', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: `action=override_service&id=${id}&status=${status}`
        }).then(() => location.reload());
    };

</script>

<script>
    /* ================= MODALS ================= */
    const bulkPayoutModal = new bootstrap.Modal(
        document.getElementById('bulkPayoutModal')
    );
    const bulkRefundModal = new bootstrap.Modal(
        document.getElementById('bulkRefundModal')
    );

    /* ================= SELECT ALL PAYOUTS ================= */
    document.getElementById('selectAllPayouts').onchange = function () {
        document.querySelectorAll('.payoutCheckbox')
            .forEach(cb => cb.checked = this.checked);
    };

    /* ================= SELECT ALL REFUNDS ================= */
    document.getElementById('selectAllRefunds').onchange = function () {
        document.querySelectorAll('.refundCheckbox')
            .forEach(cb => cb.checked = this.checked);
    };

    /* ================= OPEN BULK PAYOUT ================= */
    document.getElementById('openPayoutModal').onclick = () => {
        const ids = document.querySelectorAll('.payoutCheckbox:checked');
        if (!ids.length) return alert('Select at least one payout request');
        bulkPayoutModal.show();
    };

    /* ================= SUBMIT BULK PAYOUT ================= */
    document.getElementById('submitBulkPayout').onclick = () => {
        const ids = [...document.querySelectorAll('.payoutCheckbox:checked')]
            .map(cb => cb.value);

        fetch('', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({
                action: 'bulk_payout',
                ids,
                method: bulkPayoutMethod.value,
                date: bulkPayoutDate.value,
                notes: bulkPayoutNotes.value
            })
        }).then(() => location.reload());
    };

    /* ================= OPEN BULK REFUND ================= */
    document.getElementById('openRefundModal').onclick = () => {
        const ids = document.querySelectorAll('.refundCheckbox:checked');
        if (!ids.length) return alert('Select at least one refund');
        bulkRefundModal.show();
    };

    /* ================= SUBMIT BULK REFUND ================= */
    document.getElementById('submitRefund').onclick = () => {
        const ids = [...document.querySelectorAll('.refundCheckbox:checked')]
            .map(cb => cb.value);

        fetch('', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({
                action: 'bulk_refund',
                ids,
                decision: bulkRefundDecision.value,
                reason: bulkRefundReason.value
            })
        }).then(() => location.reload());
    };
</script>

<script>
    /* ================= ALL SERVICES SEARCH ================= */
    document.getElementById('serviceSearchInput').addEventListener('keyup', function () {

        const searchValue = this.value.toLowerCase().trim();
        const rows = document.querySelectorAll('#services table tbody tr');

        rows.forEach(row => {
            const rowText = row.innerText.toLowerCase();

            if (rowText.includes(searchValue)) {
                row.style.display = '';
            } else {
                row.style.display = 'none';
            }
        });

    });
</script>

<script>
    /* ================= PAYMENT TRANSACTION FILTER ================= */
    document.getElementById('transactionTypeFilter').addEventListener('change', function () {

        const selectedType = this.value;
        const rows = document.querySelectorAll('#transactions table tbody tr');

        rows.forEach(row => {
            const rowType = row.dataset.type;

            if (selectedType === 'all' || rowType === selectedType) {
                row.style.display = '';
            } else {
                row.style.display = 'none';
            }
        });

    });
</script>


<?= pagination_tab_script() ?>
<?php include "../../includes/footer.php"; ?>