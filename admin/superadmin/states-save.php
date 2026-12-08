<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

$stateId  = !empty($_POST['state_id']) ? (int)$_POST['state_id'] : null;
$name     = trim($_POST['name'] ?? '');
$status   = ($_POST['status'] ?? 'active') === 'inactive' ? 0 : 1;
$adminId  = !empty($_POST['admin_id']) ? (int)$_POST['admin_id'] : null;

/* ===============================
   VALIDATION
================================ */
if ($name === '') {
    $_SESSION['error'] = "State name is required.";
    header("Location: states.php");
    exit;
}

try {
    $db->beginTransaction();

    /* ===============================
       CREATE OR UPDATE STATE
    ================================ */
    if ($stateId) {
        // UPDATE
        $stmt = $db->prepare("
            UPDATE states 
            SET name = :name, status = :status 
            WHERE id = :id
        ");
        $stmt->execute([
            ':name'   => $name,
            ':status' => $status,
            ':id'     => $stateId
        ]);

    } else {
        // CREATE
        $stmt = $db->prepare("
            INSERT INTO states (name, status) 
            VALUES (:name, :status)
        ");
        $stmt->execute([
            ':name'   => $name,
            ':status' => $status
        ]);

        $stateId = $db->lastInsertId();
    }

    /* ===============================
       ADMIN ASSIGNMENT
    ================================ */
    if ($adminId) {

        // Remove this admin from any other state
        $db->prepare("
            UPDATE users 
            SET state_id = NULL 
            WHERE id = :adminId AND role = 2
        ")->execute([
            ':adminId' => $adminId
        ]);

        // Assign admin to this state
        $db->prepare("
            UPDATE users 
            SET state_id = :stateId 
            WHERE id = :adminId AND role = 2
        ")->execute([
            ':stateId' => $stateId,
            ':adminId'=> $adminId
        ]);
    }

    $db->commit();
    $_SESSION['success'] = $stateId ? "State saved successfully." : "State created successfully.";

} catch (Exception $e) {
    $db->rollBack();
    $_SESSION['error'] = "Failed to save state.";
}

header("Location: states.php");
exit;
