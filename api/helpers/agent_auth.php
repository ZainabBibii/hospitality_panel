<?php
/**
 * Shared authentication for agent sync endpoints.
 *
 * Returns the agent row, or sends a JSON error with a machine-readable
 * error_code the mobile app uses to decide whether to retry:
 *   AUTH_EXPIRED → ask the agent to log in again (queue is kept, not marked failed)
 *   FORBIDDEN    → wrong account type
 */

function agentAuthFail(string $message, string $code, int $http): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($http);
    header("Content-Type: application/json");
    echo json_encode(["status" => false, "message" => $message, "error_code" => $code, "data" => null]);
    exit;
}

function requireAgentToken(PDO $db, ?string $token): array
{
    $token = trim((string) $token);
    if ($token === '') {
        agentAuthFail("Your session has expired. Please log in again to sync.", "AUTH_EXPIRED", 401);
    }

    $stmt = $db->prepare("
        SELECT id, full_name, email, role, state_id
        FROM users
        WHERE api_token = ? AND token_expiry > NOW() AND status = 1
        LIMIT 1
    ");
    $stmt->execute([$token]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        agentAuthFail("Your session has expired. Please log in again to sync.", "AUTH_EXPIRED", 401);
    }
    if ((int) $user['role'] !== 3) {
        agentAuthFail("Only field agents can do this.", "FORBIDDEN", 403);
    }

    return $user;
}

/** Ensures the service exists and was registered by this agent. */
function requireAgentService(PDO $db, array $agent, int $serviceId): array
{
    $stmt = $db->prepare("SELECT * FROM services WHERE id = ? LIMIT 1");
    $stmt->execute([$serviceId]);
    $service = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$service) {
        agentAuthFail("This business could not be found. It may have been removed.", "SERVICE_NOT_FOUND", 404);
    }
    if ((int) $service['agent_id'] !== (int) $agent['id']) {
        agentAuthFail("This service was registered by another agent.", "FORBIDDEN", 403);
    }

    return $service;
}
