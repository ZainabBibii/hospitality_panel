<?php

require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);

require_once "../../config/db.php";
require_once "../../admin/helpers/mailer.php";

$stateId = isset($_POST['state_id']) ? (int)$_POST['state_id'] : 0;
$adminId = isset($_POST['admin_id']) ? (int)$_POST['admin_id'] : 0;

if (!$stateId || !$adminId) {
    $_SESSION['error'] = "State or Admin missing.";
    header("Location: states");
    exit;
}

try {

    $db->beginTransaction();

    /* ===============================
       GET STATE NAME
    =============================== */
    $stateStmt = $db->prepare("SELECT name FROM states WHERE id = ?");
    $stateStmt->execute([$stateId]);
    $state = $stateStmt->fetch(PDO::FETCH_ASSOC);

    if (!$state) {
        throw new Exception("Invalid state selected.");
    }

    /* ===============================
       GET ADMIN INFO
    =============================== */
    $adminStmt = $db->prepare("
        SELECT id, full_name, email
        FROM users
        WHERE id = ? AND role = 2
        LIMIT 1
    ");
    $adminStmt->execute([$adminId]);
    $admin = $adminStmt->fetch(PDO::FETCH_ASSOC);

    if (!$admin) {
        throw new Exception("Invalid admin selected.");
    }

    /* ===============================
       REMOVE ADMIN FROM OTHER STATES
    =============================== */
    $removeStmt = $db->prepare("
        UPDATE users 
        SET state_id = NULL 
        WHERE id = ? AND role = 2
    ");
    $removeStmt->execute([$adminId]);

    /* ===============================
       ASSIGN ADMIN TO STATE
    =============================== */
    $assignStmt = $db->prepare("
        UPDATE users 
        SET state_id = :state_id
        WHERE id = :admin_id AND role = 2
    ");

    $assignStmt->execute([
        ':state_id' => $stateId,
        ':admin_id' => $adminId
    ]);

    $db->commit();

    /* ===============================
       SEND EMAIL NOTIFICATION
    =============================== */

    sendEmailTemplate(
        $db,
        "state",
        "State Assigned",
        $admin['email'],
        [
            "name"       => $admin['full_name'],
            "state_name" => $state['name'],
            "login_url"  => "https://dis-naija.com/login/login.php"
        ]
    );

    $_SESSION['success'] = "Admin assigned to state successfully.";

} catch (Exception $e) {

    if ($db->inTransaction()) {
        $db->rollBack();
    }

    $_SESSION['error'] = "Assignment failed: " . $e->getMessage();
}

header("Location: states");
exit;