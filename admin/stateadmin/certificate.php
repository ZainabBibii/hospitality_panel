<?php
$page_title = "Certificate Generator";

require_once "../../config/auth.php";
requireRole(ROLE_STATEADMIN);
require_once "../../config/db.php";


ini_set('display_errors', 1);
error_reporting(E_ALL);

$stateId = $_SESSION['state_id'] ?? null;

if (!$stateId) {
    echo json_encode([
        'success' => false,
        'error' => 'State not found'
    ]);
    exit;
}

/* =========================
   SAVE TEMPLATE
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_POST['action'] === 'save_template') {
    header('Content-Type: application/json');

    try {

        $content = $_POST['content'] ?? '';
        $admin = $_POST['admin'] ?? '';
        $config = json_decode($_POST['config'] ?? '{}', true);

        if (!$content) {
            echo json_encode([
                'success' => false,
                'error' => 'Content is required'
            ]);
            exit;
        }

        /* =========================
           HANDLE IMAGE UPLOAD
        ========================= */
        $bgImagePath = null;

        if (!empty($_FILES['bg_image']['name'])) {

            $uploadDir = __DIR__ . "/../../uploads/certificates/";

            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }

            $fileName = "bg_" . time() . "_" . basename($_FILES['bg_image']['name']);
            $targetPath = $uploadDir . $fileName;

            if (move_uploaded_file($_FILES['bg_image']['tmp_name'], $targetPath)) {
                $bgImagePath = "/uploads/certificates/" . $fileName;
            }
        }

        /* =========================
           MERGE CONFIG
        ========================= */
        if (!is_array($config)) {
            $config = [];
        }

        if ($bgImagePath) {
            $config['background'] = $bgImagePath;
        }

        $configJson = json_encode($config);

        /* =========================
           INSERT / UPDATE
        ========================= */
        $check = $db->prepare("SELECT id FROM certificate_templates WHERE state_id = ?");
        $check->execute([$stateId]);

        if ($check->fetch()) {

            $stmt = $db->prepare("
                UPDATE certificate_templates 
                SET content = ?, admin_text = ?, design_config = ?, updated_at = NOW()
                WHERE state_id = ?
            ");

            $stmt->execute([$content, $admin, $configJson, $stateId]);

        } else {

            $stmt = $db->prepare("
                INSERT INTO certificate_templates 
                (state_id, title, content, admin_text, design_config, status)
                VALUES (?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $stateId,
                'Default Template',
                $content,
                $admin,
                $configJson,
                'active'
            ]);
        }

        echo json_encode([
            'success' => true,
            'message' => 'Template saved successfully'
        ]);
        exit;

    } catch (Exception $e) {

        echo json_encode([
            'success' => false,
            'error' => $e->getMessage()
        ]);
        exit;
    }
}

// =========================
// FETCH TEMPLATE
// =========================

$stmt = $db->prepare("
    SELECT * FROM certificate_templates 
    WHERE state_id = ? 
    ORDER BY id DESC 
    LIMIT 1
");
$stmt->execute([$stateId]);

$template = $stmt->fetch(PDO::FETCH_ASSOC);
$configData = json_decode($template['design_config'] ?? '{}', true);

$content = $template['content'] ?? 'This certifies that <b>{{BUSINESS_NAME}}</b> is approved.';
$adminText = $template['admin_text'] ?? '';

include "../../includes/header.php";
include "../../includes/stateadmin-sidebar.php";
?>

<style>
.certificate-container{
    max-width:900px;
    margin:auto;
}

.certificate-preview{
    position:relative;
    width:100%;
    border:2px solid #ddd;
    border-radius:10px;
    overflow:hidden;
    background:#fff;
}

.certificate-preview img{
    width:100%;
    display:block;
}

.cert-text{
    position:absolute;
    width:100%;
    text-align:center;
    color:#000;
    font-family:serif;
}

.cert-service{
    top:30%;
    font-size:32px;
    font-weight:bold;
}

.cert-owner{
    top:40%;
    font-size:26px;
}

.cert-custom{
    top:50%;
    font-size:18px;
}

.cert-date{
    top:75%;
    font-size:14px;
}

.cert-id{
    top:80%;
    font-size:14px;
}

.cert-admin{
    bottom:60px;
    font-size:16px;
}

.form-section{
    background:#ffffff;
    border-radius:12px;
    padding:20px;
}

.card{
    border-radius:10px;
    background:#f9fafb;
}

.card-body{
    padding:15px;
}

.form-label{
    font-size:13px;
    font-weight:600;
    color:#555;
}

h6{
    font-size:14px;
}

.btn-outline-secondary{
    border-radius:8px;
}

.modal-backdrop.fade.show{
    display:none;
}

/* IMPORTANT */
.app-main,
.container-fluid,
.row,
.col-lg-7{
    overflow:visible !important;
}

@media (min-width:992px){

    .col-lg-7{
        position:relative;
    }

    .certificate-container{
        position:sticky;
        top:20px;
        z-index:100;
    }

}
</style>

<main class="app-main">
<div class="container-fluid">
<div class="row">

<div class="col-lg-5">
<div class="form-section shadow-sm">

<div class="d-flex justify-content-between align-items-center mb-3">
    <h5 class="mb-0 fw-bold">
        <i class="bi bi-brush"></i>
        Certificate Builder
    </h5>

    <button type="button"
            class="btn btn-primary" style="display: none;"
            id="addElementBtn">
        <i class="bi bi-plus-circle"></i>
        Add Element
    </button>
</div>

<div class="card border-0 mb-3">
<div class="card-body">

<h6 class="fw-bold text-primary mb-3">
    <i class="bi bi-gear"></i>
    Basic Settings
</h6>

<div class="mb-3">
    <label class="form-label">
        Background Image
    </label>

    <input type="file"
           class="form-control"
           id="bgUpload"
           accept="image/*">
</div>

<div class="mb-3">
    <label class="form-label">
        Certificate Content
    </label>

    <textarea id="customText"
              class="form-control"
              rows="4"><?= $content ?></textarea>
</div>

<div>
    <label class="form-label">
        Issued By
    </label>

    <input type="text"
           id="certAdmin"
           class="form-control"
           value="<?= htmlspecialchars($adminText) ?>"
           placeholder="State Authority">
</div>

</div>
</div>

<div class="card border-0 mb-3">
<div class="card-body">

<h6 class="fw-bold text-primary mb-3">
    <i class="bi bi-cursor"></i>
    Element Settings
</h6>

<div class="mb-3">
    <label class="form-label">
        Select Element
    </label>

    <select id="elementSelect"
            class="form-select">

        <option value="service">
            Service Name
        </option>

        <option value="owner">
            Owner Name
        </option>

        <option value="custom">
            Custom Content
        </option>

        <option value="date">
            Date
        </option>

        <option value="id">
            Certificate ID
        </option>

        <option value="admin">
            Admin Text
        </option>

    </select>
</div>

<div class="form-check form-switch">
    <input class="form-check-input"
           type="checkbox"
           id="elementVisible"
           checked>

    <label class="form-check-label">
        Show Element
    </label>
</div>

</div>
</div>

<div class="card border-0 mb-3">
<div class="card-body">

<h6 class="fw-bold text-primary mb-3">
    <i class="bi bi-type"></i>
    Typography
</h6>

<div class="row g-3">

<div class="col-md-6">
    <label class="form-label">
        Font Size
    </label>

    <input type="number"
           id="fontSize"
           class="form-control"
           value="32">
</div>

<div class="col-md-6">
    <label class="form-label">
        Text Color
    </label>

    <input type="color"
           id="textColor"
           class="form-control form-control-color w-100">
</div>

<div class="col-md-6">
    <label class="form-label">
        Font Family
    </label>

    <select id="fontFamily"
            class="form-select">

        <option value="Arial">Arial</option>
        <option value="Verdana">Verdana</option>
        <option value="Tahoma">Tahoma</option>
        <option value="Georgia">Georgia</option>
        <option value="Times New Roman">Times New Roman</option>
        <option value="Courier New">Courier New</option>

    </select>
</div>

<div class="col-md-6">
    <label class="form-label">
        Font Weight
    </label>

    <select id="fontWeight"
            class="form-select">

        <option value="300">Light</option>
        <option value="400">Normal</option>
        <option value="500">Medium</option>
        <option value="600">Semi Bold</option>
        <option value="700">Bold</option>
        <option value="800">Extra Bold</option>

    </select>
</div>

<div class="col-md-6">
    <label class="form-label">
        Alignment
    </label>

    <select id="alignSelect"
            class="form-select">

        <option value="center">Center</option>
        <option value="left">Left</option>
        <option value="right">Right</option>

    </select>
</div>

<div class="col-md-6">
    <label class="form-label">
        Text Transform
    </label>

    <select id="textTransform"
            class="form-select">

        <option value="none">Normal</option>
        <option value="uppercase">UPPERCASE</option>
        <option value="lowercase">lowercase</option>
        <option value="capitalize">Capitalize</option>

    </select>
</div>

<div class="col-md-6">
    <label class="form-label">
        Letter Spacing
    </label>

    <input type="range"
           id="letterSpacing"
           min="-10"
           max="30"
           value="0"
           class="form-range">
</div>

<div class="col-md-6">
    <label class="form-label">
        Line Height
    </label>

    <input type="range"
           id="lineHeight"
           min="1"
           max="4"
           step="0.1"
           value="1.2"
           class="form-range">
</div>

<div class="col-md-6">
    <label class="form-label">
        Opacity
    </label>

    <input type="range"
           id="opacity"
           min="0"
           max="100"
           value="100"
           class="form-range">
</div>

<div class="col-md-6">
    <label class="form-label">
        Text Shadow
    </label>

    <input type="range"
           id="shadow"
           min="0"
           max="20"
           value="0"
           class="form-range">
</div>

</div>

<div class="row mt-3 g-2">

<div class="col-3">
    <button type="button"
            class="btn btn-outline-secondary w-100"
            id="boldBtn">
        <i class="bi bi-type-bold"></i>
    </button>
</div>

<div class="col-3">
    <button type="button"
            class="btn btn-outline-secondary w-100"
            id="italicBtn">
        <i class="bi bi-type-italic"></i>
    </button>
</div>

<div class="col-3">
    <button type="button"
            class="btn btn-outline-secondary w-100"
            id="underlineBtn">
        U
    </button>
</div>

<div class="col-3">
    <button type="button"
            class="btn btn-outline-secondary w-100"
            id="strikeBtn">
        S
    </button>
</div>

</div>

</div>
</div>

<div class="card border-0 mb-3">
<div class="card-body">

<h6 class="fw-bold text-primary mb-3">
    <i class="bi bi-arrows-move"></i>
    Position & Layout
</h6>

<label class="form-label">
    Vertical Position
</label>

<input type="range"
       id="topPosition"
       min="0"
       max="100"
       value="40"
       class="form-range">

<label class="form-label mt-3">
    Horizontal Position
</label>

<input type="range"
       id="leftPosition"
       min="0"
       max="100"
       value="50"
       class="form-range">

<label class="form-label mt-3">
    Rotation
</label>

<input type="range"
       id="rotatePosition"
       min="-180"
       max="180"
       value="0"
       class="form-range">

<label class="form-label mt-3 " style="display:none;">
    Width
</label>

<input type="range " style="display:none;"
       id="elementWidth"
       min="10"
       max="100"
       value="100"
       class="form-range">

<label class="form-label mt-3" style="display:none;">
    Layer Order
</label>

<input type="range"
       id="zIndex"
       min="1"
       max="50"
       value="1"
       class="form-range" style="display:none;">

</div>
</div>

<button class="btn btn-success w-100 py-2 fw-bold"
        id="saveTemplate">
    <i class="bi bi-save"></i>
    Save Template
</button>

</div>
</div>

<div class="col-lg-7">
<div class="certificate-container">

<div class="card border-0 shadow-sm">

<div class="card-header bg-white">
    <h5 class="mb-0 fw-bold">
        <i class="bi bi-eye"></i>
        Live Preview
    </h5>
</div>

<div class="card-body">

<div class="certificate-preview">

<?php $bg = $configData['background'] ?? '/assets/img/default-certificate.png'; ?>

<img id="bgImage" src="<?= $bg ?>">

<div class="cert-text cert-service" id="previewService">
    Sunshine Hotel Lagos
</div>

<div class="cert-text cert-owner" id="previewOwner">
    Owned by John Doe
</div>

<div class="cert-text cert-custom" id="previewCustom">
    <?= $content ?>
</div>

<div class="cert-text cert-date">
    Date: <?= date('d M Y') ?>
</div>

<div class="cert-text cert-id">
    ED/AK/APARTMENTS/20260401/00002
</div>

<div class="cert-text cert-admin" id="previewAdmin">
    Issued by <?= $adminText ?: 'State Authority' ?>
</div>

<div id="customElements"></div>

</div>

</div>

</div>

</div>
</div>

</div>
</div>

<div class="position-fixed top-0 end-0 p-3"
     style="z-index:9999">

<div id="saveToast"
     class="toast align-items-center border-0"
     role="alert">

<div class="d-flex">

<div class="toast-body fw-semibold"
     id="saveToastMsg">
    Saved
</div>

<button type="button"
        class="btn-close me-2 m-auto"
        data-bs-dismiss="toast">
</button>

</div>

</div>

</div>

<div class="modal fade"
     id="addElementModal"
     tabindex="-1">

    <div class="modal-dialog">

        <div class="modal-content">

            <div class="modal-header">

                <h5 class="modal-title">
                    Add New Element
                </h5>

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="modal">
                </button>

            </div>

            <div class="modal-body">

                <div class="mb-3">

                    <label class="form-label">
                        Element Name
                    </label>

                    <input type="text"
                           id="newElementName"
                           class="form-control"
                           placeholder="Example: QR Code Text">

                </div>

                <div class="mb-3">

                    <label class="form-label">
                        Element Text
                    </label>

                    <textarea id="newElementText"
                              class="form-control"
                              rows="3"></textarea>

                </div>

            </div>

            <div class="modal-footer">

                <button type="button"
                        class="btn btn-secondary"
                        data-bs-dismiss="modal">

                    Cancel

                </button>

                <button type="button"
                        class="btn btn-primary"
                        id="createElementBtn">

                    Create Element

                </button>

            </div>

        </div>

    </div>

</div>

</main>

<script>
const elements = {
    service: document.getElementById("previewService"),
    owner: document.getElementById("previewOwner"),
    custom: document.getElementById("previewCustom"),
    date: document.querySelector(".cert-date"),
    id: document.querySelector(".cert-id"),
    admin: document.getElementById("previewAdmin")
};

let currentElement = "service";
let designConfig = <?= json_encode($configData ?? []) ?> || {};

Object.keys(designConfig).forEach(key => {
    if (
        key === "background" ||
        key === "service" ||
        key === "owner" ||
        key === "custom" ||
        key === "date" ||
        key === "id" ||
        key === "admin"
    ) {
        return;
    }
    createDynamicElement(key, designConfig[key].text || key);
});

Object.keys(elements).forEach(key => {
    if (!designConfig[key]) {
        designConfig[key] = {
            fontSize: 24,
            color: "#000000",
            top: 40,
            left: 50,
            width: 100,
            rotate: 0,
            zIndex: 1,
            align: "center",
            fontFamily: "Arial",
            fontWeight: "400",
            lineHeight: 1.2,
            letterSpacing: 0,
            opacity: 100,
            shadow: 0,
            bold: false,
            italic: false,
            underline: false,
            strike: false,
            visible: true
        };
    }
});

function applyStylesToElement(key) {
    const el = elements[key];
    const cfg = designConfig[key];
    if (!el || !cfg) {
        return;
    }
    el.style.position = "absolute";
    el.style.top = cfg.top + "%";
    el.style.left = cfg.left + "%";
    el.style.width = cfg.width + "%";
    el.style.fontSize = cfg.fontSize + "px";
    el.style.color = cfg.color;
    el.style.fontFamily = cfg.fontFamily;
    el.style.fontWeight = cfg.bold ? "700" : cfg.fontWeight;
    el.style.fontStyle = cfg.italic ? "italic" : "normal";
    el.style.textDecoration = (cfg.underline ? "underline " : "") + (cfg.strike ? "line-through" : "");
    el.style.textAlign = cfg.align;
    el.style.lineHeight = cfg.lineHeight;
    el.style.letterSpacing = cfg.letterSpacing + "px";
    el.style.opacity = cfg.opacity / 100;
    el.style.textShadow = cfg.shadow > 0 ? `0px 0px ${cfg.shadow}px rgba(0,0,0,.6)` : "none";
    el.style.zIndex = cfg.zIndex;
    el.style.transform = `translateX(-50%) rotate(${cfg.rotate}deg)`;
    el.style.display = cfg.visible ? "block" : "none";
}

Object.keys(elements).forEach(key => {
    applyStylesToElement(key);
});

function createDynamicElement(key, text) {
    const div = document.createElement("div");
    div.className = "cert-text";
    div.id = "preview_" + key;
    div.innerHTML = text;
    document.getElementById("customElements").appendChild(div);
    elements[key] = div;
    if (!designConfig[key]) {
        designConfig[key] = {
            text: text,
            fontSize: 24,
            color: "#000000",
            top: 50,
            left: 50,
            width: 100,
            rotate: 0,
            zIndex: 1,
            align: "center",
            fontFamily: "Arial",
            fontWeight: "400",
            lineHeight: 1.2,
            letterSpacing: 0,
            opacity: 100,
            shadow: 0,
            bold: false,
            italic: false,
            underline: false,
            strike: false,
            visible: true
        };
    }
    applyStylesToElement(key);
}

function loadControls() {
    const cfg = designConfig[currentElement];
    document.getElementById("fontSize").value = cfg.fontSize;
    document.getElementById("textColor").value = cfg.color;
    document.getElementById("topPosition").value = cfg.top;
    document.getElementById("leftPosition").value = cfg.left;
    document.getElementById("elementWidth").value = cfg.width;
    document.getElementById("rotatePosition").value = cfg.rotate;
    document.getElementById("zIndex").value = cfg.zIndex;
    document.getElementById("alignSelect").value = cfg.align;
    document.getElementById("fontFamily").value = cfg.fontFamily;
    document.getElementById("fontWeight").value = cfg.fontWeight;
    document.getElementById("lineHeight").value = cfg.lineHeight;
    document.getElementById("letterSpacing").value = cfg.letterSpacing;
    document.getElementById("opacity").value = cfg.opacity;
    document.getElementById("shadow").value = cfg.shadow;
    document.getElementById("elementVisible").checked = cfg.visible;
}

loadControls();

document.getElementById("elementSelect").addEventListener("change", function () {
    currentElement = this.value;
    loadControls();
});

function updateCurrent() {
    const cfg = designConfig[currentElement];
    cfg.fontSize = parseInt(document.getElementById("fontSize").value) || 24;
    cfg.color = document.getElementById("textColor").value;
    cfg.top = parseInt(document.getElementById("topPosition").value) || 0;
    cfg.left = parseInt(document.getElementById("leftPosition").value) || 50;
    cfg.width = parseInt(document.getElementById("elementWidth").value) || 100;
    cfg.rotate = parseInt(document.getElementById("rotatePosition").value) || 0;
    cfg.zIndex = parseInt(document.getElementById("zIndex").value) || 1;
    cfg.align = document.getElementById("alignSelect").value;
    cfg.fontFamily = document.getElementById("fontFamily").value;
    cfg.fontWeight = document.getElementById("fontWeight").value;
    cfg.lineHeight = parseFloat(document.getElementById("lineHeight").value) || 1.2;
    cfg.letterSpacing = parseInt(document.getElementById("letterSpacing").value) || 0;
    cfg.opacity = parseInt(document.getElementById("opacity").value) || 100;
    cfg.shadow = parseInt(document.getElementById("shadow").value) || 0;
    cfg.visible = document.getElementById("elementVisible").checked;
    applyStylesToElement(currentElement);
}

[
    "#fontSize",
    "#textColor",
    "#topPosition",
    "#leftPosition",
    "#elementWidth",
    "#rotatePosition",
    "#zIndex",
    "#alignSelect",
    "#fontFamily",
    "#fontWeight",
    "#lineHeight",
    "#letterSpacing",
    "#opacity",
    "#shadow",
    "#elementVisible"
].forEach(selector => {
    const el = document.querySelector(selector);
    if (el) {
        el.addEventListener("input", updateCurrent);
        el.addEventListener("change", updateCurrent);
    }
});

document.getElementById("boldBtn").addEventListener("click", function () {
    designConfig[currentElement].bold = !designConfig[currentElement].bold;
    applyStylesToElement(currentElement);
});

document.getElementById("italicBtn").addEventListener("click", function () {
    designConfig[currentElement].italic = !designConfig[currentElement].italic;
    applyStylesToElement(currentElement);
});

if (document.getElementById("underlineBtn")) {
    document.getElementById("underlineBtn").addEventListener("click", function () {
        designConfig[currentElement].underline = !designConfig[currentElement].underline;
        applyStylesToElement(currentElement);
    });
}

if (document.getElementById("strikeBtn")) {
    document.getElementById("strikeBtn").addEventListener("click", function () {
        designConfig[currentElement].strike = !designConfig[currentElement].strike;
        applyStylesToElement(currentElement);
    });
}

document.getElementById("customText").addEventListener("input", function () {
    elements.custom.innerHTML = this.value;
});

document.getElementById("certAdmin").addEventListener("input", function () {
    elements.admin.innerHTML = "Issued by " + (this.value || "State Authority");
});

document.getElementById("bgUpload").addEventListener("change", function (e) {
    const file = e.target.files[0];
    if (!file) {
        return;
    }
    const reader = new FileReader();
    reader.onload = function (event) {
        document.getElementById("bgImage").src = event.target.result;
    };
    reader.readAsDataURL(file);
});

document.getElementById("saveTemplate").addEventListener("click", function () {
    const formData = new FormData();
    formData.append("action", "save_template");
    formData.append("content", document.getElementById("customText").value);
    formData.append("admin", document.getElementById("certAdmin").value);
    formData.append("config", JSON.stringify(designConfig));
    const fileInput = document.getElementById("bgUpload");
    if (fileInput.files.length > 0) {
        formData.append("bg_image", fileInput.files[0]);
    }
    fetch("", {
        method: "POST",
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showToast(data.message || "Template saved successfully", true);
            setTimeout(() => {
                location.reload();
            }, 1000);
        } else {
            showToast(data.error || "Save failed", false);
        }
    })
    .catch(() => {
        showToast("Server error occurred", false);
    });
});

function showToast(message, success = true) {
    const toastEl = document.getElementById("saveToast");
    const msg = document.getElementById("saveToastMsg");
    msg.innerText = message;
    toastEl.classList.remove("text-bg-success", "text-bg-danger");
    toastEl.classList.add(success ? "text-bg-success" : "text-bg-danger");
    const toast = new bootstrap.Toast(toastEl, { delay: 3000 });
    toast.show();
}

document.getElementById("addElementBtn").addEventListener("click", function () {
    const modal = new bootstrap.Modal(document.getElementById("addElementModal"));
    modal.show();
});

document.getElementById("createElementBtn").addEventListener("click", function () {
    const name = document.getElementById("newElementName").value.trim();
    const text = document.getElementById("newElementText").value.trim();
    if (!name) {
        showToast("Element name required", false);
        return;
    }
    const key = name.toLowerCase().replace(/[^a-z0-9]/g, "_");
    if (elements[key]) {
        showToast("Element already exists", false);
        return;
    }
    createDynamicElement(key, text || name);
    const option = document.createElement("option");
    option.value = key;
    option.textContent = name;
    document.getElementById("elementSelect").appendChild(option);
    document.getElementById("elementSelect").value = key;
    currentElement = key;
    loadControls();
    bootstrap.Modal.getInstance(document.getElementById("addElementModal")).hide();
    document.getElementById("newElementName").value = "";
    document.getElementById("newElementText").value = "";
});
</script>


<?php include "../../includes/footer.php"; ?>