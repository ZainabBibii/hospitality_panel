<?php
require_once "../../config/db.php";

if (empty($_GET['token'])) {
    die("Invalid verification link.");
}

$token = trim($_GET['token']);

$stmt = $db->prepare("
    SELECT id, full_name, status
    FROM users
    WHERE verification_token = ?
    LIMIT 1
");

$stmt->execute([$token]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    die("
    <h2>Invalid or expired verification link.</h2>
    <p>Please request a new verification email.</p>
    ");
}

/* Already Verified */
if ((int)$user['status'] === 1) {
    echo "
    <!DOCTYPE html>
    <html>
    <head>
    <meta charset='UTF-8'>
    <meta name='viewport' content='width=device-width,initial-scale=1'>
    <title>Already Verified</title>
    <style>
    body{
        font-family:Arial,sans-serif;
        background:#f4f6f9;
        display:flex;
        justify-content:center;
        align-items:center;
        height:100vh;
        margin:0;
    }
    .box{
        background:#fff;
        padding:40px;
        border-radius:14px;
        box-shadow:0 10px 25px rgba(0,0,0,.08);
        text-align:center;
        max-width:420px;
    }
    h1{color:#1EA7D7;}
    p{color:#666;}
    </style>
    </head>
    <body>
        <div class='box'>
            <h1>Already Verified</h1>
            <p>Your email address has already been confirmed.</p>
            <p>You can now sign in to your account anytime.</p>
        </div>
    </body>
    </html>
    ";
    exit;
}

/* Verify User */
$update = $db->prepare("
    UPDATE users
    SET status = 1,
        verification_token = NULL
    WHERE id = ?
");

$update->execute([$user['id']]);

echo "
<!DOCTYPE html>
<html>
<head>
<meta charset='UTF-8'>
<meta name='viewport' content='width=device-width,initial-scale=1'>
<title>Email Verified</title>

<style>
body{
    font-family:Arial,sans-serif;
    background:#f4f6f9;
    display:flex;
    justify-content:center;
    align-items:center;
    height:100vh;
    margin:0;
}

.box{
    background:#fff;
    padding:40px;
    border-radius:14px;
    box-shadow:0 10px 25px rgba(0,0,0,.08);
    text-align:center;
    max-width:430px;
}

.icon{
    width:70px;
    height:70px;
    border-radius:50%;
    background:#e8f8ef;
    color:#16a34a;
    font-size:36px;
    line-height:70px;
    margin:0 auto 20px;
}

h1{
    color:#1EA7D7;
    margin-bottom:10px;
}

p{
    color:#666;
    line-height:1.6;
    margin:8px 0;
}

.info{
    margin-top:18px;
    padding:14px;
    background:#f8fafc;
    border-radius:10px;
    font-size:14px;
    color:#555;
}
</style>
</head>

<body>
<div class='box'>

<div class='icon'>✓</div>

<h1>Email Verified 🎉</h1>

<p>Hello <strong>{$user['full_name']}</strong>,</p>

<p>Your email address has been successfully verified and your account is now active.</p>

<div class='info'>
You may now return to the mobile app and sign in using your registered email and password.
</div>

<p style='margin-top:18px;'>Thank you for joining DisNaija.</p>

</div>
</body>
</html>
";