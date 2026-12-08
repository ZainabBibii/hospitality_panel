<?php

$page_title = "View Service";

require_once "../../config/auth.php";
requireRole(ROLE_OWNER);

require_once "../../config/db.php";

$ownerId = $_SESSION['user_id'];

$serviceId = (int)($_GET['id'] ?? 0);

if (!$serviceId) {
    die("Invalid Service");
}

/* =========================================
   GET SERVICE DETAILS
========================================= */

$stmt = $db->prepare("
SELECT 

    s.*,
    c.name AS category_name,
    st.name AS state_name,
    l.name AS lga_name,

    COALESCE(v.total_views,0) AS total_views,
    COALESCE(b.total_bookings,0) AS total_bookings,
    COALESCE(b.total_revenue,0) AS total_revenue

FROM services s

LEFT JOIN service_categories c
ON c.id = s.category_id

LEFT JOIN states st
ON st.id = s.state_id

LEFT JOIN lgas l
ON l.id = s.lga_id

LEFT JOIN (
    SELECT 
        service_id,
        COUNT(*) total_views
    FROM service_views
    GROUP BY service_id
) v ON v.service_id = s.id

LEFT JOIN (
    SELECT
        service_id,
        COUNT(*) total_bookings,
        SUM(
            CASE 
                WHEN payment_status='paid'
                THEN total_amount
                ELSE 0
            END
        ) total_revenue
    FROM bookings
    GROUP BY service_id
) b ON b.service_id = s.id

WHERE s.id=? 
AND s.owner_id=?
");

$stmt->execute([
    $serviceId,
    $ownerId
]);

$service = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$service) {
    die("Service not found");
}

/* =========================================
   SERVICE IMAGES
========================================= */

$imageStmt = $db->prepare("
SELECT *
FROM service_images
WHERE service_id=?
ORDER BY sort_order ASC
");

$imageStmt->execute([$serviceId]);

$images = $imageStmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================================
   SERVICE FACILITIES
========================================= */

$facilityStmt = $db->prepare("
SELECT 
    f.*
FROM service_facilities sf

JOIN facilities f
ON f.id = sf.facility_id

WHERE sf.service_id=?
AND f.status=1

ORDER BY f.name ASC
");

$facilityStmt->execute([$serviceId]);

$facilities = $facilityStmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================================
   ROOMS
========================================= */

$roomStmt = $db->prepare("
SELECT *
FROM service_room_categories
WHERE service_id=?
ORDER BY id DESC
");

$roomStmt->execute([$serviceId]);

$rooms = $roomStmt->fetchAll(PDO::FETCH_ASSOC);

include "../../includes/header.php";
include "../../includes/businessowner-sidebar.php";

?>

<style>

body{
    background:#f4f6f9;
}

/* =========================================
   HERO
========================================= */

.hero-section{
    position:relative;
    border-radius:20px;
    overflow:hidden;
    height:360px;
    margin-bottom:25px;
    box-shadow:0 10px 35px rgba(0,0,0,0.12);
}

.hero-section img{
    width:100%;
    height:100%;
    object-fit:cover;
}

.hero-overlay{
    position:absolute;
    inset:0;
    background:linear-gradient(
        to top,
        rgba(0,0,0,0.85),
        rgba(0,0,0,0.25)
    );
}

.hero-content{
    position:absolute;
    left:40px;
    right:40px;
    bottom:40px;
    color:#fff;
}

.hero-title{
    font-size:42px;
    font-weight:700;
    margin-bottom:10px;
}

.hero-location{
    font-size:16px;
    opacity:0.9;
}

/* =========================================
   STAT CARDS
========================================= */

.stat-card{
    border:none;
    border-radius:18px;
    overflow:hidden;
    box-shadow:0 5px 20px rgba(0,0,0,0.06);
    transition:0.3s;
}

.stat-card:hover{
    transform:translateY(-4px);
}

.stat-icon{
    width:65px;
    height:65px;
    border-radius:15px;
    display:flex;
    align-items:center;
    justify-content:center;
    color:#fff;
    font-size:24px;
}

.bg-blue{
    background:linear-gradient(135deg,#2563eb,#1d4ed8);
}

.bg-green{
    background:linear-gradient(135deg,#10b981,#059669);
}

.bg-orange{
    background:linear-gradient(135deg,#f59e0b,#d97706);
}

.bg-purple{
    background:linear-gradient(135deg,#8b5cf6,#7c3aed);
}

.stat-value{
    font-size:28px;
    font-weight:700;
    line-height:1;
}

.stat-label{
    color:#6b7280;
    margin-top:5px;
}

/* =========================================
   CARDS
========================================= */

.custom-card{
    border:none;
    border-radius:20px;
    overflow:hidden;
    margin-bottom:25px;
    box-shadow:0 5px 25px rgba(0,0,0,0.05);
}

.custom-card .card-header{
    background:#fff;
    border-bottom:1px solid #eef2f7;
    padding:18px 25px;
}

.custom-card .card-body{
    padding:25px;
}

/* =========================================
   INFO BOX
========================================= */

.info-box-custom{
    background:#f9fafb;
    border:1px solid #e5e7eb;
    border-radius:14px;
    padding:18px;
    height:100%;
}

.info-label{
    display:block;
    font-size:13px;
    font-weight:700;
    text-transform:uppercase;
    color:#6b7280;
    margin-bottom:8px;
}

.info-value{
    font-size:15px;
    font-weight:600;
    color:#111827;
    word-break:break-word;
}

/* =========================================
   FACILITY
========================================= */

.facility-badge{
    display:inline-flex;
    align-items:center;
    gap:8px;
    background:#f8fafc;
    border:1px solid #e5e7eb;
    padding:12px 18px;
    border-radius:50px;
    margin:6px;
    font-weight:600;
    transition:0.3s;
}

.facility-badge:hover{
    background:#111827;
    color:#fff;
}

/* =========================================
   GALLERY
========================================= */

.gallery-item{
    border-radius:16px;
    overflow:hidden;
    position:relative;
}

.gallery-item img{
    width:100%;
    height:240px;
    object-fit:cover;
    transition:0.4s;
}

.gallery-item:hover img{
    transform:scale(1.08);
}

/* =========================================
   ROOM CARD
========================================= */

.room-card{
    border:none;
    border-radius:20px;
    overflow:hidden;
    box-shadow:0 5px 25px rgba(0,0,0,0.05);
    transition:0.3s;
}

.room-card:hover{
    transform:translateY(-5px);
}

.room-card img{
    width:100%;
    height:240px;
    object-fit:cover;
}

.room-price{
    font-size:26px;
    font-weight:700;
    color:#10b981;
}

.room-meta{
    display:flex;
    justify-content:space-between;
    margin-top:15px;
    color:#6b7280;
    font-size:14px;
}

.empty-state{
    padding:60px 20px;
    text-align:center;
    border:2px dashed #d1d5db;
    border-radius:16px;
    background:#f9fafb;
}

.empty-state i{
    font-size:50px;
    color:#9ca3af;
    margin-bottom:15px;
}

.status-badge{
    padding:8px 14px;
    border-radius:50px;
    font-size:13px;
    font-weight:700;
}

</style>

<main class="app-main">

<div class="app-content-header">

<div class="container-fluid">

<div class="d-flex justify-content-between align-items-center flex-wrap gap-3">

<div>

<h3 class="fw-bold mb-1">
<?= htmlspecialchars($service['business_name']) ?>
</h3>

<p class="text-muted mb-0">
Complete service overview and management
</p>

</div>

<div>

<a
href="my-services.php"
class="btn btn-secondary"
>
<i class="fas fa-arrow-left me-2"></i>
Back
</a>

<a
href="edit-service.php?id=<?= $service['id'] ?>"
class="btn btn-warning"
>
<i class="fas fa-edit me-2"></i>
Edit Service
</a>

</div>

</div>

</div>

</div>

<div class="app-content">

<div class="container-fluid">

<!-- =========================================
     HERO
========================================= -->

<div class="hero-section">

<?php if(!empty($images[0]['image_path'])): ?>

<img src="<?= $images[0]['image_path'] ?>">

<?php else: ?>

<img src="https://placehold.co/1400x500?text=Service+Banner">

<?php endif; ?>

<div class="hero-overlay"></div>

<div class="hero-content">

<div class="d-flex justify-content-between align-items-end flex-wrap gap-3">

<div>

<h1 class="hero-title">
<?= htmlspecialchars($service['business_name']) ?>
</h1>

<div class="hero-location">

<i class="fas fa-map-marker-alt me-2"></i>

<?= htmlspecialchars($service['state_name']) ?>

•
<?= htmlspecialchars($service['lga_name']) ?>

•
<?= htmlspecialchars($service['category_name']) ?>

</div>

</div>

<div>

<?php

$statusClass = 'bg-warning';

if($service['status'] == 'approved'){
    $statusClass = 'bg-success';
}

if($service['status'] == 'rejected'){
    $statusClass = 'bg-danger';
}

?>

<span class="badge <?= $statusClass ?> status-badge">

<?= ucfirst($service['status']) ?>

</span>

</div>

</div>

</div>

</div>

<!-- =========================================
     STATS
========================================= -->

<div class="row mb-4">

<div class="col-lg-3 col-md-6 mb-3">

<div class="card stat-card">

<div class="card-body d-flex align-items-center gap-3">

<div class="stat-icon bg-blue">
<i class="fas fa-eye"></i>
</div>

<div>

<div class="stat-value">
<?= number_format($service['total_views']) ?>
</div>

<div class="stat-label">
Views
</div>

</div>

</div>

</div>

</div>

<div class="col-lg-3 col-md-6 mb-3">

<div class="card stat-card">

<div class="card-body d-flex align-items-center gap-3">

<div class="stat-icon bg-purple">
<i class="fas fa-calendar-check"></i>
</div>

<div>

<div class="stat-value">
<?= number_format($service['total_bookings']) ?>
</div>

<div class="stat-label">
Bookings
</div>

</div>

</div>

</div>

</div>

<div class="col-lg-3 col-md-6 mb-3">

<div class="card stat-card">

<div class="card-body d-flex align-items-center gap-3">

<div class="stat-icon bg-green">
<i class="fas fa-money-bill-wave"></i>
</div>

<div>

<div class="stat-value">
₦<?= number_format($service['total_revenue']) ?>
</div>

<div class="stat-label">
Revenue
</div>

</div>

</div>

</div>

</div>

<div class="col-lg-3 col-md-6 mb-3">

<div class="card stat-card">

<div class="card-body d-flex align-items-center gap-3">

<div class="stat-icon bg-orange">
<i class="fas fa-star"></i>
</div>

<div>

<div class="stat-value">
<?= $service['rating'] ?> ★
</div>

<div class="stat-label">
Rating
</div>

</div>

</div>

</div>

</div>

</div>

<!-- =========================================
     SERVICE DETAILS
========================================= -->

<div class="card custom-card">

<div class="card-header">

<h5 class="mb-0 fw-bold">
<i class="fas fa-building me-2 text-primary"></i>
Service Information
</h5>

</div>

<div class="card-body">

<div class="row g-4">

<div class="col-md-6">

<div class="info-box-custom">

<span class="info-label">
Business Name
</span>

<div class="info-value">
<?= htmlspecialchars($service['business_name'] ?? 'N/A') ?>
</div>

</div>

</div>

<div class="col-md-3">

<div class="info-box-custom">

<span class="info-label">
Category
</span>

<div class="info-value">
<?= htmlspecialchars($service['category_name'] ?? 'N/A') ?>
</div>

</div>

</div>

<div class="col-md-3">

<div class="info-box-custom">

<span class="info-label">
Registration Fee
</span>

<div class="info-value">
₦<?= number_format($service['registration_fee'],2) ?>
</div>

</div>

</div>

<div class="col-md-3">

<div class="info-box-custom">

<span class="info-label">
State
</span>

<div class="info-value">
<?= htmlspecialchars($service['state_name'] ?? 'N/A') ?>
</div>

</div>

</div>

<div class="col-md-3">

<div class="info-box-custom">

<span class="info-label">
LGA
</span>

<div class="info-value">
<?= htmlspecialchars($service['lga_name'] ?? 'N/A') ?>
</div>

</div>

</div>

<div class="col-md-3">

<div class="info-box-custom">

<span class="info-label">
Payment Status
</span>

<div class="info-value">
<?= ucfirst($service['payment_status']) ?>
</div>

</div>

</div>

<div class="col-md-3">

<div class="info-box-custom">

<span class="info-label">
Visibility
</span>

<div class="info-value">
<?= $service['is_public'] ? 'Public' : 'Private' ?>
</div>

</div>

</div>

<div class="col-md-12">

<div class="info-box-custom">

<span class="info-label">
Address
</span>

<div class="info-value">
<?= htmlspecialchars($service['address'] ?? 'N/A') ?>
</div>

</div>

</div>

<div class="col-md-12">

<div class="info-box-custom">

<span class="info-label">
Description
</span>

<div class="info-value">

<?= nl2br(htmlspecialchars($service['description'] ?? 'No description available')) ?>

</div>

</div>

</div>

</div>

</div>

</div>

<!-- =========================================
     FACILITIES
========================================= -->

<div class="card custom-card">

<div class="card-header">

<h5 class="mb-0 fw-bold">
<i class="fas fa-check-circle me-2 text-success"></i>
Facilities
</h5>

</div>

<div class="card-body">

<?php if($facilities): ?>

<?php foreach($facilities as $facility): ?>

<div class="facility-badge">

<i class="fas fa-check text-success"></i>

<?= htmlspecialchars($facility['name']) ?>

</div>

<?php endforeach; ?>

<?php else: ?>

<div class="empty-state">

<i class="fas fa-list"></i>

<h5>No Facilities Added</h5>

<p class="text-muted">
No facilities available for this service.
</p>

</div>

<?php endif; ?>

</div>

</div>

<!-- =========================================
     GALLERY
========================================= -->

<div class="card custom-card">

<div class="card-header">

<h5 class="mb-0 fw-bold">
<i class="fas fa-images me-2 text-warning"></i>
Service Gallery
</h5>

</div>

<div class="card-body">

<div class="row">

<?php if($images): ?>

<?php foreach($images as $img): ?>

<div class="col-lg-3 col-md-4 col-sm-6 mb-4">

<div class="gallery-item">

<a
href="<?= $img['image_path'] ?>"
target="_blank"
>

<img
src="<?= $img['image_path'] ?>"
class="img-fluid"
>

</a>

</div>

</div>

<?php endforeach; ?>

<?php else: ?>

<div class="col-12">

<div class="empty-state">

<i class="fas fa-image"></i>

<h5>No Images Uploaded</h5>

<p class="text-muted">
No service images available.
</p>

</div>

</div>

<?php endif; ?>

</div>

</div>

</div>

<!-- =========================================
     ROOMS
========================================= -->

<div class="card custom-card">

<div class="card-header">

<div class="d-flex justify-content-between align-items-center">

<h5 class="mb-0 fw-bold">
<i class="fas fa-bed me-2 text-primary"></i>
Rooms / Services
</h5>

<a
href="rooms/add-room.php?service_id=<?= $service['id'] ?>"
class="btn btn-success"
>

<i class="fas fa-plus me-2"></i>
Add Service

</a>

</div>

</div>

<div class="card-body">

<div class="row">

<?php if($rooms): ?>

<?php foreach($rooms as $room): ?>

<?php

$roomImageStmt = $db->prepare("
SELECT image_path
FROM room_images
WHERE room_id=?
LIMIT 1
");

$roomImageStmt->execute([$room['id']]);

$roomImage = $roomImageStmt->fetchColumn();

?>

<div class="col-lg-4 col-md-6 mb-4">

<div class="card room-card h-100">

<?php if($roomImage): ?>

<img src="/<?= $roomImage ?>">

<?php else: ?>

<img src="https://placehold.co/600x400?text=Room+Image">

<?php endif; ?>

<div class="card-body">

<h4 class="fw-bold mb-3">

<?= htmlspecialchars($room['room_name']) ?>

</h4>

<div class="room-price mb-3">

₦<?= number_format($room['price'],2) ?>

</div>

<div class="room-meta">

<div>

<i class="fas fa-users me-1"></i>

<?= $room['max_guests'] ?> Guests

</div>

<div>

<i class="fas fa-door-open me-1"></i>

<?= $room['total_rooms'] ?> Offerings

</div>

</div>

<div class="mt-3">

<?php if($room['status']): ?>

<span class="badge bg-success">
Active
</span>

<?php else: ?>

<span class="badge bg-danger">
Inactive
</span>

<?php endif; ?>

</div>

</div>

<div class="card-footer bg-white border-0 pt-0 pb-4 px-4">

<div class="d-grid gap-2">

<a
href="rooms/edit-room.php?id=<?= $room['id'] ?>"
class="btn btn-warning"
>

<i class="fas fa-edit me-2"></i>
Edit Service

</a>

<a
href="rooms/delete-room.php?id=<?= $room['id'] ?>&service_id=<?= $service['id'] ?>"
class="btn btn-outline-danger"
onclick="return confirm('Delete this room?')"
>

<i class="fas fa-trash me-2"></i>
Delete Service

</a>

</div>

</div>

</div>

</div>

<?php endforeach; ?>

<?php else: ?>

<div class="col-12">

<div class="empty-state">

<i class="fas fa-bed"></i>

<h4>No Services Added Yet</h4>

<p class="text-muted mb-4">
Start adding rooms/services for this business.
</p>

<a
href="rooms/add-room.php?service_id=<?= $service['id'] ?>"
class="btn btn-success"
>

<i class="fas fa-plus me-2"></i>
Add First Service

</a>

</div>

</div>

<?php endif; ?>

</div>

</div>

</div>

</div>

</div>

</main>

<?php include "../../includes/footer.php"; ?>