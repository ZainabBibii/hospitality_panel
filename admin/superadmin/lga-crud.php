<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

header('Content-Type: application/json');

$id = $_POST['id'] ?? null;
$name = trim($_POST['name'] ?? '');
$state_id = $_POST['state_id'] ?? null;
$status = $_POST['status'] ?? 1;

// Delete
if(isset($_POST['delete_lga'], $_POST['id'])) {
    $stmt = $db->prepare("DELETE FROM lgas WHERE id=?");
    $stmt->execute([$_POST['id']]);
    echo json_encode(['success'=>true]);
    exit;
}

// Validation
if(!$name || !$state_id) {
    echo json_encode(['success'=>false,'message'=>'Name and state are required']);
    exit;
}

// Check state status if LGA is set to active
if($status == 1) {
    $stmt = $db->prepare("SELECT status FROM states WHERE id=? LIMIT 1");
    $stmt->execute([$state_id]);
    $state = $stmt->fetch(PDO::FETCH_ASSOC);

    if(!$state || $state['status'] != 1) {
        echo json_encode([
            'success' => false, 
            'message' => 'Cannot activate LGA. Please activate the state first.'
        ]);
        exit;
    }
}


// Update
if($id) {
    $stmt = $db->prepare("UPDATE lgas SET name=?, state_id=?, status=? WHERE id=?");
    $stmt->execute([$name,$state_id,$status,$id]);
    echo json_encode(['success'=>true]);
    exit;
}

// Add new
$stmt = $db->prepare("INSERT INTO lgas (name,state_id,status) VALUES (?,?,?)");
$stmt->execute([$name,$state_id,$status]);
echo json_encode(['success'=>true]);
