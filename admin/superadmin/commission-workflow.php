<?php
$page_title = "Commission Reports";

require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";

/* ================================
   FILTERS (NOW USING commission_logs)
================================ */
$where = ["u.role = 4"];
$params = [];

if (!empty($_GET['owner'])) {
    $where[] = "u.full_name LIKE :owner";
    $params[':owner'] = '%' . $_GET['owner'] . '%';
}

if (!empty($_GET['business'])) {
    $where[] = "s.business_name LIKE :business";
    $params[':business'] = '%' . $_GET['business'] . '%';
}

if (!empty($_GET['state']) && $_GET['state'] !== 'all') {
    $where[] = "s.state_id = :state";
    $params[':state'] = $_GET['state'];
}

/* ✅ DATE FILTER (CORRECT SOURCE) */
if (!empty($_GET['start_date'])) {
    $where[] = "DATE(cl.created_at) >= :start_date";
    $params[':start_date'] = $_GET['start_date'];
}

if (!empty($_GET['end_date'])) {
    $where[] = "DATE(cl.created_at) <= :end_date";
    $params[':end_date'] = $_GET['end_date'];
}

$whereSql = implode(" AND ", $where);

/* ================================
   PAGINATION
================================ */
$limit = 10;
$page = isset($_GET['page']) && is_numeric($_GET['page'])
    ? (int)$_GET['page']
    : 1;
$page = max($page, 1);
$offset = ($page - 1) * $limit;

/* ================================
   COUNT
================================ */
$countSql = "
SELECT COUNT(DISTINCT u.id)
FROM commission_logs cl
JOIN users u ON u.id = cl.owner_id
LEFT JOIN services s ON s.id = cl.service_id
WHERE $whereSql
";

$countStmt = $db->prepare($countSql);
$countStmt->execute($params);
$totalRecords = (int)$countStmt->fetchColumn();
$totalPages = max(1, ceil($totalRecords / $limit));

/* ================================
   MAIN QUERY (CORRECT SOURCE)
================================ */
$dataSql = "
SELECT 
    u.id AS owner_id,
    u.full_name AS owner_name,

    COUNT(cl.id) AS total_bookings,

    COALESCE(SUM(cl.total_amount),0) AS total_revenue,
COALESCE(SUM(cl.commission_amount),0) AS total_commission,
COALESCE(SUM(cl.net_amount),0) AS owner_earnings,

    GROUP_CONCAT(DISTINCT sc.name SEPARATOR ', ') AS categories,

    MAX(s.business_name) AS business_name,
    MAX(s.company_logo) AS company_logo,

    (
    
        SELECT COALESCE(SUM(p.amount),0)
        FROM payouts p
        WHERE p.owner_id = u.id
    ) AS paid,

    (
        SELECT MAX(p.payout_date)
        FROM payouts p
        WHERE p.owner_id = u.id
    ) AS last_payout

FROM commission_logs cl

JOIN users u ON u.id = cl.owner_id
LEFT JOIN services s ON s.id = cl.service_id
LEFT JOIN service_categories sc ON sc.id = cl.category_id

WHERE $whereSql

GROUP BY u.id
ORDER BY u.full_name ASC
LIMIT :limit OFFSET :offset
";

$stmt = $db->prepare($dataSql);

/* Bind filters */
foreach ($params as $key => $val) {
    $stmt->bindValue($key, $val);
}

/* Pagination */
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

$stmt->execute();
$owners = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ================================
   CALCULATIONS
================================ */
$totalCommission = 0;
$paidCommission = 0;
$pendingCommission = 0;
$overdueCommission = 0;

foreach ($owners as &$o) {

    $owed = (float)($o['total_commission'] ?? 0);
$paid = (float)($o['paid'] ?? 0);
$balance = max(0, $owed - $paid);

    $o['balance'] = $balance;

    $totalCommission += $owed;
    $paidCommission += $paid;

    if ($balance > 0) {
        $pendingCommission += $balance;
        $overdueCommission += $balance;
        $o['status'] = 'pending';
    } else {
        $o['status'] = 'paid';
    }
}

/* ================================
   STATUS FILTER
================================ */
if (!empty($_GET['status']) && $_GET['status'] !== 'all') {

    $status = $_GET['status'];

    $owners = array_filter($owners, function ($o) use ($status) {

        if ($status === 'paid') return $o['balance'] <= 0;
        if ($status === 'pending') return $o['balance'] > 0;
        if ($status === 'overdue') return $o['balance'] > 0;

        return true;
    });
}

/* ================================
   STATES
================================ */
$states = $db->query("
    SELECT id, name 
    FROM states 
    ORDER BY name
")->fetchAll(PDO::FETCH_KEY_PAIR);


/* ================================
   FETCH ACTIVE PAYMENT GATEWAYS
================================ */
$gateways = $db->query("
    SELECT gateway, environment 
    FROM payment_gateways 
    WHERE status = 'active'
    ORDER BY gateway
")->fetchAll(PDO::FETCH_ASSOC);
?>

<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">

<style>
  .table-wrapper {
    background: white;
    border-radius: 12px;
    box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
    padding: 20px;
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

  .pagination-container {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-top: 20px;
  }

  .page-info {
    color: #6c757d;
    font-size: 0.9rem;
  }

  .business-info {
    display: flex;
    align-items: center;
    gap: 12px;
  }

  .business-details {
    line-height: 1.4;
  }

  .commission-paid {
    color: #28a745;
    font-weight: 600;
  }

  .commission-pending {
    color: #ffc107;
    font-weight: 600;
  }

  .commission-overdue {
    color: #dc3545;
    font-weight: 600;
  }

  .amount {
    font-weight: 700;
    font-size: 1.1rem;
  }

  .date-range-container {
    display: flex;
    gap: 10px;
    align-items: center;
  }

  .date-range-label {
    white-space: nowrap;
    font-weight: 500;
  }
</style>

<main class="app-main">
  <div class="container my-5">
   <!--begin::App Content Header-->
<div class="app-content-header">
  <div class="container-fluid">

    <div class="row">

      <div class="col-sm-6">
        <h3 class="mb-0">Commission Reports</h3>
        <p class="mb-0 opacity-75">
          Track and manage commission payments for business owners
        </p>
      </div>

      <div class="col-sm-6 text-sm-end">

        <a href="export-bulk-commissions.php" class="btn btn-success me-2">
          <i class="bi bi-file-earmark-excel-fill me-2"></i> Export
        </a>

        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#processPayoutsModal">
          <i class="bi bi-currency-exchange me-2"></i> Process Payouts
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
          <div class="stats-icon text-primary">
            <i class="bi bi-cash-coin"></i>
          </div>
          <div class="stats-value">₦<?= number_format($totalCommission) ?></div>
          <div class="stats-label">Total Commission Owed</div>
        </div>
      </div>

      <div class="col-md-3">
        <div class="stats-card">
          <div class="stats-icon text-success">
            <i class="bi bi-check-circle"></i>
          </div>
          <div class="stats-value">₦<?= number_format($paidCommission) ?></div>
          <div class="stats-label">Commission Paid</div>
        </div>
      </div>

      <div class="col-md-3">
        <div class="stats-card">
          <div class="stats-icon text-warning">
            <i class="bi bi-clock"></i>
          </div>
          <div class="stats-value">₦<?= number_format($pendingCommission) ?></div>
          <div class="stats-label">Pending Payout</div>
        </div>
      </div>

      <div class="col-md-3">
        <div class="stats-card">
          <div class="stats-icon text-danger">
            <i class="bi bi-exclamation-triangle"></i>
          </div>
          <div class="stats-value">₦<?= number_format($overdueCommission) ?></div>
          <div class="stats-label">Overdue Payments</div>
        </div>
      </div>
    </div>


    <!-- Filters Form -->
    <div class="table-wrapper mb-4">
      <form method="GET" class="row g-3">
        <div class="col-md-2">
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-search"></i></span>
            <input type="text" name="owner" class="form-control" placeholder="Search owner..."
              value="<?= $_GET['owner'] ?? '' ?>">
          </div>
        </div>

        <div class="col-md-2">
          <input type="text" name="business" class="form-control" placeholder="Search business..."
            value="<?= $_GET['business'] ?? '' ?>">
        </div>

        <div class="col-md-2">
          <select class="form-select" name="state">
            <option value="all">All States</option>
            <?php foreach ($states as $id => $name): ?>
              <option value="<?= $id ?>" <?= ($_GET['state'] ?? '') == $id ? 'selected' : '' ?>>
                <?= htmlspecialchars($name) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-md-2">
          <select class="form-select" name="status">
            <option value="all">All Status</option>
            <?php foreach (['paid', 'pending', 'overdue'] as $st): ?>
              <option value="<?= $st ?>" <?= ($_GET['status'] ?? '') == $st ? 'selected' : '' ?>>
                <?= ucfirst($st) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-md-3">
          <div class="date-range-container">
            <span class="date-range-label">Date Range:</span>
            <div class="input-group">
              <input type="date" name="start_date" class="form-control" value="<?= $_GET['start_date'] ?? '' ?>">
              <span class="input-group-text">to</span>
              <input type="date" name="end_date" class="form-control" value="<?= $_GET['end_date'] ?? '' ?>">
            </div>
          </div>
        </div>

        <div class="col-md-1">
          <button class="btn btn-outline-secondary w-100">
            <i class="bi bi-arrow-clockwise"></i>
          </button>
        </div>
      </form>
    </div>


    <!-- TABLE -->
<div class="table-wrapper">
  <div class="table-responsive">

    <table class="table align-middle table-hover">
      
      <thead class="table-light">
        <tr>
          <th width="40"><input type="checkbox" id="selectAllOwners"></th>
          <th>SN</th>
          <th>Owner</th>
          <th>Service</th>
          <th>Categories</th>
          <th class="text-center">Bookings</th>
          <th>Total Revenue</th>
          <th>Commission</th>
          <th>Owner Earnings</th>
          <th>Paid</th>
          <th>Balance</th>
          <th>Last Payout</th>
          <th>Status</th>
          <th class="text-center">Actions</th>
        </tr>
      </thead>

      <tbody>

      <?php if (empty($owners)): ?>
        <tr>
          <td colspan="14" class="text-center py-5 text-muted">
            No commission data found
          </td>
        </tr>
      <?php endif; ?>

      <?php foreach ($owners as $i => $o):

        $balance = $o['balance'];

        if ($balance <= 0) {
          $badge = '<span class="badge bg-success">Paid</span>';
          $balanceClass = 'text-success';
        } else {
          $badge = '<span class="badge bg-warning text-dark">Pending</span>';
          $balanceClass = 'text-danger';
        }
      ?>

      <tr>

        <!-- CHECKBOX -->
        <td>
          <input type="checkbox"
            class="owner-checkbox"
            data-owner-id="<?= $o['owner_id'] ?>"
            data-owner-name="<?= htmlspecialchars($o['owner_name']) ?>"
            data-amount="<?= $balance ?>"
            <?= $balance <= 0 ? 'disabled' : '' ?>>
        </td>

        <!-- SN -->
        <td><?= $offset + $i + 1 ?></td>

        <!-- OWNER -->
        <td>
          <div class="fw-bold"><?= htmlspecialchars($o['owner_name']) ?></div>
          <small class="text-muted">ID: <?= $o['owner_id'] ?></small>
        </td>

        <!-- BUSINESS -->
        <td>
          <div class="d-flex gap-2" style="flex-direction:column;">
            <div>
              <div class="fw-semibold">
                <?= htmlspecialchars($o['business_name'] ?? 'N/A') ?>
              </div>
            <img src="<?= $o['company_logo'] ?: '/assets/default-logo.png' ?>"
                 class="company-logo">
            </div>
          </div>
        </td>

        <!-- CATEGORY -->
        <td>
          <span class="badge bg-light text-dark border">
            <?= htmlspecialchars($o['categories'] ?? 'N/A') ?>
          </span>
        </td>

        <!-- BOOKINGS -->
        <td class="text-center fw-bold">
          <?= $o['total_bookings'] ?? 0 ?>
        </td>

        <!-- TOTAL REVENUE -->
        <td class="amount text-primary fw-bold">
          ₦<?= number_format($o['total_revenue'] ?? 0) ?>
        </td>

        <!-- COMMISSION -->
        <td class="amount text-danger fw-bold">
          ₦<?= number_format($o['total_commission'] ?? 0) ?>
        </td>

        <!-- OWNER EARNINGS -->
        <td class="amount text-success fw-bold">
          ₦<?= number_format($o['owner_earnings'] ?? 0) ?>
        </td>

        <!-- PAID -->
        <td class="amount text-success">
          ₦<?= number_format($o['paid'] ?? 0) ?>
        </td>

        <!-- BALANCE -->
        <td class="amount <?= $balanceClass ?> fw-bold">
          ₦<?= number_format($balance) ?>
        </td>

        <!-- LAST PAYOUT -->
        <td>
          <?= $o['last_payout']
              ? date('d M Y', strtotime($o['last_payout']))
              : '<span class="text-muted">No payout</span>' ?>
        </td>

        <!-- STATUS -->
        <td><?= $badge ?></td>

        <!-- ACTIONS -->
        <td class="text-center">

          <button class="btn btn-sm btn-outline-primary me-1"
            title="View Details"
            onclick="openCommissionDetails(<?= $o['owner_id'] ?>)">
            <i class="bi bi-eye"></i>
          </button>

          <?php if ($balance > 0): ?>
          <button class="btn btn-sm btn-outline-success"
            title="Process Payout"
            onclick="openPayout(<?= $o['owner_id'] ?>)">
            <i class="bi bi-currency-exchange"></i>
          </button>
          <?php endif; ?>

        </td>

      </tr>

      <?php endforeach; ?>

      </tbody>

    </table>

    <!-- PAGINATION -->
    <?php if ($totalPages > 1): ?>
    <div class="pagination-container mt-3">
      <div class="page-info">
        Showing <?= $offset + 1 ?> –
        <?= min($offset + $limit, $totalRecords) ?>
        of <?= $totalRecords ?> records
      </div>

      <nav>
        <ul class="pagination pagination-sm mb-0">
          <?php for ($p = 1; $p <= $totalPages; $p++): ?>
          <li class="page-item <?= $p == $page ? 'active' : '' ?>">
            <a class="page-link"
               href="?<?= http_build_query(array_merge($_GET, ['page' => $p])) ?>">
              <?= $p ?>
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
  </div>
</main>
<!-- Process Payouts Modal -->
<div class="modal fade" id="processPayoutsModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header bg-primary text-white">
        <h5 class="modal-title">Process Commission Payouts</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-info">
          <i class="bi bi-info-circle me-2"></i>
          This will process payouts for all selected business owners with pending commissions.
        </div>
        <div class="selected-payouts mb-4">
          <h6>Selected for Payout:</h6>
          <div id="selectedPayoutsList" class="border rounded p-3">
            <!-- Selected payouts will be listed here -->
          </div>
          <div class="mt-2">
            <strong>Total Amount: </strong><span id="totalPayoutAmount" class="amount">₦0</span>
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label">Payout Method</label>
          <select class="form-select" id="payoutMethod">

  <?php if (empty($gateways)): ?>
    <option value="">No gateway configured</option>
  <?php endif; ?>

  <?php foreach ($gateways as $g): ?>
    <?php 
      $name = strtolower($g['gateway']);
      
      // ❌ Skip Stripe for payouts
      if ($name === 'stripe') continue;
    ?>
    
    <option value="<?= $name ?>">
      <?= ucfirst($g['gateway']) ?> (<?= $g['environment'] ?>)
    </option>

  <?php endforeach; ?>

</select>
        </div>
        <div class="mb-3">
          <label class="form-label">Payout Date</label>
          <input type="date" class="form-control" id="payoutDate" value="">
        </div>
        <div class="mb-3">
          <label class="form-label">Notes (Optional)</label>
          <textarea class="form-control" id="payoutNotes" rows="3"
            placeholder="Add any notes about this payout..."></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-success" id="confirmPayoutsBtn">Confirm & Process Payouts</button>
      </div>
    </div>
  </div>
</div>


<!-- ===============================
     COMMISSION DETAILS MODAL
================================ -->
<div class="modal fade" id="commissionDetailsModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header bg-info text-white">
        <h5 class="modal-title">Commission Details</h5>
        <button class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body" id="commissionDetailsBody">
        <!-- AJAX -->
      </div>
      <div class="modal-footer">
        <button class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
        <button class="btn btn-success" id="initiatePayoutBtn">
          Initiate Payout
        </button>
        <a href="export-commissions.php?<?= http_build_query($_GET) ?>" class="btn btn-success"> Download Report
        </a>
      </div>
    </div>
  </div>
</div>


<!-- AJAX MODAL CONTAINER -->
<div id="ajaxModalContainer"></div>
<script>
  const selectedOwners = new Map();

  /* ===============================
     SELECT / DESELECT OWNER
  =============================== */
  document.addEventListener("change", function (e) {
    if (e.target.classList.contains("owner-checkbox")) {
      const cb = e.target;
      const ownerId = cb.dataset.ownerId;
      const name = cb.dataset.ownerName;
      const amount = parseFloat(cb.dataset.amount);

      if (cb.checked) {
        selectedOwners.set(ownerId, { name, amount });
      } else {
        selectedOwners.delete(ownerId);
      }

      renderSelectedPayouts();
    }
  });

  /* ===============================
     SELECT ALL
  =============================== */
  document.getElementById("selectAllOwners").addEventListener("change", function () {
    document.querySelectorAll(".owner-checkbox").forEach(cb => {
      cb.checked = this.checked;
      cb.dispatchEvent(new Event("change"));
    });
  });

  /* ===============================
     RENDER SELECTED PAYOUTS
  =============================== */
  function renderSelectedPayouts() {
    const list = document.getElementById("selectedPayoutsList");
    const totalEl = document.getElementById("totalPayoutAmount");

    list.innerHTML = "";
    let total = 0;

    if (selectedOwners.size === 0) {
      list.innerHTML = "<div class='text-muted'>No owners selected</div>";
      totalEl.textContent = "₦0";
      return;
    }

    selectedOwners.forEach((data) => {
      total += data.amount;

      list.innerHTML += `
      <div class="d-flex justify-content-between border-bottom py-2">
        <div>${data.name}</div>
        <div class="amount">₦${data.amount.toLocaleString()}</div>
      </div>
    `;
    });

    totalEl.textContent = "₦" + total.toLocaleString();
  }
</script>


<script>
  document.getElementById("confirmPayoutsBtn").addEventListener("click", () => {
    if (selectedOwners.size === 0) {
      alert("Please select at least one owner");
      return;
    }

    const methodEl = document.getElementById("payoutMethod");

if (!methodEl || !methodEl.value) {
  alert("Please select a payment gateway");
  return;
}

const method = methodEl.value;
    const date = document.getElementById("payoutDate").value;
    const notes = document.getElementById("payoutNotes").value;

    fetch("process-payouts-bulk-submit.php", {
      method: "POST",
      headers: { "Content-Type": "application/x-www-form-urlencoded" },
      body: new URLSearchParams({
        method,
        payout_date: date,
        notes,
        owners: JSON.stringify([...selectedOwners.keys()])
      })
    })
      .then(res => res.json())
      .then(data => {
        alert(data.message);
        location.reload();
      });
  });

</script>

<script>
  let currentOwner = null;

  /* =========================================
     OPEN COMMISSION DETAILS MODAL
  ========================================= */
  function openCommissionDetails(ownerId) {
    currentOwner = ownerId;

    fetch(`commission-details.php?id=${ownerId}`)
      .then(response => response.text())
      .then(html => {
        document.getElementById("commissionDetailsBody").innerHTML = html;

        const modalEl = document.getElementById("commissionDetailsModal");
        const modal = new bootstrap.Modal(modalEl);
        modal.show();
      })
      .catch(err => console.error("Commission details error:", err));
  }

  /* =========================================
     INITIATE PAYOUT FROM DETAILS MODAL
  ========================================= */
  document.addEventListener("click", function (e) {
    if (e.target && e.target.id === "initiatePayoutBtn") {

      const detailsModalEl = document.getElementById("commissionDetailsModal");
      const detailsModal = bootstrap.Modal.getInstance(detailsModalEl);

      if (detailsModal) {
        detailsModal.hide();
      }

      // Small delay to let Bootstrap finish closing
      setTimeout(() => {
        openPayout(currentOwner);
      }, 300);
    }
  });



  /* =========================================
     OPEN PROCESS PAYOUT MODAL
  ========================================= */
  function openPayout(ownerId) {
    fetch(`process-payouts.php?owner_id=${ownerId}`)
      .then(response => response.text())
      .then(html => {
        document.getElementById("ajaxModalContainer").innerHTML = html;

        const modalEl = document.getElementById("confirmPayoutModal");
        const modal = new bootstrap.Modal(modalEl);
        modal.show();
      })
      .catch(err => console.error("Process payout error:", err));
  }
</script>

<script>
  function submitPayout(ownerId) {
    const method = document.getElementById('payoutMethod').value;
    const payoutDate = document.getElementById('payoutDate').value;

    fetch('process-payout-submit.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams({
        owner_id: ownerId,
        method: method,
        payout_date: payoutDate
      })
    })
      .then(res => res.json())
      .then(data => {
        if (data.status === 'success') {
          alert(data.message);
          location.reload();
        } else {
          alert(data.message);
        }
      })
      .catch(() => alert('Something went wrong'));
  }

</script>


<?php include "../../includes/footer.php"; ?>