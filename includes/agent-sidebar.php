<?php
$current_page = basename($_SERVER['PHP_SELF']);

function isActive(array $pages, $current_page)
{
    return in_array($current_page, $pages);
}

/* =========================
   STATE ADMIN PAGE GROUPS
========================= */

/* Overview */
$dashboardPages = ['dashboard.php'];

/* Services */
$servicePages = ['services.php'];

/* Business Owners */
$submissionsPages = ['submissions.php'];

/* Reports */
$reportPages = ['reports.php'];

/* Settings */
$profilePages = ['profile.php'];
?>

<aside class="app-sidebar bg-body-secondary shadow" data-bs-theme="dark">

    <div class="sidebar-brand">
        <a href="/admin/superadmin/dashboard.php" class="brand-link d-flex align-items-center">

            <img src="<?= htmlspecialchars($settings['logo_path'] ?? '/assets/logo.png') ?>" alt="Logo"
                style="height:40px; margin-right:10px;">

            <span class="brand-text fw-light">
                <?= htmlspecialchars($settings['business_name'] ?? $settings['site_name'] ?? 'System') ?>
                <br>
                <small style="font-size:12px;">
                    <?= htmlspecialchars($settings['business_tagline'] ?? '') ?>
                </small>
            </span>

        </a>
    </div>


    <!-- SIDEBAR -->
    <div class="sidebar-wrapper">
        <nav class="mt-2">
            <ul class="nav sidebar-menu flex-column" role="menu">

                <!-- OVERVIEW -->
                <li class="nav-item">
                    <a href="/admin/agent/dashboard.php"
                        class="nav-link <?= isActive($dashboardPages, $current_page) ? 'active' : '' ?>">
                        <i class="nav-icon bi bi-speedometer"></i>
                        <p>Overview</p>
                    </a>
                </li>

                <!-- SERVICES -->
                <li class="nav-item">
                    <a href="/admin/agent/services.php"
                        class="nav-link <?= isActive($servicePages, $current_page) ? 'active' : '' ?>">
                        <i class="nav-icon bi bi-building"></i>
                        <p>Hospitality Services</p>
                    </a>
                </li>

                <!-- submissions -->
                <li class="nav-item">
                    <a href="/admin/agent/submissions.php"
                        class="nav-link <?= isActive($submissionsPages, $current_page) ? 'active' : '' ?>">
                        <i class="nav-icon bi bi-briefcase"></i>
                        <p>Submissions</p>
                    </a>
                </li>


                <!-- REPORTS -->
                <li class="nav-item">
                    <a href="/admin/agent/reports.php"
                        class="nav-link <?= isActive($reportPages, $current_page) ? 'active' : '' ?>">
                        <i class="nav-icon bi bi-bar-chart"></i>
                        <p>Reports & Analytics</p>
                    </a>
                </li>
                
                <!-- Profile -->
                <li class="nav-item">
                    <a href="/admin/agent/profile.php"
                        class="nav-link <?= isActive($profilePages, $current_page) ? 'active' : '' ?>">
                        <i class="nav-icon bi bi-lock"></i>
                        <p>Profile Settings</p>
                    </a>
                </li>

                <!-- LOGOUT -->
                <li class="nav-item mt-4">
                    <a href="/logout.php" class="nav-link text-danger">
                        <i class="nav-icon bi bi-box-arrow-right"></i>
                        <p>Logout</p>
                    </a>
                </li>

            </ul>
        </nav>
    </div>
</aside>