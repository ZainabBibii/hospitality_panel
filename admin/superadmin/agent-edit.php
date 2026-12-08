<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

$id = $_GET['id'] ?? 0;

// Fetch agent safely
$stmt = $db->prepare("SELECT * FROM users WHERE id = ? AND role = 3");
$stmt->execute([$id]);
$agent = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$agent) {
    die("Agent not found.");
}

// Fetch states
$states = $db->query("SELECT * FROM states")->fetchAll(PDO::FETCH_ASSOC);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $stmt = $db->prepare("
        UPDATE users 
        SET full_name=?, phone=?, state_id=?
        WHERE id=?
    ");
    $stmt->execute([
        $_POST['full_name'] ?? $agent['full_name'],
        $_POST['phone'] ?? $agent['phone'],
        $_POST['state_id'] ?? $agent['state_id'],
        $id
    ]);

    header("Location: agents.php");
    exit;
}

include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";
?>

<div class="container py-4">
    <h3>Edit State Admin</h3>

    <form method="POST" class="col-md-6">
        
        <input 
            name="full_name" 
            value="<?= htmlspecialchars($agent['full_name']) ?>" 
            class="form-control mb-2" 
            placeholder="Full Name"
            required
        >

        <input 
            name="phone" 
            value="<?= htmlspecialchars($agent['phone']) ?>" 
            class="form-control mb-2" 
            placeholder="Phone"
            required
        >

        <select name="state_id" class="form-control mb-3" required>
            <option value="">-- Select State --</option>
            <?php foreach ($states as $s): ?>
                <option value="<?= $s['id'] ?>" <?= $s['id'] == ($agent['state_id'] ?? '') ? 'selected' : '' ?>>
                    <?= htmlspecialchars($s['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <button class="btn btn-primary w-100">Update</button>
    </form>
</div>