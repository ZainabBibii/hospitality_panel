<?php

require_once "../../config/db.php";
require_once "../../admin/helpers/mailer.php";

header('Content-Type: application/json');

$email = $_POST['email'] ?? '';

if (!$email) {
    echo json_encode([
        "success" => false,
        "message" => "Email required"
    ]);
    exit;
}

try {

    $mail = createMailer();

    $mail->addAddress($email);

    $mail->Subject = "SMTP Test Email";

    $mail->Body = "
        <h2>SMTP Test Successful</h2>
        <p>Your SMTP configuration is working correctly.</p>
        <p>Sent at: ".date("Y-m-d H:i:s")."</p>
    ";

    $mail->send();

    echo json_encode([
        "success" => true,
        "message" => "Test email sent successfully"
    ]);

} catch (Exception $e) {

    echo json_encode([
        "success" => false,
        "message" => $e->getMessage()
    ]);
}