<?php

$page_title = "Edit Room";

require_once "../../../config/auth.php";
requireRole(ROLE_OWNER);

require_once "../../../config/db.php";

$ownerId = $_SESSION['user_id'] ?? 0;

$roomId = (int) ($_GET['id'] ?? 0);

if ($roomId <= 0) {
    die("Invalid Room");
}

/* =========================================
   GET ROOM
========================================= */

$stmt = $db->prepare("
    SELECT
        r.*,
        s.business_name,
        s.owner_id,
        s.id AS service_id
    FROM service_room_categories r
    JOIN services s
        ON s.id = r.service_id
    WHERE r.id = ?
    LIMIT 1
");

$stmt->execute([$roomId]);

$room = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$room || $room['owner_id'] != $ownerId) {
    die("Unauthorized Access");
}

/* =========================================
   GET FACILITIES
========================================= */

$facilityStmt = $db->query("
    SELECT *
    FROM facilities
    WHERE status = 1
    ORDER BY name ASC
");

$facilities = $facilityStmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================================
   SELECTED FACILITIES
========================================= */

$selectedStmt = $db->prepare("
    SELECT facility_id
    FROM room_facilities
    WHERE room_id = ?
");

$selectedStmt->execute([$roomId]);

$selectedFacilities = $selectedStmt->fetchAll(PDO::FETCH_COLUMN);

/* =========================================
   ROOM IMAGES
========================================= */

$imageStmt = $db->prepare("
    SELECT *
    FROM room_images
    WHERE room_id = ?
    ORDER BY id DESC
");

$imageStmt->execute([$roomId]);

$images = $imageStmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================================
   UPDATE ROOM
========================================= */

if (isset($_POST['update_room'])) {

    $room_name = trim($_POST['room_name'] ?? '');
    $price = trim($_POST['price'] ?? '');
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
           UPDATE ROOM
        ========================================= */

        $update = $db->prepare("
            UPDATE service_room_categories
            SET
                room_name = ?,
                price = ?,
                description = ?,
                max_guests = ?,
                total_rooms = ?,
                status = ?,
                updated_at = NOW()
            WHERE id = ?
        ");

        $update->execute([
            $room_name,
            $price,
            $description,
            $max_guests,
            $total_rooms,
            $status,
            $roomId
        ]);

        /* =========================================
           UPDATE FACILITIES
        ========================================= */

        $db->prepare("
            DELETE FROM room_facilities
            WHERE room_id = ?
        ")->execute([$roomId]);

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
           UPLOAD NEW IMAGES
        ========================================= */

        if (
            isset($_FILES['room_images']) &&
            !empty($_FILES['room_images']['name'][0])
        ) {

            $uploadDir = $_SERVER['DOCUMENT_ROOT'] . "/uploads/rooms/";

            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }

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

                $fileName = time() . "_" . uniqid() . "." . $extension;

                $destination = $uploadDir . $fileName;

                if (move_uploaded_file($tmpName, $destination)) {

                    $imageInsert->execute([
                        $roomId,
                        "uploads/rooms/" . $fileName
                    ]);
                }
            }
        }

        header("Location: edit-room.php?id=" . $roomId);
        exit;
    }
}

/* =========================================
   DELETE IMAGE
========================================= */

if (isset($_GET['delete_image'])) {

    $imageId = (int) $_GET['delete_image'];

    $imgStmt = $db->prepare("
        SELECT *
        FROM room_images
        WHERE id = ? AND room_id = ?
        LIMIT 1
    ");

    $imgStmt->execute([
        $imageId,
        $roomId
    ]);

    $img = $imgStmt->fetch(PDO::FETCH_ASSOC);

    if ($img) {

        $filePath = $_SERVER['DOCUMENT_ROOT'] . "/" . $img['image_path'];

        if (file_exists($filePath)) {
            unlink($filePath);
        }

        $db->prepare("
            DELETE FROM room_images
            WHERE id = ?
        ")->execute([$imageId]);
    }

    header("Location: edit-room.php?id=" . $roomId);
    exit;
}

include "../../../includes/header.php";
include "../../../includes/businessowner-sidebar.php";

?>

<main class="app-main">

    <!-- PAGE HEADER -->

    <div class="app-content-header">
        <div class="container-fluid">

            <div class="d-flex justify-content-between align-items-center flex-wrap">

                <div>

                    <h2 class="mb-1">
                        Edit Service
                    </h2>

                    <p class="text-muted mb-0">
                        <?= htmlspecialchars($room['business_name']) ?>
                    </p>

                </div>

                <div>

                    <a
                        href="../edit-service.php?id=<?= $room['service_id'] ?>"
                        class="btn btn-light border"
                    >
                        <i class="fas fa-arrow-left mr-1"></i>
                        Back To Service
                    </a>

                </div>

            </div>

        </div>
    </div>

    <!-- CONTENT -->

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

                <!-- ROOM DETAILS -->

                <div class="card shadow-sm border-0 mb-4">

                    <div class="card-header bg-warning">

                        <h3 class="card-title text-dark mb-0">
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
                                    required
                                    value="<?= htmlspecialchars($room['room_name']) ?>"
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
                                    required
                                    value="<?= htmlspecialchars($room['price']) ?>"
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
                                        <?= $room['status'] == 1 ? 'selected' : '' ?>
                                    >
                                        Active
                                    </option>

                                    <option
                                        value="0"
                                        <?= $room['status'] == 0 ? 'selected' : '' ?>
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
                                    required
                                    value="<?= htmlspecialchars($room['max_guests']) ?>"
                                >

                            </div>

                            <!-- TOTAL ROOMS -->

                            <div class="col-md-6 mb-4">

                                <label class="font-weight-bold mb-2">
                                    Total Services
                                </label>

                                <input
                                    type="number"
                                    min="1"
                                    name="total_rooms"
                                    class="form-control form-control-lg"
                                    required
                                    value="<?= htmlspecialchars($room['total_rooms']) ?>"
                                >

                            </div>

                            <!-- DESCRIPTION -->

                            <div class="col-12">

                                <label class="font-weight-bold mb-2">
                                    Description
                                </label>

                                <textarea
                                    name="description"
                                    class="form-control"
                                    rows="5"
                                ><?= htmlspecialchars($room['description'] ?? '') ?></textarea>

                            </div>

                        </div>

                    </div>

                </div>

                <!-- FACILITIES -->

                <div class="card shadow-sm border-0 mb-4">

                    <div class="card-header bg-info">

                        <h3 class="card-title text-white mb-0">
                            Service Facilities
                        </h3>

                    </div>

                    <div class="card-body">

                        <div class="row">

                            <?php foreach ($facilities as $facility): ?>

                                <div class="col-xl-3 col-lg-4 col-md-6 mb-3">

                                    <div class="border rounded p-3 h-100">

                                        <div class="custom-control custom-checkbox">

                                            <input
                                                type="checkbox"
                                                class="custom-control-input"
                                                name="facilities[]"
                                                value="<?= $facility['id'] ?>"
                                                id="facility<?= $facility['id'] ?>"
                                                <?= in_array($facility['id'], $selectedFacilities) ? 'checked' : '' ?>
                                            >

                                            <label
                                                class="custom-control-label"
                                                for="facility<?= $facility['id'] ?>"
                                            >

                                                <?= htmlspecialchars($facility['name']) ?>

                                            </label>

                                        </div>

                                    </div>

                                </div>

                            <?php endforeach; ?>

                        </div>

                    </div>

                </div>

                <!-- ROOM IMAGES -->

                <div class="card shadow-sm border-0 mb-4">

                    <div class="card-header bg-primary">

                        <div class="d-flex justify-content-between align-items-center">

                            <h3 class="card-title text-white mb-0">
                                Services Gallery
                            </h3>

                            <span class="badge badge-light px-3 py-2">
                                <?= count($images) ?> Images
                            </span>

                        </div>

                    </div>

                    <div class="card-body">

                        <!-- EXISTING IMAGES -->

                        <?php if ($images): ?>

                            <div class="row">

                                <?php foreach ($images as $img): ?>

                                    <div class="col-xl-3 col-lg-4 col-md-6 mb-4">

                                        <div class="card border-0 shadow-sm h-100">

                                            <div class="position-relative overflow-hidden rounded-top">

                                                <img
                                                    src="/<?= htmlspecialchars($img['image_path']) ?>"
                                                    class="w-100"
                                                    style="height:240px;object-fit:cover;"
                                                >

                                                <a
                                                    href="?id=<?= $roomId ?>&delete_image=<?= $img['id'] ?>"
                                                    class="btn btn-danger btn-sm position-absolute"
                                                    style="
                                                        top:12px;
                                                        right:12px;
                                                        width:38px;
                                                        height:38px;
                                                        border-radius:50%;
                                                        display:flex;
                                                        align-items:center;
                                                        justify-content:center;
                                                    "
                                                    onclick="return confirm('Delete this image?')"
                                                >

                                                    <i class="fas fa-trash"></i>

                                                </a>

                                            </div>

                                            <div class="card-body text-center">

                                                <small class="text-muted d-block mb-3">
                                                    Service Image
                                                </small>

                                                <a
                                                    href="/<?= htmlspecialchars($img['image_path']) ?>"
                                                    target="_blank"
                                                    class="btn btn-outline-primary btn-sm"
                                                >
                                                    <i class="fas fa-eye mr-1"></i>
                                                    View
                                                </a>

                                            </div>

                                        </div>

                                    </div>

                                <?php endforeach; ?>

                            </div>

                        <?php else: ?>

                            <div class="text-center py-5">

                                <i class="fas fa-images fa-4x text-muted mb-4"></i>

                                <h4 class="mb-2">
                                    No Images Uploaded
                                </h4>

                                <p class="text-muted mb-0">
                                    Upload beautiful Service images to attract guests
                                </p>

                            </div>

                        <?php endif; ?>

                        <!-- DIVIDER -->

                        <hr class="my-5">

                        <!-- UPLOAD SECTION -->

                        <div>

                            <h4 class="mb-2">
                                Upload New Images
                            </h4>

                            <p class="text-muted mb-4">
                                Drag & drop or click below to upload
                            </p>

                            <!-- UPLOAD BOX -->

                            <div
                                id="uploadArea"
                                class="
                                    border
                                    rounded
                                    bg-light
                                    text-center
                                    p-5
                                    mb-4
                                "
                                style="
                                    cursor:pointer;
                                    border-style:dashed !important;
                                "
                            >

                                <i class="fas fa-cloud-upload-alt fa-4x text-primary mb-3"></i>

                                <h4 class="mb-2">
                                    Upload Service Images
                                </h4>

                                <p class="text-muted mb-2">
                                    Click here or drag & drop images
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
                                class="row"
                                id="previewContainer"
                            ></div>

                        </div>

                    </div>

                </div>

                <!-- ACTIONS -->

                <div class="card shadow-sm border-0">

                    <div class="card-body d-flex justify-content-end">

                        <a
                            href="../edit-service.php?id=<?= $room['service_id'] ?>"
                            class="btn btn-light border mr-2"
                        >
                            Cancel
                        </a>
                        
                        <a
    href="view-room.php?id=<?= $roomId ?>"
    class="btn btn-primary mr-2"
>
    <i class="fas fa-eye mr-1"></i>
    View Service
</a>

                        <button
                            type="submit"
                            name="update_room"
                            class="btn btn-warning"
                        >

                            <i class="fas fa-save mr-1"></i>

                            Update Service

                        </button>

                    </div>

                </div>

            </form>

        </div>
    </div>

</main>

<!-- IMAGE PREVIEW SCRIPT -->

<script>

document.addEventListener("DOMContentLoaded", function () {

    const uploadArea = document.getElementById("uploadArea");
    const fileInput = document.getElementById("roomImages");
    const previewContainer = document.getElementById("previewContainer");

    let selectedFiles = [];

    uploadArea.addEventListener("click", function () {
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

                col.className = "col-xl-3 col-lg-4 col-md-6 mb-4";

                col.innerHTML = `
                    <div class="card shadow-sm border-0 h-100">

                        <div class="position-relative">

                            <img
                                src="${e.target.result}"
                                class="w-100"
                                style="height:220px;object-fit:cover;"
                            >

                            <button
                                type="button"
                                class="btn btn-danger btn-sm position-absolute"
                                style="
                                    top:10px;
                                    right:10px;
                                    width:35px;
                                    height:35px;
                                    border-radius:50%;
                                "
                                data-index="${index}"
                            >

                                <i class="fas fa-times"></i>

                            </button>

                        </div>

                        <div class="card-body text-center">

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