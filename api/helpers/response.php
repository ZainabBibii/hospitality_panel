<?php
/**
 * JSON responses for the mobile-app API.
 *
 * Shape: {"status": bool, "message": string, "data": mixed, "error_code"?: string}
 */

if (!function_exists('jsonResponse')) {
    function jsonResponse($status, $message, $data = null, $code = 200)
    {
        http_response_code($code);
        header("Content-Type: application/json");

        echo json_encode([
            "status" => $status,
            "message" => $message,
            "data" => $data
        ]);
        exit;
    }
}

if (!function_exists('safeResponse')) {
    /**
     * Like jsonResponse() but discards any stray output first and can add a
     * machine-readable error_code the app uses to decide whether to retry.
     *
     * Accepts both call styles used in the code base:
     *   safeResponse($status, $message, $data, "ERROR_CODE", 409)
     *   safeResponse($status, $message, $data, 404)
     */
    function safeResponse($status, $message, $data = null, $errorCode = null, $httpCode = 200)
    {
        if (is_int($errorCode)) {
            $httpCode = $errorCode;
            $errorCode = null;
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        http_response_code((int) $httpCode);
        header("Content-Type: application/json");

        $payload = [
            "status" => (bool) $status,
            "message" => (string) $message,
            "data" => $data,
        ];
        if ($errorCode !== null) {
            $payload["error_code"] = $errorCode;
        }

        echo json_encode($payload);
        exit;
    }
}
