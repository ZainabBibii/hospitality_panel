<?php
$current_page = basename($_SERVER['PHP_SELF']);

function isActive(array $pages, $current_page)
{
    return in_array($current_page, $pages);
}

/* ================================
   PAGE GROUPS
================================ */

/* Dashboard */
$dashboardPages = ['dashboard.php'];

/* My Services */
$servicePages = [
    'my-services.php',
    'add-service.php',
    'edit-service.php',
    'service-media.php'
];

/* Bookings */
$bookingPages = [
    'bookings.php',
    'booking-calendar.php',
    'booking-reports.php'
];

/* Payments */
$paymentPages = [
    'application-fees.php',
    'transactions.php',
    'withdrawals.php'
];

/* Reviews */
$reviewPages = [
    'reviews.php',
    'respond-reviews.php'
];

/* Profile */
$profilePages = [
    'profile.php',
    'bank-details.php'
];

/* Notifications */
$notificationPages = [
    'notifications.php'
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

                <!-- DASHBOARD -->
                <li class="nav-item">
                    <a href="/admin/businessowner/dashboard.php"
                        class="nav-link <?= $current_page === 'dashboard.php' ? 'active' : '' ?>">
                        <i class="nav-icon bi bi-speedometer2"></i>
                        <p>Dashboard</p>
                    </a>
                </li>

                <!-- MY SERVICES -->
                <li class="nav-item has-treeview <?= isActive($servicePages, $current_page) ? 'menu-open' : '' ?>">
                    <a href="#" class="nav-link <?= isActive($servicePages, $current_page) ? 'active' : '' ?>">
                        <i class="nav-icon bi bi-building"></i>
                        <p>
                            My Services
                            <i class="nav-arrow bi bi-chevron-right"></i>
                        </p>
                    </a>

                    <ul class="nav nav-treeview"
                        style="<?= isActive($servicePages, $current_page) ? 'display:block;' : '' ?>">

                        <li class="nav-item">
                            <a href="/admin/businessowner/my-services.php"
                                class="nav-link <?= $current_page === 'my-services.php' ? 'active' : '' ?>">
                                <i class="nav-icon bi bi-list"></i>
                                <p>All Services</p>
                            </a>
                        </li>

                    </ul>
                </li>

                <!-- BOOKINGS -->
                <li class="nav-item has-treeview <?= isActive($bookingPages, $current_page) ? 'menu-open' : '' ?>">
                    <a href="#" class="nav-link <?= isActive($bookingPages, $current_page) ? 'active' : '' ?>">
                        <i class="nav-icon bi bi-calendar-check"></i>
                        <p>
                            Bookings
                            <i class="nav-arrow bi bi-chevron-right"></i>
                        </p>
                    </a>

                    <ul class="nav nav-treeview"
                        style="<?= isActive($bookingPages, $current_page) ? 'display:block;' : '' ?>">

                        <li class="nav-item">
                            <a href="/admin/businessowner/bookings.php"
                                class="nav-link <?= $current_page === 'bookings.php' ? 'active' : '' ?>">
                                <i class="nav-icon bi bi-card-checklist"></i>
                                <p>All Bookings</p>
                            </a>
                        </li>

                        <li class="nav-item">
                            <a href="/admin/businessowner/booking-calendar.php"
                                class="nav-link <?= $current_page === 'booking-calendar.php' ? 'active' : '' ?>">
                                <i class="nav-icon bi bi-calendar3"></i>
                                <p>Calendar View</p>
                            </a>
                        </li>

                        <li class="nav-item">
                            <a href="/admin/businessowner/booking-reports.php"
                                class="nav-link <?= $current_page === 'booking-reports.php' ? 'active' : '' ?>">
                                <i class="nav-icon bi bi-graph-up"></i>
                                <p>Revenue Reports</p>
                            </a>
                        </li>

                    </ul>
                </li>

                <!-- PAYMENTS -->
                <li class="nav-item has-treeview <?= isActive($paymentPages, $current_page) ? 'menu-open' : '' ?>">
                    <a href="#" class="nav-link <?= isActive($paymentPages, $current_page) ? 'active' : '' ?>">
                        <i class="nav-icon bi bi-wallet2"></i>
                        <p>
                            Payments
                            <i class="nav-arrow bi bi-chevron-right"></i>
                        </p>
                    </a>

                    <ul class="nav nav-treeview"
                        style="<?= isActive($paymentPages, $current_page) ? 'display:block;' : '' ?>">

                        <li class="nav-item">
                            <a href="/admin/businessowner/application-fees.php"
                                class="nav-link <?= $current_page === 'application-fees.php' ? 'active' : '' ?>">
                                <i class="nav-icon bi bi-cash-coin"></i>
                                <p>Application Fees</p>
                            </a>
                        </li>

                        <li class="nav-item">
                            <a href="/admin/businessowner/transactions.php"
                                class="nav-link <?= $current_page === 'transactions.php' ? 'active' : '' ?>">
                                <i class="nav-icon bi bi-receipt"></i>
                                <p>Transaction History</p>
                            </a>
                        </li>

                        <li class="nav-item">
                            <a href="/admin/businessowner/withdrawals.php"
                                class="nav-link <?= $current_page === 'withdrawals.php' ? 'active' : '' ?>">
                                <i class="nav-icon bi bi-bank"></i>
                                <p>Withdrawals / Payouts</p>
                            </a>
                        </li>

                    </ul>
                </li>

                <!-- REVIEWS -->
                <li class="nav-item has-treeview <?= isActive($reviewPages, $current_page) ? 'menu-open' : '' ?>">
                    <a href="#" class="nav-link <?= isActive($reviewPages, $current_page) ? 'active' : '' ?>">
                        <i class="nav-icon bi bi-star"></i>
                        <p>
                            Reviews & Ratings
                            <i class="nav-arrow bi bi-chevron-right"></i>
                        </p>
                    </a>

                    <ul class="nav nav-treeview"
                        style="<?= isActive($reviewPages, $current_page) ? 'display:block;' : '' ?>">

                        <li class="nav-item">
                            <a href="/admin/businessowner/reviews.php"
                                class="nav-link <?= $current_page === 'reviews.php' ? 'active' : '' ?>">
                                <i class="nav-icon bi bi-chat-dots"></i>
                                <p>Customer Reviews</p>
                            </a>
                        </li>

                    </ul>
                </li>

                <!-- PROFILE -->
                <li class="nav-item has-treeview <?= isActive($profilePages, $current_page) ? 'menu-open' : '' ?>">
                    <a href="#" class="nav-link <?= isActive($profilePages, $current_page) ? 'active' : '' ?>">
                        <i class="nav-icon bi bi-person-circle"></i>
                        <p>
                            Profile
                            <i class="nav-arrow bi bi-chevron-right"></i>
                        </p>
                    </a>

                    <ul class="nav nav-treeview"
                        style="<?= isActive($profilePages, $current_page) ? 'display:block;' : '' ?>">

                        <li class="nav-item">
                            <a href="/admin/businessowner/profile.php"
                                class="nav-link <?= $current_page === 'profile.php' ? 'active' : '' ?>">
                                <i class="nav-icon bi bi-person"></i>
                                <p>Business Information</p>
                            </a>
                        </li>

                        <li class="nav-item">
                            <a href="/admin/businessowner/bank-details.php"
                                class="nav-link <?= $current_page === 'bank-details.php' ? 'active' : '' ?>">
                                <i class="nav-icon bi bi-credit-card"></i>
                                <p>Bank / Payment Details</p>
                            </a>
                        </li>

                    </ul>
                </li>

                <!-- NOTIFICATIONS -->
                <li class="nav-item">
                    <a href="/admin/businessowner/notifications.php"
                        class="nav-link <?= $current_page === 'notifications.php' ? 'active' : '' ?>">
                        <i class="nav-icon bi bi-bell"></i>
                        <p>Notifications</p>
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