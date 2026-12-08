<?php
$page_title = "Account Settings";

require_once "../../config/auth.php";
requireRole(ROLE_STATEADMIN);

require_once "../../config/db.php";

/* =========================
   GET USER
========================= */
$userId = $_SESSION['user_id'] ?? null;

$stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) die("User not found");

/* =========================
   HANDLE SUBMIT
========================= */
/* =========================
   HANDLE SUBMIT
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // SAFE CHECK
    if (!empty($_POST['user'])) {

        // CHECK USERNAME UNIQUE (FIXED POSITION)
        $stmt = $db->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
        $stmt->execute([$_POST['user']['username'], $userId]);

        if ($stmt->fetch()) {
$_SESSION['error'] = "Username already taken";
header("Location: account-settings.php");
exit;
        }

        // UPDATE USER
        $db->prepare("UPDATE users SET full_name=?, email=?, phone=?, username=? WHERE id=?")
            ->execute([
                $_POST['user']['name'],
                $_POST['user']['email'],
                $_POST['user']['phone'],
                $_POST['user']['username'],
                $userId
            ]);
    }

    // PROFILE IMAGE
    if (!empty($_FILES['profile_image']['name'])) {
        $dir = "../../uploads/admin/";
        if (!is_dir($dir)) mkdir($dir, 0777, true);

        $ext = pathinfo($_FILES['profile_image']['name'], PATHINFO_EXTENSION);
        $filename = "stateadmin_" . time() . "." . $ext;

        move_uploaded_file($_FILES['profile_image']['tmp_name'], $dir . $filename);

        $db->prepare("UPDATE users SET profile_image=? WHERE id=?")
            ->execute(["/uploads/admin/" . $filename, $userId]);
    }

    // PASSWORD CHANGE
    if (!empty($_POST['password']['current'])) {

        if ($_POST['password']['new'] !== $_POST['password']['confirm']) {
           $_SESSION['error'] = "Password mismatch";
header("Location: account-settings.php");
exit;
        }

        if (!password_verify($_POST['password']['current'], $user['password'])) {
           $_SESSION['error'] = "Wrong current password";
header("Location: account-settings.php");
exit;
        }

        $db->prepare("UPDATE users SET password=? WHERE id=?")
            ->execute([
                password_hash($_POST['password']['new'], PASSWORD_DEFAULT),
                $userId
            ]);
    }

    header("Location: account-settings.php?success=1");
    exit;
}

include "../../includes/header.php";
include "../../includes/stateadmin-sidebar.php";
?>

<style>
.app-content-header {
    background: linear-gradient(135deg, #1173d4, #0d5cb6);
    color: white;
    padding: 1.5rem;
    margin-bottom: 1.5rem;
}

.card {
    border-radius: 12px;
    box-shadow: 0 2px 12px rgba(0,0,0,0.08);
    border: 1px solid #e9ecef;
}

.card-header {
    background:#fff;
    border-bottom:1px solid #e9ecef;
}

.nav-tabs .nav-link.active {
    border-bottom:3px solid #1173d4;
    color:#1173d4;
}
.image-preview {
    width:120px;
    height:120px;
    border:2px dashed #ddd;
    display:flex;
    align-items:center;
    justify-content:center;
    border-radius:10px;
}
</style>

<main class="app-main">

<div class="app-content-header">
    <div class="container-fluid d-flex justify-content-between">
        <div>
            <h3>Account Settings</h3>
            <p class="mb-0 opacity-75">Manage your profile & security</p>
        </div>
    </div>
</div>

<div class="container-fluid">

<?php if(isset($_GET['success'])): ?>
<div class="alert alert-success">Updated successfully</div>
<?php endif; ?>

<?php if(isset($_SESSION['error'])): ?>
<script>
document.addEventListener("DOMContentLoaded", function () {
    showToast("<?= $_SESSION['error'] ?>", "error");
});
</script>
<?php unset($_SESSION['error']); endif; ?>

<?php if(isset($_GET['success'])): ?>
<script>
document.addEventListener("DOMContentLoaded", function () {
    showToast("Profile updated successfully", "success");
});
</script>
<?php endif; ?>

<ul class="nav nav-tabs">
    <li class="nav-item">
        <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#profile">
            Profile
        </button>
    </li>
    <li class="nav-item">
        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#security">
            Security
        </button>
    </li>
</ul>

<form method="POST" enctype="multipart/form-data">

<div class="tab-content mt-4">

<!-- ================= PROFILE ================= -->
<div class="tab-pane fade show active" id="profile">

<div class="card">
<div class="card-header"><h5>Profile Information</h5></div>
<div class="card-body">

<div class="row">
    <div class="col-md-6 mb-3">
        <label class="form-label">Full Name</label>
        <input type="text" class="form-control"
            name="user[name]"
            value="<?= htmlspecialchars($user['full_name']) ?>"
            data-original="<?= htmlspecialchars($user['full_name']) ?>">
    </div>

    <div class="col-md-6 mb-3">
        <label>Email</label>
        <input type="email" class="form-control"
            name="user[email]"
            value="<?= htmlspecialchars($user['email']) ?>"
            data-original="<?= htmlspecialchars($user['email']) ?>">
    </div>
</div>

<div class="row">
    <div class="col-md-6 mb-3">
        <label>Username</label>
        <input type="text" class="form-control"
    name="user[username]"
    value="<?= htmlspecialchars($user['username']) ?>"
    data-original="<?= htmlspecialchars($user['username']) ?>">
    </div>

    <div class="col-md-6 mb-3">
        <label>Phone</label>
        <input type="text" class="form-control"
            name="user[phone]"
            value="<?= $user['phone'] ?>"
            data-original="<?= $user['phone'] ?>">
    </div>
</div>

</div>
</div>

<!-- PROFILE IMAGE -->
<div class="card mt-3">
<div class="card-header"><h5>Profile Image</h5></div>
<div class="card-body">

<input type="file" name="profile_image" class="form-control">

<div class="mt-3">
    <div class="image-preview">
        <?php if($user['profile_image']): ?>
            <img src="<?= $user['profile_image'] ?>"
                 data-original="<?= $user['profile_image'] ?>"
                 style="max-width:100%;">
        <?php else: ?>
            No Image
        <?php endif; ?>
    </div>
</div>

</div>
</div>

<div class="text-end mt-3">
    <button type="button" class="btn btn-secondary btn-reset-tab">Reset</button>
    <button class="btn btn-primary">Save Profile</button>
</div>

</div>

<!-- ================= SECURITY ================= -->
<div class="tab-pane fade" id="security">

<div class="card">
<div class="card-header"><h5>Change Password</h5></div>
<div class="card-body">

<div class="row">
    <div class="col-md-6 mb-3">
        <label>Current Password</label>
        <input type="password" class="form-control"
            name="password[current]">
    </div>

    <div class="col-md-6 mb-3">
        <label>New Password</label>
        <input type="password" class="form-control"
            name="password[new]">
    </div>
</div>

<div class="mb-3">
    <label>Confirm Password</label>
    <input type="password" class="form-control"
        name="password[confirm]">
</div>

</div>
</div>

<div class="text-end mt-3">
    <button class="btn btn-primary">Update Password</button>
</div>

</div>

</div>

</form>

</div>
</main>

<script>
document.querySelectorAll('.btn-reset-tab').forEach(btn => {
    btn.addEventListener('click', function () {
        const tab = this.closest('.tab-pane');

        tab.querySelectorAll('input').forEach(el => {
            if (el.dataset.original) {
                el.value = el.dataset.original;
            }
        });

        tab.querySelectorAll('img').forEach(img => {
            if (img.dataset.original) {
                img.src = img.dataset.original;
            }
        });
    });
});
</script>

<script>
function showToast(message, type = "success") {

    const toast = document.createElement("div");

    toast.innerText = message;

    toast.style.position = "fixed";
    toast.style.top = "20px";
    toast.style.right = "20px";
    toast.style.padding = "12px 18px";
    toast.style.borderRadius = "8px";
    toast.style.color = "#fff";
    toast.style.zIndex = "9999";
    toast.style.fontSize = "14px";
    toast.style.boxShadow = "0 5px 15px rgba(0,0,0,0.2)";
    toast.style.transition = "all 0.3s ease";

    if (type === "error") {
        toast.style.background = "#e74c3c";
    } else {
        toast.style.background = "#2ecc71";
    }

    document.body.appendChild(toast);

    setTimeout(() => {
        toast.style.opacity = "0";
        toast.style.transform = "translateY(-10px)";
    }, 2500);

    setTimeout(() => {
        toast.remove();
    }, 3000);
}
</script>

<?php include "../../includes/footer.php"; ?>