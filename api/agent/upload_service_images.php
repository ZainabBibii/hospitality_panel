<?php

require_once "../../config/db.php";
require_once "../helpers/response.php";

header("Content-Type: application/json");

try {

    // =====================================================
    // VALIDATE INPUT
    // =====================================================

    $token = trim($_POST["token"] ?? "");
    $service_id = trim($_POST["service_id"] ?? "");

    if (empty($token) || empty($service_id)) {

        jsonResponse(
            false,
            "Token and service_id required",
            null
        );

        exit;
    }

    // =====================================================
    // VALIDATE SERVICE ID
    // =====================================================

    if (!is_numeric($service_id)) {

        jsonResponse(
            false,
            "Invalid service_id",
            null
        );

        exit;
    }

    $service_id = (int)$service_id;

    // =====================================================
    // AUTH USER
    // =====================================================

    require_once __DIR__ . "/../helpers/agent_auth.php";

    // Sends AUTH_EXPIRED / FORBIDDEN so the app keeps the upload queued.
    $user = requireAgentToken($db, $token);

    // =====================================================
    // ROLE VALIDATION
    // =====================================================

    if ((int)$user["role"] !== 3) {

        jsonResponse(
            false,
            "Access denied",
            null
        );

        exit;
    }

    // =====================================================
    // CHECK SERVICE EXISTS
    // =====================================================

    $serviceStmt = $db->prepare("
        SELECT id
        FROM services
        WHERE id = ?
        LIMIT 1
    ");

    $serviceStmt->execute([$service_id]);

    $service = $serviceStmt->fetch(PDO::FETCH_ASSOC);

    if (!$service) {

        jsonResponse(
            false,
            "This business could not be found. It may have been removed.",
            null
        );

        exit;
    }

    // =====================================================
    // CHECK FILES
    // =====================================================

    if (
        !isset($_FILES["images"]) ||
        empty($_FILES["images"]["name"][0])
    ) {

        jsonResponse(
            false,
            "No images uploaded",
            null
        );

        exit;
    }

    // =====================================================
    // CONFIG
    // =====================================================

    $uploadDir = __DIR__ . "/../../uploads/services/";

    if (!is_dir($uploadDir)) {

        mkdir(
            $uploadDir,
            0777,
            true
        );
    }

    $allowedExtensions = [
        "jpg",
        "jpeg",
        "png",
        "webp"
    ];

    $maxSize = 5 * 1024 * 1024;

    $files = $_FILES["images"];

    $uploadedImages = [];
    $failedImages = [];

    // =====================================================
    // START TRANSACTION
    // =====================================================

    $db->beginTransaction();

    // =====================================================
    // PROCESS FILES
    // =====================================================

    $totalFiles = count($files["name"]);

    for ($i = 0; $i < $totalFiles; $i++) {

        try {

            // =============================================
            // FILE ERROR
            // =============================================

            if ($files["error"][$i] !== 0) {

                $failedImages[] = [
                    "file" => $files["name"][$i],
                    "reason" => "Upload error"
                ];

                continue;
            }

            $originalName = $files["name"][$i];
            $tmpPath = $files["tmp_name"][$i];
            $size = $files["size"][$i];

            // =============================================
            // EXTENSION
            // =============================================

            $extension = strtolower(
                pathinfo(
                    $originalName,
                    PATHINFO_EXTENSION
                )
            );

            if (
                !in_array(
                    $extension,
                    $allowedExtensions
                )
            ) {

                $failedImages[] = [
                    "file" => $originalName,
                    "reason" => "Invalid file type"
                ];

                continue;
            }

            // =============================================
            // FILE SIZE
            // =============================================

            if ($size > $maxSize) {

                $failedImages[] = [
                    "file" => $originalName,
                    "reason" => "File too large"
                ];

                continue;
            }

            // =============================================
            // MIME VALIDATION
            // =============================================

            $mime = mime_content_type($tmpPath);

            if (
                !str_starts_with($mime, "image/")
            ) {

                $failedImages[] = [
                    "file" => $originalName,
                    "reason" => "Invalid image"
                ];

                continue;
            }

            // =============================================
            // GENERATE FILE NAME
            // =============================================

            $newName =
                uniqid("service_", true)
                . "_"
                . time()
                . "."
                . $extension;

            $destination =
                $uploadDir . $newName;

            // =============================================
            // MOVE FILE
            // =============================================

            $moved = move_uploaded_file(
                $tmpPath,
                $destination
            );

            if (!$moved) {

                $failedImages[] = [
                    "file" => $originalName,
                    "reason" => "Failed to move file"
                ];

                continue;
            }

            // =============================================
            // DB PATH
            // =============================================

            $dbPath =
                "/uploads/services/" . $newName;

            // =============================================
            // INSERT IMAGE
            // =============================================

            $insertStmt = $db->prepare("
                INSERT INTO service_images
                (
                    service_id,
                    image_path,
                    sort_order
                )
                VALUES (?, ?, ?)
            ");

            $insertStmt->execute([
                $service_id,
                $dbPath,
                $i
            ]);

            // =============================================
            // SUCCESS
            // =============================================

            $uploadedImages[] = [
                "path" => $dbPath
            ];

        } catch (Exception $e) {

            $failedImages[] = [
                "file" => $files["name"][$i] ?? "unknown",
                "reason" => $e->getMessage()
            ];
        }
    }

    // =====================================================
    // NO SUCCESSFUL IMAGES
    // =====================================================

    if (empty($uploadedImages)) {

        $db->rollBack();

        jsonResponse(
            false,
            "No valid images uploaded",
            [
                "uploaded" => [],
                "failed" => $failedImages
            ]
        );

        exit;
    }

    // =====================================================
    // COMMIT
    // =====================================================

    $db->commit();

    // =====================================================
    // RESPONSE
    // =====================================================

    jsonResponse(
        true,
        "Images uploaded successfully",
        [
            "service_id" => $service_id,
            "uploaded_count" => count($uploadedImages),
            "failed_count" => count($failedImages),
            "uploaded" => $uploadedImages,
            "failed" => $failedImages
        ]
    );

} catch (PDOException $e) {

    if ($db->inTransaction()) {
        $db->rollBack();
    }

    jsonResponse(
        false,
        "Database error: " . $e->getMessage(),
        null
    );

} catch (Exception $e) {

    if ($db->inTransaction()) {
        $db->rollBack();
    }

    jsonResponse(
        false,
        $e->getMessage(),
        null
    );
}