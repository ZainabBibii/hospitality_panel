<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";
require_once "../../config/uploads.php";

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'POST required']);
    exit;
}

$serviceId = (int) ($_POST['service_id'] ?? 0);

$exists = $db->prepare("SELECT COUNT(*) FROM services WHERE id = ?");
$exists->execute([$serviceId]);
if (!$serviceId || !$exists->fetchColumn()) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Service not found']);
    exit;
}

$errors = [];
$paths = upload_images($_FILES['images'] ?? null, 'services', 'service', $errors);

$insert = $db->prepare("
    INSERT INTO service_images (service_id, image_path, sort_order)
    VALUES (?, ?, 0)
");
foreach ($paths as $path) {
    $insert->execute([$serviceId, '/' . $path]);
}

echo json_encode([
    'success' => (bool) $paths,
    'message' => $paths ? count($paths) . ' image(s) uploaded' : 'No valid images were uploaded',
    'uploaded' => count($paths),
    'errors' => $errors,
]);
