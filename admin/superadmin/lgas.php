<?php
$page_title = "LGAs by State";

require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";

/* ===============================
   STATS
================================ */
$totalStates = $db->query("SELECT COUNT(*) FROM states")->fetchColumn();
$activeStates = $db->query("SELECT COUNT(*) FROM states WHERE status=1")->fetchColumn();
$totalLGAs = $db->query("SELECT COUNT(*) FROM lgas")->fetchColumn();
$totalUsers = $db->query("SELECT COUNT(*) FROM users")->fetchColumn();

/* ===============================
   FETCH STATES (FOR GRID)
================================ */
$states = $db->query("
    SELECT 
        s.id,
        s.name,
        s.status,
        (SELECT COUNT(*) FROM lgas WHERE state_id = s.id) AS lga_count,
        (SELECT COUNT(*) FROM users WHERE state_id = s.id) AS users_count,
        (SELECT COUNT(*) FROM users WHERE state_id = s.id AND role = 3) AS agents_count,
        (SELECT full_name FROM users WHERE state_id = s.id AND role = 2 LIMIT 1) AS admin_name
    FROM states s
    ORDER BY s.name ASC
")->fetchAll(PDO::FETCH_ASSOC);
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

    .state-card {
        transition: all 0.3s ease;
        border: 2px solid transparent;
        height: 100%;
    }

    .state-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
        border-color: var(--primary-color);
    }

    .state-card .card-body {
        display: flex;
        flex-direction: column;
        justify-content: space-between;
    }

    .badge-status {
        padding: 6px 12px;
        border-radius: 20px;
        font-size: 0.875rem;
        font-weight: 500;
    }

    .badge-active {
        background-color: rgba(40, 167, 69, 0.1);
        color: #28a745;
    }

    .badge-inactive {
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

    .state-lga-count {
        font-size: 0.9rem;
        color: var(--secondary-color);
    }

    .state-admin {
        font-size: 0.85rem;
        color: var(--secondary-color);
    }

    .state-users {
        font-size: 0.85rem;
        color: var(--secondary-color);
    }
</style>

<main class="app-main">
    <div class="container py-5">

       <!--begin::App Content Header-->
<div class="app-content-header">
<div class="container-fluid">

<div class="row">

<div class="col-sm-6">
<h3 class="mb-0">Local Governments by State</h3>
<p class="mb-0 opacity-75">Select a state to view its LGAs</p>
</div>

<div class="col-sm-6 text-sm-end">

<a href="lgas-export-all.php" class="btn btn-success">
<i class="bi bi-file-earmark-excel me-1"></i>
Export All LGAs
</a>

</div>

</div>

</div>
</div>
<!--end::App Content Header-->

        <!-- STATS -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="stats-card">
                    <div class="stats-icon text-primary"><i class="bi bi-map"></i></div>
                    <div class="stats-value"><?= $totalStates ?></div>
                    <div class="stats-label">Total States</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-card">
                    <div class="stats-icon text-success"><i class="bi bi-check-circle"></i></div>
                    <div class="stats-value"><?= $activeStates ?></div>
                    <div class="stats-label">Active States</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-card">
                    <div class="stats-icon text-warning"><i class="bi bi-building"></i></div>
                    <div class="stats-value"><?= $totalLGAs ?></div>
                    <div class="stats-label">Total LGAs</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stats-card">
                    <div class="stats-icon text-info"><i class="bi bi-people"></i></div>
                    <div class="stats-value"><?= number_format($totalUsers) ?></div>
                    <div class="stats-label">Total Users</div>
                </div>
            </div>
        </div>

        <!-- Filters and Search -->
        <div class="row mb-4">
            <div class="col-md-6">
                <div class="search-box">
                    <i class="bi bi-search"></i>
                    <input type="text" class="form-control" id="searchInput" placeholder="Search states...">
                </div>
            </div>
            <div class="col-md-6 text-md-end">
                <div class="btn-group">
                    <button class="btn btn-outline-secondary" id="filterBtn" data-bs-toggle="dropdown">
                        <i class="bi bi-funnel me-2"></i> Filter
                    </button>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item filter-option" href="#" data-filter="all">All States</a></li>
                        <li><a class="dropdown-item filter-option" href="#" data-filter="active">Active Only</a></li>
                        <li><a class="dropdown-item filter-option" href="#" data-filter="inactive">Inactive Only</a>
                        </li>
                        <li>
                            <hr class="dropdown-divider">
                        </li>
                        <li><a class="dropdown-item filter-option" href="#" data-filter="assigned">Assigned Admins</a>
                        </li>
                        <li><a class="dropdown-item filter-option" href="#" data-filter="unassigned">Unassigned
                                Admins</a></li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- STATES GRID -->
        <div class="row g-4" id="statesGrid">
            <?php foreach ($states as $s): ?>
                <div class="col-md-4 state-item" data-name="<?= strtolower($s['name']) ?>" data-status="<?= $s['status'] ?>"
                    data-admin="<?= $s['admin_name'] ? 'assigned' : 'unassigned' ?>">

                    <div class="card state-card h-100 shadow-sm">
                        <div class="card-body d-flex flex-column">
                            <div class="d-flex justify-content-between mb-3">
                                <h5><?= htmlspecialchars($s['name']) ?></h5>
                                <span class="badge-status <?= $s['status'] ? 'badge-active' : 'badge-inactive' ?>">
                                    <?= $s['status'] ? 'Active' : 'Inactive' ?>
                                </span>
                            </div>

                            <div class="text-muted mb-2">
                                <i class="bi bi-building"></i> <?= $s['lga_count'] ?> LGAs
                            </div>

                            <div class="text-muted mb-2">
                                <i class="bi bi-person-badge"></i>
                                <?= $s['admin_name'] ?: '<span class="text-muted">No admin assigned</span>' ?>
                            </div>

                            <div class="text-muted mb-3">
                                <i class="bi bi-people"></i>
                                <?= number_format($s['users_count']) ?> users
                            </div>

                            <div class="mt-auto flex-row d-flex gap-2">
                                <a href="dynamic-lgas.php?state=<?= $s['id'] ?>" class="btn btn-primary w-50 mb-2">
                                    View LGAs <i class="bi bi-box-arrow-up-right"></i>
                                </a>

                                <a href="lgas-export.php?state=<?= $s['id'] ?>" class="btn btn-success w-50 mb-2">
                                    <i class="bi bi-file-earmark-excel"></i> Export LGAs
                                </a>
                            </div>

                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="d-flex justify-content-center mt-5">
            <nav>
                <ul class="pagination pagination-sm mb-0" id="pagination">
                    <!-- Pagination will be generated by JavaScript -->
                </ul>
            </nav>
        </div>

        <!-- EMPTY -->
        <div class="empty-state d-none" id="emptyState">
            <i class="bi bi-map"></i>
            <h4>No States Found</h4>
        </div>

    </div>
</main>

<script>
    const searchInput = document.getElementById("searchInput");
    const filterOptions = document.querySelectorAll(".filter-option");
    const items = Array.from(document.querySelectorAll(".state-item"));
    const empty = document.getElementById("emptyState");
    const pagination = document.getElementById("pagination");

    let activeFilter = "all";
    let currentPage = 1;
    const perPage = 6;

    /* ===============================
       APPLY FILTERS
    ================================ */
    function getFilteredItems() {
        const keyword = searchInput.value.toLowerCase();

        return items.filter(item => {
            const name = item.dataset.name;
            const status = item.dataset.status === "1" ? "active" : "inactive";
            const admin = item.dataset.admin;

            if (keyword && !name.includes(keyword)) return false;
            if (activeFilter === "active" && status !== "active") return false;
            if (activeFilter === "inactive" && status !== "inactive") return false;
            if (activeFilter === "assigned" && admin !== "assigned") return false;
            if (activeFilter === "unassigned" && admin !== "unassigned") return false;

            return true;
        });
    }

    /* ===============================
       RENDER PAGE
    ================================ */
    function render() {
        const filtered = getFilteredItems();
        const totalPages = Math.ceil(filtered.length / perPage);

        items.forEach(i => i.style.display = "none");

        const start = (currentPage - 1) * perPage;
        const pageItems = filtered.slice(start, start + perPage);

        pageItems.forEach(i => i.style.display = "");

        empty.classList.toggle("d-none", filtered.length > 0);

        renderPagination(totalPages);
    }

    /* ===============================
       PAGINATION
    ================================ */
    function renderPagination(totalPages) {
        pagination.innerHTML = "";

        if (totalPages <= 1) return;

        for (let i = 1; i <= totalPages; i++) {
            const li = document.createElement("li");
            li.className = `page-item ${i === currentPage ? "active" : ""}`;

            li.innerHTML = `<a class="page-link" href="#">${i}</a>`;
            li.onclick = e => {
                e.preventDefault();
                currentPage = i;
                render();
            };

            pagination.appendChild(li);
        }
    }

    /* ===============================
       EVENTS
    ================================ */
    searchInput.addEventListener("input", () => {
        currentPage = 1;
        render();
    });

    filterOptions.forEach(opt => {
        opt.addEventListener("click", e => {
            e.preventDefault();
            activeFilter = opt.dataset.filter;
            currentPage = 1;

            document.getElementById("filterBtn").innerHTML =
                `<i class="bi bi-funnel me-2"></i> ${opt.textContent}`;

            render();
        });
    });

    /* INIT */
    render();
</script>


<?php include "../../includes/footer.php"; ?>