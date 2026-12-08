<?php
require_once "../config/db.php";
require_once "helpers/response.php";
require_once "middleware/auth.php";
require_once "../config/visibility.php";

// Only publicly visible services (approved/onboarded, not hidden)
$stmt = $db->prepare("
    SELECT 
        s.id,
        s.business_name,
        s.company_logo,
        s.description,
        s.rating,
        s.review_count,
        s.latitude,
        s.longitude,
        s.address,
        c.name AS category_name,
        st.name AS state_name,
        l.name AS lga_name
    FROM services s
    LEFT JOIN service_categories c ON s.category_id = c.id
    LEFT JOIN states st ON s.state_id = st.id
    LEFT JOIN lgas l ON s.lga_id = l.id
    WHERE " . public_service_condition('s') . "
    ORDER BY s.created_at DESC
");
$stmt->execute();
$services = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Attach first image to each service
foreach ($services as &$service) {

    // Full logo URL
    if ($service['company_logo']) {
        $service['company_logo'] =
            "https://dis-naija.com/" .
            $service['company_logo'];
    }

    // Get first image
    $imgStmt = $db->prepare("
        SELECT image_path 
        FROM service_images 
        WHERE service_id = :id
        ORDER BY sort_order ASC
        LIMIT 1
    ");
    $imgStmt->execute(['id' => $service['id']]);
    $image = $imgStmt->fetch(PDO::FETCH_ASSOC);

    $service['image'] = $image
        ? "https://dis-naija.com/" . $image['image_path']
        : null;
}

jsonResponse(true, "Services fetched successfully", $services);