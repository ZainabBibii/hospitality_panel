<?php
require_once __DIR__ . "/../../config/db.php";
require_once __DIR__ . "/../helpers/response.php";

$headers = getallheaders();

if (!isset($headers['Authorization'])) {
    jsonResponse(false, "Your session has expired. Please log in again.", null, 401);
}

$token = trim(str_replace("Bearer", "", $headers['Authorization']));

$stmt = $db->prepare("SELECT * FROM users WHERE api_token = :token AND role = 5 LIMIT 1");
$stmt->execute(['token' => $token]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    jsonResponse(false, "Your session has expired. Please log in again.", null, 401);
}

// Make user available globally
$GLOBALS['auth_user'] = $user;