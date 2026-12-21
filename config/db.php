<?php
require_once __DIR__ . "/config.php";

try {
    $db = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS
    );
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    // Never expose connection details to visitors; keep them in the server log.
    error_log("Database connection failed: " . $e->getMessage());
    http_response_code(503);
    die("Service temporarily unavailable. Please try again shortly.");
}

require_once __DIR__ . "/db_helpers.php";
require_once __DIR__ . "/helpers.php";
require_once __DIR__ . "/pagination.php";

// Apply pending schema upgrades (no-op after the first successful run).
require_once __DIR__ . "/schema.php";
ensureSchema($db);
