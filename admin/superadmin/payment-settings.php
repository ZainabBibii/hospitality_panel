<?php
$page_title = "Payment Settings";

require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

/* =========================
   HELPER
========================= */
function post($key, $default = null)
{
    return isset($_POST[$key]) ? trim($_POST[$key]) : $default;
}

/* =========================
   ADD / UPDATE / DELETE
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = post('action');

    $gateway = post('gateway');
    $state_id = post('state_id');
    $public_key = post('public_key');
    $secret_key = post('secret_key');
    $webhook_url = post('webhook_url');
    $status = post('status', 'active');
    $environment = post('environment', 'test');
    $extra_config = post('extra_config');

    if ($extra_config === '') {
        $extra_config = null;
    }

    try {

        /* ================= ADD ================= */
        if ($action === 'add') {

            if (!$state_id) {
                throw new Exception("State is required.");
            }

            $stmt = $db->prepare("
                INSERT INTO payment_gateways
                (gateway, state_id, public_key, secret_key, webhook_url, status, environment, extra_config)
                VALUES (?,?,?,?,?,?,?,?)
            ");

            $stmt->execute([
                $gateway,
                $state_id,
                $public_key,
                $secret_key,
                $webhook_url,
                $status,
                $environment,
                $extra_config
            ]);
        }

        /* ================= UPDATE ================= */
        if ($action === 'edit') {

            $id = post('id');

            if (!$id) {
                throw new Exception("Invalid gateway ID.");
            }

            $stmt = $db->prepare("
                UPDATE payment_gateways SET
                    gateway=?,
                    state_id=?,
                    public_key=?,
                    secret_key=?,
                    webhook_url=?,
                    status=?,
                    environment=?,
                    extra_config=?,
                    updated_at=NOW()
                WHERE id=?
            ");

            $stmt->execute([
                $gateway,
                $state_id,
                $public_key,
                $secret_key,
                $webhook_url,
                $status,
                $environment,
                $extra_config,
                $id
            ]);
        }

        /* ================= DELETE ================= */
        if ($action === 'delete') {

            $id = post('id');

            if ($id) {
                $stmt = $db->prepare("DELETE FROM payment_gateways WHERE id=?");
                $stmt->execute([$id]);
            }
        }

    } catch (Exception $e) {

        die("Error: " . $e->getMessage());
    }

    header("Location: payment-settings.php");
    exit;
}

/* =========================
   FETCH STATES
========================= */
$states = $db->query("
    SELECT id, name
    FROM states
    ORDER BY name
")->fetchAll(PDO::FETCH_ASSOC);


/* =========================
   FETCH GATEWAYS
========================= */
$gateways = $db->query("
    SELECT 
        pg.*,
        COALESCE(s.name,'Global') AS state_name
    FROM payment_gateways pg
    LEFT JOIN states s ON s.id = pg.state_id
    ORDER BY pg.updated_at DESC
")->fetchAll(PDO::FETCH_ASSOC);

include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";
?>

<main class="app-main">
    <div class="container py-5">

        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2 class="fw-bold">Payment Settings</h2>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addGatewayModal">
                <i class="fa fa-plus-circle me-1"></i> Add Gateway
            </button>
        </div>

        <!-- Filters -->
        <div class="row mb-4">
            <div class="col-md-6">
                <label class="form-label">Filter by State</label>
                <select class="form-select" id="stateFilter">
                    <option value="all">All States</option>
                    <?php foreach (array_unique(array_column($gateways, 'state')) as $s): ?>
                        <option value="<?= strtolower($s) ?>"><?= ucfirst($s) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label">Filter by Status</label>
                <select class="form-select" id="statusFilter">
                    <option value="all">All Status</option>
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                    <option value="test">Test Mode</option>
                </select>
            </div>
        </div>

        <!-- Table -->
        <div class="table-responsive">
            <table class="table table-bordered align-middle text-center">
                <thead class="table-light">
                    <tr>
                        <th>Gateway</th>
                        <th>State</th>
                        <th>Public Key</th>
                        <th>Status</th>
                        <th>Webhook URL</th>
                        <th>Last Updated</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>

                    <?php foreach ($gateways as $g): ?>
                        <tr>
                            <td class="fw-semibold"><?= ucfirst($g['gateway']) ?></td>
                            <td><span class="badge bg-primary"><?= ucfirst($g['state_name']) ?></span></td>
                            <td><?= htmlspecialchars($g['public_key']) ?></td>
                            <td>
                                <span class="badge <?= $g['status'] == 'active' ? 'bg-success' : 'bg-danger' ?>">
                                    <?= ucfirst($g['status']) ?>
                                </span>
                                <span class="badge bg-info ms-1"><?= ucfirst($g['environment']) ?></span>
                            </td>
                            <td class="text-break"><?= htmlspecialchars($g['webhook_url']) ?></td>
                            <td><?= date('Y-m-d', strtotime($g['updated_at'])) ?></td>
                            <td>
                                <div class="btn-group">
                                    <button class="btn btn-sm btn-warning" data-bs-toggle="modal"
                                        data-bs-target="#editModal<?= $g['id'] ?>">
                                        Edit</button>

                                    <form method="POST" onsubmit="return confirm('Delete this gateway?')">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= $g['id'] ?>">
                                        <button class="btn btn-sm btn-danger">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>

                        <!-- EDIT MODAL -->
                        <div class="modal fade" id="editModal<?= $g['id'] ?>" tabindex="-1">
                            <div class="modal-dialog modal-lg">
                                <div class="modal-content">
                                    <form method="POST">
                                        <input type="hidden" name="action" value="edit">
                                        <input type="hidden" name="id" value="<?= $g['id'] ?>">

                                        <div class="modal-header">
                                            <h5 class="modal-title">Edit Payment Gateway</h5>
                                            <button class="btn-close" data-bs-dismiss="modal"></button>
                                        </div>

                                        <div class="modal-body">
                                            <div class="row g-3">
                                                <div class="col-md-6">
                                                    <label class="form-label">Gateway</label>
                                                    <input class="form-control" name="gateway" value="<?= $g['gateway'] ?>"
                                                        required>
                                                </div>
                                                <!-- State -->
                                                <div class="col-md-6">
                                                    <label class="form-label">State</label>

                                                    <select class="form-select" name="state_id" required>
                                                        <?php foreach ($states as $s): ?>

                                                            <option value="<?= (int) $s['id'] ?>"
                                                                <?= ((int) $s['id'] === (int) $g['state_id']) ? 'selected' : '' ?>>
                                                                <?= htmlspecialchars($s['name']) ?>
                                                            </option>

                                                        <?php endforeach; ?>
                                                    </select>

                                                </div>

                                                <div class="col-md-6">
                                                    <label class="form-label">Public Key</label>
                                                    <input class="form-control" name="public_key"
                                                        value="<?= htmlspecialchars($g['public_key']) ?>" required>
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label">Secret Key</label>
                                                    <input class="form-control" name="secret_key"
                                                        value="<?= htmlspecialchars($g['secret_key']) ?>" required>
                                                </div>

                                                <div class="col-md-12">
                                                    <label class="form-label">Webhook URL</label>
                                                    <input class="form-control" name="webhook_url"
                                                        value="<?= htmlspecialchars($g['webhook_url']) ?>">
                                                </div>

                                                <div class="col-md-6">
                                                    <label class="form-label">Status</label>
                                                    <select class="form-select" name="status">
                                                        <option value="active" <?= $g['status'] == 'active' ? 'selected' : '' ?>>
                                                            Active</option>
                                                        <option value="inactive" <?= $g['status'] == 'inactive' ? 'selected' : '' ?>>Inactive</option>
                                                    </select>
                                                </div>

                                                <div class="col-md-6">
                                                    <label class="form-label">Environment</label>
                                                    <select class="form-select" name="environment">
                                                        <option value="test" <?= $g['environment'] == 'test' ? 'selected' : '' ?>>
                                                            Test</option>
                                                        <option value="live" <?= $g['environment'] == 'live' ? 'selected' : '' ?>>
                                                            Live</option>
                                                    </select>
                                                </div>

                                                <div class="col-md-12">
                                                    <label class="form-label">Extra Config (JSON)</label>
                                                    <textarea class="form-control" name="extra_config"
                                                        rows="3"><?= $g['extra_config'] ?></textarea>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="modal-footer">
                                            <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                            <button class="btn btn-primary">Save</button>
                                        </div>

                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>

                </tbody>
            </table>
        </div>
    </div>
</main>

<?php include "../../includes/footer.php"; ?>