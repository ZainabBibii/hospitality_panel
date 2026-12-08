<?php
session_start();
require_once "config/db.php";
require_once "config/visibility.php";

ini_set('display_errors', 0);
$error = "";

/* =================================
   LOAD SYSTEM SETTINGS
================================= */

$settings = [];

$stmt = $db->query("SELECT setting_key, setting_value FROM app_settings");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

/* Default fallback values */

$site_name = $settings['business_name'] ?? "DisNaija";
$tagline = $settings['business_tagline'] ?? "Hospitality Rating";
$description = $settings['business_description'] ?? "Hospitality Rating System";
$login_logo = $settings['login_logo'] ?? "";
$favicon = $settings['favicon_path'] ?? "";
$primary_color = $settings['primary_color'] ?? "#1173d4";
$login_heading = $settings['login_heading'] ?? "Sign In";
$login_subtitle = $settings['login_subtitle'] ?? "Enter credentials";
$login_button = $settings['login_button_text'] ?? "Sign In";
$login_bg = $settings['login_bg'] ?? "";
$gradient1 = $settings['login_gradient1'] ?? "#1173d4";
$gradient2 = $settings['login_gradient2'] ?? "#0d5cb6";
$card_color = $settings['login_card_color'] ?? "#ffffff";
$btn_color = $settings['login_button_color'] ?? "#1173d4";

/* Partner logos (managed by Super Admin → Partner Logos) */
$partnerLogos = [];
try {
    $partnerLogos = $db->query("
        SELECT name, image_path, link_url
        FROM partner_logos
        WHERE is_active = 1 AND show_web_login = 1
        ORDER BY sort_order, id
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    error_log('[login] partner logos: ' . $e->getMessage());
}

/* =================================
   LOGIN PROCESS
================================= */

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $username = trim((string) ($_POST['username'] ?? ''));
$password = trim((string) ($_POST['password'] ?? ''));

$stmt = $db->prepare("
    SELECT * 
    FROM users 
    WHERE username = :username
    LIMIT 1
");

$stmt->execute(['username' => $username]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if ($user && password_verify($password, $user['password'])) {

    if ($user['status'] == 0) {

        $error = "Account is suspended. Contact support.";

    } else {

        session_regenerate_id(true);
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['full_name'] = $user['full_name'];
        $_SESSION['state_id'] = $user['state_id'] ?? null;

        $db->prepare("UPDATE users SET last_login = NOW() WHERE id = :id")
           ->execute(['id' => $user['id']]);

        switch ($user['role']) {

            case 1:
                header("Location: /admin/superadmin/dashboard.php");
                exit;

            case 2:
                header("Location: /admin/stateadmin/dashboard.php");
                exit;

            case 3:
                header("Location: /admin/agent/dashboard.php");
                exit;

            case 4:
                header("Location: /admin/businessowner/dashboard.php");
                exit;

            case 5:
                header("Location: /user/home.php");
                exit;
        }
    }

} else {
    $error = "Invalid username or password.";
}
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="utf-8">

<title><?= htmlspecialchars($site_name) ?> | Login</title>

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<meta name="title" content="<?= htmlspecialchars($site_name) ?> | Login">

<meta name="description" content="<?= htmlspecialchars($description) ?>">

<meta name="theme-color" content="<?= $primary_color ?>">

<?php if ($favicon): ?>
<link rel="icon" href="<?= $favicon ?>">
<?php endif; ?>

<!-- Fonts -->
<link rel="stylesheet"
href="https://cdn.jsdelivr.net/npm/@fontsource/source-sans-3@5.0.12/index.css"
integrity="sha256-tXJfXfp6Ewt1ilPzLDtQnJV4hclT9XuaZUKyUvmyr+Q="
crossorigin="anonymous"
media="print"
onload="this.media='all'" />

<!-- Plugins -->
<link rel="stylesheet"
href="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.11.0/styles/overlayscrollbars.min.css">

<link rel="stylesheet"
href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css">

<!-- AdminLTE -->
<link rel="stylesheet" href="../assets/css/adminlte.css">

<style>

.login-page{
background:linear-gradient(<?= $gradient1 ?>cc,<?= $gradient2 ?>cc),
url('<?= $login_bg ?>');
background-size:cover;
background-position:center;
background-repeat:no-repeat;
min-height:100vh;
display:flex;
align-items:center;
justify-content:center;
padding:1rem;
}

.login-box{
width:100%;
max-width:420px;
}

.logo-container{
display:flex;
align-items:center;
justify-content:center;
gap:12px;
margin-bottom:20px;
}

.logo-icon{
width:55px;
height:55px;
background:white;
border-radius:10px;
display:flex;
align-items:center;
justify-content:center;
box-shadow:0 4px 10px rgba(0,0,0,0.15);
}

.logo-icon i{
font-size:28px;
color:<?= $primary_color ?>;
}

.brand-text h1{
font-size:26px;
font-weight:700;
color:white;
margin:0;
}

.brand-text p{
font-size:14px;
color:rgba(255,255,255,0.9);
margin:0;
}

.login-card{
background:white;
border-radius:18px;
box-shadow:0 20px 40px rgba(0,0,0,0.1);
overflow:hidden;
}

.login-card-header{
background: <?= $btn_color ?>;
color:white;
padding:28px;
text-align:center;
}

.login-card-body{
padding:35px;
}

.form-control{
border-radius:12px;
border:2px solid #e9ecef;
padding:14px;
font-size:15px;
background:#f8f9fa;
}

.form-control:focus{
border-color:<?= $primary_color ?>;
box-shadow:0 0 0 0.2rem rgba(17,115,212,0.15);
background:white;
}

.input-group-text{
background:#f8f9fa;
border:2px solid #e9ecef;
border-left:none;
border-radius:0 12px 12px 0;
}

.input-group .form-control{
border-right:none;
border-radius:12px 0 0 12px;
}

.btn-primary{
background:linear-gradient(135deg, #1173d4 0%, #0d5cb6 100%);
border:none;
border-radius:12px;
padding:14px;
font-weight:600;
font-size:16px;
}

.brand-text {
    text-align: left;
}

.login-btn{
background: <?= $btn_color ?>;
border:none;
border-radius:12px;
padding:14px;
font-weight:600;
font-size:16px;
color:white;
}

.login-btn:hover{
filter:brightness(0.9);
}

</style>

</head>
<body class="login-page">

    <div class="login-box">

        <!-- Logo and Brand -->
        <div class="login-logo">
            <div class="logo-container">
                <div class="logo-icon">

<?php if(!empty($login_logo)): ?>
    <img src="<?= $login_logo ?>" style="width:100%;height:100%;object-fit:contain; border-radius:5px;">
<?php else: ?>
    <span style="font-size:12px;">Logo</span>
<?php endif; ?>

</div>
                <div class="brand-text">
                    <h1><?= htmlspecialchars($site_name) ?></h1>
                    <p><?= htmlspecialchars($tagline) ?></p>
                </div>
            </div>
        </div>

        <div class="login-card">
            <div class="login-card-header">
                <h3><?= htmlspecialchars($login_heading) ?></h3>
<p><?= htmlspecialchars($login_subtitle) ?></p>
            </div>

            <div class="login-card-body">

                <!-- SHOW ERROR -->
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>

                <!-- REAL LOGIN FORM -->
                <form method="POST" action="">
                    <div class="form-group mb-4">
                        <div class="input-group">
                            <input type="text" name="username" class="form-control" placeholder="Username" required>
                            <div class="input-group-text">
                                <span class="bi bi-person"></span>
                            </div>
                        </div>
                    </div>

                    <div class="form-group mb-4">
                        <div class="input-group">
                            <input type="password" name="password" class="form-control" placeholder="Password" required>
                            <div class="input-group-text">
                                <span class="bi bi-lock-fill"></span>
                            </div>
                        </div>
                    </div>

                    <button type="submit" class="btn login-btn btn-lg w-100">
<i class="bi bi-box-arrow-in-right me-2"></i>
<?= htmlspecialchars($login_button) ?>
</button>
                </form>

            </div>
        </div>

        <?php if ($partnerLogos): ?>
            <div class="partner-logos text-center mt-4">
                <small class="d-block mb-2" style="color:rgba(255,255,255,.85);letter-spacing:.05em;">In collaboration with</small>
                <div class="d-flex flex-wrap justify-content-center align-items-center gap-3">
                    <?php foreach ($partnerLogos as $pl):
                        $plSrc = public_asset_url($pl['image_path']);
                        if (!$plSrc) continue;
                        $plImg = '<img src="' . htmlspecialchars($plSrc) . '" alt="' . htmlspecialchars($pl['name']) . '" title="' . htmlspecialchars($pl['name']) . '" style="max-height:48px;max-width:120px;object-fit:contain;background:#fff;border-radius:6px;padding:4px;">';
                    ?>
                        <?php if (!empty($pl['link_url'])): ?>
                            <a href="<?= htmlspecialchars($pl['link_url']) ?>" target="_blank" rel="noopener"><?= $plImg ?></a>
                        <?php else: ?>
                            <?= $plImg ?>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

    </div>

    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/overlayscrollbars@2.11.0/browser/overlayscrollbars.browser.es6.min.js"
        crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.8/dist/umd/popper.min.js"
        crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.7/dist/js/bootstrap.min.js"
        crossorigin="anonymous"></script>
    <script src="../assets/js/adminlte.js"></script>

    <script>
        const SELECTOR_SIDEBAR_WRAPPER = ".sidebar-wrapper";
        const Default = {
            scrollbarTheme: "os-theme-light",
            scrollbarAutoHide: "leave",
            scrollbarClickScroll: true,
        };
        document.addEventListener("DOMContentLoaded", function () {
            const sidebarWrapper = document.querySelector(SELECTOR_SIDEBAR_WRAPPER);
            if (sidebarWrapper && OverlayScrollbarsGlobal?.OverlayScrollbars !== undefined) {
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

    <script>
        document.addEventListener("DOMContentLoaded", () => {
            const cssLink = document.querySelector('link[href*="css/adminlte.css"]');
            if (!cssLink) return;

            const cssHref = cssLink.getAttribute("href");
            const deploymentPath = cssHref.slice(0, cssHref.indexOf("css/adminlte.css"));

            document.querySelectorAll('img[src^="/assets/"]').forEach((img) => {
                const originalSrc = img.getAttribute("src");
                if (originalSrc) {
                    const relativeSrc = originalSrc.slice(1);
                    img.src = deploymentPath + relativeSrc;
                }
            });

            const formGroups = document.querySelectorAll('.form-group');
            formGroups.forEach((group, index) => {
                group.style.animationDelay = `${index * 0.1}s`;
            });
        });
    </script>

</body>

</html>