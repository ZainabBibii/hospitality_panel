<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

/* ===============================
   HANDLE POST
================================ */
$active_provider = $_GET['active'] ?? null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Save / Update
    if (isset($_POST['save_storage'])) {

        // Disable all others (only ONE active provider)
        $db->query("UPDATE media_storage SET status=0");

        $stmt = $db->prepare("
            INSERT INTO media_storage
            (provider, access_key, secret_key, bucket, region, base_url, status)
            VALUES (?, ?, ?, ?, ?, ?, 1)
            ON DUPLICATE KEY UPDATE
                access_key=VALUES(access_key),
                secret_key=VALUES(secret_key),
                bucket=VALUES(bucket),
                region=VALUES(region),
                base_url=VALUES(base_url),
                status=1
        ");

        $stmt->execute([
            $_POST['provider'],
            trim($_POST['access_key']),
            trim($_POST['secret_key']),
            trim($_POST['bucket']),
            trim($_POST['region']),
            trim($_POST['base_url'])
        ]);

        $active_provider = $_POST['provider'];
    }

    // Delete provider
    if (isset($_POST['delete_storage'])) {
        $db->prepare("DELETE FROM media_storage WHERE provider=?")
            ->execute([$_POST['provider']]);
    }

    header("Location: media-storage.php" . ($active_provider ? "?active=" . $active_provider : ""));
    exit;
}

/* ===============================
   FETCH
================================ */
$storages = $db->query("SELECT * FROM media_storage")->fetchAll(PDO::FETCH_ASSOC);
$storage_by_provider = [];
foreach ($storages as $s) {
    $storage_by_provider[$s['provider']] = $s;
}

/* ===============================
   PROVIDERS
================================ */
$providers = [
    'local' => [
        'label' => 'Local Storage',
        'desc' => 'Store files on the server',
    ],
    'aws_s3' => [
        'label' => 'Amazon S3',
        'desc' => 'Scalable cloud storage',
    ],
    'cloudinary' => [
        'label' => 'Cloudinary',
        'desc' => 'Image & video optimization',
    ],
    'gcs' => [
        'label' => 'Google Cloud Storage',
        'desc' => 'Google-managed storage',
    ],
];

include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";
?>

<style>
    .saas-header {
        position: sticky;
        top: 0;
        z-index: 9;
        background: #fff;
        border-bottom: 1px solid #eef0f3;
        padding: 14px 20px
    }

    .saas-header h1 {
        font-size: 18px;
        font-weight: 600;
        margin: 0
    }

    .storage-item {
        border-radius: 12px
    }

    .storage-item.active {
        background: #eef2ff;
        border-left: 4px solid #4c6ef5
    }

    .key-label {
        font-size: 13px;
        font-weight: 500
    }

    .hint {
        font-size: 12px;
        color: #6c757d
    }
</style>

<div class="app-content">

    <!-- HEADER -->
    <div class="saas-header d-flex justify-content-between align-items-center">
        <div>
            <h1><i class="fa fa-database text-primary me-1"></i> Media Storage</h1>
            <small class="text-muted">Configure where uploads are stored</small>
        </div>
        <a href="settings.php" class="btn btn-light">← System Settings</a>
    </div>

    <div class="container-fluid py-4">
        <div class="row g-4">

            <!-- LEFT PANEL -->
            <div class="col-lg-4">
                <div class="card shadow-sm border-0">
                    <div class="card-body">

                        <h6 class="fw-semibold mb-3">Storage Providers</h6>

                        <?php foreach ($providers as $key => $p): ?>
                            <a href="?active=<?= $key ?>"
                                class="card storage-item mb-2 <?= ($active_provider == $key) ? 'active' : '' ?>">
                                <div class="card-body py-2">
                                    <strong><?= $p['label'] ?></strong>
                                    <div class="text-muted small"><?= $p['desc'] ?></div>
                                    <?php if (isset($storage_by_provider[$key]) && $storage_by_provider[$key]['status']): ?>
                                        <span class="badge bg-success mt-1">Active</span>
                                    <?php endif; ?>
                                </div>
                            </a>
                        <?php endforeach; ?>

                    </div>
                </div>
            </div>

            <!-- RIGHT PANEL -->
            <div class="col-lg-8">
                <div class="card shadow-sm border-0">
                    <div class="card-body">

                        <?php if ($active_provider && isset($providers[$active_provider])):
                            $existing = $storage_by_provider[$active_provider] ?? null;
                            ?>

                            <h6 class="fw-semibold mb-3">
                                Configure: <span class="text-primary"><?= $providers[$active_provider]['label'] ?></span>
                            </h6>

                            <form method="POST">
                                <input type="hidden" name="provider" value="<?= $active_provider ?>">
                                <input type="hidden" name="save_storage" value="1">

                                <?php if ($active_provider !== 'local'): ?>

                                    <div class="mb-3">
                                        <label class="key-label">Access Key</label>
                                        <input name="access_key" class="form-control"
                                            value="<?= htmlspecialchars($existing['access_key'] ?? '') ?>">
                                    </div>

                                    <div class="mb-3">
                                        <label class="key-label text-danger">Secret Key</label>
                                        <input name="secret_key" class="form-control"
                                            value="<?= htmlspecialchars($existing['secret_key'] ?? '') ?>">
                                    </div>

                                    <div class="mb-3">
                                        <label class="key-label">Bucket / Container</label>
                                        <input name="bucket" class="form-control"
                                            value="<?= htmlspecialchars($existing['bucket'] ?? '') ?>">
                                    </div>

                                    <div class="mb-3">
                                        <label class="key-label">Region</label>
                                        <input name="region" class="form-control"
                                            value="<?= htmlspecialchars($existing['region'] ?? '') ?>">
                                    </div>

                                    <div class="mb-3">
                                        <label class="key-label">Base URL (optional)</label>
                                        <input name="base_url" class="form-control"
                                            value="<?= htmlspecialchars($existing['base_url'] ?? '') ?>">
                                        <div class="hint">Used for CDN / public access</div>
                                    </div>

                                <?php else: ?>
                                    <div class="alert alert-info">
                                        Local storage will save files inside your server’s uploads directory.
                                    </div>
                                <?php endif; ?>

                                <div class="d-flex justify-content-between">
                                    <button class="btn btn-primary btn-sm">
                                        <i class="fa fa-save"></i> Save & Activate
                                    </button>

                                    <?php if ($existing): ?>
                                        <button name="delete_storage" class="btn btn-outline-danger btn-sm"
                                            onclick="return confirm('Remove this storage configuration?')">
                                            <i class="fa fa-trash"></i> Remove
                                        </button>
                                    <?php endif; ?>
                                </div>

                            </form>

                        <?php else: ?>
                            <div class="text-muted text-center py-5">
                                Select a storage provider from the left
                            </div>
                        <?php endif; ?>

                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

<?php include "../../includes/footer.php"; ?>