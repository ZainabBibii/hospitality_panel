<?php
$page_title = "ABSSIN Integration";

require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";
require_once "../../config/abssin.php";

$flash = null;

/* =========================================================
   SAVE SETTINGS
========================================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save') {
    try {
        $environment = ($_POST['environment'] ?? 'sandbox') === 'live' ? 'live' : 'sandbox';
        $liveUrl = trim($_POST['live_base_url'] ?? '');
        $sandboxUrl = trim($_POST['sandbox_base_url'] ?? '');

        foreach (['Live base URL' => $liveUrl, 'Sandbox base URL' => $sandboxUrl] as $label => $url) {
            if ($url !== '' && (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('#^https://#i', $url))) {
                throw new RuntimeException("$label must be a valid https:// address.");
            }
        }

        $enabled = isset($_POST['enabled']);
        if ($enabled && $environment === 'live' && $liveUrl === '') {
            throw new RuntimeException('Enter the live base URL before enabling the live integration.');
        }

        app_setting_set($db, 'abssin_enabled', $enabled ? '1' : '0');
        app_setting_set($db, 'abssin_environment', $environment);
        app_setting_set($db, 'abssin_sandbox_base_url', $sandboxUrl);
        app_setting_set($db, 'abssin_live_base_url', $liveUrl);
        app_setting_set($db, 'abssin_timeout', (string) max(5, min(120, (int) ($_POST['timeout'] ?? 30))));
        app_setting_set($db, 'abssin_auth_header', preg_replace('/[^A-Za-z0-9\-_]/', '', $_POST['auth_header'] ?? ''));

        // Only overwrite the secret when a new value was typed (the field is never pre-filled).
        if (isset($_POST['clear_auth_value'])) {
            app_setting_set($db, 'abssin_auth_value', '');
        } elseif (trim($_POST['auth_value'] ?? '') !== '') {
            app_setting_set($db, 'abssin_auth_value', trim($_POST['auth_value']));
        }

        foreach (['validate', 'individual', 'non_individual'] as $key) {
            $path = trim($_POST['endpoint_' . $key] ?? '');
            if ($path !== '') {
                app_setting_set($db, 'abssin_endpoint_' . $key, '/' . ltrim($path, '/'));
            }
        }

        $flash = ['success', 'ABSSIN settings saved. Changes apply immediately to the app and portal.'];
    } catch (Throwable $e) {
        $flash = ['danger', $e->getMessage()];
    }
}

/* =========================================================
   TEST CONNECTION
========================================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'test') {
    $cfg = abssin_config($db);
    if ($cfg['base_url'] === '') {
        $flash = ['warning', 'No base URL is configured for the ' . $cfg['environment'] . ' environment.'];
    } else {
        $curl = curl_init(abssin_url($db, 'validate'));
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode(['customerId' => 'CONNECTION-TEST']),
            CURLOPT_HTTPHEADER => abssin_headers($db),
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => $cfg['timeout'],
        ]);
        curl_exec($curl);
        $http = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $err = curl_error($curl);
        curl_close($curl);

        if ($err) {
            $flash = ['danger', 'Could not reach the ABSSIN API: ' . $err];
        } elseif ($http >= 500 || $http === 0) {
            $flash = ['warning', "The ABSSIN API responded with HTTP $http. The service may be unavailable."];
        } elseif ($http === 401 || $http === 403) {
            $flash = ['warning', "Reached the API but it rejected the credentials (HTTP $http). Check the authentication header."];
        } else {
            $flash = ['success', "Connection OK – the API responded with HTTP $http (a validation error for the test ID is expected)."];
        }
    }
}

$cfg = abssin_config($db);
$hasSecret = $cfg['auth_value'] !== '';

$enabledStates = 0;
try {
    $enabledStates = (int) $db->query("SELECT COUNT(*) FROM edric_api_enabled_states WHERE enabled = 1")->fetchColumn();
} catch (Throwable $e) {
}

include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";

$e = fn($v) => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
?>
<main class="app-main">
    <div class="app-content">
        <div class="container-fluid py-4" style="max-width: 980px">

            <div class="mb-4">
                <h3 class="fw-bold mb-1">ABSSIN Integration</h3>
                <p class="text-muted mb-0">Connect the Edric / ABSSIN taxpayer API. Everything here takes effect immediately – no app update needed.</p>
            </div>

            <?php if ($flash): ?>
                <div class="alert alert-<?= $e($flash[0]) ?>"><?= $e($flash[1]) ?></div>
            <?php endif; ?>

            <div class="alert <?= $cfg['enabled'] ? 'alert-success' : 'alert-secondary' ?> d-flex align-items-center gap-3">
                <i class="bi <?= $cfg['enabled'] ? 'bi-plug-fill' : 'bi-pause-circle' ?> fs-3"></i>
                <div>
                    <?php if ($cfg['enabled']): ?>
                        <b>Integration active</b> – <?= $e(ucfirst($cfg['environment'])) ?> environment, required in <?= $enabledStates ?> state(s).
                    <?php else: ?>
                        <b>Integration postponed</b> – agents onboard businesses without ABSSIN validation.
                        Switch it on here once the live API is available.
                    <?php endif; ?>
                </div>
            </div>

            <form method="post" class="card border-0 shadow-sm mb-4" autocomplete="off">
                <input type="hidden" name="action" value="save">
                <div class="card-body p-4">

                    <div class="form-check form-switch mb-4">
                        <input class="form-check-input" type="checkbox" role="switch" id="enabled" name="enabled" <?= $cfg['enabled'] ? 'checked' : '' ?>>
                        <label class="form-check-label fw-semibold" for="enabled">Enable ABSSIN integration</label>
                        <div class="form-text">When off, the ABSSIN step is skipped everywhere. Per-state requirements are set on the
                            <a href="edric_api.php">ABSSIN states</a> page.</div>
                    </div>

                    <div class="mb-4">
                        <label class="form-label fw-semibold">Environment</label>
                        <div class="d-flex gap-4">
                            <div class="form-check"><input class="form-check-input" type="radio" name="environment" id="envSandbox" value="sandbox" <?= $cfg['environment'] === 'sandbox' ? 'checked' : '' ?>><label class="form-check-label" for="envSandbox">Sandbox (testing)</label></div>
                            <div class="form-check"><input class="form-check-input" type="radio" name="environment" id="envLive" value="live" <?= $cfg['environment'] === 'live' ? 'checked' : '' ?>><label class="form-check-label" for="envLive">Live (production)</label></div>
                        </div>
                    </div>

                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label class="form-label">Live base URL</label>
                            <input type="url" class="form-control" name="live_base_url" value="<?= $e(app_setting_get($db, 'abssin_live_base_url', '')) ?>" placeholder="https://… (provided by Edric)">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Sandbox base URL</label>
                            <input type="url" class="form-control" name="sandbox_base_url" value="<?= $e(app_setting_get($db, 'abssin_sandbox_base_url', '')) ?>">
                        </div>
                    </div>

                    <h6 class="fw-bold">Authentication</h6>
                    <p class="text-muted small">If the live API requires a key, enter the header name and value supplied by Edric (for example <code>Authorization</code> / <code>Bearer xyz</code> or <code>x-api-key</code> / <code>xyz</code>).</p>
                    <div class="row g-3 mb-4">
                        <div class="col-md-5">
                            <label class="form-label">Header name</label>
                            <input type="text" class="form-control" name="auth_header" value="<?= $e($cfg['auth_header']) ?>" placeholder="Authorization">
                        </div>
                        <div class="col-md-7">
                            <label class="form-label">Header value / API key</label>
                            <input type="password" class="form-control" name="auth_value" value="" placeholder="<?= $hasSecret ? '•••••••• (saved – leave blank to keep)' : 'Not set' ?>" autocomplete="new-password">
                            <?php if ($hasSecret): ?>
                                <div class="form-check mt-1"><input class="form-check-input" type="checkbox" name="clear_auth_value" id="clearSecret"><label class="form-check-label small" for="clearSecret">Remove saved key</label></div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <h6 class="fw-bold">Endpoints</h6>
                    <div class="row g-3 mb-4">
                        <div class="col-md-4"><label class="form-label small">Validate customer</label><input class="form-control form-control-sm" name="endpoint_validate" value="<?= $e($cfg['endpoints']['validate']) ?>"></div>
                        <div class="col-md-4"><label class="form-label small">Create individual</label><input class="form-control form-control-sm" name="endpoint_individual" value="<?= $e($cfg['endpoints']['individual']) ?>"></div>
                        <div class="col-md-4"><label class="form-label small">Create non-individual</label><input class="form-control form-control-sm" name="endpoint_non_individual" value="<?= $e($cfg['endpoints']['non_individual']) ?>"></div>
                    </div>

                    <div class="mb-4" style="max-width: 200px">
                        <label class="form-label">Timeout (seconds)</label>
                        <input type="number" class="form-control" name="timeout" min="5" max="120" value="<?= (int) $cfg['timeout'] ?>">
                    </div>

                    <button class="btn btn-primary"><i class="bi bi-save me-1"></i>Save settings</button>
                </div>
            </form>

            <form method="post" class="card border-0 shadow-sm">
                <input type="hidden" name="action" value="test">
                <div class="card-body p-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <div>
                        <h6 class="fw-bold mb-1">Test connection</h6>
                        <div class="text-muted small">Sends a harmless validation request to <code><?= $e(abssin_url($db, 'validate')) ?></code></div>
                    </div>
                    <button class="btn btn-outline-primary"><i class="bi bi-activity me-1"></i>Run test</button>
                </div>
            </form>

        </div>
    </div>
</main>
<?php include "../../includes/footer.php"; ?>
