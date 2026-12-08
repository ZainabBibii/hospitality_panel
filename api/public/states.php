<?php
require_once "../../config/db.php";
require_once "../helpers/response.php";

$stmt = $db->prepare("SELECT id, name FROM states WHERE status = 1 ORDER BY name ASC");
$stmt->execute();
$states = $stmt->fetchAll(PDO::FETCH_ASSOC);

jsonResponse(true, "Active states fetched", $states);