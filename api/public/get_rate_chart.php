<?php

require_once "../../config/db.php";
require_once "../helpers/response.php";

header("Content-Type: application/json");

$stmt = $db->prepare("
    SELECT
        id,
        star_category,
        fee_amount,
        description,
        price,
        updated_at
    FROM standard_rate_chart
    ORDER BY star_category ASC
");

$stmt->execute();

$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

jsonResponse(
    true,
    "Rate chart fetched",
    $rows
);