<?php
require_once "../../config/db.php";
require_once "../helpers/response.php";
require_once "../../config/uploads.php";

if (empty($_POST['token']) || empty($_FILES['image'])) {
    jsonResponse(false, "Please choose an image to upload.");
}

$token = $_POST['token'];

try {

    // 🔍 Verify user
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
    }

    $userId = $user['id'];

    try {
        $dbPath = "/" . upload_image($_FILES['image'], 'profile', 'profile_' . (int) $userId);
    } catch (UploadException $e) {
        jsonResponse(false, $e->getMessage(), null, 422);
    }

    // 🔄 Update database
    $update = $db->prepare("
        UPDATE users
        SET profile_image = :image,
            updated_at = NOW()
        WHERE id = :id
    ");

    $update->execute([
        'image' => $dbPath,
        'id' => $userId
    ]);

    jsonResponse(true, "Profile image updated", [
        "profile_image" => $dbPath
    ]);

} catch (Throwable $e) {
    error_log('[upload_profile_image] ' . $e->getMessage());
    jsonResponse(false, "Something went wrong on our side. Please try again in a few minutes.", null, 500);
}