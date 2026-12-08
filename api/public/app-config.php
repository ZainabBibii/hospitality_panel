<?php
/**
 * Public – runtime configuration the mobile app reads at start-up.
 * Lets Super Admin switch features on/off without shipping a new app build.
 */

require_once "../../config/db.php";
require_once "../../config/abssin.php";
require_once "../helpers/response.php";

$requiredStates = [];
$active = abssin_is_active($db);

if ($active) {
    try {
        $requiredStates = array_map(
            'intval',
            $db->query("SELECT state_id FROM edric_api_enabled_states WHERE enabled = 1")->fetchAll(PDO::FETCH_COLUMN)
        );
    } catch (Throwable $e) {
        $requiredStates = [];
    }
}

header('Cache-Control: no-cache');

jsonResponse(true, "App configuration", [
    "abssin" => [
        "active" => $active,
        "required_state_ids" => $requiredStates,
    ],
    "services_per_page" => 10,
]);
