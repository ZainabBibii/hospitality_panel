<?php
/**
 * DisNaija – ABSSIN (Edric) integration configuration.
 *
 * Everything the integration needs is stored in app_settings and edited from
 * Super Admin → System Settings → ABSSIN Integration, so switching from the
 * sandbox to the live API needs no code change or redeploy.
 *
 * The integration is OFF by default (postponed until the live API is available).
 * When it is off, agents onboard businesses without ABSSIN validation.
 */

require_once __DIR__ . '/schema.php';

function abssin_config(PDO $db): array
{
    $environment = app_setting_get($db, 'abssin_environment', 'sandbox') === 'live' ? 'live' : 'sandbox';

    $baseUrl = $environment === 'live'
        ? (string) app_setting_get($db, 'abssin_live_base_url', '')
        : (string) app_setting_get($db, 'abssin_sandbox_base_url', 'https://rgj.apis.ng/abia/sandbox/v1');

    return [
        'enabled' => app_setting_get($db, 'abssin_enabled', '0') === '1',
        'environment' => $environment,
        'base_url' => rtrim(trim($baseUrl), '/'),
        'auth_header' => trim((string) app_setting_get($db, 'abssin_auth_header', '')),
        'auth_value' => (string) app_setting_get($db, 'abssin_auth_value', ''),
        'timeout' => max(5, min(120, (int) app_setting_get($db, 'abssin_timeout', 30))),
        'endpoints' => [
            'validate' => (string) app_setting_get($db, 'abssin_endpoint_validate', '/bank/payments/validate-customer'),
            'individual' => (string) app_setting_get($db, 'abssin_endpoint_individual', '/taxpayer/merchant-create-individual'),
            'non_individual' => (string) app_setting_get($db, 'abssin_endpoint_non_individual', '/taxpayer/merchant-create-non-individual'),
        ],
    ];
}

/** True when the integration is switched on globally and has a usable base URL. */
function abssin_is_active(PDO $db): bool
{
    $cfg = abssin_config($db);
    return $cfg['enabled'] && $cfg['base_url'] !== '';
}

/** True when ABSSIN validation must be performed for businesses in this state. */
function abssin_required_for_state(PDO $db, ?int $stateId): bool
{
    if (!$stateId || !abssin_is_active($db)) {
        return false;
    }

    try {
        $stmt = $db->prepare("SELECT enabled FROM edric_api_enabled_states WHERE state_id = ? LIMIT 1");
        $stmt->execute([$stateId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row !== false && (int) $row['enabled'] === 1;
    } catch (Throwable $e) {
        error_log('[ABSSIN] state lookup failed: ' . $e->getMessage());
        return false;
    }
}

/** Full URL for a configured endpoint key (validate | individual | non_individual). */
function abssin_url(PDO $db, string $endpointKey, ?string $fallbackPath = null): string
{
    $cfg = abssin_config($db);
    $path = $cfg['endpoints'][$endpointKey] ?? $fallbackPath ?? '';
    return $cfg['base_url'] . '/' . ltrim($path, '/');
}

/** HTTP headers for ABSSIN requests, including the optional auth header. */
function abssin_headers(PDO $db, array $extra = []): array
{
    $cfg = abssin_config($db);

    $headers = [
        'Accept: application/json',
        'Content-Type: application/json',
    ];

    if ($cfg['auth_header'] !== '' && $cfg['auth_value'] !== '') {
        $headers[] = $cfg['auth_header'] . ': ' . $cfg['auth_value'];
    }

    return array_merge($headers, $extra);
}

/** Standard "integration is off" JSON response used by every ABSSIN endpoint. */
function abssin_disabled_response(): void
{
    http_response_code(200);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => true,
        'status' => true,
        'message' => 'ABSSIN integration is not active yet. You can continue without ABSSIN validation.',
        'abssin_required' => false,
        'abssin_active' => false,
        'validated' => false,
        'customer' => null,
    ]);
    exit;
}

/** Optional auth header line(s) for code that builds its own header array. */
function abssin_auth_header_lines(): array
{
    global $db;
    if (!$db instanceof PDO) {
        return [];
    }
    $cfg = abssin_config($db);
    return ($cfg['auth_header'] !== '' && $cfg['auth_value'] !== '')
        ? [$cfg['auth_header'] . ': ' . $cfg['auth_value']]
        : [];
}
