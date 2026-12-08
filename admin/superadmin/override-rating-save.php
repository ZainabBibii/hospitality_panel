<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

$service_id = $_POST['service_id'];
$new_rating = $_POST['new_rating'];
$reason = $_POST['reason'];
$admin_id = $_SESSION['user_id'];

// get old rating
$stmt = $db->prepare("SELECT rating FROM services WHERE id = :id");
$stmt->execute(['id'=>$service_id]);
$old_rating = $stmt->fetchColumn();

// save override
$db->prepare("
    INSERT INTO rating_overrides 
    (service_id, old_rating, new_rating, reason, overridden_by)
    VALUES (:sid, :old, :new, :reason, :admin)
")->execute([
    'sid'=>$service_id,
    'old'=>$old_rating,
    'new'=>$new_rating,
    'reason'=>$reason,
    'admin'=>$admin_id
]);

// update service rating
$db->prepare("UPDATE services SET rating=:r WHERE id=:sid")
   ->execute(['r'=>$new_rating,'sid'=>$service_id]);

// insert into history
$db->prepare("
    INSERT INTO rating_history_logs
    (service_id, rating, source, changed_by)
    VALUES (:sid, :r, 'override', :admin)
")->execute([
    'sid'=>$service_id,
    'r'=>$new_rating,
    'admin'=>$admin_id
]);

header("Location: override-rating.php");
exit;
