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

/* Agents */
$agentPages = ['agents.php'];

/* Business Owners */
$businessPages = ['business-owners.php'];

/* Services */
$servicePages = ['services.php'];

/* Certificate */
$certificatePages = ['certificate.php'];

/* Payments & Commissions */
$paymentPages = ['payments.php'];

/* Communication */
$communicationPages = ['communication.php'];


/* Reports */
$reportPages = ['reports.php'];

$settingsPages = ['account-settings.php'];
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
                    <a href="/admin/stateadmin/dashboard.php"
                        class="nav-link <?= isActive($dashboardPages, $current_page) ? 'active' : '' ?>">
                        <i class="nav-icon bi bi-speedometer"></i>
                        <p>Overview</p>
                    </a>
                </li>

                <!-- AGENTS -->
                <li class="nav-item">
                    <a href="/admin/stateadmin/agents.php"
                        class="nav-link <?= isActive($agentPages, $current_page) ? 'active' : '' ?>">
                        <i class="nav-icon bi bi-person-badge"></i>
                        <p>Agents</p>
                    </a>
                </li>

                <!-- SERVICES -->
                <li class="nav-item">
                    <a href="/admin/stateadmin/services.php"
                        class="nav-link <?= isActive($servicePages, $current_page) ? 'active' : '' ?>">
                        <i class="nav-icon bi bi-building"></i>
                        <p>Hospitality Services</p>
                    </a>
                </li>

                <!-- Certificate  -->
                <li class="nav-item">
                    <a href="/admin/stateadmin/certificate.php"
                        class="nav-link <?= isActive($certificatePages, $current_page) ? 'active' : '' ?>">
                        <i class="nav-icon bi bi-pencil"></i>
                        <p>Certificate</p>
                    </a>
                </li>

                <!-- BUSINESS OWNERS -->
                <li class="nav-item">
                    <a href="/admin/stateadmin/business-owners.php"
                        class="nav-link <?= isActive($businessPages, $current_page) ? 'active' : '' ?>">
                        <i class="nav-icon bi bi-briefcase"></i>
                        <p>Business Owners</p>
                    </a>
                </li>


                <!-- PAYMENTS -->
                <li class="nav-item">
                    <a href="/admin/stateadmin/payments.php"
                        class="nav-link <?= isActive($paymentPages, $current_page) ? 'active' : '' ?>">
                        <i class="nav-icon bi bi-credit-card"></i>
                        <p>Bookings & Payments</p>
                    </a>
                </li>

                <!-- COMMUNICATION -->
                <li class="nav-item">
                    <a href="/admin/stateadmin/communication.php"
                        class="nav-link <?= isActive($communicationPages, $current_page) ? 'active' : '' ?>">
                        <i class="nav-icon bi bi-envelope"></i>
                        <p>Send SMS & Email</p>
                    </a>
                </li>

                <!-- REPORTS -->
                <li class="nav-item">
                    <a href="/admin/stateadmin/reports.php"
                        class="nav-link <?= isActive($reportPages, $current_page) ? 'active' : '' ?>">
                        <i class="nav-icon bi bi-bar-chart"></i>
                        <p>Reports & Analytics</p>
                    </a>
                </li>
                
                 <!-- SETTINGS -->
                <li class="nav-item">
                    <a href="/admin/stateadmin/account-settings.php"
                        class="nav-link <?= isActive($settingsPages, $current_page) ? 'active' : '' ?>">
                        <i class="nav-icon bi bi-lock"></i>
                        <p>Account Settings</p>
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