<?php
/**
 * DisNaija – idempotent schema upgrades + app_settings helpers.
 *
 * ensureSchema() is called once per request from config/db.php. After the upgrade
 * has run, the cost is a single indexed SELECT on app_settings.
 *
 * Every step is safe to run more than once (IF NOT EXISTS / column checks), so a
 * partially applied upgrade simply completes on the next request.
 */

const DISNAIJA_SCHEMA_VERSION = 8;

/* =====================================================
   APP SETTINGS HELPERS
===================================================== */

function app_setting_get(PDO $db, string $key, $default = null)
{
    try {
        $stmt = $db->prepare("SELECT setting_value FROM app_settings WHERE setting_key = ? LIMIT 1");
        $stmt->execute([$key]);
        $value = $stmt->fetchColumn();
        return ($value === false || $value === null) ? $default : $value;
    } catch (Throwable $e) {
        return $default;
    }
}

function app_setting_set(PDO $db, string $key, $value): void
{
    $value = $value === null ? '' : (string) $value;

    $stmt = $db->prepare("SELECT COUNT(*) FROM app_settings WHERE setting_key = ?");
    $stmt->execute([$key]);

    if ((int) $stmt->fetchColumn() > 0) {
        $db->prepare("UPDATE app_settings SET setting_value = ? WHERE setting_key = ?")
            ->execute([$value, $key]);
    } else {
        $db->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?)")
            ->execute([$key, $value]);
    }
}

/** Inserts a setting only if it does not exist yet (never overwrites admin choices). */
function app_setting_default(PDO $db, string $key, $value): void
{
    $stmt = $db->prepare("SELECT COUNT(*) FROM app_settings WHERE setting_key = ?");
    $stmt->execute([$key]);
    if ((int) $stmt->fetchColumn() === 0) {
        $db->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?)")
            ->execute([$key, (string) $value]);
    }
}

/* =====================================================
   SCHEMA INTROSPECTION
===================================================== */

function schema_table_exists(PDO $db, string $table): bool
{
    $stmt = $db->prepare("
        SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
    ");
    $stmt->execute([$table]);
    return (int) $stmt->fetchColumn() > 0;
}

function schema_column_exists(PDO $db, string $table, string $column): bool
{
    $stmt = $db->prepare("
        SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?
    ");
    $stmt->execute([$table, $column]);
    return (int) $stmt->fetchColumn() > 0;
}

function schema_add_column(PDO $db, string $table, string $column, string $definition): void
{
    if (schema_table_exists($db, $table) && !schema_column_exists($db, $table, $column)) {
        $db->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
    }
}

/* =====================================================
   UPGRADE STEPS
===================================================== */

function ensureSchema(PDO $db): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    $current = (int) app_setting_get($db, 'schema_version', 0);
    if ($current >= DISNAIJA_SCHEMA_VERSION) {
        return;
    }

    // Serialise concurrent upgrades
    $locked = false;
    try {
        $locked = (int) $db->query("SELECT GET_LOCK('disnaija_schema_upgrade', 10)")->fetchColumn() === 1;
    } catch (Throwable $e) {
    }

    try {
        $current = (int) app_setting_get($db, 'schema_version', 0);

        /* ---------- v1: visibility, partner logos, certificates ---------- */
        if ($current < 1) {

            // Approved businesses were never shown to end users: the public API
            // required status='onboarded' (never set anywhere) and approvals did
            // not set is_public. Publish every approved business once.
            if (schema_column_exists($db, 'services', 'is_public')) {
                $db->exec("
                    UPDATE services
                    SET is_public = 1
                    WHERE status IN ('approved','onboarded')
                      AND (is_public IS NULL OR is_public = 0)
                ");
            }

            $db->exec("
                CREATE TABLE IF NOT EXISTS partner_logos (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    name VARCHAR(150) NOT NULL,
                    image_path VARCHAR(255) NOT NULL,
                    link_url VARCHAR(255) NULL,
                    sort_order INT NOT NULL DEFAULT 0,
                    is_active TINYINT(1) NOT NULL DEFAULT 1,
                    show_app_login TINYINT(1) NOT NULL DEFAULT 1,
                    show_app_home TINYINT(1) NOT NULL DEFAULT 1,
                    show_web_login TINYINT(1) NOT NULL DEFAULT 1,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    INDEX idx_partner_logos_active (is_active, sort_order)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");

            schema_add_column($db, 'services', 'certificate_path', "VARCHAR(255) NULL");
            schema_add_column($db, 'services', 'certificate_issued_at', "DATETIME NULL");
        }

        /* ---------- v2: verified bookings ---------- */
        if ($current < 2) {
            schema_add_column($db, 'bookings', 'payment_gateway', "VARCHAR(30) NULL");
            schema_add_column($db, 'bookings', 'payment_reference', "VARCHAR(191) NULL");
            schema_add_column($db, 'bookings', 'guest_name', "VARCHAR(150) NULL");
            schema_add_column($db, 'bookings', 'rooms_booked', "INT NOT NULL DEFAULT 1");
            schema_add_column($db, 'bookings', 'nights', "INT NULL");
            schema_add_column($db, 'bookings', 'paid_at', "DATETIME NULL");

            app_setting_default($db, 'booking_tax_percent', '0');
            app_setting_default($db, 'booking_hold_minutes', '30');
        }

        /* ---------- v3: configurable ABSSIN integration (postponed by default) ---------- */
        if ($current < 3) {
            app_setting_default($db, 'abssin_enabled', '0');
            app_setting_default($db, 'abssin_environment', 'sandbox');
            app_setting_default($db, 'abssin_sandbox_base_url', 'https://rgj.apis.ng/abia/sandbox/v1');
            app_setting_default($db, 'abssin_live_base_url', '');
            app_setting_default($db, 'abssin_auth_header', '');
            app_setting_default($db, 'abssin_auth_value', '');
            app_setting_default($db, 'abssin_timeout', '30');
            app_setting_default($db, 'abssin_endpoint_validate', '/bank/payments/validate-customer');
            app_setting_default($db, 'abssin_endpoint_individual', '/taxpayer/merchant-create-individual');
            app_setting_default($db, 'abssin_endpoint_non_individual', '/taxpayer/merchant-create-non-individual');
        }

        /* ---------- v4: manual payment reference used by State Admin "record payment" ---------- */
        if ($current < 4) {
            schema_add_column($db, 'bookings', 'reference', "VARCHAR(191) NULL");
        }

        /* ---------- v5: multi-choice / facility questionnaire answers ---------- */
        if ($current < 5) {
            schema_add_column($db, 'rating_questionnaire_answers', 'selected_option_ids', "TEXT NULL");
        }

        /* ---------- v6: one answer per question per business ----------
           There was no unique key, so "insert or update" added a new row on
           every save and the oldest row was read back. Keep the newest row
           of each pair and add the key. */
        if ($current < 6 && schema_table_exists($db, 'rating_questionnaire_answers')) {
            $db->exec("
                DELETE a FROM rating_questionnaire_answers a
                INNER JOIN rating_questionnaire_answers b
                    ON b.service_id = a.service_id
                   AND b.question_id = a.question_id
                   AND b.id > a.id
            ");
            $hasKey = (int) $db->query("
                SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
                WHERE TABLE_SCHEMA = DATABASE()
                  AND TABLE_NAME = 'rating_questionnaire_answers'
                  AND INDEX_NAME = 'uniq_service_question'
            ")->fetchColumn();
            if (!$hasKey) {
                $db->exec("ALTER TABLE rating_questionnaire_answers ADD UNIQUE KEY uniq_service_question (service_id, question_id)");
            }
        }

        /* ---------- v7: e-mail templates use the real company details ----------
           Some saved templates still said "Your Company" or used a
           sample support address. Only that wording changes; template
           placeholders such as {{BUSINESS_NAME}} are kept. */
        if ($current < 7 && schema_table_exists($db, 'notification_templates')) {
            $site = trim((string) app_setting_get($db, 'site_name', 'DisNaija')) ?: 'DisNaija';
            $company = $site . ' Hospitality Management';
            $support = trim((string) app_setting_get($db, 'support_email', '')) ?: 'support@dis-naija.com';
            $fix = function (string $text) use ($company, $support): string {
                $text = preg_replace('/[A-Za-z0-9._%+-]+@(your[-_ ]?company|yourdomain|example)(\.[a-z]+)+/i', $support, $text);
                return preg_replace('/\[\s*company(\s*name)?\s*\]|\byour\s+company(\s+name)?\b|@\s*your\s+company/i', $company, $text);
            };
            $rows = $db->query("SELECT id, subject, content FROM notification_templates")->fetchAll(PDO::FETCH_ASSOC);
            $update = $db->prepare("UPDATE notification_templates SET subject = ?, content = ? WHERE id = ?");
            foreach ($rows as $row) {
                $subject = $fix((string) $row['subject']);
                $content = $fix((string) $row['content']);
                if ($subject !== (string) $row['subject'] || $content !== (string) $row['content']) {
                    $update->execute([$subject, $content, $row['id']]);
                }
            }
        }

        /* ---------- v8: "Forgot password" codes ---------- */
        if ($current < 8) {
            $db->exec("
                CREATE TABLE IF NOT EXISTS password_resets (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    user_id INT NOT NULL,
                    code_hash VARCHAR(255) NOT NULL,
                    attempts TINYINT NOT NULL DEFAULT 0,
                    expires_at DATETIME NOT NULL,
                    created_at DATETIME NOT NULL,
                    KEY idx_user (user_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        }

        app_setting_set($db, 'schema_version', DISNAIJA_SCHEMA_VERSION);
    } catch (Throwable $e) {
        error_log('[DisNaija schema upgrade] ' . $e->getMessage());
    } finally {
        if ($locked) {
            try {
                $db->query("SELECT RELEASE_LOCK('disnaija_schema_upgrade')");
            } catch (Throwable $e) {
            }
        }
    }
}
