<?php
$page_title = "My Profile";

require_once "../../config/auth.php";
requireRole(ROLE_AGENT); // ✅ FIXED

require_once "../../config/db.php";

$userId = $_SESSION['user_id'];

/* ================= UPDATE ================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $db->prepare("
        UPDATE users
        SET full_name=?, email=?, phone=?, username=?,
            state_id=?, lga_id=?, updated_at=NOW()
        WHERE id=? AND role=3
    ")->execute([
        $_POST['full_name'],
        $_POST['email'],
        $_POST['phone'],
        $_POST['username'],
        $_POST['state_id'],
        $_POST['lga_id'],
        $userId
    ]);

    /* IMAGE */
    if (!empty($_FILES['profile_image']['name'])) {

        $dir = "../../uploads/profile/";
        if (!is_dir($dir)) mkdir($dir, 0777, true);

        $filename = "agent_" . time() . ".jpg";

        move_uploaded_file($_FILES['profile_image']['tmp_name'], $dir . $filename);

        $db->prepare("UPDATE users SET profile_image=? WHERE id=?")
            ->execute(["/uploads/profile/" . $filename, $userId]);
    }

    /* PASSWORD */
    if (!empty($_POST['new_password'])) {
        $db->prepare("UPDATE users SET password=? WHERE id=?")
            ->execute([
                password_hash($_POST['new_password'], PASSWORD_DEFAULT),
                $userId
            ]);
    }

    header("Location: profile.php?success=1");
    exit;
}

/* ================= FETCH ================= */
$stmt = $db->prepare("
    SELECT u.*, st.name AS state_name, l.name AS lga_name
    FROM users u
    LEFT JOIN states st ON st.id=u.state_id
    LEFT JOIN lgas l ON l.id=u.lga_id
    WHERE u.id=?
");
$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

include "../../includes/header.php";
include "../../includes/agent-sidebar.php";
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
}
.profile-img {
    width:130px;
    height:130px;
    border-radius:50%;
    object-fit:cover;
}
.stat-box {
    background:#fff;
    padding:15px;
    border-radius:10px;
    text-align:center;
}
</style>

<main class="app-main">

<!-- HEADER -->
<div class="app-content-header">
    <div class="container-fluid">
        <h3>Agent Profile</h3>
        <p class="opacity-75 mb-0">Manage your account & activity</p>
    </div>
</div>

<div class="container-fluid">

<?php if(isset($_GET['success'])): ?>
<div class="alert alert-success">Profile updated successfully</div>
<?php endif; ?>

<div class="row">

<!-- LEFT PANEL -->
<div class="col-md-4">

<div class="card text-center p-3">
    <img id="preview"
        src="<?= $user['profile_image'] ?: '/uploads/default.png' ?>"
        class="profile-img m-auto mb-3">

    <h5><?= $user['full_name'] ?></h5>
    <div class="text-muted">@<?= $user['username'] ?></div>

    <hr>

    <div class="text-start small">
        <div><b>Email:</b> <?= $user['email'] ?></div>
        <div><b>Phone:</b> <?= $user['phone'] ?></div>
        <div><b>Location:</b> <?= $user['state_name'] ?> - <?= $user['lga_name'] ?></div>
    </div>
</div>

</div>

<!-- RIGHT PANEL -->
<div class="col-md-8">

<div class="card">
<div class="card-header"><b>Update Profile</b></div>
<div class="card-body">

<form method="POST" enctype="multipart/form-data">

<div class="row g-3">

<div class="col-md-6">
<label>Full Name</label>
<input type="text" name="full_name" class="form-control"
value="<?= $user['full_name'] ?>">
</div>

<div class="col-md-6">
<label>Email</label>
<input type="email" name="email" class="form-control"
value="<?= $user['email'] ?>">
</div>

<div class="col-md-6">
<label>Phone</label>
<input type="text" name="phone" class="form-control"
value="<?= $user['phone'] ?>">
</div>

<div class="col-md-6">
<label>Username</label>
<input type="text" name="username" class="form-control"
value="<?= $user['username'] ?>">
</div>

<div class="col-md-6">
<label>Profile Image</label>
<input type="file" id="imgInput" name="profile_image" class="form-control">
</div>

<div class="col-md-6">
<label>New Password</label>
<input type="password" name="new_password" class="form-control">
</div>

<div class="col-12 text-end mt-3">
<button class="btn btn-primary">Save Changes</button>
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
document.getElementById("imgInput").addEventListener("change", function(e){
    const reader = new FileReader();
    reader.onload = function(){
        document.getElementById("preview").src = reader.result;
    }
    reader.readAsDataURL(e.target.files[0]);
});
</script>

<?php include "../../includes/footer.php"; ?>