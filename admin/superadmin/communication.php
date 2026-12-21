<?php
$page_title = "Communicate with Business Owners";

require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);

require_once "../../config/db.php";
require_once "../../admin/helpers/mailer.php";
require_once "../../config/sms.php";
require_once "../../config/placeholders.php";

/* =========================
   FETCH DATA
========================= */

$templates = $db->query("
    SELECT id, title, type, subject, content
    FROM notification_templates
    WHERE status = 1
")->fetchAll(PDO::FETCH_ASSOC);

$states = $db->query("
    SELECT id, name FROM states ORDER BY name
")->fetchAll(PDO::FETCH_ASSOC);

$owners = $db->query("
    SELECT 
        u.id,
        u.full_name,
        u.email,
        u.phone,
        MAX(sv.business_name) AS business_name,
        st.name AS state
    FROM users u
    LEFT JOIN services sv ON sv.owner_id = u.id
    LEFT JOIN states st ON st.id = u.state_id
    WHERE u.role = 4 AND u.status = 1
    GROUP BY u.id
    ORDER BY u.full_name
")->fetchAll(PDO::FETCH_ASSOC);


/* =========================
   SEND MESSAGE
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_message'])) {

    $templateId = (int) ($_POST['template_id'] ?? 0);
    $recipients = $_POST['recipients'] ?? [];
    $messageType = $_POST['message_type'] ?? null;

    $customSubject = trim($_POST['subject'] ?? '');
    $customBody = trim($_POST['message_body'] ?? '');

    if (!$templateId) {
        $_SESSION['error'] = "Please select a template.";
        header("Location: communication.php");
        exit;
    }

    if (empty($recipients)) {
        $_SESSION['error'] = "Please select at least one recipient.";
        header("Location: communication.php");
        exit;
    }

    /* =========================
       LOAD TEMPLATE
    ========================= */

    $tplStmt = $db->prepare("
        SELECT id,title,type,subject,content
        FROM notification_templates
        WHERE id = ?
    ");

    $tplStmt->execute([$templateId]);
    $template = $tplStmt->fetch(PDO::FETCH_ASSOC);

    if (!$template) {
        $_SESSION['error'] = "Template not found.";
        header("Location: communication.php");
        exit;
    }

    $type = $messageType ?: $template['type'];
    $subject = $customSubject ?: $template['subject'];
    $body = $customBody ?: $template['content'];

    /* =========================
       USER QUERY
    ========================= */

    $userStmt = $db->prepare("
        SELECT 
            u.id,
            u.full_name,
            u.email,
            u.phone,
            st.name AS state,
            MAX(s.business_name) AS business_name
        FROM users u
        LEFT JOIN services s ON s.owner_id = u.id
        LEFT JOIN states st ON st.id = u.state_id
        WHERE u.id = ?
        GROUP BY u.id
    ");

    $sent = 0;
    $failed = 0;

    foreach (array_unique($recipients) as $uid) {

        $userStmt->execute([$uid]);
        $user = $userStmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            $failed++;
            continue;
        }

        /* =========================
           PARSE PLACEHOLDERS
        ========================= */

        $message = parsePlaceholders($body, [

            'OWNER_NAME' => $user['full_name'] ?? '',
            'BUSINESS_NAME' => $user['business_name'] ?? '',
            'STATE' => $user['state'] ?? ''

        ]);

        $sendResult = false;

        /* =========================
           SEND EMAIL
        ========================= */

        if ($type === 'email' && !empty($user['email'])) {

            $sendResult = sendEmail(
                $user['email'],
                $subject,
                $message,
                $templateId
            );

        }

        /* =========================
           SEND SMS
        ========================= */ elseif ($type === 'sms' && !empty($user['phone'])) {

            $sendResult = sendSMS(
                $user['phone'],
                $message,
                $templateId
            );

        }

        if ($sendResult) {

            $sent++;

            $log = $db->prepare("
        INSERT INTO notification_logs
        (user_id, template_id, state_id, lga_id, role_id, channel, message, status, created_at)
        VALUES (?,?,?,?,?,?,?, 'sent', NOW())
    ");

            $log->execute([
                $user['id'],
                $templateId,
                $user['state_id'] ?? null,
                $user['lga_id'] ?? null,
                $user['role_id'] ?? 4,
                $type,
                $message
            ]);

        } else {

            $failed++;

            $log = $db->prepare("
        INSERT INTO notification_logs
        (user_id, template_id, state_id, lga_id, role_id, channel, message, status, created_at)
        VALUES (?,?,?,?,?,?,?, 'failed', NOW())
    ");

            $log->execute([
                $user['id'],
                $templateId,
                $user['state_id'] ?? null,
                $user['lga_id'] ?? null,
                $user['role_id'] ?? 4,
                $type,
                $message
            ]);

        }

    }

    $_SESSION['success'] = "$sent message(s) sent successfully. $failed failed.";

    header("Location: communication.php");
    exit;

}

include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";
?>

<style>
    .recipient-chip {
        display: inline-block;
        margin: 2px;
        padding: 5px 10px;
        background-color: #e9ecef;
        border-radius: 20px;
        font-size: 0.9rem;
    }

    .recipient-chip span {
        margin-left: 8px;
        cursor: pointer;
        color: red;
        font-weight: bold;
    }

    .pagination {
        margin: 0;
    }
</style>

<main class="app-main">

<!--begin::App Content Header-->
<div class="app-content-header">
  <div class="container-fluid">

    <div class="row">
      <div class="col-sm-6">
        <h3 class="mb-0">Communicate with Business Owners</h3>
        <p class="mb-0 opacity-75">
          Send announcements and notifications to business owners
        </p>
      </div>

      <div class="col-sm-6 text-sm-end">
        <!-- optional actions if needed later -->
      </div>
    </div>

  </div>
</div>
<!--end::App Content Header-->

<div class="app-content">
<div class="container-fluid">

<form method="POST" id="messageForm">


<!-- ================= TYPEAHEAD ================= -->
<div class="mb-4">
<label for="recipientSearch" class="form-label fw-semibold">
Select Individual Recipients
</label>

<input type="text"
id="recipientSearch"
class="form-control"
placeholder="Type to search business owners..." />

<div id="recipientSuggestions"
class="list-group position-absolute w-50"></div>

<div id="selectedRecipients" class="mt-2"></div>
</div>


<!-- ================= BULK ================= -->
<div class="card shadow-sm mb-4">

<div class="card-header bg-primary text-white fw-semibold">
Bulk Selection via Filters
</div>

<div class="card-body">

<!-- Filters -->
<div class="row g-3 mb-3">

<div class="col-md-3">
<input type="text"
class="form-control"
id="filterName"
placeholder="Owner Name" />
</div>

<div class="col-md-3">
<input type="text"
class="form-control"
id="filterBusiness"
placeholder="Business Name" />
</div>

<div class="col-md-3">
<select class="form-select" id="filterState">
<option value="">All States</option>

<?php foreach ($states as $s): ?>
<option value="<?= htmlspecialchars($s['name']) ?>">
<?= htmlspecialchars($s['name']) ?>
</option>
<?php endforeach; ?>

</select>
</div>

<div class="col-md-3">
<button type="button"
class="btn btn-secondary w-100"
onclick="applyFilters()">
Apply Filters
</button>
</div>

</div>


<!-- Owners Table -->
<div class="table-wrapper">
<div class="table-responsive">

<table class="table table-striped align-middle" id="ownersTable" data-no-tools>

<thead class="table-primary">
<tr>
<th><input type="checkbox" id="selectAll" /></th>
<th>Owner Name</th>
<th>Business Name</th>
<th>State</th>
</tr>
</thead>

<tbody></tbody>

</table>

</div>
</div>


<!-- Pagination -->
<nav id="pagination"></nav>

</div>
</div>


<!-- ================= MESSAGE ================= -->
<div class="card shadow-sm">

<div class="card-header bg-info text-white fw-semibold">
Compose Message
</div>

<div class="card-body">

<div class="mb-3">
<label class="fw-semibold">Template</label>

<select name="template_id" class="form-select" required>

<?php foreach ($templates as $t): ?>
<option value="<?= $t['id'] ?>">
<?= htmlspecialchars($t['title']) ?>
(<?= strtoupper($t['type']) ?>)
</option>
<?php endforeach; ?>

</select>
</div>


<div class="mb-3">
<label class="fw-semibold">Message Type</label>

<select name="message_type" class="form-select">
<option value="">From Template</option>
<option value="email">Email</option>
<option value="sms">SMS</option>
</select>
</div>


<div class="mb-3">
<label class="fw-semibold">Subject (Email)</label>
<input type="text"
name="subject"
class="form-control">
</div>


<div class="mb-3">
<label class="fw-semibold">Message Body</label>

<textarea name="message_body"
class="form-control"
rows="5"></textarea>
</div>


<button type="submit"
name="send_message"
class="btn btn-success">

Send Message

</button>

</div>
</div>


</form>

</div>
</div>

</main>
<script>

    const owners = (<?= json_encode($owners, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)
        .map(o => ({ ...o, id: Number(o.id) }));

    let filtered = [...owners];
    let page = 1;
    const perPage = 10;

    /* ===============================
       SELECTED RECIPIENTS
    ================================ */

    const selected = new Map();

    /* ===============================
       TYPEAHEAD SEARCH
    ================================ */

    recipientSearch.addEventListener("input", () => {

        const q = recipientSearch.value.toLowerCase().trim();
        recipientSuggestions.innerHTML = "";

        if (!q) return;

        owners
            .filter(o =>
                o.full_name.toLowerCase().includes(q) ||
                (o.business_name || "").toLowerCase().includes(q)
            )
            .slice(0, 5)
            .forEach(o => {

                const btn = document.createElement("button");
                btn.type = "button";
                btn.className = "list-group-item list-group-item-action";
                btn.textContent = `${o.full_name} (${o.business_name || ""})`;

                btn.onclick = () => addRecipient(o);

                recipientSuggestions.appendChild(btn);

            });

    });

    /* ===============================
       ADD RECIPIENT
    ================================ */

    function addRecipient(owner) {

        if (selected.has(owner.id)) return;

        selected.set(owner.id, owner);

        renderSelected();

        recipientSuggestions.innerHTML = "";
        recipientSearch.value = "";

    }

    /* ===============================
       REMOVE RECIPIENT
    ================================ */

    function removeRecipient(id) {

        selected.delete(id);

        document.querySelectorAll(".cb").forEach(cb => {
            if (parseInt(cb.value) === id) {
                cb.checked = false;
            }
        });

        renderSelected();

    }

    /* ===============================
       RENDER SELECTED LIST
    ================================ */

    const esc = TableTools.escapeHtml;

    function renderSelected() {

        selectedRecipients.innerHTML = [...selected.values()].map(o => `
        <span class="badge bg-primary me-2">
            ${esc(o.full_name)}
            <input type="hidden" name="recipients[]" value="${Number(o.id)}">
            <span style="cursor:pointer;margin-left:6px;"
                  onclick="removeRecipient(${Number(o.id)})">×</span>
        </span>`).join("");

    }

    /* ===============================
       SORTING (click a column header)
    ================================ */

    const sortKeys = { 1: "full_name", 2: "business_name", 3: "state" };
    let sortKey = null;
    let sortAsc = true;

    ownersTable.querySelectorAll("thead th").forEach((th, index) => {
        if (!sortKeys[index]) return;
        th.style.cursor = "pointer";
        th.title = "Sort";
        th.addEventListener("click", () => {
            sortAsc = sortKey === sortKeys[index] ? !sortAsc : true;
            sortKey = sortKeys[index];
            ownersTable.querySelectorAll("thead th").forEach(h => h.removeAttribute("aria-sort"));
            th.setAttribute("aria-sort", sortAsc ? "ascending" : "descending");
            sortRows();
            page = 1;
            renderTable();
        });
    });

    function sortRows() {
        if (!sortKey) return;
        filtered.sort((a, b) => {
            const result = String(a[sortKey] || "").localeCompare(String(b[sortKey] || ""), undefined, { sensitivity: "base" });
            return sortAsc ? result : -result;
        });
    }

    /* ===============================
       RENDER OWNERS TABLE
    ================================ */

    function renderTable() {

        const tbody = ownersTable.querySelector("tbody");
        const start = (page - 1) * perPage;
        const rows = filtered.slice(start, start + perPage);

        tbody.innerHTML = rows.length
            ? rows.map(o => `
        <tr>
            <td>
                <input type="checkbox" class="cb" value="${Number(o.id)}" ${selected.has(Number(o.id)) ? "checked" : ""}>
            </td>
            <td>${esc(o.full_name || "")}</td>
            <td>${esc(o.business_name || "")}</td>
            <td>${esc(o.state || "")}</td>
        </tr>`).join("")
            : `<tr><td colspan="4" class="text-center text-muted py-4">No business owners match these filters.</td></tr>`;

        selectAll.checked = rows.length > 0 && rows.every(o => selected.has(Number(o.id)));

        TableTools.renderPager(pagination, page, perPage, filtered.length, (p) => {
            page = p;
            renderTable();
        });

    }

    /* ===============================
       FILTERS (apply as you type)
    ================================ */

    function applyFilters() {

        const name = filterName.value.toLowerCase().trim();
        const business = filterBusiness.value.toLowerCase().trim();
        const state = filterState.value;

        filtered = owners.filter(o =>
            (!name || (o.full_name || "").toLowerCase().includes(name)) &&
            (!business || (o.business_name || "").toLowerCase().includes(business)) &&
            (!state || o.state === state)
        );

        sortRows();
        page = 1;

        renderTable();

    }

    filterName.addEventListener("input", applyFilters);
    filterBusiness.addEventListener("input", applyFilters);
    filterState.addEventListener("change", applyFilters);

    /* ===============================
       CHECKBOX SELECTION
    ================================ */

    document.addEventListener("change", (e) => {

        if (e.target.classList.contains("cb")) {

            const id = parseInt(e.target.value);
            const owner = owners.find(o => Number(o.id) === id);

            if (e.target.checked) {

                selected.set(id, owner);

            } else {

                selected.delete(id);

            }

            renderSelected();

        }

    });

    /* ===============================
       SELECT ALL
    ================================ */

    selectAll.addEventListener("change", () => {

        document.querySelectorAll(".cb").forEach(cb => {

            cb.checked = selectAll.checked;

            const id = parseInt(cb.value);
            const owner = owners.find(o => Number(o.id) === id);

            if (cb.checked) {
                selected.set(id, owner);
            } else {
                selected.delete(id);
            }

        });

        renderSelected();

    });

    /* ===============================
       FORM VALIDATION
    ================================ */

    document.getElementById("messageForm").addEventListener("submit", (e) => {

        if (selected.size === 0) {

            e.preventDefault();

            alert("Please select at least one business owner.");

            return false;

        }

    });

    /* ===============================
       INIT
    ================================ */

    renderTable();

</script>

<?php include "../../includes/footer.php"; ?>