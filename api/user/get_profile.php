<?php
require_once "../../config/db.php";
require_once "../helpers/response.php";

$data = json_decode(file_get_contents("php://input"), true);

if (empty($data['token'])) {
    jsonResponse(false, "Your session has expired. Please log in again.");
    exit;
}

$token = $data['token'];

$stmt = $db->prepare("
    SELECT 
        u.id,
        u.full_name,
        u.email,
        u.profile_image,
        u.username,
        u.role,
        u.state_id,
        u.lga_id,
        st.name AS state_name,
        lg.name AS lga_name
    FROM users u
    LEFT JOIN states st ON u.state_id = st.id
    LEFT JOIN lgas lg ON u.lga_id = lg.id
    WHERE u.api_token = :token
    AND u.token_expiry > NOW()
    LIMIT 1
");

$stmt->execute(['token' => $token]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    jsonResponse(false, "Your session has expired. Please log in again.");
    exit;
}

jsonResponse(true, "Profile fetched", $user);