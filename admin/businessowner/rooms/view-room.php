<?php

$page_title = "View Room";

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

$facilityStmt = $db->prepare("
    SELECT f.name
    FROM room_facilities rf
    JOIN facilities f
        ON f.id = rf.facility_id
    WHERE rf.room_id = ?
");

$facilityStmt->execute([$roomId]);

$facilities = $facilityStmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================================
   GET IMAGES
========================================= */

$imageStmt = $db->prepare("
    SELECT *
    FROM room_images
    WHERE room_id = ?
    ORDER BY id DESC
");

$imageStmt->execute([$roomId]);

$images = $imageStmt->fetchAll(PDO::FETCH_ASSOC);

include "../../../includes/header.php";
include "../../../includes/businessowner-sidebar.php";

?>

<style>
    .badge-success {
        color: green;
    }
    
    .badge-danger{
        color: red;
    }
</style>

<main class="app-main">

    <!-- HEADER -->

    <div class="app-content-header">
        <div class="container-fluid">

            <div class="d-flex justify-content-between align-items-center flex-wrap">

                <div>

                    <h2 class="mb-1">
                        <?= htmlspecialchars($room['room_name']) ?>
                    </h2>

                    <p class="text-muted mb-0">
                        <?= htmlspecialchars($room['business_name']) ?>
                    </p>

                </div>

                <div>

                    <a
                        href="edit-room.php?id=<?= $roomId ?>"
                        class="btn btn-warning mr-2"
                    >
                        <i class="fas fa-edit mr-1"></i>
                        Edit Service
                    </a>

                    <a
                        href="../edit-service.php?id=<?= $room['service_id'] ?>"
                        class="btn btn-light border"
                    >
                        Back
                    </a>

                </div>

            </div>

        </div>
    </div>

    <!-- CONTENT -->

    <div class="app-content">
        <div class="container-fluid">

            <!-- IMAGE GALLERY -->

            <div class="card shadow-sm border-0 mb-4">

                <div class="card-body p-0">

                    <?php if (!empty($images)): ?>

                        <!-- MAIN IMAGE -->

                        <div class="position-relative">

                            <img
                                id="mainPreviewImage"
                                src="/<?= htmlspecialchars($images[0]['image_path']) ?>"
                                class="w-100"
                                style="
                                    height:500px;
                                    object-fit:cover;
                                    border-radius:8px 8px 0 0;
                                "
                            >

                            <span
                                class="
                                    badge
                                    badge-<?= $room['status'] ? 'success' : 'danger' ?>
                                    position-absolute
                                "
                                style="
                                    top:20px;
                                    right:20px;
                                    font-size:14px;
                                    padding:10px 15px;
                                "
                            >

                                <?= $room['status'] ? 'Active' : 'Inactive' ?>

                            </span>

                        </div>

                        <!-- THUMBNAILS -->

                        <div class="p-3 bg-white">

                            <div class="row">

                                <?php foreach ($images as $img): ?>

                                    <div class="col-lg-2 col-md-3 col-4 mb-3">

                                        <img
                                            src="/<?= htmlspecialchars($img['image_path']) ?>"
                                            class="
                                                w-100
                                                border
                                                rounded
                                                shadow-sm
                                            "
                                            style="
                                                height:100px;
                                                object-fit:cover;
                                                cursor:pointer;
                                            "
                                            onclick="
                                                document.getElementById('mainPreviewImage').src =
                                                this.src
                                            "
                                        >

                                    </div>

                                <?php endforeach; ?>

                            </div>

                        </div>

                    <?php else: ?>

                        <div class="text-center py-5">

                            <i class="fas fa-image fa-4x text-muted mb-4"></i>

                            <h4>
                                No Images Uploaded
                            </h4>

                        </div>

                    <?php endif; ?>

                </div>

            </div>

            <!-- ROOM DETAILS -->

            <div class="row">

                <!-- LEFT -->

                <div class="col-lg-8">

                    <div class="card shadow-sm border-0 mb-4">

                        <div class="card-header bg-primary">

                            <h3 class="card-title text-white mb-0">
                                Service Details
                            </h3>

                        </div>

                        <div class="card-body">

                            <div class="row">

                                <div class="col-md-6 mb-4">

                                    <h6 class="text-muted mb-2">
                                        Price
                                    </h6>

                                    <h4 class="font-weight-bold text-primary">
                                        $<?= number_format($room['price'], 2) ?>
                                    </h4>

                                </div>

                                <div class="col-md-6 mb-4">

                                    <h6 class="text-muted mb-2">
                                        Max Guests
                                    </h6>

                                    <h4 class="font-weight-bold">
                                        <?= (int) $room['max_guests'] ?>
                                    </h4>

                                </div>

                                <div class="col-md-6 mb-4">

                                    <h6 class="text-muted mb-2">
                                        Total Services
                                    </h6>

                                    <h4 class="font-weight-bold">
                                        <?= (int) $room['total_rooms'] ?>
                                    </h4>

                                </div>

                                <div class="col-md-6 mb-4">

                                    <h6 class="text-muted mb-2">
                                        Status
                                    </h6>

                                    <h4>

                                        <span class="
                                            badge
                                            badge-<?= $room['status'] ? 'success' : 'danger' ?>
                                            px-3
                                            py-2
                                        ">

                                            <?= $room['status']
                                                ? 'Active'
                                                : 'Inactive'
                                            ?>

                                        </span>

                                    </h4>

                                </div>

                                <div class="col-12">

                                    <h6 class="text-muted mb-3">
                                        Description
                                    </h6>

                                    <p class="mb-0 text-secondary">

                                        <?= nl2br(htmlspecialchars($room['description'])) ?>

                                    </p>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

                <!-- RIGHT -->

                <div class="col-lg-4">

                    <div class="card shadow-sm border-0">

                        <div class="card-header bg-info">

                            <h3 class="card-title text-white mb-0">
                                Facilities
                            </h3>

                        </div>

                        <div class="card-body">

                            <?php if ($facilities): ?>

                                <?php foreach ($facilities as $facility): ?>

                                    <div class="
                                        d-flex
                                        align-items-center
                                        border-bottom
                                        py-3
                                    ">

                                        <div class="mr-3">

                                            <i class="
                                                fas
                                                fa-check-circle
                                                text-success
                                            "></i>

                                        </div>

                                        <div>

                                            <?= htmlspecialchars($facility['name']) ?>

                                        </div>

                                    </div>

                                <?php endforeach; ?>

                            <?php else: ?>

                                <div class="text-muted">
                                    No facilities added.
                                </div>

                            <?php endif; ?>

                        </div>

                    </div>

                </div>

            </div>

        </div>
    </div>

</main>

<?php include "../../../includes/footer.php"; ?>