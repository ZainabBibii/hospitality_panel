<?php
$page_title = "Policy & Terms Management";
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

/* ==========================
   POLICY TYPES
========================== */
$policyTypes = [
    'privacy' => 'Privacy Policy',
    'terms' => 'Terms & Conditions',
    'cookies' => 'Cookie Policy',
    'refund' => 'Refund Policy'
];

/* ==========================
   HANDLE SAVE
========================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $stmt = $db->prepare("
        INSERT INTO policies (type, version, effective_date, content, is_active)
        VALUES (?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            version = VALUES(version),
            effective_date = VALUES(effective_date),
            content = VALUES(content),
            is_active = VALUES(is_active),
            updated_at = NOW()
    ");

    $stmt->execute([
        $_POST['type'],
        $_POST['version'],
        $_POST['effective_date'],
        $_POST['content'],
        isset($_POST['is_active']) ? 1 : 0
    ]);

    header("Location: policy-page.php?tab=" . $_POST['type'] . "&saved=1");
    exit;
}

/* ==========================
   FETCH POLICIES
========================== */
$rows = $db->query("SELECT * FROM policies")->fetchAll(PDO::FETCH_ASSOC);
$policies = [];
foreach ($rows as $r) {
    $policies[$r['type']] = $r;
}

$activeTab = $_GET['tab'] ?? 'privacy';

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

    .editor-container {
        height: 300px;
        background: #fff;
        border-radius: 6px;
        border: 1px solid #e9ecef;
    }

    .editor-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 1rem;
    }

    .editor-actions {
        display: flex;
        gap: 0.5rem;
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

    .settings-saved-alert {
        display: none;
        position: fixed;
        top: 20px;
        right: 20px;
        z-index: 1050;
        min-width: 300px;
    }

    .policy-preview {
        background: white;
        border-radius: 8px;
        padding: 1.5rem;
        border: 1px solid #e9ecef;
        margin-top: 1rem;
        max-height: 400px;
        overflow-y: auto;
    }

    .preview-header {
        color: #2c3e50;
        font-weight: 600;
        margin-bottom: 1rem;
        border-bottom: 2px solid #1173d4;
        padding-bottom: 0.5rem;
    }

    .version-badge {
        background-color: #e3f2fd;
        color: #1173d4;
        padding: 0.25rem 0.75rem;
        border-radius: 20px;
        font-size: 0.75rem;
        font-weight: 500;
    }

    .last-updated {
        font-size: 0.875rem;
        color: #6c757d;
        margin-top: 0.5rem;
    }

    @media print {
        body * {
            visibility: hidden;
        }

        #policyPreviewModal,
        #policyPreviewModal * {
            visibility: visible;
        }

        #policyPreviewModal {
            position: absolute;
            left: 0;
            top: 0;
            width: 100%;
        }

        .modal-footer {
            display: none;
        }
    }
</style>

<main class="app-main">
    <div class="app-content-header">
        <div class="container-fluid">
            <div class="row">
                <div class="col-sm-6">
                    <h3 class="mb-0">Policy & Terms Management</h3>
                    <p class="mb-0 opacity-75">Manage application policies, terms, and legal documents</p>
                </div>
            </div>
        </div>
    </div>

    <div class="app-content">
        <div class="container-fluid">

            <!-- Settings Tabs -->
            <ul class="nav nav-tabs" id="policyTabs" role="tablist">

                <li class="nav-item">
                    <button class="nav-link <?= $activeTab === 'privacy' ? 'active' : '' ?>" data-bs-toggle="tab"
                        data-bs-target="#privacy" type="button" role="tab">
                        <i class="bi bi-shield-lock me-1"></i> Privacy Policy
                    </button>
                </li>

                <li class="nav-item">
                    <button class="nav-link <?= $activeTab === 'terms' ? 'active' : '' ?>" data-bs-toggle="tab"
                        data-bs-target="#terms" type="button" role="tab">
                        <i class="bi bi-file-text me-1"></i> Terms & Conditions
                    </button>
                </li>

                <li class="nav-item">
                    <button class="nav-link <?= $activeTab === 'cookies' ? 'active' : '' ?>" data-bs-toggle="tab"
                        data-bs-target="#cookies" type="button" role="tab">
                        <i class="bi bi-cookie me-1"></i> Cookie Policy
                    </button>
                </li>

                <li class="nav-item">
                    <button class="nav-link <?= $activeTab === 'refund' ? 'active' : '' ?>" data-bs-toggle="tab"
                        data-bs-target="#refund" type="button" role="tab">
                        <i class="bi bi-arrow-left-right me-1"></i> Refund Policy
                    </button>
                </li>

            </ul>

            <div class="tab-content mt-4">
                <?php foreach ($policyTypes as $key => $label):
                    $p = $policies[$key] ?? [
                        'version' => '1.0',
                        'effective_date' => date('Y-m-d'),
                        'content' => '',
                        'is_active' => 1,
                        'updated_at' => null
                    ];
                    ?>
                    <div class="tab-pane fade <?= $activeTab === $key ? 'show active' : '' ?>" id="<?= $key ?>">
                        <div class="card">
                            <div class="card-header">
                                <div class="d-flex justify-content-between align-items-center">
                                    <h5><?= $label ?></h5>
                                    <div class="d-flex align-items-center">
                                        <span class="version-badge me-3">Version
                                            <?= htmlspecialchars($p['version']) ?></span>
                                        <?php if ($p['updated_at']): ?>
                                            <span class="last-updated">Last updated:
                                                <?= date('Y-m-d', strtotime($p['updated_at'])) ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>

                            <div class="card-body">
                                <form method="POST">
                                    <input type="hidden" name="type" value="<?= $key ?>">

                                    <div class="settings-section">
                                        <h6>Policy Configuration</h6>
                                        <div class="row">
                                            <div class="col-md-6">
                                                <label class="form-label">Version</label>
                                                <input type="text" class="form-control" name="version"
                                                    id="<?= $key ?>Version" value="<?= htmlspecialchars($p['version']) ?>"
                                                    required>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="mb-3">
                                                    <label class="form-label">Effective Date</label>
                                                    <input type="date" class="form-control" name="effective_date"
                                                        value="<?= htmlspecialchars($p['effective_date']) ?>" required>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="mb-3">
                                            <div class="form-check form-switch mt-3">
                                                <input class="form-check-input" type="checkbox" name="is_active"
                                                    <?= $p['is_active'] ? 'checked' : '' ?>>
                                                <label class="form-check-label">Active Policy</label>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="settings-section">
                                        <h6>Policy Content</h6>

                                        <div class="editor-header">
                                            <label class="form-label">
                                                <?= htmlspecialchars($label) ?> Content
                                            </label>

                                            <div class="editor-actions">
                                                <button type="button" class="btn btn-sm btn-outline-secondary preview-btn"
                                                    data-policy="<?= $key ?>">
                                                    <i class="bi bi-eye me-1"></i> Preview
                                                </button>

                                                <button type="button" class="btn btn-sm btn-outline-secondary import-btn"
                                                    data-policy="<?= $key ?>">
                                                    <i class="bi bi-upload me-1"></i> Import
                                                </button>
                                            </div>
                                        </div>

                                        <div id="<?= $key ?>Editor" class="editor-container"
                                            data-content="<?= htmlspecialchars($p['content'], ENT_QUOTES) ?>">
                                        </div>

                                        <textarea name="content" id="<?= $key ?>Content"
                                            class="d-none"><?= htmlspecialchars($p['content']) ?></textarea>
                                    </div>


                                    <div class="d-flex justify-content-end mt-4">
                                        <button type="reset" class="btn btn-secondary me-2">
                                            Reset
                                        </button>

                                        <button type="submit" class="btn btn-primary">
                                            Save <?= htmlspecialchars($label) ?>
                                        </button>
                                    </div>

                                </form>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

        </div>
    </div>
</main>

<!-- Policy Preview Modal -->
<div class="modal fade" id="policyPreviewModal" tabindex="-1" aria-labelledby="policyPreviewModalLabel"
    aria-hidden="true">

    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">

            <!-- HEADER -->
            <div class="modal-header">
                <h5 class="modal-title" id="policyPreviewModalLabel">
                    Policy Preview
                </h5>

                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <!-- BODY -->
            <div class="modal-body">
                <div id="policyPreviewContent" class="policy-preview">
                    <!-- Dynamic policy HTML injected here -->
                </div>
            </div>

            <!-- FOOTER -->
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    Close
                </button>

                <button type="button" class="btn btn-primary" onclick="window.print()">
                    Print
                </button>
            </div>

        </div>
    </div>
</div>

<input type="file" id="policyImportInput"
       accept=".txt,.html,.htm,.docx"
       hidden>


<!-- Settings Saved Alert -->
<div class="alert alert-success alert-dismissible fade settings-saved-alert" role="alert" id="settingsSavedAlert">
    <i class="bi bi-check-circle me-2"></i>
    <strong>Success!</strong> Your policy settings have been saved.
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>



<script>
document.addEventListener('DOMContentLoaded', function () {

    const editors = {};
    let currentImportPolicy = null;

    // INIT QUILL
    ['privacy','terms','cookies','refund'].forEach(type => {
        const container = document.getElementById(type + 'Editor');
        if (!container) return;

        const editor = new Quill(container, {
            theme: 'snow',
            modules: {
                toolbar: [
                    [{ header: [1, 2, 3, false] }],
                    ['bold', 'italic', 'underline'],
                    ['link'],
                    [{ list: 'ordered' }, { list: 'bullet' }],
                    ['clean']
                ]
            }
        });

        editor.root.innerHTML = container.dataset.content || '';
        editors[type] = editor;
    });

    /* ================================
       IMPORT BUTTON HANDLER
    ================================= */
    document.querySelectorAll('.import-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            currentImportPolicy = btn.dataset.policy;
            document.getElementById('policyImportInput').click();
        });
    });

    document.getElementById('policyImportInput').addEventListener('change', function () {
        const file = this.files[0];
        if (!file || !currentImportPolicy) return;

        const editor = editors[currentImportPolicy];
        const ext = file.name.split('.').pop().toLowerCase();

        if (ext === 'txt' || ext === 'html' || ext === 'htm') {
            readTextFile(file, editor);
        } else if (ext === 'docx') {
            readDocxFile(file, editor);
        } else {
            alert('Unsupported file type');
        }

        this.value = '';
    });

    /* ================================
       FILE READERS
    ================================= */
    function readTextFile(file, editor) {
        const reader = new FileReader();
        reader.onload = e => {
            editor.root.innerHTML = e.target.result;
        };
        reader.readAsText(file);
    }

    function readDocxFile(file, editor) {
        const reader = new FileReader();
        reader.onload = async e => {
            const arrayBuffer = e.target.result;
            const result = await window.mammoth.convertToHtml({ arrayBuffer });
            editor.root.innerHTML = result.value;
        };
        reader.readAsArrayBuffer(file);
    }

    /* ================================
       FORM SUBMIT → SYNC CONTENT
    ================================= */
    document.querySelectorAll('form').forEach(form => {
        form.addEventListener('submit', () => {
            const type = form.querySelector('input[name="type"]').value;
            document.getElementById(type + 'Content').value =
                editors[type].root.innerHTML;
        });
    });

    /* ================================
       RESET → RESTORE DB CONTENT
    ================================= */
    document.querySelectorAll('button[type="reset"]').forEach(btn => {
        btn.addEventListener('click', e => {
            e.preventDefault();
            const form = btn.closest('form');
            const type = form.querySelector('input[name="type"]').value;
            editors[type].root.innerHTML =
                document.getElementById(type + 'Content').value;
        });
    });

});
</script>



<?php include "../../includes/footer.php"; ?>