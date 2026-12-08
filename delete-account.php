<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
require_once "config/db.php";

$message = "";

try {

    if ($_SERVER["REQUEST_METHOD"] === "POST") {

        $email = trim($_POST['email'] ?? '');

        if ($email === "") {
            $message = "Please enter your email address.";
        } else {

            $stmt = $db->prepare("SELECT id, full_name FROM users WHERE email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user) {

                $delete = $db->prepare("DELETE FROM users WHERE id = ?");
                $delete->execute([$user['id']]);

                $message = "Your account and associated data have been successfully deleted.";

            } else {
                $message = "No account found with this email.";
            }
        }
    }

} catch (Exception $e) {
    $message = "An error occurred. Please try again later.";
}
?>

<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<title>Delete Account - DisNaija App</title>

<style>

body{
font-family: Arial, sans-serif;
background:#f5f6fa;
margin:0;
padding:0;
}

.container{
max-width:700px;
margin:60px auto;
background:#fff;
padding:40px;
border-radius:8px;
box-shadow:0 0 15px rgba(0,0,0,0.1);
}

h1{
text-align:center;
color:#333;
}

p{
line-height:1.6;
color:#555;
}

ul{
line-height:1.8;
}

form{
margin-top:30px;
}

input{
width:100%;
padding:12px;
margin:10px 0;
border:1px solid #ccc;
border-radius:4px;
}

button{
background:#e53935;
color:#fff;
border:none;
padding:12px 20px;
cursor:pointer;
border-radius:4px;
font-size:16px;
}

button:hover{
background:#c62828;
}

.message{
margin-top:20px;
font-weight:bold;
color:#2e7d32;
}

</style>

</head>

<body>

<div class="container">

<h1>Delete Your Account</h1>

<p>
This page allows users of the <strong>DisNaija App</strong> to request deletion of their account and associated personal data.
</p>

<p>
If you would like to delete your account and remove your personal information from our system, please enter the email address associated with your account below and submit the request.
</p>

<p><strong>Data that will be deleted:</strong></p>

<ul>
<li>Full Name</li>
<li>Email Address</li>
<li>Phone Number</li>
<li>Profile Image</li>
<li>Location Data (Latitude / Longitude)</li>
<li>Username</li>
<li>API Tokens</li>
<li>Login History</li>
</ul>

<p><strong>Data Retention:</strong></p>

<p>
Once your request is submitted, your account and associated personal data will be permanently deleted from our system.
Some minimal data may be retained for legal or security purposes if required by law.
</p>

<form method="POST">

<label>Email Address</label>
<input type="email" name="email" required>

<button type="submit">Delete My Account</button>

</form>

<?php if(!empty($message)): ?>
<div class="message"><?php echo htmlspecialchars($message); ?></div>
<?php endif; ?>

</div>

</body>
</html>