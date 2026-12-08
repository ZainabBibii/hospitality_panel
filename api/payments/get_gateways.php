<?php
require_once "../../config/db.php";
require_once "../helpers/response.php";

$stmt = $db->prepare("
    SELECT id, gateway, public_key, environment, extra_config
    FROM payment_gateways
    WHERE status = 'active'
");

$stmt->execute();
$gateways = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($gateways as &$g) {
    $g['extra_config'] = json_decode($g['extra_config'], true);
}

jsonResponse(true, "Gateways fetched", $gateways);