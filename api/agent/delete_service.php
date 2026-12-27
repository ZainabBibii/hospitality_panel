<?php
/**
 * Agent – delete a business record the agent created that has not been approved/paid.
 * The business owner's account created with it is deleted too, unless that
 * owner still has another business.
 *
 * POST JSON: { token, service_id }
 */

ini_set('display_errors', 0);
header("Content-Type: application/json");

require_once __DIR__ . "/../../config/db.php";

function deleteServiceResponse(bool $status, string $message, int $code = 200): void
{
    http_response_code($code);
    echo json_encode(["status" => $status, "message" => $message]);
    exit;
}

$data = json_decode(file_get_contents("php://input"), true) ?: [];

$token = trim((string) ($data["token"] ?? ($_POST["token"] ?? "")));
$serviceId = (int) ($data["service_id"] ?? ($_POST["service_id"] ?? 0));

if ($token === "" || $serviceId <= 0) {
    deleteServiceResponse(false, "This business could not be identified. Please log in again and try again.", 422);
}

try {
    $stmt = $db->prepare("
        SELECT id, role FROM users
        WHERE api_token = ? AND token_expiry > NOW() AND status = 1
        LIMIT 1
    ");
    $stmt->execute([$token]);
    $agent = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$agent || (int) $agent["role"] !== 3) {
        deleteServiceResponse(false, "Your session has expired. Please log in again.", 401);
    }

    $stmt = $db->prepare("SELECT id, agent_id, owner_id, status, payment_status FROM services WHERE id = ? LIMIT 1");
    $stmt->execute([$serviceId]);
    $service = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$service) {
        // Already gone – deleting is idempotent for the app's offline queue.
        deleteServiceResponse(true, "Service already deleted");
    }

    if ((int) $service["agent_id"] !== (int) $agent["id"]) {
        deleteServiceResponse(false, "You can only delete services you created", 403);
    }

    if (in_array($service["status"], ["approved", "onboarded"], true) || $service["payment_status"] === "paid") {
        deleteServiceResponse(false, "Approved or paid services cannot be deleted. Contact your State Administrator.", 409);
    }

    $db->beginTransaction();

    foreach ([
        "DELETE FROM rating_questionnaire_answers WHERE service_id = ?",
        "DELETE FROM service_dynamic_values WHERE service_id = ?",
        "DELETE FROM service_images WHERE service_id = ?",
        "DELETE FROM service_facilities WHERE service_id = ?",
        "DELETE FROM service_room_categories WHERE service_id = ?",
        "DELETE FROM rating_history_logs WHERE service_id = ?",
    ] as $sql) {
        try {
            $db->prepare($sql)->execute([$serviceId]);
        } catch (PDOException $e) {
            // Table may not exist on older installs – ignore.
        }
    }

    $db->prepare("DELETE FROM services WHERE id = ? AND agent_id = ?")->execute([$serviceId, $agent["id"]]);

    // The business owner account created for this business.
    $ownerDeleted = false;
    $ownerId = (int) ($service["owner_id"] ?? 0);
    if ($ownerId > 0) {
        $others = $db->prepare("SELECT COUNT(*) FROM services WHERE owner_id = ?");
        $others->execute([$ownerId]);
        if ((int) $others->fetchColumn() === 0) {
            try {
                $del = $db->prepare("DELETE FROM users WHERE id = ? AND role = 4");
                $del->execute([$ownerId]);
                $ownerDeleted = $del->rowCount() > 0;
            } catch (PDOException $e) {
                // Owner still referenced elsewhere (payments, bookings …): keep it.
                error_log("[delete_service] owner $ownerId kept: " . $e->getMessage());
            }
        }
    }

    $db->commit();

    deleteServiceResponse(true, $ownerDeleted
        ? "Business and its owner account deleted"
        : "Business deleted");
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    error_log("[delete_service] " . $e->getMessage());
    deleteServiceResponse(false, "Could not delete service. Please try again.", 500);
}
