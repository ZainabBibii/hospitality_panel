<?php
/**
 * Small query helpers so pages don't repeat prepare → execute → fetch,
 * and never need to paste values into SQL strings.
 *
 *   $count = (int) db_value($db, "SELECT COUNT(*) FROM users WHERE state_id = ?", [$stateId]);
 *   $rows  = db_rows($db, "SELECT id, name FROM lgas WHERE state_id = ?", [$stateId]);
 *   $row   = db_row($db, "SELECT * FROM services WHERE id = ?", [$id]);
 */

if (!function_exists('db_value')) {
    /** First column of the first row, or $default when there is no row. */
    function db_value(PDO $db, string $sql, array $params = [], $default = null)
    {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $value = $stmt->fetchColumn();
        return $value === false ? $default : $value;
    }

    /** First row as an associative array, or null. */
    function db_row(PDO $db, string $sql, array $params = []): ?array
    {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    /** All rows as associative arrays. */
    function db_rows(PDO $db, string $sql, array $params = []): array
    {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Single column of every row (e.g. a list of ids). */
    function db_column(PDO $db, string $sql, array $params = []): array
    {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }
}
