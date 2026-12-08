<?php
require_once "../../config/db.php";
require_once "../helpers/response.php";

$stmt = $db->prepare("
    SELECT id, name, icon
    FROM service_categories
    WHERE status = 1
    ORDER BY id ASC
");

$stmt->execute();
$categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

jsonResponse(true, "Categories fetched", $categories);