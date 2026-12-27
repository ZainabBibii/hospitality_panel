<?php
/**
 * Public – hospitality services near a location.
 *
 * GET lat, lng, radius_km (optional, default 500)
 *
 * 1. Visible services within the radius, nearest first.
 * 2. Otherwise services in the state of the closest visible service.
 * 3. Otherwise the top-rated visible services, so the section is never empty
 *    while businesses exist.
 */

ini_set('display_errors', 0);

require_once "../../config/db.php";
require_once "../../config/visibility.php";
require_once "../helpers/response.php";

$lat = filter_var($_GET['lat'] ?? null, FILTER_VALIDATE_FLOAT);
$lng = filter_var($_GET['lng'] ?? null, FILTER_VALIDATE_FLOAT);

if ($lat === false || $lng === false || $lat === null || $lng === null || abs($lat) > 90 || abs($lng) > 180) {
    jsonResponse(false, "Turn on location to see places near you.", [], 422);
}

$radiusKm = (float) ($_GET['radius_km'] ?? 500);
$radiusKm = $radiusKm > 0 ? min($radiusKm, 2000) : 500;
$limit = 30;

// LEAST/GREATEST keep ACOS inside [-1, 1] (rounding can otherwise return NULL).
$distanceSql = "
    6371 * ACOS(GREATEST(-1, LEAST(1,
        COS(RADIANS(:lat1)) * COS(RADIANS(s.latitude)) * COS(RADIANS(s.longitude) - RADIANS(:lng1))
        + SIN(RADIANS(:lat2)) * SIN(RADIANS(s.latitude))
    )))
";

$select = "
    SELECT
        s.id, s.business_name, s.description, s.rating, s.review_count,
        s.latitude, s.longitude, s.address, s.category_id, s.state_id, s.lga_id, s.company_logo,
        st.name AS state_name,
        l.name  AS lga_name,
        c.name  AS category_name,
        " . first_image_select('s') . ",
        " . room_summary_select('s') . "
";

$from = "
    FROM services s
    LEFT JOIN states st            ON s.state_id = st.id
    LEFT JOIN lgas l               ON s.lga_id = l.id
    LEFT JOIN service_categories c ON s.category_id = c.id
";

$visible = public_service_condition('s');
$hasCoords = "s.latitude IS NOT NULL AND s.longitude IS NOT NULL AND NOT (s.latitude = 0 AND s.longitude = 0)";
$geo = ['lat1' => $lat, 'lng1' => $lng, 'lat2' => $lat];

try {
    /* 1. Within radius */
    $stmt = $db->prepare("
        $select, $distanceSql AS distance
        $from
        WHERE $visible AND $hasCoords
        HAVING distance <= :radius
        ORDER BY distance ASC
        LIMIT $limit
    ");
    $stmt->execute($geo + ['radius' => $radiusKm]);
    $services = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $source = 'nearby';

    /* 2. Nearest state */
    if (!$services) {
        $stmt = $db->prepare("
            SELECT s.state_id
            FROM services s
            WHERE $visible AND $hasCoords
            ORDER BY $distanceSql ASC
            LIMIT 1
        ");
        $stmt->execute($geo);
        $nearestState = $stmt->fetchColumn();

        if ($nearestState) {
            $stmt = $db->prepare("
                $select, $distanceSql AS distance
                $from
                WHERE $visible AND s.state_id = :state_id
                ORDER BY s.rating DESC, s.review_count DESC
                LIMIT $limit
            ");
            $stmt->execute($geo + ['state_id' => (int) $nearestState]);
            $services = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $source = 'nearest_state';
        }
    }

    /* 3. Top rated anywhere */
    if (!$services) {
        $stmt = $db->prepare("
            $select
            $from
            WHERE $visible
            ORDER BY s.rating DESC, s.review_count DESC
            LIMIT $limit
        ");
        $stmt->execute();
        $services = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $source = 'top_rated';
    }

    $services = array_map(function ($row) {
        $row = public_service_row($row);
        if (isset($row['distance'])) {
            $row['distance'] = round((float) $row['distance'], 1);
        }
        // Older app builds read this misspelled key.
        $row['services_images'] = $row['service_images'] ?? null;
        return $row;
    }, $services);

    header('X-Result-Source: ' . $source);
    jsonResponse(true, "Hotels fetched", $services);
} catch (Throwable $e) {
    error_log('[public/services-nearby] ' . $e->getMessage());
    jsonResponse(false, "Could not load nearby hotels", [], 500);
}
