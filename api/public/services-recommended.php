<?php
/**
 * Public – recommended hospitality services (top rated, max 20).
 */

ini_set('display_errors', 0);

require_once "../../config/db.php";
require_once "../../config/visibility.php";
require_once "../helpers/response.php";

try {
    $stmt = $db->prepare("
        SELECT
            s.id, s.business_name, s.description, s.rating, s.review_count,
            s.latitude, s.longitude, s.address, s.category_id, s.state_id, s.lga_id, s.company_logo,
            st.name AS state_name,
            l.name  AS lga_name,
            c.name  AS category_name,
            " . first_image_select('s') . ",
            " . room_summary_select('s') . "
        FROM services s
        LEFT JOIN states st            ON s.state_id = st.id
        LEFT JOIN lgas l               ON s.lga_id = l.id
        LEFT JOIN service_categories c ON s.category_id = c.id
        WHERE " . public_service_condition('s') . "
        ORDER BY s.rating DESC, s.review_count DESC, s.created_at DESC
        LIMIT 20
    ");
    $stmt->execute();

    jsonResponse(true, "Recommended hotels fetched", array_map('public_service_row', $stmt->fetchAll(PDO::FETCH_ASSOC)));
} catch (Throwable $e) {
    error_log('[public/services-recommended] ' . $e->getMessage());
    jsonResponse(false, "Could not load recommended hotels", [], 500);
}
