<?php
require_once "../../config/db.php";
require_once "../helpers/response.php";

$data = json_decode(file_get_contents("php://input"), true);

if (empty($data['token'])) {
    jsonResponse(false, "Token required");
    exit;
}

$token      = $data['token'];
$fullName   = $data['full_name'] ?? null;
$email      = $data['email'] ?? null;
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
        jsonResponse(false, "Unauthorized");
        exit;
    }

    $userId = $user['id'];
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

        if ($state) {
            $stateId = $state['id'];
        } else {
            $insert = $db->prepare("
                INSERT INTO states (name, status, created_at)
                VALUES (:name, 1, NOW())
            ");
            $insert->execute(['name' => $stateName]);
            $stateId = $db->lastInsertId();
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
        } else {
            $insert = $db->prepare("
                INSERT INTO lgas (state_id, name, status, created_at)
                VALUES (:state_id, :name, 1, NOW())
            ");
            $insert->execute([
                'state_id' => $stateId,
                'name' => $lgaName
            ]);
            $lgaId = $db->lastInsertId();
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

} catch (Exception $e) {
    jsonResponse(false, "Server error");
}