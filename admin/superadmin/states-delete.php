<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

$id = (int) $_GET['id'];

// Optional safety: block delete if LGAs exist
$lgaCount = $db->prepare("SELECT COUNT(*) FROM lgas WHERE state_id=?");
$lgaCount->execute([$id]);
if($lgaCount->fetchColumn() > 0){
    $_SESSION['error'] = "Cannot delete! LGAs exist under this state.";
    header("Location: states.php");
    exit;
}

$db->prepare("DELETE FROM states WHERE id=?")->execute([$id]);

$_SESSION['success'] = "State deleted successfully.";
header("Location: states.php");
exit;
