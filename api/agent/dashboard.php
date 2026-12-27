<?php
require_once "../../config/db.php";
require_once "../helpers/response.php";

$data = json_decode(file_get_contents("php://input"), true);

if (!isset($data["token"])) {
    jsonResponse(false, "Your session has expired. Please log in again.", null);
    exit;
}

$token = $data["token"];

// 🔐 Get user from token
$stmt = $db->prepare("SELECT id, role FROM users WHERE api_token = ?");
$stmt->execute([$token]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    jsonResponse(false, "Your session has expired. Please log in again.", null);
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
    -- Average star rating of this agent's rated businesses
    SELECT ROUND(AVG(NULLIF(s.rating, 0)), 1) AS avg_rating
    FROM services s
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
        s.address,
        s.payment_status,
        s.invoice_number,
        s.created_at,
        s.submitted_at,
        c.name as category_name,
        st.name as state_name,
        lg.name as lga_name,
        (SELECT COUNT(*) FROM service_images si WHERE si.service_id = s.id) as image_count,
        (
            SELECT COUNT(DISTINCT a.question_id)
            FROM rating_questionnaire_answers a
            INNER JOIN rating_questionnaire_questions q ON q.id = a.question_id AND q.status = 1
            INNER JOIN rating_questionnaire_sections sec ON sec.id = q.section_id AND sec.service_category_id = s.category_id
            WHERE a.service_id = s.id
        ) as answered_count,
        (
            SELECT COUNT(*)
            FROM rating_questionnaire_questions q
            INNER JOIN rating_questionnaire_sections sec ON sec.id = q.section_id
            WHERE q.status = 1 AND sec.service_category_id = s.category_id
        ) as question_count,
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
    LEFT JOIN service_categories c ON c.id = s.category_id
    WHERE s.agent_id = ?
    ORDER BY s.created_at DESC
    LIMIT 200
");

$stmt->execute([$agentId]);
$history = $stmt->fetchAll(PDO::FETCH_ASSOC);

jsonResponse(true, "Dashboard loaded", [
    "total_hotels" => (int)$totalHotels,
    "avg_rating" => (float)$avgRating,
    "categories" => $categories,
    "history" => $history
]);