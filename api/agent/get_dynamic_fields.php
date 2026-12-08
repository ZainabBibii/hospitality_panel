<?php

header("Content-Type: application/json");

require_once "../../config/db.php";

$categoryId = intval($_GET['category_id'] ?? 0);

if (!$categoryId) {
    echo json_encode([
        "status" => false,
        "message" => "Category ID required"
    ]);
    exit;
}

$stmt = $db->prepare("
    SELECT *
    FROM service_form_fields
    WHERE category_id=?
    AND status=1
    ORDER BY sort_order ASC
");

$stmt->execute([$categoryId]);

$fields = $stmt->fetchAll(PDO::FETCH_ASSOC);

foreach ($fields as &$field) {

    $field['options'] = [];

    if (
        $field['field_type'] === 'dropdown' ||
        $field['field_type'] === 'radio' ||
        $field['field_type'] === 'checkbox'
    ) {

        $optStmt = $db->prepare("
            SELECT
                id,
                option_label,
                option_value
            FROM service_form_field_options
            WHERE field_id=?
            AND status=1
            ORDER BY sort_order ASC
        ");

        $optStmt->execute([$field['id']]);

        $field['options'] = $optStmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

echo json_encode([
    "status" => true,
    "data" => $fields
]);