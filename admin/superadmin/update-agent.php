<?php
require "../../config/db.php";

$stmt = $db->prepare("UPDATE users SET full_name=?, phone=?, state_id=?, lga_id=? WHERE id=?");
$stmt->execute([$_POST['full_name'],$_POST['phone'],$_POST['state_id'],$_POST['lga_id'],$_POST['id']]);

header("Location: agents.php?updated=1");
exit;
