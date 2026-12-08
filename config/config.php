<?php
// DEBUG MODE
ini_set("display_errors", 0);
ini_set("display_startup_errors", 0);
ini_set("log_errors", 1);
error_reporting(E_ALL);

// SERVER CONFIG
date_default_timezone_set("Africa/Lagos");

// SECRETS (kept out of git – see config/secrets.example.php)
$__secrets = is_file(__DIR__ . '/secrets.php') ? (array) require __DIR__ . '/secrets.php' : [];

// DATABASE
define("DB_HOST", (string) ($__secrets['DB_HOST'] ?? ''));
define("DB_USER", (string) ($__secrets['DB_USER'] ?? ''));
define("DB_PASS", (string) ($__secrets['DB_PASS'] ?? ''));
define("DB_NAME", (string) ($__secrets['DB_NAME'] ?? ''));

// SITE SETTINGS
define("BASE_URL", "https://dis-naija.com/");

// ROLES
define("ROLE_SUPERADMIN", 1);
define("ROLE_STATEADMIN", 2);
define("ROLE_AGENT", 3);
define("ROLE_OWNER", 4);
define("ROLE_USER", 5);

// SECURITY
define("JWT_SECRET", (string) ($__secrets['JWT_SECRET'] ?? ''));

// START SESSION ONLY ONCE
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
