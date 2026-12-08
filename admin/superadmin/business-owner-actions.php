<?php

require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);

require_once "../../config/db.php";
require_once "../../admin/helpers/mailer.php";

header('Content-Type: application/json');

$action = $_POST['action'] ?? '';

/* =========================================
   VIEW OWNER DETAILS
========================================= */
if ($action === 'view') {

    $id = (int) ($_POST['id'] ?? 0);

    if (!$id) {
        echo json_encode(['error' => 'Invalid owner ID']);
        exit;
    }

    $ownerStmt = $db->prepare("
        SELECT 
            u.id,
            u.full_name,
            u.email,
            u.phone,
            u.business_name,
            u.status,
            s.name AS state,
            l.name AS lga
        FROM users u
        LEFT JOIN states s ON s.id = u.state_id
        LEFT JOIN lgas l ON l.id = u.lga_id
        WHERE u.id = ? AND u.role = 4
        LIMIT 1
    ");

    $ownerStmt->execute([$id]);
    $owner = $ownerStmt->fetch(PDO::FETCH_ASSOC);

    if (!$owner) {
        echo json_encode(['error' => 'Owner not found']);
        exit;
    }

    $servicesStmt = $db->prepare("
        SELECT name, status, rating, created_at
        FROM services
        WHERE owner_id = ?
        ORDER BY created_at DESC
    ");

    $servicesStmt->execute([$id]);

    echo json_encode([
        'owner' => $owner,
        'services' => $servicesStmt->fetchAll(PDO::FETCH_ASSOC)
    ]);
    exit;
}


/* =========================================
   TOGGLE STATUS (ACTIVE <-> SUSPENDED)
========================================= */
if ($action === 'toggle') {

    $id = (int) ($_POST['id'] ?? 0);

    if (!$id) {
        echo json_encode(['error' => 'Invalid owner ID']);
        exit;
    }

    $stmt = $db->prepare("
        UPDATE users 
        SET status = IF(status = 1, 0, 1)
        WHERE id = ? AND role = 4
    ");

    $stmt->execute([$id]);

    echo json_encode(['success' => true]);
    exit;
}


/* =========================================
   DELETE OWNER
========================================= */
if ($action === 'delete') {

    $id = (int) ($_POST['id'] ?? 0);

    if (!$id) {
        echo json_encode(['error' => 'Invalid owner ID']);
        exit;
    }

    $stmt = $db->prepare("
        DELETE FROM users 
        WHERE id = ? AND role = 4
    ");

    $stmt->execute([$id]);

    echo json_encode(['success' => true]);
    exit;
}


/* =========================================
   SET STATUS EXPLICITLY
========================================= */
if ($action === 'set_status') {

    $id = (int) ($_POST['id'] ?? 0);
    $status = isset($_POST['status']) ? (int) $_POST['status'] : null;

    if (!$id || !in_array($status, [0, 1], true)) {
        echo json_encode(['error' => 'Invalid owner ID or status']);
        exit;
    }

    try {

        /* UPDATE STATUS */

        $stmt = $db->prepare("
            UPDATE users 
            SET status = ?
            WHERE id = ? AND role = 4
        ");

        $stmt->execute([$status, $id]);


        /* FETCH OWNER INFO */

        $ownerStmt = $db->prepare("
            SELECT full_name, email
            FROM users
            WHERE id = ?
            LIMIT 1
        ");

        $ownerStmt->execute([$id]);
        $owner = $ownerStmt->fetch(PDO::FETCH_ASSOC);


        /* SEND EMAIL IF SUSPENDED */

        if ($owner) {

            if ($status === 0) {

                sendEmailTemplate(
                    $db,
                    "business_owner",
                    "Owner Suspended",
                    $owner['email'],
                    [
                        "name" => $owner['full_name']
                    ]
                );

            }

            if ($status === 1) {

                sendEmailTemplate(
                    $db,
                    "business_owner",
                    "Owner Activated",
                    $owner['email'],
                    [
                        "name" => $owner['full_name'],
                        "login_url" => $BASE_URL . "/login/login.php"
                    ]
                );

            }

        }

        echo json_encode(['success' => true]);

    } catch (Exception $e) {

        echo json_encode([
            'error' => 'Failed to update status'
        ]);

    }

    exit;
}


/* =========================================
   SET APPROVAL STATUS
========================================= */
if ($action === 'set_approval') {

    $id = (int) ($_POST['id'] ?? 0);
    $approved = isset($_POST['approved']) ? (int) $_POST['approved'] : null;

    if (!$id || !in_array($approved, [0, 1], true)) {
        echo json_encode(['error' => 'Invalid owner ID or approval status']);
        exit;
    }

    $stmt = $db->prepare("
        UPDATE users
        SET approved = ?
        WHERE id = ? AND role = 4
    ");

    $stmt->execute([$approved, $id]);

    echo json_encode(['success' => true]);
    exit;
}


/* =========================================
   UNKNOWN ACTION
========================================= */

echo json_encode([
    'error' => 'Invalid action'
]);
exit;