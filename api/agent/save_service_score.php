<?php
/**
 * Retired endpoint.
 *
 * It changed services without any login check and is not used by the
 * website or the current app. Agents now submit through
 * submit_questionnaire.php, which checks the agent's token and ownership.
 */
header("Content-Type: application/json");
http_response_code(410);
echo json_encode([
    "status" => false,
    "message" => "This endpoint has been retired. Please update the DisNaija app.",
    "error_code" => "ENDPOINT_RETIRED",
]);
