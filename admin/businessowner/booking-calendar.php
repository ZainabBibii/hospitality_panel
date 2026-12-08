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

    if ($_POST['ajax'] == 'calendar') {

        $where = " WHERE owner_id = :owner_id ";
        $params = ['owner_id' => $ownerId];

        if (!empty($_POST['status'])) {
            $where .= " AND booking_status = :status ";
            $params['status'] = $_POST['status'];
        }

        if (!empty($_POST['payment'])) {
            $where .= " AND payment_status = :payment ";
            $params['payment'] = $_POST['payment'];
        }

        if (!empty($_POST['search'])) {
            $where .= " AND booking_reference LIKE :search ";
            $params['search'] = "%" . $_POST['search'] . "%";
        }

        $stmt = $db->prepare("
        SELECT id, booking_reference, check_in, check_out, booking_status
        FROM bookings
        $where
    ");
        $stmt->execute($params);

        $events = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {

            $color = match ($row['booking_status']) {
                'confirmed' => '#28a745',
                'pending' => '#ffc107',
                'cancelled' => '#dc3545',
                default => '#0d6efd'
            };

            $events[] = [
                'id' => $row['id'],
                'title' => $row['booking_reference'],
                'start' => $row['check_in'],
                'end' => $row['check_out'],
                'color' => $color
            ];
        }

        echo json_encode($events);
        exit;
    }
}

include "../../includes/header.php";
include "../../includes/businessowner-sidebar.php";
?>

<style>
    /* Calendar responsive layout */

.calendar-controls{
display:flex;
flex-wrap:wrap;
gap:12px;
}

.calendar-nav{
flex-wrap:wrap;
}

.calendar-tools{
flex-wrap:wrap;
justify-content:flex-end;
}

/* Remove fixed widths */
.calendar-month{
width:140px;
}

.calendar-year{
width:90px;
}

.calendar-date{
width:170px;
}

/* Tablet */
@media (max-width:992px){

.calendar-tools{
width:100%;
justify-content:flex-start;
}

.calendar-date{
width:150px;
}

}

/* Mobile */
@media (max-width:576px){

.calendar-controls{
flex-direction:column;
align-items:flex-start;
}

.calendar-tools{
width:100%;
}

.calendar-month{
width:120px;
}

.calendar-year{
width:80px;
}

.calendar-date{
width:100%;
}

.btn-group{
width:100%;
}

.btn-group .btn{
flex:1;
}

}
#calendar{
width:100%;
overflow-x:auto;
}

.fc{
font-size:14px;
}
</style>

<main class="app-main">

<!--begin::App Content Header-->
<div class="app-content-header">
    <div class="container-fluid">

        <div class="row">

            <div class="col-sm-6">
                <h3 class="mb-0">Booking Calendar</h3>
                <p class="mb-0 opacity-75">
                    Manage and monitor all reservations
                </p>
            </div>

            <div class="col-sm-6 text-sm-end">
                <!-- Optional buttons (Add Booking, Export, etc.) -->
            </div>

        </div>

    </div>
</div>
<!--end::App Content Header-->
<div class="app-content container-fluid">

    <!-- FILTER BAR -->
    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <div class="row g-3">

                <div class="col-md-3">
                    <input type="text" id="search" class="form-control" placeholder="Search reference">
                </div>

                <div class="col-md-2">
                    <select id="status" class="form-select">
                        <option value="">All Status</option>
                        <option value="pending">Pending</option>
                        <option value="confirmed">Confirmed</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                </div>

                <div class="col-md-2">
                    <select id="payment" class="form-select">
                        <option value="">All Payments</option>
                        <option value="paid">Paid</option>
                        <option value="unpaid">Unpaid</option>
                    </select>
                </div>

                <div class="col-md-2">
                    <button class="btn btn-primary w-100" id="applyFilters">
                        Apply Filters
                    </button>
                </div>

                <div class="col-md-2">
                    <button class="btn btn-outline-secondary w-100" id="resetFilters">
                        Reset
                    </button>
                </div>

            </div>
        </div>
    </div>

    <!-- CALENDAR -->
    <div class="card border-0 shadow-lg rounded-4 overflow-hidden">

        <div class="px-4 py-3 border-bottom bg-white">

<div class="calendar-controls d-flex align-items-center justify-content-between flex-wrap gap-3">

<!-- LEFT: Month Navigation -->
<div class="d-flex align-items-center gap-2 flex-wrap calendar-nav">

<button class="btn btn-sm btn-light border-0" id="prevMonth">
<i class="bi bi-chevron-left"></i>
</button>

<select id="monthSelect"
class="form-select form-select-sm border-0 bg-transparent fw-semibold calendar-month">
<option value="0">January</option>
<option value="1">February</option>
<option value="2">March</option>
<option value="3">April</option>
<option value="4">May</option>
<option value="5">June</option>
<option value="6">July</option>
<option value="7">August</option>
<option value="8">September</option>
<option value="9">October</option>
<option value="10">November</option>
<option value="11">December</option>
</select>

<select id="yearSelect"
class="form-select form-select-sm border-0 bg-transparent fw-semibold calendar-year">
</select>

<button class="btn btn-sm btn-light border-0" id="nextMonth">
<i class="bi bi-chevron-right"></i>
</button>

</div>


<!-- RIGHT: Tools -->
<div class="d-flex align-items-center gap-2 flex-wrap calendar-tools">

<input type="date"
id="datePicker"
class="form-control form-control-sm calendar-date">

<button class="btn btn-sm btn-outline-secondary rounded-pill px-3"
onclick="calendar.today()">
Today
</button>

<div class="btn-group shadow-sm rounded-pill overflow-hidden" role="group">
<button class="btn btn-sm btn-primary view-btn active-view"
data-view="dayGridMonth">Month</button>
<button class="btn btn-sm btn-light view-btn"
data-view="timeGridWeek">Week</button>
<button class="btn btn-sm btn-light view-btn"
data-view="timeGridDay">Day</button>
</div>

</div>

</div>

</div>

        <!-- Calendar Body -->
        <div class="card-body bg-white">
            <div id="calendar"></div>
        </div>
    </div>
</div>
</main>

<!-- FULLCALENDAR -->
<link href="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/index.global.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/index.global.min.js"></script>

<script>
    const calendarEl = document.getElementById('calendar');

    const calendar = new FullCalendar.Calendar(calendarEl, {
        initialView: 'dayGridMonth',
        height: 750,
        selectable: false,
        nowIndicator: true,
        headerToolbar: false,

        events: function (fetchInfo, successCallback) {

            fetch('', {
                method: 'POST',
                body: new URLSearchParams({
                    ajax: 'calendar',
                    search: document.getElementById('search').value,
                    status: document.getElementById('status').value,
                    payment: document.getElementById('payment').value
                })
            })
                .then(res => res.json())
                .then(data => successCallback(data));
        },

        eventClick: function (info) {

            fetch('', {
                method: 'POST',
                body: new URLSearchParams({
                    ajax: 'get',
                    id: info.event.id
                })
            })
                .then(res => res.json())
                .then(data => {
                    const b = data.booking;

                    Swal.fire({
                        title: "Booking " + b.booking_reference,
                        html: `
                    <p><strong>Customer:</strong> ${b.full_name ?? ''}</p>
                    <p><strong>Check In:</strong> ${b.check_in}</p>
                    <p><strong>Check Out:</strong> ${b.check_out}</p>
                    <p><strong>Status:</strong> ${b.booking_status}</p>
                    <p><strong>Total:</strong> ₦${b.total_amount}</p>
                `,
                        confirmButtonText: "Close"
                    });
                });
        }
    });

    calendar.render();

    /* ==========================
   VIEW SWITCH UX
========================== */

    document.querySelectorAll('.view-btn').forEach(btn => {

        btn.addEventListener('click', function () {

            const view = this.dataset.view;
            calendar.changeView(view);

            document.querySelectorAll('.view-btn').forEach(b => {
                b.classList.remove('btn-primary', 'active-view');
                b.classList.add('btn-light');
            });

            this.classList.remove('btn-light');
            this.classList.add('btn-primary', 'active-view');
        });

    });

    /* ===========================
   MONTH + YEAR SELECTOR
=========================== */

    const monthSelect = document.getElementById('monthSelect');
    const yearSelect = document.getElementById('yearSelect');

    /* Generate Year Options (Current -5 to +5 years) */
    const currentYear = new Date().getFullYear();
    for (let y = currentYear - 5; y <= currentYear + 5; y++) {
        let option = document.createElement('option');
        option.value = y;
        option.textContent = y;
        if (y === currentYear) option.selected = true;
        yearSelect.appendChild(option);
    }

    /* Set current month selected */
    monthSelect.value = new Date().getMonth();

    /* When Month or Year Changes */
    function updateCalendarDate() {
        const year = yearSelect.value;
        const month = monthSelect.value;

        const newDate = new Date(year, month, 1);
        calendar.gotoDate(newDate);
    }

    monthSelect.addEventListener('change', updateCalendarDate);
    yearSelect.addEventListener('change', updateCalendarDate);

    /* Sync dropdowns when navigating calendar manually */
    calendar.on('datesSet', function (info) {
        const viewDate = info.start;

        monthSelect.value = viewDate.getMonth();
        yearSelect.value = viewDate.getFullYear();
    });

    /* FILTER BUTTON */
    document.getElementById('applyFilters').addEventListener('click', function () {
        calendar.refetchEvents();
    });
    /* ==========================
   LEFT / RIGHT NAVIGATION
========================== */

    document.getElementById('prevMonth').addEventListener('click', function () {
        calendar.prev();
    });

    document.getElementById('nextMonth').addEventListener('click', function () {
        calendar.next();
    });

    /* ==========================
       DATE PICKER NAVIGATION
    ========================== */

    const datePicker = document.getElementById('datePicker');

    datePicker.addEventListener('change', function () {
        if (this.value) {
            calendar.gotoDate(this.value);
        }
    });

    /* Sync date picker when calendar changes */
    calendar.on('datesSet', function (info) {

        const viewDate = calendar.getDate();

        monthSelect.value = viewDate.getMonth();
        yearSelect.value = viewDate.getFullYear();

        // Format date for input (YYYY-MM-DD)
        const yyyy = viewDate.getFullYear();
        const mm = String(viewDate.getMonth() + 1).padStart(2, '0');
        const dd = String(viewDate.getDate()).padStart(2, '0');

        datePicker.value = `${yyyy}-${mm}-${dd}`;
    });

    document.getElementById('resetFilters').addEventListener('click', function () {
        document.getElementById('search').value = '';
        document.getElementById('status').value = '';
        document.getElementById('payment').value = '';
        calendar.refetchEvents();
    });
</script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<?php include "../../includes/footer.php"; ?>