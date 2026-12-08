<?php
$page_title = "Notification Settings";
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

/* ==========================
   DEFAULT NOTIFICATION VALUES
========================== */
$defaultNotifications = [
    'sms_notifications' => '1',
    'email_notifications' => '1',
    'push_notifications' => '0',
    'system_alerts' => '1',
    'performance_reports' => '1',
    'security_alerts' => '1'
];

/* ==========================
   HANDLE FORM SUBMIT
========================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $stmt = $db->prepare("
        INSERT INTO app_settings (setting_key, setting_value)
        VALUES (?, ?)
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
    ");

    // Reset to defaults
    if (isset($_POST['reset_defaults'])) {
        foreach ($defaultNotifications as $key => $val) {
            $stmt->execute([$key, $val]);
        }
        header("Location: notifications-settings.php?reset=1");
        exit;
    }

    // Save notification toggles (CORRECT)
    if (isset($_POST['notifications'])) {
        foreach ($defaultNotifications as $key => $defaultVal) {

            $value = ($_POST['notifications'][$key] === '1') ? '1' : '0';

            $stmt->execute([$key, $value]);
        }
    }


    header("Location: notifications-settings.php?saved=1");
    exit;
}

/* ==========================
   FETCH CURRENT SETTINGS
========================== */
$keys = array_keys($defaultNotifications);
$placeholders = implode(',', array_fill(0, count($keys), '?'));

$fetchStmt = $db->prepare("
    SELECT setting_key, setting_value
    FROM app_settings
    WHERE setting_key IN ($placeholders)
");
$fetchStmt->execute($keys);

$settings = $fetchStmt->fetchAll(PDO::FETCH_KEY_PAIR);
if (!is_array($settings)) {
    $settings = [];
}

// Apply defaults if missing
foreach ($defaultNotifications as $key => $defaultVal) {
    if (!isset($settings[$key])) {
        $settings[$key] = $defaultVal;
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

    .notification-section {
        margin-bottom: 2rem;
    }

    .notification-section h6 {
        font-weight: 600;
        color: #2c3e50;
        margin-bottom: 1rem;
        padding-bottom: 0.5rem;
        border-bottom: 1px solid #e9ecef;
    }

    .notification-item {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 1rem;
        border: 1px solid #e9ecef;
        border-radius: 8px;
        margin-bottom: 0.75rem;
        background-color: #fff;
    }

    .notification-item:last-child {
        margin-bottom: 0;
    }

    .notification-info {
        flex: 1;
    }

    .notification-title {
        font-weight: 500;
        color: #2c3e50;
        margin-bottom: 0.25rem;
    }

    .notification-description {
        font-size: 0.875rem;
        color: #6c757d;
    }

    .form-check-input:checked {
        background-color: #1173d4;
        border-color: #1173d4;
    }

    .form-check-input:focus {
        border-color: #1173d4;
        box-shadow: 0 0 0 0.2rem rgba(17, 115, 212, 0.25);
    }

    .notification-icon {
        width: 40px;
        height: 40px;
        border-radius: 8px;
        display: flex;
        align-items: center;
        justify-content: center;
        margin-right: 1rem;
        flex-shrink: 0;
    }

    .notification-icon.sms {
        background-color: #e3f2fd;
        color: #1173d4;
    }

    .notification-icon.email {
        background-color: #e8f5e9;
        color: #4caf50;
    }

    .notification-icon.push {
        background-color: #fff3e0;
        color: #ff9800;
    }

    .notification-icon.system {
        background-color: #f3e5f5;
        color: #9c27b0;
    }

    .notification-preference {
        display: flex;
        align-items: center;
    }

    .settings-saved-alert {
        display: none;
        position: fixed;
        top: 20px;
        right: 20px;
        z-index: 1050;
        min-width: 300px;
    }
</style>

<!-- Main Content -->
<main class="app-main">

    <div class="app-content-header">
        <div class="container-fluid">
            <div class="row">
                <div class="col-sm-6">
                    <h3 class="mb-0">Notification Settings</h3>
                    <p class="mb-0 opacity-75">
                        Manage how and when you receive notifications
                    </p>
                </div>
                <div class="col-sm-6 text-sm-end">
                    <div class="btn-group">
                        <button type="button" class="btn btn-light" id="enableAllBtn">
                            <i class="bi bi-check-all me-1"></i> Enable All
                        </button>
                        <button type="button" class="btn btn-light" id="disableAllBtn">
                            <i class="bi bi-x-circle me-1"></i> Disable All
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="app-content">
        <div class="container-fluid">

            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">Notification Channels</h5>
                </div>

                <div class="card-body">

                    <form method="POST" id="notificationChannelsForm">

                        <!-- ==========================
     COMMUNICATION CHANNELS
========================== -->
                        <div class="notification-section">
                            <h6>Communication Channels</h6>

                            <!-- SMS -->
                            <div class="notification-item">
                                <div class="notification-preference">
                                    <div class="notification-icon sms">
                                        <i class="bi bi-chat-dots"></i>
                                    </div>
                                    <div class="notification-info">
                                        <div class="notification-title">SMS Notifications</div>
                                        <div class="notification-description">
                                            Receive important alerts via text message
                                        </div>
                                    </div>
                                </div>
                                <div class="form-check form-switch">
                                    <input type="hidden" name="notifications[sms_notifications]" value="0">

                                    <input class="form-check-input toggle" type="checkbox"
                                        name="notifications[sms_notifications]" value="1"
                                        <?= $settings['sms_notifications'] === '1' ? 'checked' : '' ?>>
                                </div>
                            </div>

                            <!-- Email -->
                            <div class="notification-item">
                                <div class="notification-preference">
                                    <div class="notification-icon email">
                                        <i class="bi bi-envelope"></i>
                                    </div>
                                    <div class="notification-info">
                                        <div class="notification-title">Email Notifications</div>
                                        <div class="notification-description">
                                            Receive detailed notifications via email
                                        </div>
                                    </div>
                                </div>
                                <div class="form-check form-switch">
                                    <input type="hidden" name="notifications[email_notifications]" value="0">

                                    <input class="form-check-input toggle" type="checkbox"
                                        name="notifications[email_notifications]" value="1"
                                        <?= $settings['email_notifications'] === '1' ? 'checked' : '' ?>>
                                </div>
                            </div>

                            <!-- Push -->
                            <div class="notification-item">
                                <div class="notification-preference">
                                    <div class="notification-icon push">
                                        <i class="bi bi-bell"></i>
                                    </div>
                                    <div class="notification-info">
                                        <div class="notification-title">Push Notifications</div>
                                        <div class="notification-description">
                                            Receive instant alerts on your devices
                                        </div>
                                    </div>
                                </div>
                                <div class="form-check form-switch">
                                    <input type="hidden" name="notifications[push_notifications]" value="0">

                                    <input class="form-check-input toggle" type="checkbox"
                                        name="notifications[push_notifications]" value="1"
                                        <?= $settings['push_notifications'] === '1' ? 'checked' : '' ?>>
                                </div>
                            </div>
                        </div>

                        <!-- ==========================
     SYSTEM NOTIFICATIONS
========================== -->
                        <div class="notification-section">
                            <h6>System Notifications</h6>

                            <!-- System Alerts -->
                            <div class="notification-item">
                                <div class="notification-preference">
                                    <div class="notification-icon system">
                                        <i class="bi bi-exclamation-triangle"></i>
                                    </div>
                                    <div class="notification-info">
                                        <div class="notification-title">System Alerts</div>
                                        <div class="notification-description">
                                            Critical system updates and maintenance notifications
                                        </div>
                                    </div>
                                </div>
                                <div class="form-check form-switch">
                                    <input type="hidden" name="notifications[system_alerts]" value="0">

                                    <input class="form-check-input toggle" type="checkbox"
                                        name="notifications[system_alerts]" value="1"
                                        <?= $settings['system_alerts'] === '1' ? 'checked' : '' ?>>
                                </div>
                            </div>

                            <!-- Reports -->
                            <div class="notification-item">
                                <div class="notification-preference">
                                    <div class="notification-icon system">
                                        <i class="bi bi-graph-up"></i>
                                    </div>
                                    <div class="notification-info">
                                        <div class="notification-title">Performance Reports</div>
                                        <div class="notification-description">
                                            Weekly and monthly performance summaries
                                        </div>
                                    </div>
                                </div>
                                <div class="form-check form-switch">
                                    <input type="hidden" name="notifications[performance_reports]" value="0">

                                    <input class="form-check-input toggle" type="checkbox"
                                        name="notifications[performance_reports]" value="1"
                                        <?= $settings['performance_reports'] === '1' ? 'checked' : '' ?>>
                                </div>
                            </div>

                            <!-- Security -->
                            <div class="notification-item">
                                <div class="notification-preference">
                                    <div class="notification-icon system">
                                        <i class="bi bi-shield-check"></i>
                                    </div>
                                    <div class="notification-info">
                                        <div class="notification-title">Security Alerts</div>
                                        <div class="notification-description">
                                            Security-related notifications and updates
                                        </div>
                                    </div>
                                </div>
                                <div class="form-check form-switch">
                                    <input type="hidden" name="notifications[security_alerts]" value="0">

                                    <input class="form-check-input toggle" type="checkbox"
                                        name="notifications[security_alerts]" value="1"
                                        <?= $settings['security_alerts'] === '1' ? 'checked' : '' ?>>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex justify-content-end mt-4">
                            <button type="submit" name="reset_defaults" class="btn btn-secondary me-2">
                                Reset to Defaults
                            </button>
                            <button type="submit" class="btn btn-primary">
                                Save Notification Settings
                            </button>
                        </div>

                    </form>

                </div>
            </div>

        </div>
    </div>
</main>

<!-- Enable / Disable All -->
<script>
    document.getElementById('enableAllBtn').onclick = () =>
        document.querySelectorAll('.toggle').forEach(t => t.checked = true);

    document.getElementById('disableAllBtn').onclick = () =>
        document.querySelectorAll('.toggle').forEach(t => t.checked = false);
</script>

<?php include "../../includes/footer.php"; ?>