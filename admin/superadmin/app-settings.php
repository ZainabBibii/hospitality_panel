<?php
$page_title = "App Settings";
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

/* ==========================
   SETTINGS DEFINITION
========================== */
$defaults = [
    'business_name' => 'Amena Hospitality Rating',
    'app_version' => '1.0.0',
    'app_description' => '',
    'primary_color' => '#1173d4',
    'secondary_color' => '#6c757d',
    'success_color' => '#198754',
    'danger_color' => '#dc3545',
    'default_language' => 'en',
    'timezone' => 'UTC',
    'date_format' => 'YYYY-MM-DD',
    'items_per_page' => '25',
    'dark_mode' => '1',
    'rtl_support' => '0',
    'pwa_support' => '1',
    'offline_mode' => '0',
];

/* ==========================
   SAVE SETTINGS
========================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? 'save';

    $stmt = $db->prepare("
        INSERT INTO app_settings (setting_key, setting_value)
        VALUES (?, ?)
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
    ");

    if ($action === 'reset') {

        // RESET TO DEFAULTS (DB LEVEL)
        foreach ($defaults as $key => $default) {
            $stmt->execute([$key, $default]);
        }

        header("Location: app-settings.php?reset=1");
        exit;
    }

    // NORMAL SAVE
    foreach ($defaults as $key => $default) {
        $value = $_POST['settings'][$key] ?? $default;
        $stmt->execute([$key, trim($value)]);
    }

    header("Location: app-settings.php?saved=1");
    exit;
}

/* ==========================
   FETCH SETTINGS
========================== */
$placeholders = implode(',', array_fill(0, count($defaults), '?'));
$fetch = $db->prepare("
    SELECT setting_key, setting_value 
    FROM app_settings 
    WHERE setting_key IN ($placeholders)
");
$fetch->execute(array_keys($defaults));
$settings = $fetch->fetchAll(PDO::FETCH_KEY_PAIR);

foreach ($defaults as $k => $v) {
    if (!isset($settings[$k])) {
        $settings[$k] = $v;
    }
}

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

    .color-preview {
        width: 40px;
        height: 40px;
        border-radius: 8px;
        border: 2px solid #e9ecef;
        margin-right: 1rem;
    }

    .color-input-group {
        display: flex;
        align-items: center;
        margin-bottom: 1rem;
    }

    .color-input-group input[type="color"] {
        width: 60px;
        height: 40px;
        border: none;
        border-radius: 6px;
        margin-right: 1rem;
    }

    .color-input-group input[type="text"] {
        flex: 1;
    }

    .form-text {
        font-size: 0.875rem;
        color: #6c757d;
        margin-top: 0.25rem;
    }

    .settings-saved-alert {
        display: none;
        position: fixed;
        top: 20px;
        right: 20px;
        z-index: 1050;
        min-width: 300px;
    }

    .theme-preview {
        background: white;
        border-radius: 8px;
        padding: 1.5rem;
        border: 1px solid #e9ecef;
        margin-top: 1rem;
    }

    .preview-button {
        background-color: var(--primary-color, #1173d4);
        color: white;
        border: none;
        padding: 0.5rem 1rem;
        border-radius: 6px;
        margin-right: 0.5rem;
        margin-bottom: 0.5rem;
    }

    .preview-secondary {
        background-color: var(--secondary-color, #6c757d);
        color: white;
    }

    .preview-card {
        background: white;
        border: 1px solid #e9ecef;
        border-radius: 8px;
        padding: 1rem;
        margin-top: 1rem;
    }

    .preview-header {
        color: var(--primary-color, #1173d4);
        font-weight: 600;
        margin-bottom: 0.5rem;
    }
</style>

<main class="app-main">
    <div class="app-content-header">
        <div class="container-fluid">
            <form method="POST">
            <div class="row">
                <div class="col-sm-6">
                    <h3 class="mb-0">App Settings</h3>
                    <p class="mb-0 opacity-75">Customize your application appearance and behavior</p>
                </div>
                <div class="col-sm-6 text-sm-end">
                    <div class="btn-group">
                        <button type="button" class="btn btn-light" id="resetDefaultsBtn">
                            <i class="bi bi-arrow-clockwise me-1"></i> Reset to Defaults
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="app-content">
        <div class="container-fluid">
                <input type="hidden" name="action" id="settingsAction" value="save">
                <div class="row">
                    <div class="col-lg-8">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0">Application Configuration</h5>
                            </div>
                            <div class="card-body">
                                <div class="settings-section">
                                    <h6>Basic Information</h6>

                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label for="appName" class="form-label">Application Name</label>
                                                <input type="text" class="form-control" id="appName"
                                                    name="settings[business_name]" placeholder="Enter application name"
                                                    value="<?= htmlspecialchars($settings['business_name']) ?>"
                                                    required>
                                                <div class="form-text">Display name for your application</div>
                                            </div>
                                        </div>

                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label for="appVersion" class="form-label">Version</label>
                                                <input type="text" class="form-control" id="appVersion"
                                                    name="settings[app_version]" placeholder="Enter version number"
                                                    value="<?= htmlspecialchars($settings['app_version']) ?>">
                                                <div class="form-text">Current application version</div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="mb-3">
                                        <label for="appDescription" class="form-label">Description</label>
                                        <textarea class="form-control" id="appDescription"
                                            name="settings[app_description]" rows="3"
                                            placeholder="Enter application description"><?= htmlspecialchars($settings['app_description']) ?></textarea>
                                        <div class="form-text">Brief description of your application</div>
                                    </div>
                                </div>

                                <div class="settings-section">
                                    <h6>Theme Colors</h6>

                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label class="form-label">Primary Color</label>
                                                <div class="color-input-group">
                                                    <input type="color" class="form-control form-control-color"
                                                        id="primaryColor" name="settings[primary_color]"
                                                        value="<?= htmlspecialchars($settings['primary_color']) ?>"
                                                        title="Choose primary theme color">
                                                    <input type="text" class="form-control" id="primaryColorText"
                                                        value="<?= htmlspecialchars($settings['primary_color']) ?>"
                                                        placeholder="#1173d4">
                                                </div>
                                                <div class="form-text">
                                                    Used for main buttons, highlights, and navigation
                                                </div>
                                            </div>
                                        </div>

                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label class="form-label">Secondary Color</label>
                                                <div class="color-input-group">
                                                    <input type="color" class="form-control form-control-color"
                                                        id="secondaryColor" name="settings[secondary_color]"
                                                        value="<?= htmlspecialchars($settings['secondary_color']) ?>"
                                                        title="Choose secondary theme color">
                                                    <input type="text" class="form-control" id="secondaryColorText"
                                                        value="<?= htmlspecialchars($settings['secondary_color']) ?>"
                                                        placeholder="#6c757d">
                                                </div>
                                                <div class="form-text">
                                                    Used for secondary buttons and accents
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label class="form-label">Success Color</label>
                                                <div class="color-input-group">
                                                    <input type="color" class="form-control form-control-color"
                                                        id="successColor" name="settings[success_color]"
                                                        value="<?= htmlspecialchars($settings['success_color']) ?>"
                                                        title="Choose success color">
                                                    <input type="text" class="form-control" id="successColorText"
                                                        value="<?= htmlspecialchars($settings['success_color']) ?>"
                                                        placeholder="#198754">
                                                </div>
                                            </div>
                                        </div>

                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label class="form-label">Danger Color</label>
                                                <div class="color-input-group">
                                                    <input type="color" class="form-control form-control-color"
                                                        id="dangerColor" name="settings[danger_color]"
                                                        value="<?= htmlspecialchars($settings['danger_color']) ?>"
                                                        title="Choose danger color">
                                                    <input type="text" class="form-control" id="dangerColorText"
                                                        value="<?= htmlspecialchars($settings['danger_color']) ?>"
                                                        placeholder="#dc3545">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="settings-section">
                                    <h6>Display Settings</h6>

                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label for="language" class="form-label">Default Language</label>
                                                <select class="form-select" id="language"
                                                    name="settings[default_language]">
                                                    <option value="en" <?= $settings['default_language'] === 'en' ? 'selected' : '' ?>>English</option>
                                                    <option value="fr" <?= $settings['default_language'] === 'fr' ? 'selected' : '' ?>>French</option>
                                                    <option value="es" <?= $settings['default_language'] === 'es' ? 'selected' : '' ?>>Spanish</option>
                                                    <option value="ar" <?= $settings['default_language'] === 'ar' ? 'selected' : '' ?>>Arabic</option>
                                                </select>
                                            </div>
                                        </div>

                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label for="timezone" class="form-label">Timezone</label>
                                                <select class="form-select" id="timezone" name="settings[timezone]">
                                                    <option value="UTC" <?= $settings['timezone'] === 'UTC' ? 'selected' : '' ?>>UTC</option>
                                                    <option value="Africa/Lagos"
                                                        <?= $settings['timezone'] === 'Africa/Lagos' ? 'selected' : '' ?>>
                                                        West Africa Time (WAT)
                                                    </option>
                                                    <option value="America/New_York"
                                                        <?= $settings['timezone'] === 'America/New_York' ? 'selected' : '' ?>>
                                                        Eastern Time (ET)
                                                    </option>
                                                    <option value="Europe/London"
                                                        <?= $settings['timezone'] === 'Europe/London' ? 'selected' : '' ?>>
                                                        Greenwich Mean Time (GMT)
                                                    </option>
                                                </select>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label for="dateFormat" class="form-label">Date Format</label>
                                                <select class="form-select" id="dateFormat"
                                                    name="settings[date_format]">
                                                    <option value="MM/DD/YYYY"
                                                        <?= $settings['date_format'] === 'MM/DD/YYYY' ? 'selected' : '' ?>>
                                                        MM/DD/YYYY
                                                    </option>
                                                    <option value="DD/MM/YYYY"
                                                        <?= $settings['date_format'] === 'DD/MM/YYYY' ? 'selected' : '' ?>>
                                                        DD/MM/YYYY
                                                    </option>
                                                    <option value="YYYY-MM-DD"
                                                        <?= $settings['date_format'] === 'YYYY-MM-DD' ? 'selected' : '' ?>>
                                                        YYYY-MM-DD
                                                    </option>
                                                </select>
                                            </div>
                                        </div>

                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <label for="itemsPerPage" class="form-label">Items Per Page</label>
                                                <select class="form-select" id="itemsPerPage"
                                                    name="settings[items_per_page]">
                                                    <option value="10" <?= $settings['items_per_page'] === '10' ? 'selected' : '' ?>>
                                                        10 items
                                                    </option>
                                                    <option value="25" <?= $settings['items_per_page'] === '25' ? 'selected' : '' ?>>
                                                        25 items
                                                    </option>
                                                    <option value="50" <?= $settings['items_per_page'] === '50' ? 'selected' : '' ?>>
                                                        50 items
                                                    </option>
                                                    <option value="100" <?= $settings['items_per_page'] === '100' ? 'selected' : '' ?>>
                                                        100 items
                                                    </option>
                                                </select>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="settings-section">
                                    <h6>Feature Toggles</h6>

                                    <div class="row">
                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <div class="form-check form-switch">
                                                    <input type="hidden" name="settings[dark_mode]" value="0">
                                                    <input class="form-check-input" type="checkbox" id="darkModeToggle"
                                                        name="settings[dark_mode]" value="1"
                                                        <?= $settings['dark_mode'] === '1' ? 'checked' : '' ?>>
                                                    <label class="form-check-label" for="darkModeToggle">
                                                        Dark Mode Support
                                                    </label>
                                                </div>
                                            </div>

                                            <div class="mb-3">
                                                <div class="form-check form-switch">
                                                    <input type="hidden" name="settings[rtl_support]" value="0">
                                                    <input class="form-check-input" type="checkbox"
                                                        id="rtlSupportToggle" name="settings[rtl_support]" value="1"
                                                        <?= $settings['rtl_support'] === '1' ? 'checked' : '' ?>>
                                                    <label class="form-check-label" for="rtlSupportToggle">
                                                        RTL Language Support
                                                    </label>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="col-md-6">
                                            <div class="mb-3">
                                                <div class="form-check form-switch">
                                                    <input type="hidden" name="settings[pwa_support]" value="0">
                                                    <input class="form-check-input" type="checkbox"
                                                        id="pwaSupportToggle" name="settings[pwa_support]" value="1"
                                                        <?= $settings['pwa_support'] === '1' ? 'checked' : '' ?>>
                                                    <label class="form-check-label" for="pwaSupportToggle">
                                                        PWA Support
                                                    </label>
                                                </div>
                                            </div>

                                            <div class="mb-3">
                                                <div class="form-check form-switch">
                                                    <input type="hidden" name="settings[offline_mode]" value="0">
                                                    <input class="form-check-input" type="checkbox"
                                                        id="offlineModeToggle" name="settings[offline_mode]" value="1"
                                                        <?= $settings['offline_mode'] === '1' ? 'checked' : '' ?>>
                                                    <label class="form-check-label" for="offlineModeToggle">
                                                        Offline Mode
                                                    </label>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="d-flex justify-content-end mt-4">
                                 <button type="button" class="btn btn-secondary me-2" id="softResetBtn"> Reset</button>
                                    <button type="submit" class="btn btn-primary">Save Settings</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- RIGHT PANEL -->
                    <div class="col-lg-4">

                        <!-- ================= THEME PREVIEW ================= -->
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0">Theme Preview</h5>
                            </div>
                            <div class="card-body">

                                <div class="theme-preview" style="
                    --primary-color: <?= htmlspecialchars($settings['primary_color']) ?>;
                    --secondary-color: <?= htmlspecialchars($settings['secondary_color']) ?>;
                    --success-color: <?= htmlspecialchars($settings['success_color']) ?>;
                    --danger-color: <?= htmlspecialchars($settings['danger_color']) ?>;
                 ">

                                    <div class="preview-header">Button Styles</div>

                                    <button class="preview-button" style="background-color: var(--primary-color);">
                                        Primary Button
                                    </button>

                                    <button class="preview-button preview-secondary"
                                        style="background-color: var(--secondary-color);">
                                        Secondary Button
                                    </button>

                                    <div class="preview-header mt-3">Card Example</div>

                                    <div class="preview-card">
                                        <div style="
                        color: var(--primary-color);
                        font-weight: 600;
                        margin-bottom: 0.5rem;
                    ">
                                            Sample Card Title
                                        </div>

                                        <p style="
                        color: #6c757d;
                        margin: 0;
                        font-size: 0.875rem;
                    ">
                                            This is how your cards will appear with the selected theme colors.
                                        </p>
                                    </div>

                                    <div class="preview-header mt-3">Status Indicators</div>

                                    <div style="display: flex; gap: 1rem; flex-wrap: wrap;">
                                        <span style="
                        background-color: var(--success-color);
                        color: white;
                        padding: 0.25rem 0.5rem;
                        border-radius: 4px;
                        font-size: 0.75rem;
                    ">
                                            Success
                                        </span>

                                        <span style="
                        background-color: var(--danger-color);
                        color: white;
                        padding: 0.25rem 0.5rem;
                        border-radius: 4px;
                        font-size: 0.75rem;
                    ">
                                            Danger
                                        </span>
                                    </div>

                                </div>
                            </div>
                        </div>

                        <!-- ================= CURRENT CONFIGURATION ================= -->
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0">Current Configuration</h5>
                            </div>

                            <div class="card-body">
                                <div class="mb-3">
                                    <strong>App Name:</strong>
                                    <span id="currentAppName">
                                        <?= htmlspecialchars($settings['business_name']) ?>
                                    </span>
                                </div>

                                <div class="mb-3">
                                    <strong>Version:</strong>
                                    <span id="currentVersion">
                                        <?= htmlspecialchars($settings['app_version']) ?>
                                    </span>
                                </div>

                                <div class="mb-3">
                                    <strong>Primary Color:</strong>
                                    <span id="currentPrimaryColor">
                                        <?= htmlspecialchars($settings['primary_color']) ?>
                                    </span>
                                </div>

                                <div class="mb-3">
                                    <strong>Language:</strong>
                                    <span id="currentLanguage">
                                        <?= strtoupper(htmlspecialchars($settings['default_language'])) ?>
                                    </span>
                                </div>

                                <div class="mb-3">
                                    <strong>Timezone:</strong>
                                    <span id="currentTimezone">
                                        <?= htmlspecialchars($settings['timezone']) ?>
                                    </span>
                                </div>
                            </div>
                        </div>

                    </div>

                </div>
            </form>
        </div>
    </div>
</main>

<script>
document.getElementById('resetDefaultsBtn').addEventListener('click', function () {
    if (!confirm('This will reset ALL app settings to default values. Continue?')) {
        return;
    }

    document.getElementById('settingsAction').value = 'reset';
    this.closest('form').submit();
});

const DEFAULTS = <?= json_encode($defaults) ?>;
</script>

<script>
document.getElementById('softResetBtn').addEventListener('click', function () {
    if (!confirm('Reset form fields to default values?')) return;

    // TEXT / SELECT / TEXTAREA
    Object.keys(DEFAULTS).forEach(key => {
        const input = document.querySelector(`[name="settings[${key}]"]`);
        if (!input) return;

        if (input.type === 'checkbox') {
            input.checked = DEFAULTS[key] === '1';
        } else {
            input.value = DEFAULTS[key];
        }
    });

    // Sync color text inputs
    document.getElementById('primaryColorText').value = DEFAULTS.primary_color;
    document.getElementById('secondaryColorText').value = DEFAULTS.secondary_color;
    document.getElementById('successColorText').value = DEFAULTS.success_color;
    document.getElementById('dangerColorText').value = DEFAULTS.danger_color;
});
</script>


<?php include "../../includes/footer.php"; ?>