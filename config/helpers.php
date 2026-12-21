<?php
/**
 * Small view helpers shared by every page (loaded by config/db.php).
 */

if (!function_exists('esc')) {
    /** HTML-escape any value for safe output. */
    function esc($value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('isActive')) {
    /** Sidebar: is the current page one of $pages? */
    function isActive(array $pages, $current_page): bool
    {
        return in_array($current_page, $pages);
    }
}
