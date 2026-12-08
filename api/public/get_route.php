<?php

require_once "../../config/db.php";

$origin = $_GET['origin'] ?? '';
$destination = $_GET['destination'] ?? '';
$mode = $_GET['mode'] ?? 'driving';

if (!$origin || !$destination) {
    echo json_encode(["error" => "Invalid parameters"]);
    exit;
}

/* ===============================
   FETCH GOOGLE API KEY FROM DB
================================*/
$stmt = $db->prepare("SELECT api_key FROM api_keys 
                      WHERE provider='google_maps' 
                      AND status=1 
                      LIMIT 1");

$stmt->execute();
$row = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$row) {
    echo json_encode(["error" => "API key not found"]);
    exit;
}

$apiKey = $row['api_key'];

/* ===============================
   CALL GOOGLE DIRECTIONS API
================================*/

$url = "https://maps.googleapis.com/maps/api/directions/json?"
      ."origin=$origin"
      ."&destination=$destination"
      ."&mode=$mode"
      ."&key=$apiKey";

$response = file_get_contents($url);

header("Content-Type: application/json");
echo $response;