<?php
$page_title = "Business Settings";
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

/* ==========================
   HELPER FUNCTIONS
========================== */

/**
 * Get a single app setting (cached)
 */
function setting($key, $default = '')
{
    global $db;
    static $cache = null;

    if ($cache === null) {
        $stmt = $db->query("SELECT setting_key, setting_value FROM app_settings");
        $cache = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    return $cache[$key] ?? $default;
}

/**
 * Helper to get setting from pre-fetched settings array
 */
function s($key, $default = '')
{
    global $settings;
    return $settings[$key] ?? $default;
}

/* ==========================
   FETCH EXISTING SETTINGS
========================== */
$stmt = $db->query("SELECT setting_key, setting_value FROM app_settings");
$settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

/* ==========================
   EXPORT SETTINGS
========================== */
if (isset($_GET['export_settings'])) {

    // App settings
    $appSettings = $db->query("
        SELECT setting_key, setting_value
        FROM app_settings
    ")->fetchAll(PDO::FETCH_KEY_PAIR);

    // SMTP (exclude password)
    $smtp = $db->query("
        SELECT
            email_host,
            email_user,
            email_port,
            encryption,
            timeout,
            from_email,
            from_name,
            email_enabled
        FROM notification_settings
        LIMIT 1
    ")->fetch(PDO::FETCH_ASSOC);

    // Admin account (safe fields only)
    $admin = $db->query("
        SELECT
            full_name,
            email,
            phone,
            username,
            profile_image,
            updated_at
        FROM users
        WHERE role = 1
        LIMIT 1
    ")->fetch(PDO::FETCH_ASSOC);

    $export = [
        'meta' => [
            'app' => 'Business Settings',
            'exported_at' => date('Y-m-d H:i:s'),
            'version' => '1.0'
        ],
        'app_settings' => $appSettings,
        'smtp_settings' => $smtp,
        'admin_account' => $admin
    ];

    header('Content-Type: application/json');
    header('Content-Disposition: attachment; filename="business-settings-' . date('Ymd-His') . '.json"');

    echo json_encode($export, JSON_PRETTY_PRINT);
    exit;
}


/* ==========================
   HANDLE FORM SUBMISSION
========================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    /* ==========================
       APP SETTINGS
    ========================== */
    if (!empty($_POST['settings']) && is_array($_POST['settings'])) {
        $stmt = $db->prepare("
            INSERT INTO app_settings (setting_key, setting_value)
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
        ");
        foreach ($_POST['settings'] as $key => $value) {
            $stmt->execute([$key, trim($value)]);
        }
    }

    /* ==========================
       BRANDING FILES
    ========================== */
    $systemDir = "../../uploads/system/";
    if (!is_dir($systemDir))
        mkdir($systemDir, 0777, true);

    foreach (['logo' => 'logo_path', 'favicon' => 'favicon_path'] as $input => $key) {
        if (!empty($_FILES[$input]['name'])) {
            $ext = pathinfo($_FILES[$input]['name'], PATHINFO_EXTENSION);
            $filename = $key . "." . $ext;
            move_uploaded_file($_FILES[$input]['tmp_name'], $systemDir . $filename);

            $db->prepare("
                INSERT INTO app_settings (setting_key, setting_value)
                VALUES (?, ?)
                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
            ")->execute([$key, "/uploads/system/" . $filename]);
        }
    }

    /* ==========================
       SMTP SETTINGS
    ========================== */
    if (!empty($_POST['smtp'])) {
        $db->query("TRUNCATE TABLE notification_settings");

        $db->prepare("
            INSERT INTO notification_settings
            (email_host,email_user,email_pass,email_port,encryption,timeout,from_email,from_name,email_enabled)
            VALUES (?,?,?,?,?,?,?,?,?)
        ")->execute([
                    $_POST['smtp']['host'] ?? '',
                    $_POST['smtp']['user'] ?? '',
                    $_POST['smtp']['pass'] ?? '',
                    $_POST['smtp']['port'] ?? '',
                    $_POST['smtp']['encryption'] ?? 'tls',
                    $_POST['smtp']['timeout'] ?? 30,
                    $_POST['smtp']['from_email'] ?? '',
                    $_POST['smtp']['from_name'] ?? '',
                    isset($_POST['smtp']['enabled']) ? 1 : 0
                ]);
    }

    /* ==========================
       ADMIN ACCOUNT
    ========================== */
    if (!empty($_POST['admin'])) {
        $db->prepare("
            UPDATE users SET
                full_name = ?,
                email = ?,
                phone = ?
            WHERE role = 1
            LIMIT 1
        ")->execute([
                    $_POST['admin']['name'],
                    $_POST['admin']['email'],
                    $_POST['admin']['phone']
                ]);
    }

    /* ==========================
       ADMIN PROFILE IMAGE ✅ FIXED
    ========================== */
    if (!empty($_FILES['admin_image']['name'])) {

        $adminDir = "../../uploads/admin/";
        if (!is_dir($adminDir))
            mkdir($adminDir, 0777, true);

        $ext = strtolower(pathinfo($_FILES['admin_image']['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'webp'];

        if (in_array($ext, $allowed)) {
            $filename = "admin_" . time() . "." . $ext;

            move_uploaded_file(
                $_FILES['admin_image']['tmp_name'],
                $adminDir . $filename
            );

            $db->prepare("
                UPDATE users
                SET profile_image = ?
                WHERE role = 1
                LIMIT 1
            ")->execute(["/uploads/admin/" . $filename]);
        }
    }

    /* ==========================
       ADMIN PASSWORD
    ========================== */
    if (
        !empty($_POST['admin_password']['current']) &&
        !empty($_POST['admin_password']['new']) &&
        !empty($_POST['admin_password']['confirm'])
    ) {
        if ($_POST['admin_password']['new'] !== $_POST['admin_password']['confirm']) {
            die("Password confirmation mismatch");
        }

        $stmt = $db->query("SELECT password FROM users WHERE role = 1 LIMIT 1");
        $hash = $stmt->fetchColumn();

        if (!password_verify($_POST['admin_password']['current'], $hash)) {
            die("Current password incorrect");
        }

        $db->prepare("
            UPDATE users SET password = ?
            WHERE role = 1
            LIMIT 1
        ")->execute([
                    password_hash($_POST['admin_password']['new'], PASSWORD_DEFAULT)
                ]);
    }

    header("Location: account-settings.php?success=1");
    exit;
}


/* ==========================
   FETCH SMTP SETTINGS
========================== */
$smtp = $db->query("SELECT * FROM notification_settings LIMIT 1")
    ->fetch(PDO::FETCH_ASSOC);

/* ==========================
   FETCH ADMIN USER
========================== */
$admin = $db->query("SELECT * FROM users WHERE role = 1 LIMIT 1")
    ->fetch(PDO::FETCH_ASSOC);

/* ==========================
   LOAD PAGE TEMPLATE
========================== */
include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";
?>

<style>
    body {
        background-color: #f8f9fa;
    }

    .app-content-header {
        background: linear-gradient(135deg, #1173d4 0%, #0d5cb6 100%);
        color: white;
        padding: 1.5rem 0;
        margin-bottom: 1.5rem;
    }

    .app-content-header h3 {
        font-weight: 600;
        margin: 0;
    }

    .card {
        border-radius: 12px;
        box-shadow: 0 2px 12px rgba(0, 0, 0, 0.08);
        border: 1px solid #e9ecef;
        margin-bottom: 1.5rem;
    }

    .card-header {
        background-color: #fff;
        border-bottom: 1px solid #e9ecef;
        padding: 1.25rem 1.5rem;
        border-radius: 12px 12px 0 0 !important;
    }

    .card-header h5 {
        font-weight: 600;
        color: #2c3e50;
        margin: 0;
    }

    .nav-tabs {
        border-bottom: 2px solid #e9ecef;
    }

    .nav-tabs .nav-link {
        border: none;
        color: #6c757d;
        font-weight: 500;
        padding: 0.75rem 1.5rem;
        border-radius: 8px 8px 0 0;
    }

    .nav-tabs .nav-link.active {
        color: #1173d4;
        background-color: transparent;
        border-bottom: 3px solid #1173d4;
    }

    .form-label {
        font-weight: 500;
        color: #2c3e50;
        margin-bottom: 0.5rem;
    }

    .form-control,
    .form-select {
        border-radius: 6px;
        padding: 0.5rem 0.75rem;
    }

    .form-control:focus,
    .form-select:focus {
        border-color: #1173d4;
        box-shadow: 0 0 0 0.2rem rgba(17, 115, 212, 0.25);
    }

    .btn {
        border-radius: 6px;
        font-weight: 500;
        padding: 0.5rem 1rem;
    }

    .btn-primary {
        background-color: #1173d4;
        border-color: #1173d4;
    }

    .btn-primary:hover {
        background-color: #0d5cb6;
        border-color: #0d5cb6;
    }

    .image-preview-container {
        display: flex;
        flex-wrap: wrap;
        gap: 1rem;
        margin-top: 1rem;
    }

    .image-preview {
        width: 150px;
        height: 150px;
        border: 2px dashed #dee2e6;
        border-radius: 8px;
        display: flex;
        align-items: center;
        justify-content: center;
        overflow: hidden;
        position: relative;
    }

    .image-preview img {
        max-width: 100%;
        max-height: 100%;
        object-fit: contain;
    }

    .image-preview .placeholder {
        color: #6c757d;
        text-align: center;
        padding: 1rem;
    }

    .image-preview .remove-btn {
        position: absolute;
        top: 5px;
        right: 5px;
        background: rgba(0, 0, 0, 0.7);
        color: white;
        border: none;
        border-radius: 50%;
        width: 24px;
        height: 24px;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
    }

    .settings-section {
        margin-bottom: 2rem;
    }

    .settings-section h6 {
        font-weight: 600;
        color: #2c3e50;
        margin-bottom: 1rem;
        padding-bottom: 0.5rem;
        border-bottom: 1px solid #e9ecef;
    }

    .test-connection-btn {
        margin-top: 0.5rem;
    }

    .form-text {
        font-size: 0.875rem;
        color: #6c757d;
    }

    .required::after {
        content: " *";
        color: #dc3545;
    }
</style>

<main class="app-main">
    <div class="app-content-header">
        <div class="container-fluid">
            <div class="row">
                <div class="col-sm-6">
                    <h3 class="mb-0">Business Settings</h3>
                    <p class="mb-0 opacity-75">Manage your business branding, contact details, and configurations</p>
                </div>
                <div class="col-sm-6 text-sm-end">
                    <div class="btn-group">
                       <a href="account-settings.php?export_settings=1" class="btn btn-light">
    <i class="bi bi-download me-1"></i> Export Settings
</a>

                        <button class="btn btn-light">
                            <i class="bi bi-arrow-clockwise me-1"></i> Reset to Defaults
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="app-content">
        <div class="container-fluid">

            <ul class="nav nav-tabs" id="settingsTab" role="tablist">
                <li class="nav-item">
                    <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#branding" type="button">
                        <i class="bi bi-palette me-1"></i> Branding
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link" data-bs-toggle="tab" data-bs-target="#contact" type="button">
                        <i class="bi bi-telephone me-1"></i> Contact Details
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link" data-bs-toggle="tab" data-bs-target="#smtp" type="button">
                        <i class="bi bi-envelope me-1"></i> SMTP Configuration
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link" data-bs-toggle="tab" data-bs-target="#admin" type="button">
                        <i class="bi bi-person-gear me-1"></i> Admin Account
                    </button>
                </li>
            </ul>

            <div class="tab-content mt-4">
                <form method="POST" enctype="multipart/form-data">
                    <div class="tab-content mt-4">
                        <!-- Branding Tab -->
                        <div class="tab-pane fade show active" id="branding">
                            <div class="card">
                                <div class="card-header">
                                    <h5 class="mb-0">Branding & Appearance</h5>
                                </div>
                                <div class="card-body">
                                        <div class="settings-section">
                                            <h6>Logo & Favicon</h6>
                                            <div class="row">

                                                <!-- LOGO -->
                                                <div class="col-md-6">
                                                    <div class="mb-3">
                                                        <label class="form-label required">Main Logo</label>
                                                        <input class="form-control" type="file" name="logo"
                                                            accept="image/*">
                                                        <div class="form-text">Recommended size: 200x60px. Formats: PNG,
                                                            JPG, SVG</div>
                                                    </div>
                                                    <div class="image-preview-container">
                                                        <div class="image-preview">
                                                            <?php if (s('logo_path')): ?>
                                                                <img src="<?= s('logo_path') ?>" class="img-fluid">
                                                            <?php else: ?>
                                                                <div class="placeholder">
                                                                    <i class="bi bi-image fs-1"></i>
                                                                    <div>Logo Preview</div>
                                                                </div>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                </div>

                                                <!-- FAVICON -->
                                                <div class="col-md-6">
                                                    <div class="mb-3">
                                                        <label class="form-label required">Favicon</label>
                                                        <input class="form-control" type="file" name="favicon"
                                                            accept="image/*">
                                                        <div class="form-text">Recommended size: 32x32px. Format: ICO or
                                                            PNG</div>
                                                    </div>
                                                    <div class="image-preview-container">
                                                        <div class="image-preview">
                                                            <?php if (s('favicon_path')): ?>
                                                                <img src="<?= s('favicon_path') ?>" class="img-fluid">
                                                            <?php else: ?>
                                                                <div class="placeholder">
                                                                    <i class="bi bi-image fs-1"></i>
                                                                    <div>Favicon Preview</div>
                                                                </div>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                </div>

                                            </div>
                                        </div>

                                        <div class="settings-section">
                                            <h6>Color Scheme</h6>
                                            <div class="row">

                                                <div class="col-md-6">
                                                    <div class="mb-3">
                                                        <label class="form-label">Primary Color</label>
                                                        <div class="input-group">
                                                            <input type="color" class="form-control form-control-color"
                                                                name="settings[primary_color]"
                                                                value="<?= s('primary_color', '#1173d4') ?>">
                                                            <input type="text" class="form-control"
                                                                value="<?= s('primary_color', '#1173d4') ?>">
                                                        </div>
                                                    </div>
                                                </div>

                                                <div class="col-md-6">
                                                    <div class="mb-3">
                                                        <label class="form-label">Secondary Color</label>
                                                        <div class="input-group">
                                                            <input type="color" class="form-control form-control-color"
                                                                name="settings[secondary_color]"
                                                                value="<?= s('secondary_color', '#6c757d') ?>">
                                                            <input type="text" class="form-control"
                                                                value="<?= s('secondary_color', '#6c757d') ?>">
                                                        </div>
                                                    </div>
                                                </div>

                                            </div>
                                        </div>

                                        <div class="settings-section">
                                            <h6>Business Information</h6>

                                            <div class="row">
                                                <div class="col-md-6">
                                                    <div class="mb-3">
                                                        <label class="form-label required">Business Name</label>
                                                        <input type="text" class="form-control"
                                                            name="settings[business_name]"
                                                            value="<?= s('business_name') ?>" required>
                                                    </div>
                                                </div>

                                                <div class="col-md-6">
                                                    <div class="mb-3">
                                                        <label class="form-label">Tagline</label>
                                                        <input type="text" class="form-control"
                                                            name="settings[business_tagline]"
                                                            value="<?= s('business_tagline') ?>">
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="mb-3">
                                                <label class="form-label">Business Description</label>
                                                <textarea class="form-control" rows="3"
                                                    name="settings[business_description]"><?= s('business_description') ?></textarea>
                                            </div>
                                        </div>

                                        <div class="d-flex justify-content-end mt-4">
                                            <button type="reset" class="btn btn-secondary me-2">Reset</button>
                                            <button type="submit" name="save_branding" class="btn btn-primary">
                                                Save Branding Settings
                                            </button>
                                        </div>

                                </div>
                            </div>
                        </div>

                        <!-- Contact Details Tab -->
                        <div class="tab-pane fade" id="contact">
                            <div class="card">
                                <div class="card-header">
                                    <h5 class="mb-0">Contact Details</h5>
                                </div>
                                <div class="card-body">

                                        <div class="settings-section">
                                            <h6>Primary Contact Information</h6>
                                            <div class="row">

                                                <div class="col-md-6">
                                                    <div class="mb-3">
                                                        <label for="contactEmail" class="form-label required">Email
                                                            Address</label>
                                                        <input type="email" class="form-control" id="contactEmail"
                                                            name="settings[contact_email]"
                                                            value="<?= s('contact_email') ?>"
       data-original="<?= htmlspecialchars($admin['email']) ?>" required>
                                                    </div>
                                                </div>

                                                <div class="col-md-6">
                                                    <div class="mb-3">
                                                        <label for="contactPhone" class="form-label required">Phone
                                                            Number</label>
                                                        <input type="tel" class="form-control" id="contactPhone"
                                                            name="settings[contact_phone]"
                                                            value="<?= s('contact_phone') ?>" required>
                                                    </div>
                                                </div>

                                            </div>

                                            <div class="row">

                                                <div class="col-md-6">
                                                    <div class="mb-3">
                                                        <label for="supportEmail" class="form-label">Support
                                                            Email</label>
                                                        <input type="email" class="form-control" id="supportEmail"
                                                            name="settings[support_email]"
                                                            value="<?= s('support_email') ?>"
       data-original="<?= htmlspecialchars($admin['email']) ?>">
                                                    </div>
                                                </div>

                                                <div class="col-md-6">
                                                    <div class="mb-3">
                                                        <label for="supportPhone" class="form-label">Support
                                                            Phone</label>
                                                        <input type="tel" class="form-control" id="supportPhone"
                                                            name="settings[support_phone]"
                                                            value="<?= s('support_phone') ?>">
                                                    </div>
                                                </div>

                                            </div>
                                        </div>

                                        <div class="settings-section">
                                            <h6>Address Information</h6>

                                            <div class="row">
                                                <div class="col-md-6">
                                                    <div class="mb-3">
                                                        <label for="streetAddress" class="form-label">Street
                                                            Address</label>
                                                        <input type="text" class="form-control" id="streetAddress"
                                                            name="settings[street_address]"
                                                            value="<?= s('street_address') ?>">
                                                    </div>
                                                </div>

                                                <div class="col-md-6">
                                                    <div class="mb-3">
                                                        <label for="city" class="form-label">City</label>
                                                        <input type="text" class="form-control" id="city"
                                                            name="settings[city]" value="<?= s('city') ?>">
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="row">

                                                <div class="col-md-6">
                                                    <div class="mb-3">
                                                        <label for="state" class="form-label">State</label>
                                                        <input type="text" class="form-control" id="state"
                                                            name="settings[state]" value="<?= s('state') ?>">
                                                    </div>
                                                </div>

                                                <div class="col-md-6">
                                                    <div class="mb-3">
                                                        <label for="country" class="form-label">Country</label>
                                                        <input type="text" class="form-control" id="country"
                                                            name="settings[country]" value="<?= s('country') ?>">
                                                    </div>
                                                </div>

                                            </div>

                                            <div class="mb-3">
                                                <label for="postalCode" class="form-label">Postal Code</label>
                                                <input type="text" class="form-control" id="postalCode"
                                                    name="settings[postal_code]" value="<?= s('postal_code') ?>">
                                            </div>
                                        </div>

                                        <div class="settings-section">
                                            <h6>Social Media & Online Presence</h6>

                                            <div class="row">
                                                <div class="col-md-6">
                                                    <div class="mb-3">
                                                        <label for="website" class="form-label">Website</label>
                                                        <input type="url" class="form-control" id="website"
                                                            name="settings[website]" value="<?= s('website') ?>">
                                                    </div>
                                                </div>

                                                <div class="col-md-6">
                                                    <div class="mb-3">
                                                        <label for="facebook" class="form-label">Facebook</label>
                                                        <input type="url" class="form-control" id="facebook"
                                                            name="settings[facebook]" value="<?= s('facebook') ?>">
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="row">

                                                <div class="col-md-6">
                                                    <div class="mb-3">
                                                        <label for="twitter" class="form-label">Twitter</label>
                                                        <input type="url" class="form-control" id="twitter"
                                                            name="settings[twitter]" value="<?= s('twitter') ?>">
                                                    </div>
                                                </div>

                                                <div class="col-md-6">
                                                    <div class="mb-3">
                                                        <label for="instagram" class="form-label">Instagram</label>
                                                        <input type="url" class="form-control" id="instagram"
                                                            name="settings[instagram]" value="<?= s('instagram') ?>">
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="d-flex justify-content-end mt-4">
                                            <button type="reset" class="btn btn-secondary me-2">Reset</button>
                                            <button type="submit" class="btn btn-primary">
                                                Save Contact Details
                                            </button>
                                        </div>
                                </div>
                            </div>
                        </div>

                        <!-- SMTP Configuration Tab -->
                        <div class="tab-pane fade" id="smtp">
                            <div class="card">
                                <div class="card-header">
                                    <h5 class="mb-0">SMTP Email Configuration</h5>
                                </div>
                                <div class="card-body">

                                        <div class="settings-section">
                                            <h6>SMTP Server Settings</h6>

                                            <div class="row">
                                                <div class="col-md-6">
                                                    <div class="mb-3">
                                                        <label for="smtpHost" class="form-label required">SMTP
                                                            Host</label>
                                                        <input type="text" class="form-control" id="smtpHost"
                                                            name="smtp[host]"
                                                            value="<?= htmlspecialchars($smtp['email_host'] ?? '') ?>"
                                                            required>
                                                    </div>
                                                </div>

                                                <div class="col-md-6">
                                                    <div class="mb-3">
                                                        <label for="smtpPort" class="form-label required">SMTP
                                                            Port</label>
                                                        <input type="number" class="form-control" id="smtpPort"
                                                            name="smtp[port]"
                                                            value="<?= htmlspecialchars($smtp['email_port'] ?? '') ?>"
                                                            required>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="row">

                                                <div class="col-md-6">
                                                    <div class="mb-3">
                                                        <label for="smtpUsername" class="form-label required">SMTP
                                                            Username</label>
                                                        <input type="text" class="form-control" id="smtpUsername"
                                                            name="smtp[user]"
                                                            value="<?= htmlspecialchars($smtp['email_user'] ?? '') ?>"
                                                            required>
                                                    </div>
                                                </div>

                                                <div class="col-md-6">
                                                    <div class="mb-3">
                                                        <label for="smtpPassword" class="form-label required">SMTP
                                                            Password</label>
                                                        <input type="password" class="form-control" id="smtpPassword"
                                                            name="smtp[pass]" placeholder="••••••••">
                                                    </div>
                                                </div>

                                            </div>

                                            <div class="row">

                                                <div class="col-md-6">
                                                    <div class="mb-3">
                                                        <label for="smtpEncryption"
                                                            class="form-label">Encryption</label>
                                                        <select class="form-select" id="smtpEncryption"
                                                            name="smtp[encryption]">
                                                            <option value="tls" <?= ($smtp['encryption'] ?? 'tls') === 'tls' ? 'selected' : '' ?>>TLS</option>
                                                            <option value="ssl" <?= ($smtp['encryption'] ?? '') === 'ssl' ? 'selected' : '' ?>>SSL</option>
                                                            <option value="none" <?= ($smtp['encryption'] ?? '') === 'none' ? 'selected' : '' ?>>None</option>
                                                        </select>
                                                    </div>
                                                </div>

                                                <div class="col-md-6">
                                                    <div class="mb-3">
                                                        <label for="smtpTimeout" class="form-label">Timeout
                                                            (seconds)</label>
                                                        <input type="number" class="form-control" id="smtpTimeout"
                                                            name="smtp[timeout]"
                                                            value="<?= htmlspecialchars($smtp['timeout'] ?? 30) ?>">
                                                    </div>
                                                </div>

                                            </div>

                                            <div class="mb-3">
                                                <button type="button"
                                                    class="btn btn-outline-primary test-connection-btn">
                                                    <i class="bi bi-plug me-1"></i> Test SMTP Connection
                                                </button>
                                            </div>
                                        </div>

                                        <div class="settings-section">
                                            <h6>Email Settings</h6>

                                            <div class="row">
                                                <div class="col-md-6">
                                                    <div class="mb-3">
                                                        <label for="fromEmail" class="form-label required">From Email
                                                            Address</label>
                                                        <input type="email" class="form-control" id="fromEmail"
                                                            name="smtp[from_email]"
                                                            value="<?= htmlspecialchars($smtp['from_email'] ?? '') ?>"
       data-original="<?= htmlspecialchars($admin['email']) ?>"
                                                            required>
                                                    </div>
                                                </div>

                                                <div class="col-md-6">
                                                    <div class="mb-3">
                                                        <label for="fromName" class="form-label required">From
                                                            Name</label>
                                                        <input type="text" class="form-control" id="fromName"
                                                            name="smtp[from_name]"
                                                            value="<?= htmlspecialchars($smtp['from_name'] ?? '') ?>"
                                                            required>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="mb-3">
                                                <div class="form-check form-switch">
                                                    <input type="checkbox"
       name="smtp[enabled]"
       data-original="<?= !empty($smtp['email_enabled']) ? '1' : '0' ?>"
       <?= !empty($smtp['email_enabled']) ? 'checked' : '' ?>>

                                                    <label class="form-check-label" for="emailNotifications">
                                                        Enable Email Notifications
                                                    </label>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="d-flex justify-content-end mt-4">
                                            <button type="reset" class="btn btn-secondary me-2">Reset</button>
                                            <button type="submit" class="btn btn-primary">
                                                Save SMTP Settings
                                            </button>
                                        </div>
                                </div>
                            </div>
                        </div>


                        <!-- Admin Account Tab -->
                        <div class="tab-pane fade" id="admin">
                            <div class="card">
                                <div class="card-header">
                                    <h5 class="mb-0">Admin Account Settings</h5>
                                </div>
                                <div class="card-body">

                                        <div class="settings-section">
                                            <h6>Account Information</h6>

                                            <div class="row">
                                                <div class="col-md-6">
                                                    <div class="mb-3">
                                                        <label for="adminName" class="form-label required">Full
                                                            Name</label>
                                                        <input type="text" class="form-control" id="adminName"
                                                            name="admin[name]"
                                                            value="<?= htmlspecialchars($admin['full_name']) ?>"
                                                            required>
                                                    </div>
                                                </div>

                                                <div class="col-md-6">
                                                    <div class="mb-3">
                                                        <label for="adminEmail" class="form-label required">Email
                                                            Address</label>
                                                        <input type="email"
                                   name="admin[email]"
       value="<?= $admin['email'] ?>"
       data-original="<?= htmlspecialchars($admin['email']) ?>">

                                                    </div>
                                                </div>
                                            </div>

                                            <div class="row">
                                                <div class="col-md-6">
                                                    <div class="mb-3">
                                                        <label for="adminUsername"
                                                            class="form-label required">Username</label>
                                                        <input type="text" class="form-control" id="adminUsername"
                                                            value="<?= htmlspecialchars($admin['username']) ?>"
                                                            readonly>
                                                    </div>
                                                </div>

                                                <div class="col-md-6">
                                                    <div class="mb-3">
                                                        <label for="adminPhone" class="form-label">Phone Number</label>
                                                        <input type="tel" class="form-control" id="adminPhone"
                                                            name="admin[phone]"
                                                            value="<?= htmlspecialchars($admin['phone']) ?>">
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="settings-section">
                                            <h6>Profile Image</h6>

                                            <div class="row">
                                                <div class="col-md-6">
                                                    <div class="mb-3">
                                                        <label for="adminImage" class="form-label">Profile
                                                            Picture</label>
                                                        <input class="form-control" type="file" id="adminImage"
                                                            name="admin_image" accept="image/*">
                                                    </div>
                                                </div>

                                                <div class="col-md-6">
                                                    <div class="image-preview-container">
                                                        <div class="image-preview">
                                                            <?php if (!empty($admin['profile_image'])): ?>
                                                               <img src="<?= $admin['profile_image'] ?>"
     data-original="<?= $admin['profile_image'] ?>"
     class="img-fluid">

                                                            <?php else: ?>
                                                                <div class="placeholder">
                                                                    <i class="bi bi-person-circle fs-1"></i>
                                                                    <div>Profile Preview</div>
                                                                </div>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="settings-section">
                                            <h6>Change Password</h6>

                                            <div class="row">
                                                <div class="col-md-6">
                                                    <div class="mb-3">
                                                        <label for="currentPassword" class="form-label">Current
                                                            Password</label>
                                                        <input type="password" class="form-control" id="currentPassword"
                                                            name="admin_password[current]">
                                                    </div>
                                                </div>

                                                <div class="col-md-6">
                                                    <div class="mb-3">
                                                        <label for="newPassword" class="form-label">New Password</label>
                                                        <input type="password" class="form-control" id="newPassword"
                                                            name="admin_password[new]">
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="mb-3">
                                                <label for="confirmPassword" class="form-label">Confirm New
                                                    Password</label>
                                                <input type="password" class="form-control" id="confirmPassword"
                                                    name="admin_password[confirm]">
                                            </div>
                                        </div>

                                        <div class="d-flex justify-content-end mt-4">
                                         <button type="button" class="btn btn-secondary me-2 btn-reset-tab">
    Reset
</button>

                                            <button type="submit" class="btn btn-primary">
                                                Save Account Settings
                                            </button>
                                        </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="text-end mt-4">
                        <button class="btn btn-primary btn-lg">
                            <i class="fa fa-save"></i> Save All Settings
                        </button>
                    </div>

                </form>
            </div>
        </div>
    </div>
</main>

<script>
document.querySelectorAll('.btn-reset-tab').forEach(btn => {
    btn.addEventListener('click', function () {
        const tabPane = this.closest('.tab-pane');

        tabPane.querySelectorAll('input, textarea, select').forEach(el => {
            if (el.dataset.original !== undefined) {
                if (el.type === 'checkbox') {
                    el.checked = el.dataset.original === '1';
                } else {
                    el.value = el.dataset.original;
                }
            }
        });

        // reset previews (images)
        tabPane.querySelectorAll('.image-preview img').forEach(img => {
            img.src = img.dataset.original;
        });
    });
});
</script>

<script>
    document.querySelector(".test-connection-btn").addEventListener("click", function(){

    let email = document.getElementById("fromEmail").value;

    if(!email){
        alert("Enter From Email first");
        return;
    }

    const btn = this;
    btn.innerHTML = "Testing...";
    btn.disabled = true;

    fetch("test-smtp.php",{
        method:"POST",
        headers:{
            "Content-Type":"application/x-www-form-urlencoded"
        },
        body:"email="+encodeURIComponent(email)
    })
    .then(res=>res.json())
    .then(data=>{

        btn.innerHTML = "Test SMTP Connection";
        btn.disabled = false;

        if(data.success){
            Swal.fire("Success", data.message, "success");
        }else{
            Swal.fire("Error", data.message, "error");
        }

    })
    .catch(()=>{

        btn.innerHTML = "Test SMTP Connection";
        btn.disabled = false;

        Swal.fire("Error","Connection failed","error");

    });

});
</script>

<?php include "../../includes/footer.php"; ?>