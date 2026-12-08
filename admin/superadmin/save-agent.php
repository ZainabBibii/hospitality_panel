<?php
require_once "../../config/db.php";
require_once "../../admin/helpers/mailer.php";


if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $full_name = $_POST['full_name'];
    $username  = $_POST['username']; // ✅ NEW
    $email     = $_POST['email'];
    $phone     = $_POST['phone'];
    $password  = $_POST['password'];
    $state_id  = $_POST['state_id'];
    $lga_id    = $_POST['lga_id'] ?? null;
    $role      = 2; // State Admin

    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

    try {

        $stmt = $db->prepare("
            INSERT INTO users
            (full_name, username, email, phone, password, role, state_id, lga_id, status)
            VALUES
            (?, ?, ?, ?, ?, ?, ?, ?, 1)
        ");

        $stmt->execute([
            $full_name,
            $username,
            $email,
            $phone,
            $hashedPassword,
            $role,
            $state_id,
            $lga_id
        ]);
        
        $stmtState = $db->prepare("
    SELECT name
    FROM states
    WHERE id = ?
    LIMIT 1
");

$stmtState->execute([$state_id]);

$state_name = $stmtState->fetchColumn();


        // SEND EMAIL
       sendEmailTemplate(
    $db,
    "onboarding",
    "User Credentials",
    $email,
    [
        "name"       => $full_name,
        "username"   => $username,
        "email"      => $email,
        "password"   => $password,
        "state_name" => $state_name,
        "login_url"  => "https://dis-naija.com/login"
    ]
);

        header("Location: agents.php?success=added");
        exit;

    } catch (PDOException $e) {

        if ($e->getCode() == 23000) {
    header("Location: agents.php?error=duplicate");
    exit;
}
        
        if ($e->getCode() == 23000) {
            header("Location: agents.php?error=email_exists");
            exit;
        }

        header("Location: agents.php?error=server");
        exit;
    }
}