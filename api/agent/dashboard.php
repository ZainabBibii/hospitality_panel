<?php
require_once "../../config/db.php";
require_once "../helpers/response.php";

$data = json_decode(file_get_contents("php://input"), true);

if (!isset($data["token"])) {
    jsonResponse(false, "Token required", null);
    exit;
}

$token = $data["token"];

// 🔐 Get user from token
$stmt = $db->prepare("SELECT id, role FROM users WHERE api_token = ?");
$stmt->execute([$token]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    jsonResponse(false, "Invalid token", null);
    exit;
}

if ($user["role"] != 3) {
    jsonResponse(false, "Access denied", null);
    exit;
}

$agentId = $user["id"];

/* =========================
   📊 TOTAL HOTELS
========================= */
$stmt = $db->prepare("
    SELECT COUNT(*) as total
    FROM services
    WHERE agent_id = ?
");
$stmt->execute([$agentId]);
$totalHotels = $stmt->fetchColumn();

/* =========================
   ⭐ AVERAGE RATING
========================= */
$stmt = $db->prepare("
    SELECT ROUND(AVG(sr.rating),1) as avg_rating
    FROM services s
    LEFT JOIN service_reviews sr ON s.id = sr.service_id
    WHERE s.agent_id = ?
");
$stmt->execute([$agentId]);
$avgRating = $stmt->fetchColumn();
if (!$avgRating) $avgRating = 0;

/* =========================
   📦 CATEGORIES
========================= */
$categories = $db->query("
    SELECT id, name, icon
    FROM service_categories
    WHERE status = 1
")->fetchAll(PDO::FETCH_ASSOC);

/* =========================
   📜 DATA HISTORY 
========================= */
$stmt = $db->prepare("
    SELECT 
        s.id,
        s.business_name,
        s.status,
        s.rating,
        s.review_count,
        s.category_id,
        st.name as state_name,
        lg.name as lga_name,
        (
            SELECT image_path 
            FROM service_images 
            WHERE service_id = s.id 
            ORDER BY sort_order ASC 
            LIMIT 1
        ) as thumbnail
    FROM services s
    LEFT JOIN states st ON s.state_id = st.id
    LEFT JOIN lgas lg ON s.lga_id = lg.id
    WHERE s.agent_id = ?
    ORDER BY s.created_at DESC
    LIMIT 10
");

$stmt->execute([$agentId]);
$history = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt->execute([$agentId]);
$history = $stmt->fetchAll(PDO::FETCH_ASSOC);

jsonResponse(true, "Dashboard loaded", [
    "total_hotels" => (int)$totalHotels,
    "avg_rating" => (float)$avgRating,
    "categories" => $categories,
    "history" => $history
]);