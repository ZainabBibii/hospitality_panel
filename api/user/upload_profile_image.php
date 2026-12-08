<?php
require_once "../../config/db.php";
require_once "../helpers/response.php";

if (empty($_POST['token']) || empty($_FILES['image'])) {
    jsonResponse(false, "Token and image required");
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
        jsonResponse(false, "Unauthorized");
    }

    $userId = $user['id'];

    // 📁 Upload directory
    $uploadDir = "../../uploads/profile/";
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }

    $file = $_FILES['image'];
    $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename = "profile_" . time() . "_" . $userId . "." . $ext;

    $targetPath = $uploadDir . $filename;

    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        jsonResponse(false, "Image upload failed");
    }

    $dbPath = "/uploads/profile/" . $filename;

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

} catch (Exception $e) {
    jsonResponse(false, "Server error");
}