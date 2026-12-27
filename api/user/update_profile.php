<?php
require_once "../../config/db.php";
require_once "../helpers/response.php";

$data = json_decode(file_get_contents("php://input"), true);

if (empty($data['token'])) {
    jsonResponse(false, "Your session has expired. Please log in again.");
    exit;
}

$token      = $data['token'];
// Empty values mean "leave unchanged".
$fullName   = trim((string) ($data['full_name'] ?? '')) ?: null;
$email      = strtolower(trim((string) ($data['email'] ?? ''))) ?: null;
$latitude   = $data['latitude'] ?? null;
$longitude  = $data['longitude'] ?? null;
$stateName  = $data['state_name'] ?? null;
$lgaName    = $data['lga_name'] ?? null;

try {

    // 🔍 Get user
    $stmt = $db->prepare("
        SELECT id FROM users 
        WHERE api_token = :token 
        AND token_expiry > NOW()
        LIMIT 1
    ");
    $stmt->execute(['token' => $token]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        jsonResponse(false, "Your session has expired. Please log in again.");
        exit;
    }

    $userId = $user['id'];

    if ($fullName !== null && mb_strlen($fullName) > 150) {
        jsonResponse(false, "Name is too long.", null, 422);
    }

    if ($email !== null) {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            jsonResponse(false, "Please enter a valid e-mail address.", null, 422);
        }
        $taken = $db->prepare("SELECT COUNT(*) FROM users WHERE LOWER(email) = ? AND id <> ?");
        $taken->execute([$email, $userId]);
        if ($taken->fetchColumn()) {
            jsonResponse(false, "This e-mail address is already used by another account.", null, 409);
        }
    }
    $stateId = null;
    $lgaId   = null;

    /* =========================
       HANDLE STATE (AUTO CREATE)
    ========================== */

    if (!empty($stateName)) {

        // Normalize name
        $stateName = trim($stateName);

        $stmt = $db->prepare("
            SELECT id FROM states 
            WHERE LOWER(name) = LOWER(:name)
            LIMIT 1
        ");
        $stmt->execute(['name' => $stateName]);
        $state = $stmt->fetch(PDO::FETCH_ASSOC);

        // Only link to an existing state – app users must not be able to
        // add new states to the admin lists.
        if ($state) {
            $stateId = $state['id'];
        }
    }

    /* =========================
       HANDLE LGA (AUTO CREATE)
    ========================== */

    if (!empty($lgaName) && $stateId) {

        $lgaName = trim($lgaName);

        $stmt = $db->prepare("
            SELECT id FROM lgas 
            WHERE LOWER(name) = LOWER(:name)
            AND state_id = :state_id
            LIMIT 1
        ");
        $stmt->execute([
            'name' => $lgaName,
            'state_id' => $stateId
        ]);
        $lga = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($lga) {
            $lgaId = $lga['id'];
        }
    }

    /* =========================
       UPDATE USER
    ========================== */

    $update = $db->prepare("
        UPDATE users
        SET 
            full_name = COALESCE(:name, full_name),
            email = COALESCE(:email, email),
            latitude = COALESCE(:latitude, latitude),
            longitude = COALESCE(:longitude, longitude),
            state_id = COALESCE(:state_id, state_id),
            lga_id = COALESCE(:lga_id, lga_id),
            updated_at = NOW()
        WHERE id = :id
    ");

    $update->execute([
        'name'      => $fullName,
        'email'     => $email,
        'latitude'  => $latitude,
        'longitude' => $longitude,
        'state_id'  => $stateId,
        'lga_id'    => $lgaId,
        'id'        => $userId
    ]);

    jsonResponse(true, "Profile updated successfully");

} catch (Throwable $e) {
    error_log('[update_profile] ' . $e->getMessage());
    jsonResponse(false, "Something went wrong on our side. Please try again in a few minutes.", null, 500);
}