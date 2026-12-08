<?php

$page_title = "Add Room";

require_once "../../../config/auth.php";
requireRole(ROLE_OWNER);

require_once "../../../config/db.php";

$ownerId = $_SESSION['user_id'] ?? 0;

$serviceId = isset($_GET['service_id'])
    ? (int) $_GET['service_id']
    : 0;

if ($serviceId <= 0) {
    die("Invalid Service");
}

/* =========================================
   GET SERVICE
========================================= */

$serviceStmt = $db->prepare("
    SELECT *
    FROM services
    WHERE id = ? AND owner_id = ?
    LIMIT 1
");

$serviceStmt->execute([$serviceId, $ownerId]);

$service = $serviceStmt->fetch(PDO::FETCH_ASSOC);

if (!$service) {
    die("Service not found");
}

/* =========================================
   GET FACILITIES
========================================= */

$facilitiesStmt = $db->query("
    SELECT *
    FROM facilities
    WHERE status = 1
    ORDER BY name ASC
");

$facilities = $facilitiesStmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================================
   CREATE UPLOAD DIRECTORY
========================================= */

$uploadDir = $_SERVER['DOCUMENT_ROOT'] . "/uploads/rooms/";

if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0777, true);
}

/* =========================================
   SAVE ROOM
========================================= */

if (isset($_POST['add_room'])) {

    $room_name = trim($_POST['room_name'] ?? '');
    $price = trim($_POST['price'] ?? '0');
    $description = trim($_POST['description'] ?? '');
    $max_guests = (int) ($_POST['max_guests'] ?? 0);
    $total_rooms = (int) ($_POST['total_rooms'] ?? 0);
    $status = (int) ($_POST['status'] ?? 1);

    $errors = [];

    if ($room_name === '') {
        $errors[] = "Room name is required.";
    }

    if (!is_numeric($price) || $price < 0) {
        $errors[] = "Invalid room price.";
    }

    if ($max_guests <= 0) {
        $errors[] = "Max guests must be greater than 0.";
    }

    if ($total_rooms <= 0) {
        $errors[] = "Total rooms must be greater than 0.";
    }

    if (empty($errors)) {

        /* =========================================
           INSERT ROOM
        ========================================= */

        $insertRoom = $db->prepare("
            INSERT INTO service_room_categories
            (
                service_id,
                room_name,
                price,
                description,
                max_guests,
                total_rooms,
                status,
                created_at
            )
            VALUES
            (
                ?, ?, ?, ?, ?, ?, ?, NOW()
            )
        ");

        $insertRoom->execute([
            $serviceId,
            $room_name,
            $price,
            $description,
            $max_guests,
            $total_rooms,
            $status
        ]);

        $roomId = $db->lastInsertId();

        /* =========================================
           SAVE FACILITIES
        ========================================= */

        if (!empty($_POST['facilities'])) {

            $facilityInsert = $db->prepare("
                INSERT INTO room_facilities
                (
                    room_id,
                    facility_id,
                    created_at
                )
                VALUES
                (
                    ?, ?, NOW()
                )
            ");

            foreach ($_POST['facilities'] as $facilityId) {

                $facilityInsert->execute([
                    $roomId,
                    (int) $facilityId
                ]);
            }
        }

        /* =========================================
           SAVE IMAGES
        ========================================= */

        if (
            isset($_FILES['room_images']) &&
            !empty($_FILES['room_images']['name'][0])
        ) {

            $allowedExtensions = [
                'jpg',
                'jpeg',
                'png',
                'gif',
                'webp'
            ];

            $imageInsert = $db->prepare("
                INSERT INTO room_images
                (
                    room_id,
                    image_path,
                    created_at
                )
                VALUES
                (
                    ?, ?, NOW()
                )
            ");

            foreach ($_FILES['room_images']['tmp_name'] as $key => $tmpName) {

                if (empty($tmpName)) {
                    continue;
                }

                $originalName = $_FILES['room_images']['name'][$key] ?? '';

                $extension = strtolower(
                    pathinfo($originalName, PATHINFO_EXTENSION)
                );

                if (!in_array($extension, $allowedExtensions)) {
                    continue;
                }

                $newFileName = uniqid('room_', true) . "." . $extension;

                $relativePath = "uploads/rooms/" . $newFileName;

                $destination = $uploadDir . $newFileName;

                if (move_uploaded_file($tmpName, $destination)) {

                    $imageInsert->execute([
                        $roomId,
                        $relativePath
                    ]);
                }
            }
        }

        header("Location: view-room.php?id=" . $roomId);
        exit;
    }
}

include "../../../includes/header.php";
include "../../../includes/businessowner-sidebar.php";

?>

<main class="app-main">

    <div class="app-content-header">
        <div class="container-fluid">

            <div class="d-flex justify-content-between align-items-center">

                <div>
                    <h3 class="mb-1">
                        Add Service
                    </h3>

                    <p class="text-muted mb-0">
                        Create beautiful Service listings with images & facilities
                    </p>
                </div>

            </div>

        </div>
    </div>

    <div class="app-content">
        <div class="container-fluid">

            <?php if (!empty($errors)): ?>

                <div class="alert alert-danger">

                    <ul class="mb-0">

                        <?php foreach ($errors as $error): ?>

                            <li>
                                <?= htmlspecialchars($error) ?>
                            </li>

                        <?php endforeach; ?>

                    </ul>

                </div>

            <?php endif; ?>

            <form method="POST" enctype="multipart/form-data">

                <div class="card shadow-sm border-0">

                    <div class="card-header bg-primary">

                        <h3 class="card-title text-white">
                            Service Details
                        </h3>

                    </div>

                    <div class="card-body">

                        <div class="row">

                            <!-- ROOM NAME -->

                            <div class="col-md-6 mb-4">

                                <label class="font-weight-bold mb-2">
                                    Service Name
                                </label>

                                <input
                                    type="text"
                                    name="room_name"
                                    class="form-control form-control-lg"
                                    placeholder="Deluxe Suite"
                                    value="<?= htmlspecialchars($_POST['room_name'] ?? '') ?>"
                                    required
                                >

                            </div>

                            <!-- PRICE -->

                            <div class="col-md-3 mb-4">

                                <label class="font-weight-bold mb-2">
                                    Price
                                </label>

                                <input
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    name="price"
                                    class="form-control form-control-lg"
                                    placeholder="150"
                                    value="<?= htmlspecialchars($_POST['price'] ?? '') ?>"
                                    required
                                >

                            </div>

                            <!-- STATUS -->

                            <div class="col-md-3 mb-4">

                                <label class="font-weight-bold mb-2">
                                    Status
                                </label>

                                <select
                                    name="status"
                                    class="form-control form-control-lg"
                                >

                                    <option
                                        value="1"
                                        <?= (($_POST['status'] ?? '1') == '1') ? 'selected' : '' ?>
                                    >
                                        Active
                                    </option>

                                    <option
                                        value="0"
                                        <?= (($_POST['status'] ?? '') == '0') ? 'selected' : '' ?>
                                    >
                                        Inactive
                                    </option>

                                </select>

                            </div>

                            <!-- MAX GUESTS -->

                            <div class="col-md-6 mb-4">

                                <label class="font-weight-bold mb-2">
                                    Max Guests
                                </label>

                                <input
                                    type="number"
                                    min="1"
                                    name="max_guests"
                                    class="form-control form-control-lg"
                                    value="<?= htmlspecialchars($_POST['max_guests'] ?? '') ?>"
                                    required
                                >

                            </div>

                            <!-- TOTAL ROOMS -->

                            <div class="col-md-6 mb-4">

                                <label class="font-weight-bold mb-2">
                                    Total Service
                                </label>

                                <input
                                    type="number"
                                    min="1"
                                    name="total_rooms"
                                    class="form-control form-control-lg"
                                    value="<?= htmlspecialchars($_POST['total_rooms'] ?? '') ?>"
                                    required
                                >

                            </div>

                            <!-- DESCRIPTION -->

                            <div class="col-12 mb-4">

                                <label class="font-weight-bold mb-2">
                                    Description
                                </label>

                                <textarea
                                    name="description"
                                    class="form-control"
                                    rows="5"
                                    placeholder="Write room description..."
                                ><?= htmlspecialchars($_POST['description'] ?? '') ?></textarea>

                            </div>

                            <!-- FACILITIES -->

                            <div class="col-12 mb-4">

                                <label class="font-weight-bold d-block mb-3">
                                    Service Facilities
                                </label>

                                <div class="row">

                                    <?php foreach ($facilities as $facility): ?>

                                        <div class="col-md-3 col-sm-6 mb-3">

                                            <div class="border rounded p-3 h-100">

                                                <div class="custom-control custom-checkbox">

                                                    <input
                                                        type="checkbox"
                                                        class="custom-control-input"
                                                        name="facilities[]"
                                                        value="<?= (int) $facility['id'] ?>"
                                                        id="facility<?= (int) $facility['id'] ?>"
                                                        <?= (
                                                            isset($_POST['facilities']) &&
                                                            in_array($facility['id'], $_POST['facilities'])
                                                        ) ? 'checked' : '' ?>
                                                    >

                                                    <label
                                                        class="custom-control-label"
                                                        for="facility<?= (int) $facility['id'] ?>"
                                                    >
                                                        <?= htmlspecialchars($facility['name']) ?>
                                                    </label>

                                                </div>

                                            </div>

                                        </div>

                                    <?php endforeach; ?>

                                </div>

                            </div>

                            <!-- IMAGE UPLOAD -->

                            <div class="col-12">

                                <label class="font-weight-bold d-block mb-3">
                                    Service Images
                                </label>

                                <div
                                    class="border rounded p-5 text-center bg-light"
                                    id="uploadArea"
                                    style="cursor:pointer;"
                                >

                                    <i class="fas fa-cloud-upload-alt fa-4x text-primary mb-3"></i>

                                    <h4 class="mb-2">
                                        Upload Service Images
                                    </h4>

                                    <p class="text-muted mb-2">
                                        Drag & drop images or click here
                                    </p>

                                    <small class="text-muted">
                                        JPG, PNG, GIF, WEBP
                                    </small>

                                    <input
                                        type="file"
                                        id="roomImages"
                                        name="room_images[]"
                                        class="d-none"
                                        multiple
                                        accept=".jpg,.jpeg,.png,.gif,.webp"
                                    >

                                </div>

                                <!-- PREVIEW -->

                                <div
                                    class="row mt-4"
                                    id="imagePreviewContainer"
                                ></div>

                            </div>

                        </div>

                    </div>

                    <div class="card-footer bg-white">

                        <button
                            type="submit"
                            name="add_room"
                            class="btn btn-primary btn-lg"
                        >
                            <i class="fas fa-save mr-1"></i>
                            Save Service
                        </button>

                        <a
                            href="../edit-service.php?id=<?= $serviceId ?>"
                            class="btn btn-light btn-lg"
                        >
                            Back
                        </a>

                    </div>

                </div>

            </form>

        </div>
    </div>

</main>

<script>

document.addEventListener("DOMContentLoaded", function () {

    const uploadArea = document.getElementById("uploadArea");
    const fileInput = document.getElementById("roomImages");
    const previewContainer = document.getElementById("imagePreviewContainer");

    let selectedFiles = [];

    uploadArea.addEventListener("click", () => {
        fileInput.click();
    });

    fileInput.addEventListener("change", function () {

        const files = Array.from(this.files);

        files.forEach(file => {
            selectedFiles.push(file);
        });

        renderPreview();
    });

    function renderPreview() {

        previewContainer.innerHTML = "";

        const dataTransfer = new DataTransfer();

        selectedFiles.forEach((file, index) => {

            dataTransfer.items.add(file);

            const reader = new FileReader();

            reader.onload = function (e) {

                const col = document.createElement("div");

                col.className = "col-lg-3 col-md-4 col-sm-6 mb-4";

                col.innerHTML = `
                    <div class="card shadow-sm border-0 h-100">

                        <div class="position-relative">

                            <img
                                src="${e.target.result}"
                                class="card-img-top"
                                style="height:220px;object-fit:cover;"
                            >

                            <button
                                type="button"
                                class="btn btn-danger btn-sm position-absolute"
                                style="top:10px;right:10px;border-radius:50%;width:35px;height:35px;"
                                data-index="${index}"
                            >
                                <i class="fas fa-times"></i>
                            </button>

                        </div>

                        <div class="card-body p-2 text-center">

                            <small class="text-muted">
                                ${file.name}
                            </small>

                        </div>

                    </div>
                `;

                previewContainer.appendChild(col);

                col.querySelector("button")
                    .addEventListener("click", function () {

                        selectedFiles.splice(index, 1);

                        renderPreview();
                    });

            };

            reader.readAsDataURL(file);

        });

        fileInput.files = dataTransfer.files;
    }

});

</script>

<?php include "../../../includes/footer.php"; ?>