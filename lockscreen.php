<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| DISNAIJA LOCKSCREEN
|--------------------------------------------------------------------------
| SAFE + ROLE-BASED REDIRECT VERSION
|--------------------------------------------------------------------------
*/

session_start();

/* ==========================
   DEBUG MODE
========================== */

ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');
error_reporting(E_ALL);

/* ==========================
   REQUIRED FILES
========================== */

require_once __DIR__ . "/config/auth.php";
require_once __DIR__ . "/config/db.php";

/* ==========================
   REQUIRE LOGIN
========================== */

requireUserOnly();

/* ==========================
   LOAD APP SETTINGS
========================== */

$settings = [];

try {

    $stmt = $db->query("
        SELECT setting_key, setting_value
        FROM app_settings
    ");

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }

} catch (Exception $e) {

    $settings = [];
}

$siteName = $settings['business_name'] ?? 'DisNaija';
$tagline = $settings['business_tagline'] ?? '';
$logo = $settings['logo_path'] ?? '/assets/img/logo.png';
$primary = $settings['primary_color'] ?? '#0d5c63';

/* ==========================
   LOAD USER
========================== */

$userAvatar = "/assets/img/default-avatar.png";
$userRoleName = "User";

$stmt = $db->prepare("
    SELECT 
        u.profile_image,
        r.name AS role_name
    FROM users u
    LEFT JOIN roles r ON r.id = u.role
    WHERE u.id = :id
    LIMIT 1
");

$stmt->execute([
    'id' => $_SESSION['user_id']
]);

$userRow = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$userRow) {

    session_destroy();

    header("Location: /login.php");
    exit();
}

if (!empty($userRow['profile_image'])) {
    $userAvatar = $userRow['profile_image'];
}

if (!empty($userRow['role_name'])) {
    $userRoleName = $userRow['role_name'];
}

/* ==========================
   ROLE-BASED DASHBOARD
========================== */

function getDashboardByRole(string $roleName): string
{
    $role = strtolower(trim($roleName));

    switch ($role) {

        case 'super admin':
            return "/admin/superadmin/dashboard.php";

        case 'state admin':
            return "/admin/stateadmin/dashboard.php";

        case 'agent':
            return "/admin/agent/dashboard.php";

        case 'owner':
            return "/admin/businessowner/dashboard.php";

        case 'user':
            return "/dashboard.php";

        default:
            return "/login.php";
    }
}

$defaultDashboard = getDashboardByRole($userRoleName);

/* ==========================
   SAFE REDIRECT HANDLING
========================== */

$referer = $_SERVER['HTTP_REFERER'] ?? '';

/*
|--------------------------------------------------------------------------
| SECURITY CHECKS
|--------------------------------------------------------------------------
*/

$invalidRedirects = [
    '',
    '/',
    '/login.php',
    '/lockscreen.php'
];

$parsedPath = parse_url($referer, PHP_URL_PATH);

if (
    empty($parsedPath) ||
    in_array($parsedPath, $invalidRedirects)
) {

    $referer = $defaultDashboard;
}

/*
|--------------------------------------------------------------------------
| PREVENT EXTERNAL REDIRECTS
|--------------------------------------------------------------------------
*/

$host = parse_url($referer, PHP_URL_HOST);

if (
    !empty($host) &&
    $host !== $_SERVER['HTTP_HOST']
) {

    $referer = $defaultDashboard;
}

/*
|--------------------------------------------------------------------------
| SAVE REDIRECT
|--------------------------------------------------------------------------
*/

if (!isset($_SESSION['locked_redirect'])) {
    $_SESSION['locked_redirect'] = $referer;
}

/* ==========================
   HANDLE UNLOCK
========================== */

$error = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $password = trim($_POST['password'] ?? '');

    if (empty($password)) {

        $error = "Password is required.";

    } else {

        $stmt = $db->prepare("
            SELECT password
            FROM users
            WHERE id = :id
            LIMIT 1
        ");

        $stmt->execute([
            'id' => $_SESSION['user_id']
        ]);

        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (
            $user &&
            password_verify($password, $user['password'])
        ) {

            /*
            |--------------------------------------------------------------------------
            | UNLOCK SESSION
            |--------------------------------------------------------------------------
            */

            $_SESSION['locked'] = false;
            $_SESSION['last_active'] = time();

            /*
            |--------------------------------------------------------------------------
            | SAFE REDIRECT
            |--------------------------------------------------------------------------
            */

            $redirect = $_SESSION['locked_redirect'] ?? $defaultDashboard;

            unset($_SESSION['locked_redirect']);

            /*
            |--------------------------------------------------------------------------
            | FINAL SECURITY VALIDATION
            |--------------------------------------------------------------------------
            */

            $redirectHost = parse_url($redirect, PHP_URL_HOST);

            if (
                !empty($redirectHost) &&
                $redirectHost !== $_SERVER['HTTP_HOST']
            ) {

                $redirect = $defaultDashboard;
            }

            header("Location: " . $redirect);
            exit();

        } else {

            $error = "Incorrect password.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>
        <?= htmlspecialchars($siteName) ?> | Lockscreen
    </title>

    <meta
        name="description"
        content="<?= htmlspecialchars($siteName) ?> lockscreen"
    >

    <link
        rel="preconnect"
        href="https://fonts.googleapis.com"
    >

    <link
        rel="preconnect"
        href="https://fonts.gstatic.com"
        crossorigin
    >

    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap"
        rel="stylesheet"
    >

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css"
    >

    <style>

        *{
            margin:0;
            padding:0;
            box-sizing:border-box;
        }

        body{
            font-family:'Inter',sans-serif;
            min-height:100vh;
            display:flex;
            justify-content:center;
            align-items:center;
            padding:20px;

            background:
                linear-gradient(
                    rgba(17,115,212,0.85),
                    rgba(13,92,182,0.90)
                ),
                url('https://images.unsplash.com/photo-1566073771259-6a8506099945');

            background-size:cover;
            background-position:center;
        }

        .container{
            width:100%;
            max-width:420px;
        }

        .logo{
            text-align:center;
            margin-bottom:30px;
            color:white;
        }

        .logo img{
            height:50px;
            margin-bottom:10px;
        }

        .logo h1{
            font-size:30px;
            font-weight:700;
        }

        .logo p{
            opacity:.9;
            margin-top:5px;
        }

        .card{
            background:white;
            border-radius:18px;
            padding:35px;
            box-shadow:0 10px 35px rgba(0,0,0,0.15);
        }

        .user{
            display:flex;
            align-items:center;
            gap:20px;
            margin-bottom:30px;
        }

        .avatar{
            width:90px;
            height:90px;
            border-radius:50%;
            overflow:hidden;
            border:4px solid <?= htmlspecialchars($primary) ?>;
            flex-shrink:0;
        }

        .avatar img{
            width:100%;
            height:100%;
            object-fit:cover;
        }

        .user-info h3{
            font-size:22px;
            margin-bottom:6px;
            color:#222;
        }

        .user-info p{
            color:#666;
            font-size:14px;
        }

        form{
            width:100%;
        }

        .input-group{
            display:flex;
            width:100%;
            gap:10px;
        }

        input{
            flex:1;
            padding:14px 16px;
            border-radius:12px;
            border:1px solid #ddd;
            outline:none;
            font-size:15px;
        }

        input:focus{
            border-color:<?= htmlspecialchars($primary) ?>;
        }

        button{
            border:none;
            background:<?= htmlspecialchars($primary) ?>;
            color:white;
            width:55px;
            border-radius:12px;
            cursor:pointer;
            font-size:18px;
            transition:.3s;
        }

        button:hover{
            opacity:.9;
        }

        .error{
            margin-top:12px;
            color:#dc3545;
            font-size:14px;
        }

        .help{
            text-align:center;
            color:white;
            margin-top:25px;
            font-size:14px;
        }

        .logout{
            text-align:center;
            margin-top:20px;
        }

        .logout a{
            color:white;
            text-decoration:none;
            font-size:14px;
            opacity:.9;
        }

        .logout a:hover{
            text-decoration:underline;
        }

        @media(max-width:480px){

            .card{
                padding:25px;
            }

            .user{
                flex-direction:column;
                text-align:center;
            }

            .input-group{
                flex-direction:column;
            }

            button{
                width:100%;
                padding:14px;
            }
        }

    </style>

</head>

<body>

    <div class="container">

        <div class="logo">

            <a href="/" style="text-decoration:none;color:white;">

                <img
                    src="<?= htmlspecialchars($logo) ?>"
                    alt="Logo"
                >

                <h1>
                    <?= htmlspecialchars($siteName) ?>
                </h1>

                <?php if (!empty($tagline)): ?>

                    <p>
                        <?= htmlspecialchars($tagline) ?>
                    </p>

                <?php endif; ?>

            </a>

        </div>

        <div class="card">

            <div class="user">

                <div class="avatar">

                    <img
                        src="<?= htmlspecialchars($userAvatar) ?>"
                        alt="User Avatar"
                    >

                </div>

                <div class="user-info">

                    <h3>
                        <?= htmlspecialchars($_SESSION['full_name'] ?? 'User') ?>
                    </h3>

                    <p>
                        <?= htmlspecialchars($userRoleName) ?>
                    </p>

                </div>

            </div>

            <form method="POST">

                <div class="input-group">

                    <input
                        type="password"
                        name="password"
                        placeholder="Enter your password"
                        required
                        autocomplete="current-password"
                    >

                    <button type="submit">
                        <i class="bi bi-arrow-right"></i>
                    </button>

                </div>

                <?php if (!empty($error)): ?>

                    <div class="error">
                        <?= htmlspecialchars($error) ?>
                    </div>

                <?php endif; ?>

            </form>

        </div>

        <div class="help">
            Enter your password to continue
        </div>

        <div class="logout">
            <a href="/login.php">
                Back to Login
            </a>
        </div>

    </div>

</body>

</html>