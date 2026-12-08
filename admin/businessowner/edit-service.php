<?php

$page_title = "Edit Service";

require_once "../../config/auth.php";
requireRole(ROLE_OWNER);

require_once "../../config/db.php";

$ownerId = $_SESSION['user_id'];

$serviceId = (int)($_GET['id'] ?? 0);

if (!$serviceId) {
    die("Invalid Service");
}

/* ===============================
   GET SERVICE
================================ */

$stmt = $db->prepare("
SELECT

    s.*,

    c.name AS category_name,
    st.name AS state_name,
    l.name AS lga_name

FROM services s

LEFT JOIN service_categories c
ON c.id = s.category_id

LEFT JOIN states st
ON st.id = s.state_id

LEFT JOIN lgas l
ON l.id = s.lga_id

WHERE s.id=? AND s.owner_id=?
");

$stmt->execute([$serviceId, $ownerId]);

$service = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$service) {
    die("Service not found");
}

/* ===============================
   SERVICE IMAGES
================================ */

$imageStmt = $db->prepare("
SELECT *
FROM service_images
WHERE service_id=?
ORDER BY sort_order ASC,id ASC
");

$imageStmt->execute([$serviceId]);

$images = $imageStmt->fetchAll(PDO::FETCH_ASSOC);

/* ===============================
   FACILITIES
================================ */

$facilities = $db->query("
SELECT *
FROM facilities
WHERE status=1
ORDER BY name
")->fetchAll(PDO::FETCH_ASSOC);

$selectedFacilitiesStmt = $db->prepare("
SELECT facility_id
FROM service_facilities
WHERE service_id=?
");

$selectedFacilitiesStmt->execute([$serviceId]);

$selectedFacilities = $selectedFacilitiesStmt->fetchAll(PDO::FETCH_COLUMN);

/* ===============================
   ROOMS
================================ */

$roomsStmt = $db->prepare("
SELECT *
FROM service_room_categories
WHERE service_id=?
ORDER BY id DESC
");

$roomsStmt->execute([$serviceId]);

$rooms = $roomsStmt->fetchAll(PDO::FETCH_ASSOC);

/* ===============================
   UPDATE SERVICE
================================ */

if (isset($_POST['update_service'])) {

    $business_name = trim($_POST['business_name']);
    $address = trim($_POST['address']);
    $description = trim($_POST['description']);
    $latitude = trim($_POST['latitude']);
    $longitude = trim($_POST['longitude']);

    $update = $db->prepare("
    UPDATE services SET

        business_name=?,
        address=?,
        description=?,
        latitude=?,
        longitude=?,
        updated_at=NOW()

    WHERE id=? AND owner_id=?
    ");

    $update->execute([
        $business_name,
        $address,
        $description,
        $latitude,
        $longitude,
        $serviceId,
        $ownerId
    ]);

    /* ===============================
       FACILITIES
    ================================ */

    $db->prepare("
    DELETE FROM service_facilities
    WHERE service_id=?
    ")->execute([$serviceId]);

    if (!empty($_POST['facilities'])) {

        foreach ($_POST['facilities'] as $facilityId) {

            $insertFacility = $db->prepare("
            INSERT INTO service_facilities
            (service_id,facility_id)
            VALUES (?,?)
            ");

            $insertFacility->execute([
                $serviceId,
                $facilityId
            ]);
        }
    }

    /* ===============================
       UPLOAD IMAGES
    ================================ */

    if (!empty($_FILES['gallery_images']['name'][0])) {

        foreach ($_FILES['gallery_images']['tmp_name'] as $key => $tmpName) {

            if (!$tmpName) continue;

            $filename = uniqid() . "_" . basename($_FILES['gallery_images']['name'][$key]);

            $uploadPath = "uploads/services/" . $filename;

            move_uploaded_file(
                $tmpName,
                $_SERVER['DOCUMENT_ROOT'] . "/" . $uploadPath
            );

            $insertImage = $db->prepare("
            INSERT INTO service_images
            (service_id,image_path,sort_order,created_at)
            VALUES (?,?,?,NOW())
            ");

            $insertImage->execute([
                $serviceId,
                $uploadPath,
                $key
            ]);
        }
    }

    header("Location: edit-service.php?id=" . $serviceId);
    exit;
}

/* ===============================
   DELETE IMAGE
================================ */

if (isset($_GET['delete_image'])) {

    $imageId = (int)$_GET['delete_image'];

    $imgStmt = $db->prepare("
    SELECT *
    FROM service_images
    WHERE id=? AND service_id=?
    ");

    $imgStmt->execute([
        $imageId,
        $serviceId
    ]);

    $img = $imgStmt->fetch(PDO::FETCH_ASSOC);

    if ($img) {

        @unlink($_SERVER['DOCUMENT_ROOT'] . "/" . $img['image_path']);

        $db->prepare("
        DELETE FROM service_images
        WHERE id=?
        ")->execute([$imageId]);
    }

    header("Location: edit-service.php?id=" . $serviceId);
    exit;
}

include "../../includes/header.php";
include "../../includes/businessowner-sidebar.php";

?>

<style>
    .gallery-image {
        width: 100%;
        height: 220px;
        object-fit: cover;
        border-radius: 10px;
    }

    .readonly-field {
        background: #f4f6f9 !important;
    }
</style>

<main class="app-main">

    <div class="app-content-header">
        <div class="container-fluid">

            <div class="row">

                <div class="col-sm-6">
                    <h3 class="mb-0">
                        Edit Service
                    </h3>
                </div>

            </div>

        </div>
    </div>

    <div class="app-content">

        <div class="container-fluid">

            <form method="POST" enctype="multipart/form-data">

                <div class="row">

                    <!-- LEFT -->

                    <div class="col-lg-8">

                        <!-- BUSINESS INFO -->

                        <div class="card card-warning card-outline">

                            <div class="card-header">
                                <h3 class="card-title">
                                    Business Information
                                </h3>
                            </div>

                            <div class="card-body">

                                <div class="row">

                                    <div class="col-md-6 mb-3">

                                        <label>
                                            Business Name
                                        </label>

                                        <input type="text" name="business_name" class="form-control"
                                            value="<?= htmlspecialchars($service['business_name']) ?? 'N/A' ?>"
                                            required>

                                    </div>

                                    <div class="col-md-6 mb-3">

                                        <label>
                                            Address
                                        </label>

                                        <input type="text" name="address" class="form-control"
                                            value="<?= htmlspecialchars($service['address']) ?? 'N/A' ?>">

                                    </div>

                                    <div class="col-md-6 mb-3">

                                        <label>
                                            Latitude
                                        </label>

                                        <input type="text" name="latitude" class="form-control"
                                            value="<?= htmlspecialchars($service['latitude']) ?? 'N/A' ?>">

                                    </div>

                                    <div class="col-md-6 mb-3">

                                        <label>
                                            Longitude
                                        </label>

                                        <input type="text" name="longitude" class="form-control"
                                            value="<?= htmlspecialchars($service['longitude']) ?? 'N/A' ?>">

                                    </div>

                                    <div class="col-12">

                                        <label>
                                            Description
                                        </label>

                                        <textarea name="description" class="form-control"
                                            rows="5"><?= htmlspecialchars($service['description'] ?? 'N/A') ?></textarea>

                                    </div>

                                </div>

                            </div>

                        </div>

                        <!-- FACILITIES -->

                        <div class="card card-info card-outline">

                            <div class="card-header">
                                <h3 class="card-title">
                                    Service Facilities
                                </h3>
                            </div>

                            <div class="card-body">

                                <div class="row">

                                    <?php foreach($facilities as $facility): ?>

                                    <div class="col-md-4 mb-2">

                                        <div class="form-check">

                                            <input type="checkbox" class="form-check-input" name="facilities[]"
                                                value="<?= $facility['id'] ?>" id="facility<?= $facility['id'] ?>"
                                                <?=in_array($facility['id'],$selectedFacilities) ? 'checked' : '' ?>
                                            >

                                            <label class="form-check-label" for="facility<?= $facility['id'] ?>">
                                                <?= htmlspecialchars($facility['name']) ?? 'N/A' ?>
                                            </label>

                                        </div>

                                    </div>

                                    <?php endforeach; ?>

                                </div>

                            </div>

                        </div>

                        <!-- GALLERY -->

                        <div class="card card-success card-outline">

                            <div class="card-header">
                                <h3 class="card-title">
                                    Service Images
                                </h3>
                            </div>

                            <div class="card-body">

                                <div class="mb-4">

                                    <input type="file" name="gallery_images[]" class="form-control" multiple>

                                </div>

                                <div class="row">

                                    <?php foreach($images as $img): ?>

                                    <div class="col-md-4 mb-4">

                                        <div class="position-relative">

                                            <img src="/<?= $img['image_path'] ?>" class="gallery-image">

                                            <a href="?id=<?= $serviceId ?>&delete_image=<?= $img['id'] ?>"
                                                class="btn btn-danger btn-sm position-absolute"
                                                style="top:10px;right:10px;" onclick="return confirm('Delete image?')">
                                                Delete
                                            </a>

                                        </div>

                                    </div>

                                    <?php endforeach; ?>

                                </div>

                            </div>

                        </div>

                        <!-- ROOMS -->

                        <div class="card card-primary card-outline">

                            <div class="card-header d-flex justify-content-between align-items-center">

                                <h3 class="card-title">
                                    Rooms / Services
                                </h3>

                                <a href="rooms/add-room.php?service_id=<?= $serviceId ?>"
                                    class="btn btn-primary btn-sm">
                                    Add Service
                                </a>

                            </div>

                            <div class="card-body">

                                <div class="table-responsive">

                                    <table class="table table-bordered">

                                        <thead>

                                            <tr>
                                                <th>Room</th>
                                                <th>Price</th>
                                                <th>Guests</th>
                                                <th>Total Services</th>
                                                <th>Status</th>
                                                <th width="160">Actions</th>
                                            </tr>

                                        </thead>

                                        <tbody>

                                            <?php foreach($rooms as $room): ?>

                                            <tr>

                                                <td>
                                                    <?= htmlspecialchars($room['room_name']) ?? 'N/A' ?>
                                                </td>

                                                <td>
                                                    ₦
                                                    <?= number_format($room['price'],2) ?? 'N/A' ?>
                                                </td>

                                                <td>
                                                    <?= $room['max_guests'] ?? 'N/A' ?>
                                                </td>

                                                <td>
                                                    <?= $room['total_rooms'] ?? 'N/A' ?>
                                                </td>

                                                <td>

                                                    <span
                                                        class="badge <?= $room['status'] ? 'bg-success' : 'bg-danger' ?>">

                                                        <?= $room['status'] ? 'Active' : 'Inactive' ?>

                                                    </span>

                                                </td>

                                                <td>
                                                    
                                                 <div class="btn-group">

    <a
        href="rooms/view-room.php?id=<?= $room['id'] ?>"
        class="btn btn-primary btn-sm"
        title="View Room"
    >
        <i class="fas fa-eye"></i>
    </a>

    <a
        href="rooms/edit-room.php?id=<?= $room['id'] ?>"
        class="btn btn-warning btn-sm"
        title="Edit Room"
    >
        <i class="fas fa-edit"></i>
    </a>

    <a
        href="rooms/delete-room.php?id=<?= $room['id'] ?>&service_id=<?= $serviceId ?>"
        class="btn btn-danger btn-sm"
        title="Delete Room"
        onclick="return confirm('Delete room?')"
    >
        <i class="fas fa-trash"></i>
    </a>

</div>

                                                </td>

                                            </tr>

                                            <?php endforeach; ?>

                                        </tbody>

                                    </table>

                                </div>

                            </div>

                        </div>

                    </div>

                    <!-- RIGHT -->

                    <div class="col-lg-4">

                        <div class="card card-secondary card-outline">

                            <div class="card-header">
                                <h3 class="card-title">
                                    Read Only Information
                                </h3>
                            </div>

                            <div class="card-body">

                                <div class="mb-3">

                                    <label>Category</label>

                                    <input type="text" class="form-control readonly-field" readonly
                                        value="<?= htmlspecialchars($service['category_name']) ?? 'N/A' ?>">

                                </div>

                                <div class="mb-3">

                                    <label>State</label>

                                    <input type="text" class="form-control readonly-field" readonly
                                        value="<?= htmlspecialchars($service['state_name']) ?? 'N/A'  ?>">

                                </div>

                                <div class="mb-3">

                                    <label>LGA</label>

                                    <input type="text" class="form-control readonly-field" readonly
                                        value="<?= htmlspecialchars($service['lga_name']) ?>">

                                </div>

                                <div class="mb-3">

                                    <label>Registration Fee</label>

                                    <input type="text" class="form-control readonly-field" readonly
                                        value="₦<?= number_format($service['registration_fee'],2) ?? 'N/A' ?>">

                                </div>

                                <div class="mb-3">

                                    <label>Views</label>

                                    <input type="text" class="form-control readonly-field" readonly value="0">

                                </div>

                                <div class="mb-3">

                                    <label>Bookings</label>

                                    <input type="text" class="form-control readonly-field" readonly value="0">

                                </div>

                                <div class="mb-3">

                                    <label>Revenue</label>

                                    <input type="text" class="form-control readonly-field" readonly value="₦0">

                                </div>

                                <div class="mb-3">

                                    <label>Rating</label>

                                    <input type="text" class="form-control readonly-field" readonly
                                        value="<?= $service['rating'] ?? 'N/A' ?> ★">

                                </div>

                                <div class="mb-3">

                                    <label>Status</label>

                                    <input type="text" class="form-control readonly-field" readonly
                                        value="<?= ucfirst($service['status']) ?? 'N/A' ?>">

                                </div>

                                <div class="mb-3">

                                    <label>Public</label>

                                    <input type="text" class="form-control readonly-field" readonly
                                        value="<?= $service['is_public'] ? 'Public' : 'Private' ?>" ?? 'N/A'>

                                </div>

                                <div class="mb-3">

                                    <label>Payment Status</label>

                                    <input type="text" class="form-control readonly-field" readonly
                                        value="<?= ucfirst($service['payment_status']) ?? 'N/A' ?>">

                                </div>

                                <div class="mb-3">

                                    <label>Created</label>

                                    <input type="text" class="form-control readonly-field" readonly
                                        value="<?= $service['created_at'] ?? 'N/A' ?>">

                                </div>

                                <div class="mb-3">

                                    <label>Updated</label>

                                    <input type="text" class="form-control readonly-field" readonly
                                        value="<?= $service['updated_at'] ?? 'N/A' ?>">

                                </div>

                                <div class="mb-3">

                                    <label>Invoice Number</label>

                                    <input type="text" class="form-control readonly-field" readonly
                                        value="<?= $service['invoice_number'] ?? 'N/A' ?>">

                                </div>

                                <button type="submit" name="update_service" class="btn btn-warning btn-block">

                                    Save Changes

                                </button>

                            </div>

                        </div>

                    </div>

                </div>

            </form>

        </div>

    </div>

</main>

<?php include "../../includes/footer.php"; ?>