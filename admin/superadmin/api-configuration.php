<?php
$page_title = "API Configuration";
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

/* ==========================
   FETCH API KEYS (IGNORE STRIPE)
========================== */

$apiRows = $db->query("
    SELECT t.*
    FROM api_keys t
    INNER JOIN (
        SELECT provider, MAX(id) id
        FROM api_keys
        WHERE provider != 'stripe'
        GROUP BY provider
    ) x ON t.id = x.id
")->fetchAll(PDO::FETCH_ASSOC);

$apis = [];

foreach ($apiRows as $r) {
    $apis[strtolower($r['provider'])] = $r;
}

/* ==========================
   FETCH PAYMENT GATEWAYS
========================== */

$gatewayRows = $db->query("
    SELECT *
    FROM payment_gateways
    ORDER BY gateway
")->fetchAll(PDO::FETCH_ASSOC);

$gateways = [];

foreach ($gatewayRows as $row) {

    $extra = [];
    if (!empty($row['extra_config'])) {
        $extra = json_decode($row['extra_config'], true);
    }

    $row['extra_config'] = $extra;

    $gateways[strtolower($row['gateway'])] = $row;
}

$apis = [];
foreach ($apiRows as $r) {
    $apis[$r['provider']] = $r;
}

/* ==========================
   FETCH PUSH SETTINGS
========================== */
$pushKeys = [
    'push_server_key' => '',
    'push_sender_id' => '',
    'push_vapid_public' => '',
    'push_vapid_private' => '',
    'push_enabled' => '0',
    'push_sound' => '1',
    'push_vibration' => '1',
    'push_badge' => '1',
];

$placeholders = implode(',', array_fill(0, count($pushKeys), '?'));
$stmt = $db->prepare("
    SELECT setting_key, setting_value
    FROM app_settings
    WHERE setting_key IN ($placeholders)
");
$stmt->execute(array_keys($pushKeys));
$pushSettings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

foreach ($pushKeys as $k => $d) {
    if (!isset($pushSettings[$k])) {
        $pushSettings[$k] = $d;
    }
}

/* ==========================
   SAVE
========================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    /* API KEYS */
    if (!empty($_POST['apis'])) {
        foreach ($_POST['apis'] as $provider => $data) {
            $db->prepare("
                UPDATE api_keys
                SET api_key = ?, secret_key = ?, status = ?
                WHERE provider = ?
                ORDER BY id DESC
                LIMIT 1
            ")->execute([
                        trim($data['api_key'] ?? ''),
                        trim($data['secret_key'] ?? ''),
                        isset($data['status']) ? 1 : 0,
                        $provider
                    ]);
        }
    }

    /* PUSH SETTINGS */
    $stmt = $db->prepare("
        INSERT INTO app_settings (setting_key, setting_value)
        VALUES (?, ?)
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
    ");

    foreach ($pushKeys as $k => $d) {
        $val = $_POST['push'][$k] ?? '0';
        $stmt->execute([$k, $val]);
    }

    header("Location: api-configuration.php?saved=1");
    exit;
}

if (!empty($_POST['gateways'])) {

    foreach ($_POST['gateways'] as $gateway => $data) {

        $db->prepare("
            UPDATE payment_gateways
            SET public_key = ?, secret_key = ?, status = ?
            WHERE gateway = ?
        ")->execute([
            trim($data['public_key'] ?? ''),
            trim($data['secret_key'] ?? ''),
            $data['status'] ?? 'inactive',
            $gateway
        ]);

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

    .api-section {
        margin-bottom: 2rem;
    }

    .api-section h6 {
        font-weight: 600;
        color: #2c3e50;
        margin-bottom: 1rem;
        padding-bottom: 0.5rem;
        border-bottom: 1px solid #e9ecef;
    }

    .api-icon {
        width: 40px;
        height: 40px;
        border-radius: 8px;
        display: flex;
        align-items: center;
        justify-content: center;
        margin-right: 1rem;
        flex-shrink: 0;
    }

    .api-icon.maps {
        background-color: #e3f2fd;
        color: #1173d4;
    }

    .api-icon.sms {
        background-color: #e8f5e9;
        color: #4caf50;
    }

    .api-icon.payment {
        background-color: #fff3e0;
        color: #ff9800;
    }

    .api-icon.push {
        background-color: #f3e5f5;
        color: #9c27b0;
    }

    .api-status {
        display: inline-flex;
        align-items: center;
        padding: 0.25rem 0.75rem;
        border-radius: 20px;
        font-size: 0.75rem;
        font-weight: 500;
    }

    .status-connected {
        background-color: #e8f5e9;
        color: #2e7d32;
    }

    .status-disconnected {
        background-color: #ffebee;
        color: #c62828;
    }

    .status-testing {
        background-color: #fff3e0;
        color: #ef6c00;
    }

    .test-btn {
        margin-left: 1rem;
    }

    .settings-saved-alert {
        display: none;
        position: fixed;
        top: 20px;
        right: 20px;
        z-index: 1050;
        min-width: 300px;
    }

    .api-info {
        font-size: 0.875rem;
        color: #6c757d;
        margin-top: 0.25rem;
    }
</style>

<main class="app-main">
    <div class="app-content-header">
        <div class="container-fluid">
            <div class="row">
                <div class="col-sm-6">
                    <h3 class="mb-0">API Configuration</h3>
                    <p class="mb-0 opacity-75">Manage third-party API integrations and push notifications</p>
                </div>
                <div class="col-sm-6 text-sm-end">
                    <div class="btn-group">
                        <button class="btn btn-light" id="testAllBtn">
                            <i class="bi bi-plug me-1"></i> Test All Connections
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="app-content">
        <div class="container-fluid">

            <!-- GOOGLE MAPS -->
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <div class="d-flex align-items-center">
                        <div class="api-icon maps"><i class="bi bi-geo-alt-fill"></i></div>
                        <div>
                            <h5 class="mb-0">Google Maps API</h5>
                            <span
                                class="api-status <?= !empty($apis['google_maps']['status']) ? 'status-connected' : 'status-disconnected' ?>">
                                <i
                                    class="bi <?= !empty($apis['google_maps']['status']) ? 'bi-check-circle' : 'bi-x-circle' ?> me-1"></i>
                                <?= !empty($apis['google_maps']['status']) ? 'Connected' : 'Not Configured' ?>
                            </span>
                        </div>
                    </div>
                </div>

                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="apis[google_maps][status]" value="0">

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Public Key</label>
                                <input class="form-control" name="apis[google_maps][api_key]"
                                    value="<?= htmlspecialchars($apis['google_maps']['api_key'] ?? '') ?>">
                                <div class="api-info">Used for client-side map rendering</div>
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label">Secret Key</label>
                                <input type="password" class="form-control" name="apis[google_maps][secret_key]"
                                    value="<?= htmlspecialchars($apis['google_maps']['secret_key'] ?? '') ?>">
                                <div class="api-info">Used for server-side geocoding</div>
                            </div>
                        </div>

                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="apis[google_maps][status]" value="1"
                                <?= !empty($apis['google_maps']['status']) ? 'checked' : '' ?>>
                            <label class="form-check-label">Enable Google Maps</label>
                        </div>

                        <div class="d-flex justify-content-end mt-3">
                            <button class="btn btn-primary">Save API Keys</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- SMS (TWILIO) -->
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <div class="d-flex align-items-center">
                        <div class="api-icon sms"><i class="bi bi-chat-dots-fill"></i></div>
                        <div>
                            <h5 class="mb-0">SMS Gateway API</h5>
                            <span
                                class="api-status <?= !empty($apis['twilio']['status']) ? 'status-connected' : 'status-disconnected' ?>">
                                <i
                                    class="bi <?= !empty($apis['twilio']['status']) ? 'bi-check-circle' : 'bi-x-circle' ?> me-1"></i>
                                <?= !empty($apis['twilio']['status']) ? 'Connected' : 'Not Configured' ?>
                            </span>
                        </div>
                    </div>
                </div>

                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="apis[twilio][status]" value="0">

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Account SID</label>
                                <input class="form-control" name="apis[twilio][api_key]"
                                    value="<?= htmlspecialchars($apis['twilio']['api_key'] ?? '') ?>">
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label">Auth Token</label>
                                <input type="password" class="form-control" name="apis[twilio][secret_key]"
                                    value="<?= htmlspecialchars($apis['twilio']['secret_key'] ?? '') ?>">
                            </div>
                        </div>

                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" name="apis[twilio][status]" value="1"
                                <?= !empty($apis['twilio']['status']) ? 'checked' : '' ?>>
                            <label class="form-check-label">Enable SMS</label>
                        </div>

                        <div class="d-flex justify-content-end mt-3">
                            <button class="btn btn-primary">Save SMS Configuration</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- PAYSTACK -->
            <?php foreach ($gateways as $gatewayName => $gw): ?>

                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <div class="d-flex align-items-center">
                            <div class="api-icon payment">
                                <i class="bi bi-credit-card-2-front-fill"></i>
                            </div>

                            <div>
                                <h5 class="mb-0">
                                    <?= ucfirst($gatewayName) ?> Payment API
                                </h5>

                                <span
                                    class="api-status <?= ($gw['status'] ?? '') === 'active' ? 'status-connected' : 'status-disconnected' ?>">
                                    <i
                                        class="bi <?= ($gw['status'] ?? '') === 'active' ? 'bi-check-circle' : 'bi-x-circle' ?> me-1"></i>

                                    <?= ($gw['status'] ?? '') === 'active' ? 'Connected' : 'Not Configured' ?>
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="card-body">

                        <form method="POST">

                            <input type="hidden" name="gateways[<?= $gatewayName ?>][status]" value="inactive">

                            <div class="row">

                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Public Key</label>

                                    <input class="form-control" name="gateways[<?= $gatewayName ?>][public_key]"
                                        value="<?= htmlspecialchars($gw['public_key'] ?? '') ?>">
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Secret Key</label>

                                    <input type="password" class="form-control"
                                        name="gateways[<?= $gatewayName ?>][secret_key]"
                                        value="<?= htmlspecialchars($gw['secret_key'] ?? '') ?>">
                                </div>

                            </div>

                            <div class="form-check form-switch">

                                <input class="form-check-input" type="checkbox" name="gateways[<?= $gatewayName ?>][status]"
                                    value="active" <?= ($gw['status'] ?? '') === 'active' ? 'checked' : '' ?>>

                                <label class="form-check-label">
                                    Enable <?= ucfirst($gatewayName) ?>
                                </label>

                            </div>

                            <div class="d-flex justify-content-end mt-3">
                                <button class="btn btn-primary">
                                    Save <?= ucfirst($gatewayName) ?> Settings
                                </button>
                            </div>

                        </form>

                    </div>
                </div>

            <?php endforeach; ?>

            <!-- PUSH -->
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <div class="d-flex align-items-center">
                        <div class="api-icon push"><i class="bi bi-bell-fill"></i></div>
                        <div>
                            <h5 class="mb-0">Push Notifications</h5>
                            <span
                                class="api-status <?= $pushSettings['push_enabled'] == '1' ? 'status-connected' : 'status-disconnected' ?>">
                                <i
                                    class="bi <?= $pushSettings['push_enabled'] == '1' ? 'bi-check-circle' : 'bi-x-circle' ?> me-1"></i>
                                <?= $pushSettings['push_enabled'] == '1' ? 'Connected' : 'Not Configured' ?>
                            </span>
                        </div>
                    </div>
                </div>

                <div class="card-body">
                    <form method="POST">
                        <input type="hidden" name="push[push_enabled]" value="0">

                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" name="push[push_enabled]" value="1"
                                <?= $pushSettings['push_enabled'] == '1' ? 'checked' : '' ?>>
                            <label class="form-check-label">Enable Push Notifications</label>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Server Key</label>
                                <input type="password" class="form-control" name="push[push_server_key]"
                                    value="<?= htmlspecialchars($pushSettings['push_server_key']) ?>">
                            </div>

                            <div class="col-md-6 mb-3">
                                <label class="form-label">Sender ID</label>
                                <input class="form-control" name="push[push_sender_id]"
                                    value="<?= htmlspecialchars($pushSettings['push_sender_id']) ?>">
                            </div>
                        </div>

                        <div class="d-flex justify-content-end">
                            <button class="btn btn-primary">Save Push Settings</button>
                        </div>
                    </form>
                </div>
            </div>

<!-- EDRIC TECH SOLUTION API -->

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">

    <div class="d-flex align-items-center">

        <div class="api-icon payment">
            <i class="bi bi-cloud-arrow-down-fill"></i>
        </div>

        <div>
            <h5 class="mb-0">Edric Tech Solution API</h5>

            <span
                class="api-status <?= !empty($apis['edric_tech']['status'])
                    ? 'status-connected'
                    : 'status-disconnected' ?>">

                <i
                    class="bi <?= !empty($apis['edric_tech']['status'])
                        ? 'bi-check-circle'
                        : 'bi-x-circle' ?> me-1"></i>

                <?= !empty($apis['edric_tech']['status'])
                    ? 'Connected'
                    : 'Not Configured' ?>

            </span>
        </div>

    </div>

</div>


<div class="card-body">

    <form method="POST">

        <!-- Default disabled value -->
        <input
            type="hidden"
            name="apis[edric_tech][status]"
            value="0"
        >


        <div class="row">

            <!-- MERCHANT KEY -->
            <div class="col-md-6 mb-3">

                <label class="form-label">
                    Merchant Key
                </label>

                <input
                    type="password"
                    class="form-control"
                    name="apis[edric_tech][api_key]"
                    value="<?= htmlspecialchars(
                        $apis['edric_tech']['api_key'] ?? '',
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>"
                >

                <div class="api-info">
                    Merchant key provided by Edric Tech Solution.
                </div>

            </div>


            <!-- ENVIRONMENT -->
            <div class="col-md-6 mb-3">

                <label class="form-label">
                    Environment
                </label>

                <input
                    type="text"
                    class="form-control"
                    value="Sandbox"
                    readonly
                >

                <div class="api-info">
                    Edric Tech Sandbox API environment.
                </div>

            </div>


            <!-- BASE URL -->
            <div class="col-md-12 mb-3">

                <label class="form-label">
                    API Base URL
                </label>

                <input
                    type="text"
                    class="form-control"
                    value="https://rgj.apis.ng/abia/sandbox/v1/"
                    readonly
                >

            </div>

        </div>


        <!-- ENABLE API -->

        <div class="form-check form-switch">

            <input
                class="form-check-input"
                type="checkbox"
                name="apis[edric_tech][status]"
                value="1"
                <?= !empty($apis['edric_tech']['status'])
                    ? 'checked'
                    : '' ?>
            >

            <label class="form-check-label">
                Enable Edric Tech API
            </label>

        </div>


        <!-- SAVE -->

        <div class="d-flex justify-content-end mt-3">

            <button
                type="submit"
                class="btn btn-primary">

                Save Edric API Settings

            </button>

        </div>

    </form>

</div>

</div>

        </div>
    </div>
</main>

<?php include "../../includes/footer.php"; ?>