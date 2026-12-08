<?php
$page_title = "My Profile";
require_once "../../config/auth.php";
requireRole(ROLE_OWNER);
require_once "../../config/db.php";

$ownerId = $_SESSION['user_id'];

/* =====================================================
   HANDLE PROFILE UPDATE (SINGLE FILE HANDLER)
===================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Basic update
    $stmt = $db->prepare("
        UPDATE users
        SET full_name=?, email=?, phone=?, username=?,
            state_id=?, lga_id=?, updated_at=NOW()
        WHERE id=? AND role=4
    ");

    $stmt->execute([
        $_POST['full_name'],
        $_POST['email'],
        $_POST['phone'],
        $_POST['username'],
        $_POST['state_id'],
        $_POST['lga_id'],
        $ownerId
    ]);

    /* ===== PROFILE IMAGE UPLOAD ===== */
    if (!empty($_FILES['profile_image']['name'])) {

        $folder = "../../uploads/profile/";
        if (!is_dir($folder))
            mkdir($folder, 0777, true);

        $filename = "profile_" . time() . "_" . basename($_FILES['profile_image']['name']);
        $path = $folder . $filename;

        if (move_uploaded_file($_FILES['profile_image']['tmp_name'], $path)) {
            $db->prepare("UPDATE users SET profile_image=? WHERE id=?")
                ->execute(["/uploads/profile/" . $filename, $ownerId]);
        }
    }

    /* ===== COMPANY LOGO UPDATE (PRIMARY SERVICE) ===== */
    if (!empty($_FILES['company_logo']['name'])) {

        $folder = "../../uploads/logos/";
        if (!is_dir($folder))
            mkdir($folder, 0777, true);

        $filename = "logo_" . time() . "_" . basename($_FILES['company_logo']['name']);
        $path = $folder . $filename;

        if (move_uploaded_file($_FILES['company_logo']['tmp_name'], $path)) {

            $db->prepare("
                UPDATE services
                SET company_logo=?
                WHERE owner_id=?
                ORDER BY created_at ASC
                LIMIT 1
            ")->execute(["/uploads/logos/" . $filename, $ownerId]);
        }
    }

    /* ===== PASSWORD CHANGE ===== */
    if (!empty($_POST['new_password'])) {
        $hash = password_hash($_POST['new_password'], PASSWORD_BCRYPT);
        $db->prepare("UPDATE users SET password=? WHERE id=?")
            ->execute([$hash, $ownerId]);
    }

    header("Location: profile.php?success=1");
    exit;
}

/* =====================================================
   FETCH DATA
===================================================== */

$stmt = $db->prepare("
    SELECT u.*, st.name AS state_name, l.name AS lga_name
    FROM users u
    LEFT JOIN states st ON st.id = u.state_id
    LEFT JOIN lgas l ON l.id = u.lga_id
    WHERE u.id = ?
");
$stmt->execute([$ownerId]);
$owner = $stmt->fetch(PDO::FETCH_ASSOC);

$stats = $db->prepare("
    SELECT COUNT(*) total_services,
           SUM(status='approved') approved_services,
           SUM(status='pending') pending_services,
           ROUND(AVG(rating),2) avg_rating
    FROM services
    WHERE owner_id=?
");
$stats->execute([$ownerId]);
$stats = $stats->fetch(PDO::FETCH_ASSOC);

$primary = $db->prepare("
    SELECT company_logo, business_name
    FROM services
    WHERE owner_id=?
    ORDER BY created_at ASC
    LIMIT 1
");
$primary->execute([$ownerId]);
$primary = $primary->fetch(PDO::FETCH_ASSOC);

include "../../includes/header.php";
include "../../includes/businessowner-sidebar.php";
?>
<style>
    .table-wrapper {
        background: white;
        border-radius: 12px;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        padding: 20px;
    }

    .action-btn {
        border: none;
        background: none;
        font-size: 1.2rem;
        cursor: pointer;
    }

    .action-btn.text-danger:hover {
        color: #a71d2a;
    }

    .action-btn.text-primary:hover {
        color: #0b5ed7;
    }

    .stats-card {
        text-align: center;
        padding: 20px;
        border-radius: 12px;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
        margin-bottom: 20px;
        background: white;
    }

    .stats-card .stats-icon {
        font-size: 2.5rem;
        margin-bottom: 15px;
        opacity: 0.8;
    }

    .stats-card .stats-value {
        font-size: 2rem;
        font-weight: 700;
        margin-bottom: 5px;
    }

    .stats-card .stats-label {
        color: #6c757d;
        font-size: 0.9rem;
    }

    .company-logo {
        width: 50px;
        height: 50px;
        border-radius: 8px;
        object-fit: cover;
        border: 2px solid #dee2e6;
    }

    .pagination-container {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-top: 20px;
    }

    .page-info {
        color: #6c757d;
        font-size: 0.9rem;
    }

    .business-info {
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .business-details {
        line-height: 1.4;
    }
</style>
<main class="app-main">
<!--begin::App Content Header-->
<div class="app-content-header">
    <div class="container-fluid">

        <div class="row">

            <div class="col-sm-6">
                <h3 class="mb-0">My Business Profile</h3>
                <p class="mb-0 opacity-75">
                    Manage and monitor your business performance
                </p>
            </div>

            <div class="col-sm-6 text-sm-end">
                <!-- Optional actions like Edit Profile / Export can go here -->
            </div>

        </div>

    </div>
</div>
<!--end::App Content Header-->

    <?php if (isset($_GET['success'])): ?>
        <div class="alert alert-success">Profile updated successfully.</div>
    <?php endif; ?>

    <div class="app-content">
    <!-- Stats Cards -->
    <div class="row mb-4">

        <div class="col-md-3">
            <div class="stats-card">
                <div class="stats-icon text-primary">
                    <i class="bi bi-collection"></i>
                </div>
                <h4><?= $stats['total_services'] ?? 0 ?></h4>
                <small>Total Services</small>
            </div>
        </div>

        <div class="col-md-3">
            <div class="stats-card">
                <div class="stats-icon text-success">
                    <i class="bi bi-check-circle"></i>
                </div>
                <h4><?= $stats['approved_services'] ?? 0 ?></h4>
                <small>Approved</small>
            </div>
        </div>

        <div class="col-md-3">
            <div class="stats-card">
                <div class="stats-icon text-warning">
                    <i class="bi bi-clock"></i>
                </div>
                <h4><?= $stats['pending_services'] ?? 0 ?></h4>
                <small>Pending</small>
            </div>
        </div>

        <div class="col-md-3">
            <div class="stats-card">
                <div class="stats-icon text-info">
                    <i class="bi bi-star-fill"></i>
                </div>
                <h4><?= $stats['avg_rating'] ?? 0 ?> ★</h4>
                <small>Average Rating</small>
            </div>
        </div>

    </div>

    <div class="row">

        <!-- LEFT CARD -->
        <div class="col-md-4">
            <div class="card shadow-sm border-0">
                <div class="card-body text-center">

                    <img id="profilePreview" src="<?= $owner['profile_image'] ?? '/uploads/default.png' ?>"
                        class="rounded-circle shadow mb-3 m-auto" style="width:140px;height:140px;object-fit:cover;">

                    <h5><?= htmlspecialchars($owner['full_name']) ?></h5>
                    <p class="text-muted">@<?= $owner['username'] ?></p>

                    <hr>

                    <?php if ($primary): ?>
                        <img id="logoPreview" src="<?= $primary['company_logo'] ?>" class="img-fluid mb-2"
                            style="max-height:90px;">
                        <div class="fw-bold"><?= $primary['business_name'] ?></div>
                    <?php endif; ?>

                    <hr>

                    <div class="text-start small text-muted">
                        <div><strong>Email:</strong> <?= $owner['email'] ?></div>
                        <div><strong>Phone:</strong> <?= $owner['phone'] ?></div>
                        <div><strong>Location:</strong> <?= $owner['state_name'] ?> - <?= $owner['lga_name'] ?></div>
                        <div><strong>Member Since:</strong> <?= date('M Y', strtotime($owner['created_at'])) ?></div>
                    </div>

                </div>
            </div>
        </div>


        <!-- RIGHT FORM -->
        <div class="col-md-8">
            <div class="card shadow-sm border-0">
                <div class="card-header fw-bold">Update Profile</div>
                <div class="card-body">

                    <form method="POST" enctype="multipart/form-data">

                        <div class="row g-3">

                            <div class="col-md-6">
                                <label>Full Name</label>
                                <input type="text" name="full_name" class="form-control"
                                    value="<?= htmlspecialchars($owner['full_name']) ?>" required>
                            </div>

                            <div class="col-md-6">
                                <label>Email</label>
                                <input type="email" name="email" class="form-control"
                                    value="<?= htmlspecialchars($owner['email']) ?>" required>
                            </div>

                            <div class="col-md-6">
                                <label>Phone</label>
                                <input type="text" name="phone" class="form-control"
                                    value="<?= htmlspecialchars($owner['phone']) ?>">
                            </div>

                            <div class="col-md-6">
                                <label>Username</label>
                                <input type="text" name="username" class="form-control"
                                    value="<?= htmlspecialchars($owner['username']) ?>">
                            </div>

                            <div class="col-md-6">
                                <label>Profile Photo</label>
                                <input type="file" name="profile_image" id="profileInput" class="form-control">
                            </div>

                            <div class="col-md-6">
                                <label>Company Logo</label>
                                <input type="file" name="company_logo" id="logoInput" class="form-control">
                            </div>

                            <hr class="mt-4">

                            <div class="col-12">
                                <label>New Password (Optional)</label>
                                <input type="password" name="new_password" class="form-control"
                                    placeholder="Leave empty to keep current password">
                            </div>

                            <div class="col-12 mt-3">
                                <button class="btn btn-primary px-4">
                                    Save Changes
                                </button>
                            </div>

                        </div>

                    </form>
                </div>
            </div>
        </div>

    </div>
    </div>
</main>

<script>
    /* ===== LIVE IMAGE PREVIEW ===== */

    document.getElementById('profileInput').addEventListener('change', function (e) {
        const reader = new FileReader();
        reader.onload = function () {
            document.getElementById('profilePreview').src = reader.result;
        }
        reader.readAsDataURL(e.target.files[0]);
    });

    document.getElementById('logoInput').addEventListener('change', function (e) {
        const reader = new FileReader();
        reader.onload = function () {
            document.getElementById('logoPreview').src = reader.result;
        }
        reader.readAsDataURL(e.target.files[0]);
    });
</script>

<?php include "../../includes/footer.php"; ?>