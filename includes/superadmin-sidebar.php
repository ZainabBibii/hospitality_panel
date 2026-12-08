<?php
$current_page = basename($_SERVER['PHP_SELF']);

function isActive(array $pages, $current_page)
{
    return in_array($current_page, $pages);
}

/* PAGE GROUPS */

/* User Management */
$userPages = ['roles.php', 'agents.php'];

/* State Management */
$statePages = ['states.php', 'lgas.php'];

/* Business Owners */
$businessPages = [
    'business-owners.php',
    'approval-workflow.php',
    'commission-workflow.php',
    'commission-settings.php',
    'communication.php'
];

/* Hospitality Services */
$hospitalityPages = [
    'all-services.php',
    'service-categories.php',
    'facilities.php',
];

/* Rating & Classification */
$ratingPages = [
    'rating-rules.php',
    'questionnaires.php',
    'override-rating.php',
    'rating-history.php'
];

/* Application & Charges */
$applicationPages = [
    'service-charges.php',
    'payment-settings.php'
];

/* System Settings */
$systemPages = [
    'account-settings.php',
    'login-settings.php',
    'notification-settings.php',
    'api-configuration.php',
    'app-settings.php',
    'policy-page.php',
    'edric_api.php',
    'abssin-settings.php',
    'partner-logos.php'
];

/* State Admins */
$stateAdminPages = [
    'dashboard.php',
    'agents.php',
    'payments.php',
    'business-owners.php',
    'communication.php',
    'services.php',
    'reports.php'
];

/* Single Pages */
$singlePages = [
    'services-payments.php',
    'reports.php',
    'notifications.php',
];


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
                    <a href="/admin/superadmin/dashboard.php"
                        class="nav-link <?= $current_page === 'dashboard.php' ? 'active' : '' ?>">
                        <i class="nav-icon bi bi-speedometer"></i>
                        <p>Overview</p>
                    </a>
                </li>

                <!-- USER MANAGEMENT -->
                <li class="nav-item has-treeview <?= isActive($userPages, $current_page) ? 'menu-open' : '' ?>">
                    <a href="#" class="nav-link <?= isActive($userPages, $current_page) ? 'active' : '' ?>">
                        <i class="nav-icon bi bi-people-fill"></i>
                        <p>User Management <i class="nav-arrow bi bi-chevron-right"></i></p>
                    </a>
                    <ul class="nav nav-treeview"
                        style="<?= isActive($userPages, $current_page) ? 'display:block;' : '' ?>">
                        <li class="nav-item">
                            <a href="/admin/superadmin/roles.php"
                                class="nav-link <?= $current_page === 'roles.php' ? 'active' : '' ?>">
                                <i class="bi bi-person-gear nav-icon"></i> Role Management
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/admin/superadmin/agents.php"
                                class="nav-link <?= $current_page === 'agents.php' ? 'active' : '' ?>">
                                <i class="bi bi-person-badge nav-icon"></i> Users
                            </a>
                        </li>
                    </ul>
                </li>

                <!-- STATE MANAGEMENT -->
                <li class="nav-item has-treeview <?= isActive($statePages, $current_page) ? 'menu-open' : '' ?>">
                    <a href="#" class="nav-link <?= isActive($statePages, $current_page) ? 'active' : '' ?>">
                        <i class="nav-icon bi bi-geo-alt"></i>
                        <p>State Management <i class="nav-arrow bi bi-chevron-right"></i></p>
                    </a>
                    <ul class="nav nav-treeview"
                        style="<?= isActive($statePages, $current_page) ? 'display:block;' : '' ?>">
                        <li class="nav-item">
                            <a href="/admin/superadmin/states.php"
                                class="nav-link <?= $current_page === 'states.php' ? 'active' : '' ?>">
                                <i class="bi bi-map nav-icon"></i> States
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/admin/superadmin/lgas.php"
                                class="nav-link <?= $current_page === 'lgas.php' ? 'active' : '' ?>">
                                <i class="bi bi-buildings nav-icon"></i> LGAs
                            </a>
                        </li>
                    </ul>
                </li>

                <!-- BUSINESS OWNER MANAGEMENT -->
                <li class="nav-item has-treeview <?= isActive($businessPages, $current_page) ? 'menu-open' : '' ?>">
                    <a href="#" class="nav-link <?= isActive($businessPages, $current_page) ? 'active' : '' ?>">
                        <i class="nav-icon bi bi-briefcase"></i>
                        <p>Business Owner Management <i class="nav-arrow bi bi-chevron-right"></i></p>
                    </a>
                    <ul class="nav nav-treeview"
                        style="<?= isActive($businessPages, $current_page) ? 'display:block;' : '' ?>">
                        <li class="nav-item"><a href="/admin/superadmin/business-owners.php"
                                class="nav-link <?= $current_page === 'business-owners.php' ? 'active' : '' ?>"><i
                                    class="bi bi-people nav-icon"></i> All Business Owners</a></li>
                        <li class="nav-item"><a href="/admin/superadmin/approval-workflow.php"
                                class="nav-link <?= $current_page === 'approval-workflow.php' ? 'active' : '' ?>"><i
                                    class="bi bi-check2-circle nav-icon"></i> Workflow Approval</a></li>
                        <li class="nav-item"><a href="/admin/superadmin/commission-settings.php"
                                class="nav-link <?= $current_page === 'commission-settings.php' ? 'active' : '' ?>"><i
                                    class="bi bi-cash-coin nav-icon"></i> Commission Settings</a></li>
                        <li class="nav-item"><a href="/admin/superadmin/commission-workflow.php"
                                class="nav-link <?= $current_page === 'commission-workflow.php' ? 'active' : '' ?>"><i
                                    class="bi bi-graph-up nav-icon"></i> Commission Reports</a></li>
                        <li class="nav-item"><a href="/admin/superadmin/communication.php"
                                class="nav-link <?= $current_page === 'communication.php' ? 'active' : '' ?>"><i
                                    class="bi bi-chat-dots nav-icon"></i> Communication</a></li>
                    </ul>
                </li>

                <!-- RATING & CLASSIFICATION -->
                <li class="nav-item has-treeview <?= isActive($ratingPages, $current_page) ? 'menu-open' : '' ?>">
                    <a href="#" class="nav-link <?= isActive($ratingPages, $current_page) ? 'active' : '' ?>">
                        <i class="nav-icon bi bi-star"></i>
                        <p>Rating & Classification <i class="nav-arrow bi bi-chevron-right"></i></p>
                    </a>
                    <ul class="nav nav-treeview"
                        style="<?= isActive($ratingPages, $current_page) ? 'display:block;' : '' ?>">
                        <li class="nav-item"><a href="/admin/superadmin/rating-rules.php"
                                class="nav-link <?= $current_page === 'rating-rules.php' ? 'active' : '' ?>"><i
                                    class="bi bi-stars nav-icon"></i> Manage Rating Plans</a></li>
                        <li class="nav-item"><a href="/admin/superadmin/questionnaires.php"
                                class="nav-link <?= $current_page === 'questionnaires.php' ? 'active' : '' ?>"><i
                                    class="bi bi-clipboard-check nav-icon"></i> Questionnaires</a></li>
                                    <li class="nav-item"><a href="/admin/superadmin/dynamic-fields.php.php"
                                class="nav-link <?= $current_page === 'dynamic-fields.php.php' ? 'active' : '' ?>"><i
                                    class="bi bi-clock-history nav-icon"></i> Dynamic Fields</a></li>
                        <li class="nav-item"><a href="/admin/superadmin/override-rating.php"
                                class="nav-link <?= $current_page === 'override-rating.php' ? 'active' : '' ?>"><i
                                    class="bi bi-pencil-square nav-icon"></i> Override Ratings</a></li>
                        <li class="nav-item"><a href="/admin/superadmin/rating-history.php"
                                class="nav-link <?= $current_page === 'rating-history.php' ? 'active' : '' ?>"><i
                                    class="bi bi-clock-history nav-icon"></i> Rating History</a></li>
                    </ul>
                </li>

                <!-- APPLICATION & CHARGES -->
                <li class="nav-item has-treeview <?= isActive($applicationPages, $current_page) ? 'menu-open' : '' ?>">
                    <a href="#" class="nav-link <?= isActive($applicationPages, $current_page) ? 'active' : '' ?>">
                        <i class="nav-icon bi bi-currency-dollar"></i>
                        <p>Application & Charges <i class="nav-arrow bi bi-chevron-right"></i></p>
                    </a>
                    <ul class="nav nav-treeview"
                        style="<?= isActive($applicationPages, $current_page) ? 'display:block;' : '' ?>">
                        <li class="nav-item"><a href="/admin/superadmin/service-charges.php"
                                class="nav-link <?= $current_page === 'service-charges.php' ? 'active' : '' ?>"><i
                                    class="bi bi-cash-coin nav-icon"></i> Service Charges</a></li>
                        <li class="nav-item"><a href="/admin/superadmin/payment-settings.php"
                                class="nav-link <?= $current_page === 'payment-settings.php' ? 'active' : '' ?>"><i
                                    class="bi bi-wallet2 nav-icon"></i> Payment Settings</a></li>
                    </ul>
                </li>

                <!-- SINGLE LINKS -->
                <li class="nav-item"><a href="/admin/superadmin/services-payments.php"
                        class="nav-link <?= $current_page === 'services-payments.php' ? 'active' : '' ?>"><i
                            class="nav-icon bi bi-credit-card-2-front"></i>
                        <p>Services & Payments</p>
                    </a></li>
                <li class="nav-item"><a href="/admin/superadmin/reports.php"
                        class="nav-link <?= $current_page === 'reports.php' ? 'active' : '' ?>"><i
                            class="nav-icon bi bi-bar-chart-line"></i>
                        <p>Reports & Analytics</p>
                    </a></li>
                <li class="nav-item"><a href="/admin/superadmin/notifications.php"
                        class="nav-link <?= $current_page === 'notifications.php' ? 'active' : '' ?>"><i
                            class="nav-icon bi bi-bell"></i>
                        <p>Notifications</p>
                    </a></li>

                <!-- SYSTEM SETTINGS -->
                <li class="nav-item has-treeview <?= isActive($systemPages, $current_page) ? 'menu-open' : '' ?>">
                    <a href="#" class="nav-link <?= isActive($systemPages, $current_page) ? 'active' : '' ?>">
                        <i class="nav-icon bi bi-gear"></i>
                        <p>
                            System Settings
                            <i class="nav-arrow bi bi-chevron-right"></i>
                        </p>
                    </a>

                    <ul class="nav nav-treeview"
                        style="<?= isActive($systemPages, $current_page) ? 'display:block;' : '' ?>">

                        <li class="nav-item">
                            <a href="/admin/superadmin/account-settings.php"
                                class="nav-link <?= $current_page === 'account-settings.php' ? 'active' : '' ?>">
                                <i class="nav-icon bi bi-person-circle"></i>
                                <p>Business Settings</p>
                            </a>
                        </li>
                        
                         <li class="nav-item">
                            <a href="/admin/superadmin/login-settings.php"
                                class="nav-link <?= $current_page === 'login-settings.php' ? 'active' : '' ?>">
                                <i class="nav-icon bi bi-lock"></i>
                                <p>Splash Screen Settings</p>
                            </a>
                        </li>
                        
                        <li class="nav-item">
                            <a href="/admin/superadmin/notifications-settings.php"
                                class="nav-link <?= $current_page === 'notifications-settings.php' ? 'active' : '' ?>">
                                <i class="nav-icon bi bi-bell"></i>
                                <p>Notification Settings</p>
                            </a>
                        </li>

                        <li class="nav-item">
                            <a href="/admin/superadmin/api-configuration.php"
                                class="nav-link <?= $current_page === 'api-configuration.php' ? 'active' : '' ?>">
                                <i class="nav-icon bi bi-plug"></i>
                                <p>API Configuration</p>
                            </a>
                        </li>

                        <li class="nav-item">
                            <a href="/admin/superadmin/app-settings.php"
                                class="nav-link <?= $current_page === 'app-settings.php' ? 'active' : '' ?>">
                                <i class="nav-icon bi bi-sliders"></i>
                                <p>App Settings</p>
                            </a>
                        </li>

                        <li class="nav-item">
                            <a href="/admin/superadmin/policy-page.php"
                                class="nav-link <?= $current_page === 'policy-page.php' ? 'active' : '' ?>">
                                <i class="nav-icon bi bi-file-text"></i>
                                <p>Policy Pages</p>
                            </a>
                        </li>
                        
                        <li class="nav-item">
                            <a href="/admin/superadmin/abssin-settings.php"
                                class="nav-link <?= $current_page === 'abssin-settings.php' ? 'active' : '' ?>">
                                <i class="nav-icon bi bi-plug"></i>
                                <p>ABSSIN Integration</p>
                            </a>
                        </li>

                        <li class="nav-item">
                            <a href="/admin/superadmin/edric_api.php"
                                class="nav-link <?= $current_page === 'edric_api.php' ? 'active' : '' ?>">
                                <i class="nav-icon bi bi-geo"></i>
                                <p>ABSSIN States</p>
                            </a>
                        </li>

                        <li class="nav-item">
                            <a href="/admin/superadmin/partner-logos.php"
                                class="nav-link <?= $current_page === 'partner-logos.php' ? 'active' : '' ?>">
                                <i class="nav-icon bi bi-images"></i>
                                <p>Partner Logos</p>
                            </a>
                        </li>


                    </ul>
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