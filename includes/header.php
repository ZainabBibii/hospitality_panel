<?php
require_once __DIR__ . "/../config/auth.php";
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../config/settings.php";

/* ===============================
   SESSION CHECK
================================ */

if (!isset($_SESSION['user_id'])) {

    session_destroy();

    header("Location: /login.php");
    exit();
}

$userId = (int) $_SESSION['user_id'];

/* ===============================
   LOAD SYSTEM SETTINGS
================================ */

$settings = getSettings($db);

$site_name = $settings['site_name'] ?? 'Website';
$logo = $settings['logo_path'] ?? '/assets/logo.png';
$favicon = $settings['favicon_path'] ?? '/favicon.ico';
$tagline = $settings['business_tagline'] ?? '';
$primary_color = $settings['primary_color'] ?? '#1173d4';

/* ===============================
   LOAD LOGGED-IN USER
================================ */

$stmt = $db->prepare("
    SELECT 
        u.*,
        r.name AS role_name
    FROM users u
    LEFT JOIN roles r ON r.id = u.role
    WHERE u.id = ?
    LIMIT 1
");

$stmt->execute([$userId]);

$currentUser = $stmt->fetch(PDO::FETCH_ASSOC);

/* ===============================
   USER NOT FOUND
================================ */

if (!$currentUser) {

    session_unset();
    session_destroy();

    header("Location: /login.php");
    exit();
}

/* ===============================
   OPTIONAL LOCKSCREEN CHECK
================================ */

if (
    isset($_SESSION['locked']) &&
    $_SESSION['locked'] === true
) {

    header("Location: /lockscreen.php");
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title><?= $page_title ?? "Dashboard"; ?></title>
    <link rel="stylesheet" href="/assets/css/adminlte.min.css">
    <link rel="stylesheet" href="/assets/css/sidebar-custom.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"
        integrity="sha512-SnH5WK+bZxgPHs44uWIX+LLJAJ9/2PkPKZ5QiAj6Ta86w+fsb2TkcmfRyVX3pBnMFcV7oJbL8Q3J5J5FQ=="
        crossorigin="anonymous" referrerpolicy="no-referrer" />
    <link rel="stylesheet" href="/assets/fontawesome/css/all.min.css">
    <link rel="stylesheet" href="/assets/css/adminlte.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/jsvectormap@1.5.3/dist/css/jsvectormap.min.css">


    <!-- ==========================================================
JS LIBRARIES 
========================================================== -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/js/bootstrap.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/overlayscrollbars"></script>
    <script src="https://cdn.jsdelivr.net/npm/jsvectormap"></script>
    <script src="https://cdn.jsdelivr.net/npm/jsvectormap/dist/maps/world.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"
        integrity="sha256-2Pmvv0kuTBOenSvLm6bvfBSSHrUJ+3A7x6P5Ebd07/g=" crossorigin="anonymous"></script>
    <!-- Quill Editor -->
    <link href="https://cdn.quilljs.com/1.3.7/quill.snow.css" rel="stylesheet">
    <script src="https://cdn.quilljs.com/1.3.7/quill.min.js"></script>
    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes" />
    <meta name="color-scheme" content="light dark" />
    <meta name="theme-color" content="#007bff" media="(prefers-color-scheme: light)" />
    <meta name="theme-color" content="#1a1a1a" media="(prefers-color-scheme: dark)" />
    <!-- Fonts -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.0.12/index.css"
        integrity="sha256-tXJfXfp6Ewt1ilPzLDtQnJV4hclT9XuaZUKyUvmyr+Q=" crossorigin="anonymous" media="print"
        onload="this.media='all'" />

    <!-- Third Party Plugins -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.11.0/styles/overlayscrollbars.min.css"
        crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css"
        crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/apexcharts@3.37.1/dist/apexcharts.css"
        integrity="sha256-4MX+61mt9NVvvuPjUWdUdyfZfxSB1/Rf9WtqRHgG5S0=" crossorigin="anonymous" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/jsvectormap@1.5.3/dist/css/jsvectormap.min.css"
        integrity="sha256-+uGLJmmTKOqBr+2E6KDYs/NRsHxSkONXFHUL0fy2O/4=" crossorigin="anonymous" />

    <!-- Leaflet FIRST -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css" />

    <script src="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js">
    </script>
    <script async defer
        src="https://maps.googleapis.com/maps/api/js?key=AIzaSyBv3Xtr1x0lqTDztpE6h1nIbpuyPLRnliM&libraries=places">
        </script>
    <!-- Sortable -->
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>

    <script>
        document.addEventListener("DOMContentLoaded", function () {
            $.fn.Treeview = function () { }; // disable AdminLTE auto collapse
        });
    </script>

    <script src="../../assets/js/sidebar-navigation.js"></script>
    <script>
        const SELECTOR_SIDEBAR_WRAPPER = ".sidebar-wrapper";
        const Default = {
            scrollbarTheme: "os-theme-light",
            scrollbarAutoHide: "leave",
            scrollbarClickScroll: true,
        };
        document.addEventListener("DOMContentLoaded", function () {
            const sidebarWrapper = document.querySelector(SELECTOR_SIDEBAR_WRAPPER);
            if (
                sidebarWrapper &&
                OverlayScrollbarsGlobal?.OverlayScrollbars !== undefined
            ) {
                OverlayScrollbarsGlobal.OverlayScrollbars(sidebarWrapper, {
                    scrollbars: {
                        theme: Default.scrollbarTheme,
                        autoHide: Default.scrollbarAutoHide,
                        clickScroll: Default.scrollbarClickScroll,
                    },
                });
            }
        });
    </script>
    <!--end::OverlayScrollbars Configure-->
    <!-- Image path runtime fix -->
    <script>
        document.addEventListener("DOMContentLoaded", () => {
            // Find the link tag for the main AdminLTE CSS file.
            const cssLink = document.querySelector(
                'link[href*="/assets/css/adminlte.css"]'
            );
            if (!cssLink) {
                return; // Exit if the link isn't found
            }
            // Extract the base path from the CSS href.
            // e.g., from "../css/adminlte.css", we get "../"
            // e.g., from "./css/adminlte.css", we get "./"
            const cssHref = cssLink.getAttribute("href");
            const deploymentPath = cssHref.slice(
                0,
                cssHref.indexOf("/assets/css/adminlte.css")
            );
            // Find all images with absolute paths and fix them.
            document.querySelectorAll('img[src^="/assets/"]').forEach((img) => {
                const originalSrc = img.getAttribute("src");
                if (originalSrc) {
                    const relativeSrc = originalSrc.slice(1); // Remove leading '/'
                    img.src = deploymentPath + relativeSrc;
                }
            });
        });
    </script>
    <style>
        h3 {
            font-size: 1.75rem !important;
        }
        
        .app-header{
            z-index: 1050;
        }
        
        .app-main{
            z-index: 1039;
            background: white;
        }
        
        /* Mobile / Tablet screens */
@media (max-width: 991.98px) {

    .app-sidebar {
        z-index: 1049;
    }
    
    .row{
        --bs-gutter-y: 1rem;
    }
    
     td > .d-flex.align-items-center {
    flex-direction: column !important;
    align-items: flex-start !important;
}
}

        /* Mobile / Tablet screens */
@media (max-width: 520px) {
      
    .page-header div:first-child {
        flex-direction: column;
        gap: 20px;
    }
    

}
    </style>

    <title><?= htmlspecialchars($site_name) ?> - <?= htmlspecialchars($page_title ?? '') ?></title>

    <link rel="icon" href="<?= htmlspecialchars($favicon) ?>">

    <meta name="description" content="<?= htmlspecialchars($tagline) ?>">

    <style>
        :root {
            --primary-color:
                <?= $primary_color ?>
            ;
            --secondary-color:
                <?= $settings['secondary_color'] ?? '#6c757d' ?>
            ;
        }
    </style>
</head>



<body class="layout-fixed sidebar-expand-lg bg-body-tertiary app-loaded">
        <div class="app-wrapper">
        <!--begin::Header-->
        <nav class="app-header navbar navbar-expand bg-body" id="navigation" tabindex="-1">
            <!--begin::Container-->
            <div class="container-fluid">

                <!--begin::Start Navbar Links-->
                <ul class="navbar-nav" role="navigation" aria-label="Navigation 1">
                    <li class="nav-item">
                        <a class="nav-link" data-lte-toggle="sidebar" href="#" role="button">
                            <i class="bi bi-list"></i>
                        </a>
                    </li>

                    <li class="nav-item d-none d-md-block">
                        <a href="dashboard.php" class="nav-link">Home</a>
                    </li>

                    <li class="nav-item d-none d-md-block">
                        <a href="contact.php" class="nav-link">Contact</a>
                    </li>
                </ul>
                <!--end::Start Navbar Links-->

                <!--begin::End Navbar Links-->
                <ul class="navbar-nav ms-auto" role="navigation" aria-label="Navigation 2">

                    <!--begin::Navbar Search-->
                    <li class="nav-item">
                        <a class="nav-link" data-widget="navbar-search" href="#" role="button">
                            <i class="bi bi-search"></i>
                        </a>
                    </li>
                    <!--end::Navbar Search-->

                    <!--begin::Messages Dropdown Menu-->
                    <li class="nav-item dropdown">
                        <a class="nav-link" data-bs-toggle="dropdown" href="#">
                            <i class="bi bi-chat-text"></i>
                            <span class="navbar-badge badge text-bg-danger">0</span>
                        </a>
                        <div class="dropdown-menu dropdown-menu-lg dropdown-menu-end">
                            <span class="dropdown-item text-muted text-center">
                                No new messages
                            </span>
                            <div class="dropdown-divider"></div>
                            <a href="#" class="dropdown-item dropdown-footer">
                                See All Messages
                            </a>
                        </div>
                    </li>
                    <!--end::Messages Dropdown Menu-->

                    <!--begin::Notifications Dropdown Menu-->
                    <li class="nav-item dropdown">
                        <a class="nav-link" data-bs-toggle="dropdown" href="#">
                            <i class="bi bi-bell-fill"></i>
                            <span class="navbar-badge badge text-bg-warning">0</span>
                        </a>
                        <div class="dropdown-menu dropdown-menu-lg dropdown-menu-end">
                            <span class="dropdown-item dropdown-header">
                                0 Notifications
                            </span>
                            <div class="dropdown-divider"></div>
                            <span class="dropdown-item text-muted text-center">
                                No notifications
                            </span>
                            <div class="dropdown-divider"></div>
                            <a href="#" class="dropdown-item dropdown-footer">
                                See All Notifications
                            </a>
                        </div>
                    </li>
                    <!--end::Notifications Dropdown Menu-->

                    <!--begin::Fullscreen Toggle-->
                    <li class="nav-item">
                        <a class="nav-link" href="#" data-lte-toggle="fullscreen">
                            <i data-lte-icon="maximize" class="bi bi-arrows-fullscreen"></i>
                            <i data-lte-icon="minimize" class="bi bi-fullscreen-exit" style="display:none"></i>
                        </a>
                    </li>
                    <!--end::Fullscreen Toggle-->

                    <!--begin::User Menu Dropdown-->
                    <li class="nav-item dropdown user-menu">
                        <a href="#" class="nav-link dropdown-toggle" data-bs-toggle="dropdown"
                            style="display: flex; align-items: center;">
                            <img src="<?= $currentUser['profile_image'] ?: '/assets/img/user-default.png' ?>"
                                class="user-image rounded-circle shadow" alt="User Image" />
                            <span class="d-none d-md-inline">
                                <?= htmlspecialchars($currentUser['full_name']) ?>
                            </span>
                        </a>

                        <ul class="dropdown-menu dropdown-menu-lg dropdown-menu-end">

                            <!--begin::User Image-->
                            <li class="user-header text-bg-primary">
                                <img src="<?= $currentUser['profile_image'] ?: '/assets/img/user-default.png' ?>"
                                    class="rounded-circle shadow" alt="User Image" style="margin: 0 auto;" />
                                <p>
                                    <?= htmlspecialchars($currentUser['full_name']) ?>
                                    — <?= htmlspecialchars($currentUser['role_name']) ?>
                                    <small>
                                        Member since
                                        <?= date('M Y', strtotime($currentUser['created_at'])) ?>
                                    </small>
                                </p>
                            </li>
                            <!--end::User Image-->

                            <!--begin::Menu Body-->
                            <li class="user-body">
                               
                            </li>
                            <!--end::Menu Body-->

                            <!--begin::Menu Footer-->
                            <li class="user-footer">
                                <!--<a href="account-settings.php" class="btn btn-default btn-flat">-->
                                <!--    Profile-->
                                <!--</a>-->
                                <a href="/logout.php" class="btn btn-default btn-flat float-end">
                                    Sign out
                                </a>
                            </li>
                            <!--end::Menu Footer-->

                        </ul>
                    </li>
                    <!--end::User Menu Dropdown-->

                </ul>
                <!--end::End Navbar Links-->

            </div>
            <!--end::Container-->
        </nav>
        <!--end::Header-->