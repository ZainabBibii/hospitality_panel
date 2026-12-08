<?php
$page_title = "ABSSIN Synchronization";
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";
include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";
/*
|--------------------------------------------------------------------------
| Helper
|--------------------------------------------------------------------------
*/
function esc($value): string
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}
/*
|--------------------------------------------------------------------------
| ABSSIN / EDRIC STATE CONFIGURATION
|--------------------------------------------------------------------------
|
| Controls which application states are allowed to use Edric ABSSIN
| verification and taxpayer creation services.
|
*/
$edricEnabledStates = [];
$edricStateMessage = '';
$edricStateMessageType = 'success';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_edric_states'])) {
    try {
        $db->beginTransaction();
        /*
        |----------------------------------------------------------------------
        | Get all application states
        |----------------------------------------------------------------------
        */
        $allStateIds = $db
            ->query("SELECT id FROM states ORDER BY id ASC")
            ->fetchAll(PDO::FETCH_COLUMN);
        /*
        |----------------------------------------------------------------------
        | Selected states
        |----------------------------------------------------------------------
        */
        $selectedStateIds = $_POST['edric_states'] ?? [];
        if (!is_array($selectedStateIds)) {
            $selectedStateIds = [];
        }
        /*
        |----------------------------------------------------------------------
        | Convert to valid integer IDs only
        |----------------------------------------------------------------------
        */
        $selectedStateIds = array_map(
            'intval',
            $selectedStateIds
        );
        /*
        | Only allow IDs that actually exist in states table.
        */
        $selectedStateIds = array_values(
            array_intersect(
                $selectedStateIds,
                array_map('intval', $allStateIds)
            )
        );
        /*
        |----------------------------------------------------------------------
        | Insert / update each state
        |----------------------------------------------------------------------
        */
        $upsert = $db->prepare("
            INSERT INTO edric_api_enabled_states
                (state_id, enabled)
            VALUES
                (:state_id, :enabled)
            ON DUPLICATE KEY UPDATE
                enabled = VALUES(enabled),
                updated_at = CURRENT_TIMESTAMP
        ");
        foreach ($allStateIds as $stateId) {
            $stateId = (int) $stateId;
            $enabled = in_array(
                $stateId,
                $selectedStateIds,
                true
            ) ? 1 : 0;
            $upsert->execute([
                ':state_id' => $stateId,
                ':enabled' => $enabled,
            ]);
        }
        $db->commit();
        $edricStateMessage =
            'ABSSIN service state configuration saved successfully.';
        $edricStateMessageType = 'success';
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log(
            '[EDRIC API PAGE] State configuration failed: '
            . $e->getMessage()
        );
        $edricStateMessage =
            'Unable to save ABSSIN service state configuration.';
        $edricStateMessageType = 'danger';
    }
}
/*
|--------------------------------------------------------------------------
| Load States + Edric ABSSIN Status
|--------------------------------------------------------------------------
*/
$edricFeatureStates = [];
try {
    $stateQuery = $db->query("
        SELECT
            s.id,
            s.name,
            s.status,
            COALESCE(e.enabled, 0) AS edric_enabled
        FROM states s
        LEFT JOIN edric_api_enabled_states e
            ON e.state_id = s.id
        ORDER BY s.name ASC
    ");
    $edricFeatureStates = $stateQuery->fetchAll(
        PDO::FETCH_ASSOC
    );
} catch (Throwable $e) {
    error_log(
        '[EDRIC API PAGE] State configuration load failed: '
        . $e->getMessage()
    );
}
/*
|--------------------------------------------------------------------------
| Local ABSSIN Records
|--------------------------------------------------------------------------
|
| These are records created/stored locally by the ABSSIN APIs:
|
| 1. edric_api_sectors / edric_api_states / edric_api_lgas
|    Reference data pulled from the sync endpoint.
|
| 2. edric_individual_taxpayers
|    Individual taxpayer creation records
|    (POST /taxpayer/merchant-create-individual)
|
| 3. edric_non_individual_taxpayers
|    Non-individual / corporate taxpayer creation records
|    (POST /taxpayer/merchant-create-non-individual)
|
| 4. edric_api_validated_customers
|    Existing ABSSIN customer validation records
|
*/
$edricSectors = 0;
$edricStates = 0;
$edricLgas = 0;
$edricIndividuals = 0;
$edricCompanies = 0;
$edricCustomers = 0;
try {
    /*
    |--------------------------------------------------------------------------
    | Reference Data
    |--------------------------------------------------------------------------
    */
    $edricSectors = (int) $db
        ->query("
            SELECT COUNT(*)
            FROM edric_api_sectors
        ")
        ->fetchColumn();

    $edricStates = (int) $db
        ->query("
            SELECT COUNT(*)
            FROM edric_api_states
        ")
        ->fetchColumn();

    $edricLgas = (int) $db
        ->query("
            SELECT COUNT(*)
            FROM edric_api_lgas
        ")
        ->fetchColumn();

    /*
    |--------------------------------------------------------------------------
    | Individual Taxpayers
    |--------------------------------------------------------------------------
    |
    | Records created through:
    | POST /taxpayer/merchant-create-individual
    |
    | Table: edric_individual_taxpayers
    |
    */
    $edricIndividuals = (int) $db
        ->query("
            SELECT COUNT(*)
            FROM edric_individual_taxpayers
        ")
        ->fetchColumn();

    /*
    |--------------------------------------------------------------------------
    | Non-Individual Taxpayers
    |--------------------------------------------------------------------------
    |
    | Records created through:
    | POST /taxpayer/merchant-create-non-individual
    |
    | Table: edric_non_individual_taxpayers
    |
    */
    $edricCompanies = (int) $db
        ->query("
            SELECT COUNT(*)
            FROM edric_non_individual_taxpayers
        ")
        ->fetchColumn();

    /*
    |--------------------------------------------------------------------------
    | Validated Existing Customers
    |--------------------------------------------------------------------------
    |
    | Records created when an existing ABSSIN customer is successfully
    | validated.
    |
    */
    $edricCustomers = (int) $db
        ->query("
            SELECT COUNT(*)
            FROM edric_api_validated_customers
        ")
        ->fetchColumn();
} catch (Throwable $e) {
    // Tables may not exist yet.
    error_log('[EDRIC API PAGE] Local ABSSIN count query failed: ' . $e->getMessage());
}
/*
|--------------------------------------------------------------------------
| Last Sync
|--------------------------------------------------------------------------
|
| We use the newest updated_at from the Edric reference tables.
|
*/
$lastSync = null;
try {
    $lastSync = $db
        ->query("
            SELECT MAX(last_update)
            FROM (
                SELECT MAX(updated_at) AS last_update
                FROM edric_api_sectors
                UNION ALL
                SELECT MAX(updated_at)
                FROM edric_api_states
                UNION ALL
                SELECT MAX(updated_at)
                FROM edric_api_lgas
            ) AS sync_dates
        ")
        ->fetchColumn();
} catch (Throwable $e) {
    $lastSync = null;
    error_log('[ABSSIN PAGE] Last sync query failed: ' . $e->getMessage());
}
?>
<main class="app-main p-4" id="main" tabindex="-1">
<!--begin::Page Header-->
<div class="row mb-3">
    <div class="col-12">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
            <div>
                <h3 class="mb-1">
                    <i class="bi bi-cloud-arrow-down me-2"></i>
                    ABSSIN Synchronization
                </h3>
                <div class="text-muted">
                    Manage and synchronize reference data from ABSSIN.
                </div>
            </div>
            <div>
                <button
                    type="button"
                    id="runEdricSync"
                    class="btn btn-primary">
                    <i class="bi bi-arrow-repeat me-1"></i>
                    Check &amp; Sync API
                </button>
            </div>
        </div>
    </div>
</div>
<!--end::Page Header-->
<!--begin::API Status-->
<div class="row">
    <div class="col-12">
        <div
            id="apiStatusCard"
            class="card mb-4 border-primary">
            <div class="card-header">
                <div class="d-flex justify-content-between align-items-center">
                    <h3 class="card-title mb-0">
                        <i class="bi bi-broadcast me-2"></i>
                        ABSSIN Status
                    </h3>
                    <span
                        id="apiStatusBadge"
                        class="badge text-bg-secondary">
                        Not Checked
                    </span>
                </div>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-4 mb-3 mb-md-0">
                        <div class="text-muted small">
                            Provider
                        </div>
                        <div class="fw-semibold">
                           ABSSIN
                        </div>
                    </div>
                    <div class="col-md-4 mb-3 mb-md-0">
                        <div class="text-muted small">
                            Environment
                        </div>
                        <div>
                            <span class="badge text-bg-warning">
                                Sandbox
                            </span>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="text-muted small">
                            Last Local Sync
                        </div>
                        <div
                            id="lastSyncTime"
                            class="fw-semibold">
                            <?= !empty($lastSync)
                                ? esc($lastSync)
                                : 'Never synchronized'
                            ?>
                        </div>
                    </div>
                </div>
                <hr>
                <div class="small text-muted">
                    API Base URL:
                    <code>
                        https://rgj.apis.ng/abia/sandbox/v1
                    </code>
                </div>
                <div
                    id="syncMessage"
                    class="alert alert-secondary mt-3 mb-0">
                    Click
                    <strong>Check &amp; Sync API</strong>
                </div>
            </div>
        </div>
    </div>
</div>
<!--end::API Status-->
<!--begin::ABSSIN State Configuration-->
<div class="row">
    <div class="col-12">
        <div class="card mb-4">
            <div class="card-header">
                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
                    <div>
                        <h3 class="card-title mb-1">
                            <i class="bi bi-person-vcard me-2"></i>
                            ABSSIN Service Configuration
                        </h3>
                        <div class="text-muted small">
                            Enable or disable ABSSIN services individually for each state.
                        </div>
                    </div>
                    <div>
                        <span class="badge text-bg-info">
                            State Based Access
                        </span>
                    </div>
                </div>
            </div>
            <div class="card-body">
                <?php if (!empty($edricStateMessage)): ?>
                    <div class="alert alert-<?= esc($edricStateMessageType) ?> alert-dismissible fade show">
                        <i class="bi bi-<?= $edricStateMessageType === 'success'
                            ? 'check-circle'
                            : 'exclamation-triangle'
                        ?> me-2"></i>
                        <?= esc($edricStateMessage) ?>
                        <button
                            type="button"
                            class="btn-close"
                            data-bs-dismiss="alert">
                        </button>
                    </div>
                <?php endif; ?>
                <?php if (empty($edricFeatureStates)): ?>
                    <div class="alert alert-warning mb-0">
                        <i class="bi bi-exclamation-triangle me-2"></i>
                        No application states were found.
                    </div>
                <?php else: ?>
                    <form
                        method="POST"
                        action=""
                        id="edricStatesForm">
                        <div class="table-responsive">
                            <table class="table table-bordered table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th style="width: 80px;">
                                            #
                                        </th>
                                        <th>
                                            State
                                        </th>
                                        <th>
                                            Application Status
                                        </th>
                                        <th class="text-center">
                                            ABSSIN Service
                                        </th>
                                        <th class="text-center" style="width: 140px;">
                                            Status
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($edricFeatureStates as $index => $state): ?>
                                        <?php
                                        $stateId = (int) $state['id'];
                                        $stateName = $state['name'];
                                        $isEnabled = (int) $state['edric_enabled'] === 1;
                                        $stateActive = (int) $state['status'] === 1;
                                        ?>
                                        <tr>
                                            <td>
                                                <?= $index + 1 ?>
                                            </td>
                                            <td>
                                                <div class="d-flex align-items-center">
                                                    <div
                                                        class="rounded-circle bg-primary-subtle text-primary d-flex align-items-center justify-content-center me-2"
                                                        style="width: 38px; height: 38px;">
                                                        <i class="bi bi-geo-alt"></i>
                                                    </div>
                                                    <div>
                                                        <div class="fw-semibold">
                                                            <?= esc($stateName) ?>
                                                        </div>
                                                        <div class="text-muted small">
                                                            State ID: <?= $stateId ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <?php if ($stateActive): ?>
                                                    <span class="badge text-bg-success">
                                                        Active
                                                    </span>
                                                <?php else: ?>
                                                    <span class="badge text-bg-secondary">
                                                        Inactive
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-center">
                                                <div class="form-check form-switch d-inline-flex align-items-center">
                                                    <input
                                                        class="form-check-input edric-state-toggle"
                                                        type="checkbox"
                                                        role="switch"
                                                        id="edricState<?= $stateId ?>"
                                                        name="edric_states[]"
                                                        value="<?= $stateId ?>"
                                                        data-state-name="<?= esc($stateName) ?>"
                                                        <?= $isEnabled ? 'checked' : '' ?>
                                                    >
                                                    <label
                                                        class="form-check-label ms-2"
                                                        for="edricState<?= $stateId ?>">
                                                        <span class="toggle-label">
                                                            <?= $isEnabled ? 'Enabled' : 'Disabled' ?>
                                                        </span>
                                                    </label>
                                                </div>
                                            </td>
                                            <td class="text-center">
                                                <span
                                                    id="edricStatus<?= $stateId ?>"
                                                    class="badge <?= $isEnabled
                                                        ? 'text-bg-success'
                                                        : 'text-bg-secondary'
                                                    ?>">
                                                    <?= $isEnabled
                                                        ? 'ABSSIN Enabled'
                                                        : 'ABSSIN Disabled'
                                                    ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mt-3">
                            <div class="text-muted small">
                                <i class="bi bi-shield-check me-1"></i>
                                Changes affect ABSSIN verification and taxpayer creation only.
                            </div>
                            <button
                                type="submit"
                                name="save_edric_states"
                                value="1"
                                class="btn btn-primary"
                                id="saveEdricStates">
                                <i class="bi bi-check2-circle me-1"></i>
                                Save State Configuration
                            </button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<!--end::ABSSIN State Configuration-->
<!--begin::Statistics-->
<div class="row">
    <!-- Sectors -->
    <div class="col-lg-4 col-md-6 col-12">
        <div class="small-box text-bg-primary">
            <div class="inner">
                <h3 id="sectorCount">
                    <?= number_format($edricSectors) ?>
                </h3>
                <p>
                    ABSSIN Sectors
                </p>
            </div>
            <i class="bi bi-diagram-3 small-box-icon"></i>
            <span class="small-box-footer">
                API Reference Data
            </span>
        </div>
    </div>
    <!-- States -->
    <div class="col-lg-4 col-md-6 col-12">
        <div class="small-box text-bg-success">
            <div class="inner">
                <h3 id="stateCount">
                    <?= number_format($edricStates) ?>
                </h3>
                <p>
                    ABSSIN States
                </p>
            </div>
            <i class="bi bi-map small-box-icon"></i>
            <span class="small-box-footer">
                Separate from application states
            </span>
        </div>
    </div>
    <!-- LGAs -->
    <div class="col-lg-4 col-md-6 col-12">
        <div class="small-box text-bg-info">
            <div class="inner">
                <h3 id="lgaCount">
                    <?= number_format($edricLgas) ?>
                </h3>
                <p>
                   ABSSIN LGAs
                </p>
            </div>
            <i class="bi bi-geo-alt small-box-icon"></i>
            <span class="small-box-footer">
                Separate from application LGAs
            </span>
        </div>
    </div>
    <!-- Individuals -->
    <div class="col-lg-4 col-md-6 col-12">
        <div class="small-box text-bg-warning">
            <div class="inner">
                <h3 id="individualCount">
                    <?= number_format($edricIndividuals) ?>
                </h3>
                <p>
                    Individual Taxpayers
                </p>
            </div>
            <i class="bi bi-person-vcard small-box-icon"></i>
            <span class="small-box-footer">
                Stored API Records
            </span>
        </div>
    </div>
    <!-- Companies -->
    <div class="col-lg-4 col-md-6 col-12">
        <div class="small-box text-bg-danger">
            <div class="inner">
                <h3 id="companyCount">
                    <?= number_format($edricCompanies) ?>
                </h3>
                <p>
                    Non-Individual Taxpayers
                </p>
            </div>
            <i class="bi bi-building small-box-icon"></i>
            <span class="small-box-footer">
                Corporate Records
            </span>
        </div>
    </div>
    <!-- Customers -->
    <div class="col-lg-4 col-md-6 col-12">
        <div class="small-box text-bg-secondary">
            <div class="inner">
                <h3 id="customerCount">
                    <?= number_format($edricCustomers) ?>
                </h3>
                <p>
                    Validated Customers
                </p>
            </div>
            <i class="bi bi-person-check small-box-icon"></i>
            <span class="small-box-footer">
                Validation Records
            </span>
        </div>
    </div>
</div>
<!--end::Statistics-->
<!--begin::Sync Information-->
<div class="row">
    <div class="col-lg-7">
        <div class="card mb-4">
            <div class="card-header">
                <h3 class="card-title">
                    <i class="bi bi-arrow-repeat me-2"></i>
                    Synchronization
                </h3>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered align-middle mb-0">
                        <thead>
                            <tr>
                                <th>API Resource</th>
                                <th>Endpoint</th>
                                <th class="text-end">Local Records</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <!-- Sectors -->
                            <tr>
                                <td><i class="bi bi-diagram-3 me-2"></i>Sectors</td>
                                <td><code>GET /sectors</code></td>
                                <td id="tableSectorCount" class="text-end">
                                    <?= number_format($edricSectors) ?>
                                </td>
                                <td>
                                    <span id="sectorStatus" class="badge text-bg-success">
                                        Ready
                                    </span>
                                </td>
                            </tr>
                            <!-- States -->
                            <tr>
                                <td><i class="bi bi-map me-2"></i>States</td>
                                <td><code>GET /location/states</code></td>
                                <td id="tableStateCount" class="text-end">
                                    <?= number_format($edricStates) ?>
                                </td>
                                <td>
                                    <span id="stateStatus" class="badge text-bg-success">
                                        Ready
                                    </span>
                                </td>
                            </tr>
                            <!-- LGAs -->
                            <tr>
                                <td><i class="bi bi-geo-alt me-2"></i>LGAs</td>
                                <td><code>GET /location/states/lga</code></td>
                                <td id="tableLgaCount" class="text-end">
                                    <?= number_format($edricLgas) ?>
                                </td>
                                <td>
                                    <span id="lgaStatus" class="badge text-bg-success">
                                        Ready
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card mb-4">
            <div class="card-header">
                <h3 class="card-title">
                    <i class="bi bi-shield-check me-2"></i>
                    Data Separation
                </h3>
            </div>
            <div class="card-body">
                <div class="alert alert-info">
                    <div class="d-flex">
                        <i class="bi bi-info-circle fs-4 me-3"></i>
                        <div>
                            <strong>ABSSIN data is isolated.</strong>
                            <div class="mt-1">
                                The synchronization process stores
                               ABSSIN's states and LGAs in:
                                <br><code>edric_api_states</code>
                                <br><code>edric_api_lgas</code>
                                <br><br>
                                Your existing
                                <code>states</code>
                                and
                                <code>lgas</code>
                                tables are never modified.
                            </div>
                        </div>
                    </div>
                </div>
                <div class="d-flex justify-content-between border-bottom py-2">
                    <span>SSL / HTTPS</span>
                    <span class="badge text-bg-success">Enabled</span>
                </div>
                <div class="d-flex justify-content-between border-bottom py-2">
                    <span>Retry Attempts</span>
                    <span class="badge text-bg-primary">3</span>
                </div>
                <div class="d-flex justify-content-between py-2">
                    <span>Request Timeout</span>
                    <span class="badge text-bg-secondary">30 seconds</span>
                </div>
            </div>
        </div>
    </div>
</div>
<!--end::Sync Information-->
<!--begin::Sync Log-->
<div class="row">
    <div class="col-12">
        <div class="card mb-4">
            <div class="card-header">
                <h3 class="card-title">
                    <i class="bi bi-terminal me-2"></i>
                    Synchronization Log
                </h3>
            </div>
            <div class="card-body">
                <pre
                    id="syncLog"
                    class="bg-dark text-light p-3 rounded mb-0"
                    style="
                        min-height: 180px;
                        max-height: 500px;
                        overflow-y: auto;
                        font-size: 13px;
                        white-space: pre-wrap;
                        word-break: break-word;
                    ">Waiting for synchronization...</pre>
            </div>
        </div>
    </div>
</div>
<!--end::Sync Log-->
<script>
(function () {
    'use strict';
    /*
    |--------------------------------------------------------------------------
    | CONFIGURATION
    |--------------------------------------------------------------------------
    */
    const syncEndpoint = '/api/edric_api_sync.php';
    /*
    |--------------------------------------------------------------------------
    | ELEMENTS
    |--------------------------------------------------------------------------
    */
    const runButton = document.getElementById('runEdricSync');
    const statusBadge = document.getElementById('apiStatusBadge');
    const statusCard = document.getElementById('apiStatusCard');
    const syncMessage = document.getElementById('syncMessage');
    const syncLog = document.getElementById('syncLog');
    const lastSyncTime = document.getElementById('lastSyncTime');
    /*
    |--------------------------------------------------------------------------
    | HELPERS
    |--------------------------------------------------------------------------
    */
    function setStatus(text, badgeClass) {
        if (!statusBadge) return;
        statusBadge.className = 'badge ' + badgeClass;
        statusBadge.textContent = text;
    }
    function setMessage(message, alertClass) {
        if (!syncMessage) return;
        syncMessage.className = 'alert ' + alertClass + ' mt-3 mb-0';
        syncMessage.textContent = message;
    }
    function setLog(value) {
        if (!syncLog) return;
        syncLog.textContent = value;
    }
    function setCardBorder(borderClass) {
        if (!statusCard) return;
        statusCard.classList.remove(
            'border-primary',
            'border-warning',
            'border-success',
            'border-danger'
        );
        statusCard.classList.add(borderClass);
    }
    function updateResourceStatus(id, success) {
        const element = document.getElementById(id);
        if (!element) return;
        element.className = success
            ? 'badge text-bg-success'
            : 'badge text-bg-danger';
        element.textContent = success ? 'Synchronized' : 'Failed';
    }
    function setAllResourceStatus(success) {
        updateResourceStatus('sectorStatus', success);
        updateResourceStatus('stateStatus', success);
        updateResourceStatus('lgaStatus', success);
    }
    function updateCount(id, value) {
        const element = document.getElementById(id);
        if (!element) return;
        const number = Number(value);
        element.textContent = Number.isFinite(number)
            ? number.toLocaleString()
            : value;
    }
    function formatRawResponse(data) {
        try {
            return JSON.stringify(data, null, 4);
        } catch (error) {
            return String(data);
        }
    }
    /*
    |--------------------------------------------------------------------------
    | DISPLAY COMPLETE API ERROR
    |--------------------------------------------------------------------------
    |
    | IMPORTANT: we do NOT replace backend errors with a generic message.
    | Whatever the endpoint returns is displayed here.
    |
    */
    function displayApiError(data, httpStatus) {
        let lines = [];
        lines.push('EDRIC API REQUEST FAILED');
        lines.push('========================================');
        lines.push('HTTP Status: ' + (httpStatus !== undefined ? httpStatus : 'Unknown'));
        if (data && typeof data === 'object') {
            if (data.error_type != null) lines.push('Error Type: ' + data.error_type);
            if (data.error_code != null) lines.push('Error Code: ' + data.error_code);
            if (data.message != null) lines.push('Message: ' + data.message);
            if (data.error != null) lines.push('Error: ' + data.error);
            if (data.http_code != null) lines.push('API HTTP Code: ' + data.http_code);
            if (data.url != null) lines.push('URL: ' + data.url);
            if (data.content_type != null) lines.push('Content-Type: ' + data.content_type);
            if (data.response_time != null) lines.push('Response Time: ' + data.response_time + ' seconds');
            if (data.json_error != null) lines.push('JSON Error: ' + data.json_error);
            if (data.raw_response != null) {
                lines.push('');
                lines.push('RAW API RESPONSE');
                lines.push('----------------------------------------');
                lines.push(String(data.raw_response));
            }
            if (data.data != null) {
                lines.push('');
                lines.push('API DATA');
                lines.push('----------------------------------------');
                lines.push(formatRawResponse(data.data));
            }
            lines.push('');
            lines.push('COMPLETE SERVER RESPONSE');
            lines.push('----------------------------------------');
            lines.push(formatRawResponse(data));
        } else {
            lines.push('');
            lines.push('RAW SERVER RESPONSE');
            lines.push('----------------------------------------');
            lines.push(String(data));
        }
        setLog(lines.join('\n'));
        let visibleMessage = 'Edric API request failed.';
        if (data && typeof data === 'object') {
            if (data.message) {
                visibleMessage = String(data.message);
            } else if (data.error) {
                visibleMessage = String(data.error);
            }
        } else if (data) {
            visibleMessage = String(data);
        }
        setMessage(visibleMessage, 'alert-danger');
        setStatus('Error', 'text-bg-danger');
        setCardBorder('border-danger');
        setAllResourceStatus(false);
    }
    /*
    |--------------------------------------------------------------------------
    | SUCCESS HANDLER
    |--------------------------------------------------------------------------
    */
    function handleSuccess(data) {
        setStatus('Connected', 'text-bg-success');
        setCardBorder('border-success');
        let message = 'Edric API data synchronization completed successfully.';
        if (data && typeof data === 'object' && data.message) {
            message = String(data.message);
        }
        setMessage(message, 'alert-success');
        if (data && typeof data === 'object' && data.synchronized) {
            const synchronized = data.synchronized;
            if (synchronized.sectors !== undefined) {
                updateCount('sectorCount', synchronized.sectors);
                updateCount('tableSectorCount', synchronized.sectors);
            }
            if (synchronized.states !== undefined) {
                updateCount('stateCount', synchronized.states);
                updateCount('tableStateCount', synchronized.states);
            }
            if (synchronized.lgas !== undefined) {
                updateCount('lgaCount', synchronized.lgas);
                updateCount('tableLgaCount', synchronized.lgas);
            }
        }
        setAllResourceStatus(true);
        if (data && typeof data === 'object' && data.synced_at && lastSyncTime) {
            lastSyncTime.textContent = data.synced_at;
        }
        setLog(formatRawResponse(data));
    }
    /*
    |--------------------------------------------------------------------------
    | RUN SYNCHRONIZATION
    |--------------------------------------------------------------------------
    */
    async function runEdricSync() {
        if (!runButton) return;
        runButton.disabled = true;
        runButton.innerHTML =
            '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>' +
            'Synchronizing...';
        setStatus('Connecting...', 'text-bg-warning');
        setMessage('Connecting to Edric Tech Solution...', 'alert-warning');
        setLog(
            'Starting Edric API synchronization...\n\n' +
            'Endpoint: ' + syncEndpoint + '\n\n' +
            'Waiting for server response...'
        );
        setCardBorder('border-warning');
        try {
            const response = await fetch(syncEndpoint, {
                method: 'GET',
                headers: { 'Accept': 'application/json' },
                cache: 'no-store'
            });
            /*
            | Read raw text first so PHP warnings/HTML/proxy errors are
            | shown verbatim instead of being swallowed by response.json().
            */
            const rawText = await response.text();
            let data = null;
            let isJson = false;
            if (rawText && rawText.trim() !== '') {
                try {
                    data = JSON.parse(rawText);
                    isJson = true;
                } catch (jsonError) {
                    setStatus('Invalid Response', 'text-bg-danger');
                    setCardBorder('border-danger');
                    setMessage(
                        'The server returned a non-JSON response. The raw response is shown in the log below.',
                        'alert-danger'
                    );
                    setLog(
                        'RAW SERVER RESPONSE\n' +
                        '========================================\n\n' +
                        rawText
                    );
                    setAllResourceStatus(false);
                    return;
                }
            } else {
                setStatus('Empty Response', 'text-bg-danger');
                setCardBorder('border-danger');
                setMessage('The server returned an empty response.', 'alert-danger');
                setLog(
                    'EMPTY SERVER RESPONSE\n' +
                    '========================================\n\n' +
                    'HTTP Status: ' + response.status + '\n\n' +
                    'No response body was returned.'
                );
                setAllResourceStatus(false);
                return;
            }
            if (!response.ok) {
                displayApiError(data, response.status);
                return;
            }
            if (isJson && data && data.success === false) {
                displayApiError(data, response.status);
                return;
            }
            handleSuccess(data);
        } catch (error) {
            setStatus('Connection Error', 'text-bg-danger');
            setCardBorder('border-danger');
            setMessage(error.message || String(error), 'alert-danger');
            setLog(
                'FRONTEND / NETWORK ERROR\n' +
                '========================================\n\n' +
                'Error: ' + (error.message || String(error)) + '\n\n' +
                'Endpoint: ' + syncEndpoint
            );
            setAllResourceStatus(false);
        } finally {
            runButton.disabled = false;
            runButton.innerHTML =
                '<i class="bi bi-arrow-repeat me-1"></i>Check &amp; Sync API';
        }
    }
    /*
    |--------------------------------------------------------------------------
    | ABSSIN STATE TOGGLES
    |--------------------------------------------------------------------------
    */
    const edricStateToggles = document.querySelectorAll(
        '.edric-state-toggle'
    );
    edricStateToggles.forEach(function (toggle) {
        toggle.addEventListener('change', function () {
            const stateId = this.value;
            const stateName = this.dataset.stateName || 'State';
            const statusBadge = document.getElementById(
                'edricStatus' + stateId
            );
            const label = this
                .closest('.form-check')
                ?.querySelector('.toggle-label');
            if (this.checked) {
                if (label) {
                    label.textContent = 'Enabled';
                }
                if (statusBadge) {
                    statusBadge.className =
                        'badge text-bg-success';
                    statusBadge.textContent =
                        'ABSSIN Enabled';
                }
            } else {
                if (label) {
                    label.textContent = 'Disabled';
                }
                if (statusBadge) {
                    statusBadge.className =
                        'badge text-bg-secondary';
                    statusBadge.textContent =
                        'ABSSIN Disabled';
                }
            }
        });
    });
    if (runButton) {
        runButton.addEventListener('click', runEdricSync);
    }
})();
</script>
<?php include "../../includes/footer.php"; ?>