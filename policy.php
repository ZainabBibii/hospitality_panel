<?php
require_once "config/db.php";

/* ==========================
   LOAD APP SETTINGS
========================== */

$settings = [];

$stmt = $db->query("SELECT setting_key, setting_value FROM app_settings");

while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

/* ==========================
   LOAD POLICY
========================== */

$type = $_GET['type'] ?? 'privacy';

$stmt = $db->prepare("
SELECT *
FROM policies
WHERE type = ?
AND is_active = 1
LIMIT 1
");

$stmt->execute([$type]);

$policy = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$policy) {
    echo "Policy not found.";
    exit;
}

$pageTitle = ucfirst($policy['type']);

$siteName = $settings['business_name'] ?? 'DisNaija';
$tagline = $settings['business_tagline'] ?? '';
$logo = $settings['logo_path'] ?? '/assets/img/logo.png';
$primaryColor = $settings['primary_color'] ?? '#1173d4';
$secondaryColor = $settings['secondary_color'] ?? '#6c757d';
$contactEmail = $settings['contact_email'] ?? '';
$website = $settings['website'] ?? '';

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="utf-8">

<title>
<?= htmlspecialchars($pageTitle) ?> | <?= htmlspecialchars($siteName) ?>
</title>

<meta name="viewport" content="width=device-width, initial-scale=1">

<link rel="stylesheet" href="/assets/css/adminlte.css">

<style>

body{
background:#f4f6f9;
font-family:"Source Sans 3",sans-serif;
margin:0;
}

/* HEADER */

.site-header{
background:<?= $primaryColor ?>;
color:white;
padding:20px 0;
}

.header-container{
max-width:1100px;
margin:auto;
display:flex;
align-items:center;
justify-content:space-between;
padding:0 20px;
}

.site-brand{
display:flex;
align-items:center;
gap:12px;
}

.site-brand img{
height:45px;
}

.site-brand h1{
font-size:22px;
margin:0;
font-weight:600;
}

.tagline{
font-size:13px;
opacity:0.9;
}

/* POLICY */

.policy-wrapper{
max-width:900px;
margin:40px auto;
background:white;
padding:40px;
border-radius:10px;
box-shadow:0 4px 20px rgba(0,0,0,0.08);
}

.policy-title{
font-size:30px;
font-weight:600;
margin-bottom:5px;
}

.policy-meta{
color:#777;
margin-bottom:30px;
font-size:14px;
}

.policy-content{
font-size:16px;
line-height:1.8;
color:#333;
}

.policy-content h1,
.policy-content h2,
.policy-content h3{
margin-top:30px;
margin-bottom:10px;
font-weight:600;
}

.policy-content ul{
padding-left:22px;
}

.policy-content li{
margin-bottom:8px;
}

/* FOOTER */

.site-footer{
text-align:center;
padding:30px;
font-size:14px;
color:#777;
margin-top:40px;
}

.home-link{
color:white;
text-decoration:none;
font-weight:500;
}

</style>

</head>

<body>


<!-- HEADER -->

<header class="site-header">

<div class="header-container">

<div class="site-brand">

<img src="<?= htmlspecialchars($logo) ?>">

<div>

<h1><?= htmlspecialchars($siteName) ?></h1>

<div class="tagline">
<?= htmlspecialchars($tagline) ?>
</div>

</div>

</div>

<div>
<a href="/" class="home-link">Home</a>
</div>

</div>

</header>


<!-- POLICY CONTENT -->

<div class="policy-wrapper">

<div class="policy-title">
<?= htmlspecialchars($pageTitle) ?>
</div>

<div class="policy-meta">
Version <?= htmlspecialchars($policy['version']) ?>
•
Effective <?= htmlspecialchars($policy['effective_date']) ?>
</div>

<div class="policy-content">

<?= $policy['content'] ?>

</div>

</div>


<!-- FOOTER -->

<footer class="site-footer">

© <?= date('Y') ?> <?= htmlspecialchars($siteName) ?>  
<br>
<?= htmlspecialchars($contactEmail) ?>  
<br>
<?= htmlspecialchars($website) ?>

</footer>


</body>

</html>