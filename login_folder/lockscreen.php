<?php
// DEBUG MODE
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once "../config/auth.php";
requireUserOnly();

require_once "../config/db.php";

/* ==========================
   LOAD APP SETTINGS
========================== */

$settings = [];

$stmt = $db->query("SELECT setting_key, setting_value FROM app_settings");

while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

$siteName = $settings['business_name'] ?? 'DisNaija';
$tagline = $settings['business_tagline'] ?? '';
$logo = $settings['logo_path'] ?? '/assets/img/logo.png';
$primary = $settings['primary_color'] ?? '#0d5c63';

// Determine safe redirect page
$referer = $_SERVER['HTTP_REFERER'] ?? "/admin/superadmin/dashboard.php";

// Prevent redirect loop
if (basename($referer) === 'lockscreen.php') {
    $referer = "/admin/superadmin/dashboard.php";
}

if (!isset($_SESSION['locked_redirect'])) {
    $_SESSION['locked_redirect'] = $referer;
}

$error = "";

// Handle unlock form submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    require "../config/db.php";

    $password = $_POST['password'] ?? "";
    $id = $_SESSION['user_id'];

    $stmt = $db->prepare("SELECT password FROM users WHERE id = :id LIMIT 1");
    $stmt->execute(['id' => $id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user && password_verify($password, $user['password'])) {
        // Unlock the session
        $_SESSION['locked'] = false;
        $_SESSION['last_active'] = time();


        // Redirect to safe page
        $redirect = $_SESSION['locked_redirect'] ?? "/admin/superadmin/dashboard.php";
        unset($_SESSION['locked_redirect']);
        header("Location: $redirect");
        exit();
    } else {
        $error = "Incorrect password.";
    }
}

/* ==========================
   LOAD USER AVATAR + ROLE
========================== */

$userAvatar = "/assets/img/default-avatar.png";
$userRoleName = "User";

$stmt = $db->prepare("
SELECT u.profile_image, r.name AS role_name
FROM users u
LEFT JOIN roles r ON r.id = u.role
WHERE u.id = :id
LIMIT 1
");

$stmt->execute(['id' => $_SESSION['user_id']]);
$userRow = $stmt->fetch(PDO::FETCH_ASSOC);

if (!empty($userRow['profile_image'])) {
    $userAvatar = $userRow['profile_image'];
}

if (!empty($userRow['role_name'])) {
    $userRoleName = $userRow['role_name'];
}
?>


<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($siteName) ?> | Lockscreen</title>

    <!-- Accessibility Meta Tags -->
    <meta name="color-scheme" content="light dark">
    <meta name="theme-color" content="#0d5c63" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#1a3a3e" media="(prefers-color-scheme: dark)">

    <!-- Primary Meta Tags -->
    <meta name="description" content="<?= htmlspecialchars($siteName) ?> lockscreen - secure access to your dashboard">
    <meta name="author" content="DisNaija App Hospitality">

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Playfair+Display:wght@400;500;600&display=swap"
        rel="stylesheet">

    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">

    <style>
        :root {
            --primary-color:
                <?= $primary ?>
            ;
            --primary-light: #1a7a83;
            --primary-dark: #094147;
            --accent-color: #c9a96e;
            --text-color: #2c3e50;
            --text-light: #7f8c8d;
            --bg-color: #f8f9fa;
            --card-bg: #ffffff;
            --border-color: #e0e0e0;
            --shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            --shadow-lg: 0 10px 25px rgba(0, 0, 0, 0.1);
            --border-radius: 12px;
            --transition: all 0.3s ease;
        }

        @media (prefers-color-scheme: dark) {
            :root {
                --text-color: #ecf0f1;
                --text-light: #bdc3c7;
                --bg-color: #121f22;
                --card-bg: #1a2a2e;
                --border-color: #2c3e50;
            }
        }

        [data-theme="dark"] {
            --text-color: #ecf0f1;
            --text-light: #bdc3c7;
            --bg-color: #121f22;
            --card-bg: #1a2a2e;
            --border-color: #2c3e50;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background-color: var(--bg-color);
            color: var(--text-color);
            line-height: 1.6;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1rem;
            transition: var(--transition);
            background: linear-gradient(rgba(17, 115, 212, 0.85), rgba(13, 92, 182, 0.9)),
                url('https://images.unsplash.com/photo-1566073771259-6a8506099945');
            background-size: cover;
            background-position: center;
            background-repeat: no-repeat;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1rem;
        }

        .lockscreen-container {
            width: 100%;
            max-width: 420px;
            text-align: center;
            position: relative;
        }

        .lockscreen-logo {
            margin-bottom: 2.5rem;
        }

        .lockscreen-logo a {
            font-family: 'Playfair Display', serif;
            font-size: 2.2rem;
            font-weight: 600;
            color: white;
            text-decoration: none;
            display: inline-block;
            transition: var(--transition);
            letter-spacing: 0.5px;
        }

        .lockscreen-logo a:hover {
            color: var(--primary-light);
        }

        .lockscreen-card {
            background-color: var(--card-bg);
            border-radius: var(--border-radius);
            box-shadow: var(--shadow-lg);
            padding: 2.5rem 2rem;
            margin-bottom: 2rem;
            transition: var(--transition);
            border: 1px solid var(--border-color);
            position: relative;
            overflow: hidden;
        }

        .lockscreen-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
            background: linear-gradient(90deg, var(--primary-color), var(--accent-color));
        }

        .lockscreen-user {
            display: flex;
            align-items: center;
            margin-bottom: 2rem;
        }

        .lockscreen-image {
            width: 90px;
            height: 90px;
            border-radius: 50%;
            overflow: hidden;
            margin-right: 1.5rem;
            border: 3px solid var(--primary-color);
            box-shadow: var(--shadow);
            transition: var(--transition);
        }

        .lockscreen-image:hover {
            transform: scale(1.05);
            border-color: var(--accent-color);
        }

        .lockscreen-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .lockscreen-name {
            font-size: 1.3rem;
            font-weight: 600;
            text-align: left;
            color: var(--text-color);
        }

        .lockscreen-role {
            font-size: 0.9rem;
            color: var(--text-light);
            margin-top: 0.25rem;
            text-align: left;
        }

        .lockscreen-credentials {
            margin-top: 1.5rem;
        }

        .input-group {
            display: flex;
            border: 1px solid var(--border-color);
            border-radius: var(--border-radius);
            overflow: hidden;
            transition: var(--transition);
            background-color: var(--card-bg);
        }

        .input-group:focus-within {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(13, 92, 99, 0.15);
        }

        .form-control {
            flex: 1;
            border: none;
            padding: 0.9rem 1.2rem;
            font-size: 1rem;
            background-color: transparent;
            color: var(--text-color);
            outline: none;
            font-family: 'Inter', sans-serif;
        }

        .form-control::placeholder {
            color: var(--text-light);
        }

        .input-group-text {
            background-color: transparent;
            border: none;
            padding: 0 1.2rem;
            display: flex;
            align-items: center;
        }

        .btn {
            background: var(--primary-color);
            color: white;
            border: none;
            border-radius: var(--border-radius);
            padding: 0.7rem 1.5rem;
            cursor: pointer;
            font-size: 1rem;
            font-weight: 500;
            transition: var(--transition);
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Inter', sans-serif;
        }

        .btn:hover {
            background: var(--primary-light);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(13, 92, 99, 0.2);
        }

        .btn:active {
            transform: translateY(0);
        }

        .btn:focus {
            outline: 2px solid rgba(13, 92, 99, 0.5);
            outline-offset: 2px;
        }

        .help-block {
            color: white;
            font-size: 0.9rem;
            margin-bottom: 0.5rem;
            line-height: 1.5;
        }

        .powered-by {
            margin-top: 1.5rem;
            font-size: 0.9rem;
        }

        .powered-by a {
            color: black;
            text-decoration: none;
            transition: var(--transition);
            font-weight: 500;
        }

        .powered-by a:hover {
            color: var(--accent-color);
            text-decoration: underline;
        }

        .error-message {
            color: #e74c3c;
            font-size: 0.875rem;
            margin-top: 0.75rem;
            display: none;
            text-align: left;
            padding-left: 0.5rem;
        }

        .theme-toggle {
            position: absolute;
            top: 1rem;
            right: 1rem;
            background: transparent;
            border: none;
            color: var(--text-color);
            cursor: pointer;
            font-size: 1.25rem;
            padding: 0.5rem;
            border-radius: 50%;
            transition: var(--transition);
            z-index: 10;
        }

        .theme-toggle:hover {
            background-color: rgba(13, 92, 99, 0.1);
            transform: rotate(15deg);
        }

        .copyright {
            margin-top: 0.5rem;
            font-size: 0.8rem;
            color: var(--text-light);
        }

        .hotel-icon {
            font-size: 1.2rem;
            margin-right: 0.5rem;
            color: var(--accent-color);
        }

        @media (max-width: 480px) {
            .lockscreen-card {
                padding: 2rem 1.5rem;
            }

            .lockscreen-user {
                flex-direction: column;
                text-align: center;
            }

            .lockscreen-image {
                margin-right: 0;
                margin-bottom: 1rem;
            }

            .lockscreen-name,
            .lockscreen-role {
                text-align: center;
            }
        }
    </style>
</head>

<body>
    <div class="lockscreen-container">
        <div class="lockscreen-logo">
            <a href="/">
                <img src="<?= htmlspecialchars($logo) ?>" style="height:40px;margin-right:8px;">
                <b><?= htmlspecialchars($siteName) ?></b>
                <?php if ($tagline): ?>
                    <div style="font-size:12px;opacity:.8"><?= htmlspecialchars($tagline) ?></div>
                <?php endif; ?>
            </a>
        </div>

        <div class="lockscreen-card">
            <div class="lockscreen-user">
                <div class="lockscreen-image">
                    <img src="<?= htmlspecialchars($userAvatar) ?>" alt="User profile picture">
                </div>
                <div>
                    <div class="lockscreen-name"><?= htmlspecialchars($_SESSION['full_name'] ?? 'User') ?></div>
                    <div class="lockscreen-role">
                        <?= htmlspecialchars($userRoleName) ?>
                    </div>
                </div>
            </div>

            <form class="lockscreen-credentials" id="unlockForm" method="POST" action="">
                <div class="input-group">
                    <input type="password" name="password" class="form-control" placeholder="Enter your password"
                        id="passwordInput" required>
                    <div class="input-group-text">
                        <button type="submit" class="btn"><i class="bi bi-arrow-right"></i></button>
                    </div>
                </div>
                <?php if (!empty($error)): ?>
                    <div class="error-message" style="display:block; color:#e74c3c; margin-top:0.5rem;">
                        <?= htmlspecialchars($error) ?>
                    </div>
                <?php endif; ?>
            </form>
        </div>

        <div class="help-block">
            Enter your password to access the management dashboard
        </div>

        <div class="powered-by">
            Powered by <a href="https://edrictech.com.ng" target="_blank">EdricTech</a>
        </div>
    </div>
</body>

</html>