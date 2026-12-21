<?php
/**
 * Response format of the ABSSIN (EDRIC) endpoints:
 * {"success": bool, "message": string, ...extra}
 * Kept separate because the app reads "success" for these calls.
 */

if (!function_exists('jsonResponse')) {
    function jsonResponse(bool $success, string $message, array $extra = [], int $code = 200): void
    {
        http_response_code($code);
        header('Content-Type: application/json');

        echo json_encode(
            array_merge(['success' => $success, 'message' => $message], $extra),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
        exit;
    }
}
