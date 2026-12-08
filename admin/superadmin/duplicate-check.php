<?php
require_once "../../config/db.php";

$name = strtolower(trim($_POST['name']));
$lat = $_POST['lat'];
$lng = $_POST['lng'];

$hash = md5($name.$lat.$lng);

$stmt = $db->prepare("SELECT COUNT(*) FROM services WHERE duplicate_hash=:hash");
$stmt->execute(['hash'=>$hash]);

echo $stmt->fetchColumn() > 0 ? "duplicate" : "unique";
