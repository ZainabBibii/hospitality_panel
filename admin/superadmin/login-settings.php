<?php

$page_title = "Login Screen Settings";

require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

/* =========================
   LOAD SETTINGS
========================= */

$stmt = $db->query("SELECT setting_key, setting_value FROM app_settings");
$settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

function s($key,$default=''){
    global $settings;
    return $settings[$key] ?? $default;
}

/* =========================
   SAVE SETTINGS
========================= */

if($_SERVER['REQUEST_METHOD']=='POST'){

$stmt = $db->prepare("
INSERT INTO app_settings (setting_key,setting_value)
VALUES (?,?)
ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
");

if(!empty($_POST['settings'])){
foreach($_POST['settings'] as $k=>$v){
$stmt->execute([$k, trim($v)]);
}
}

/* Upload Logo */

if(!empty($_FILES['login_logo']['name'])){

    $dir = "../../uploads/system/";
    if(!is_dir($dir)) mkdir($dir,0777,true);

    $ext = pathinfo($_FILES['login_logo']['name'], PATHINFO_EXTENSION);
    $file = "login_logo.".$ext;

    move_uploaded_file($_FILES['login_logo']['tmp_name'],$dir.$file);

    $stmt->execute(["login_logo","/uploads/system/".$file]);
}

/* Upload Background */

if(!empty($_FILES['login_bg']['name'])){

$dir = "../../uploads/system/";
if(!is_dir($dir)) mkdir($dir,0777,true);

$ext = pathinfo($_FILES['login_bg']['name'], PATHINFO_EXTENSION);
$file = "login_bg.".$ext;

move_uploaded_file($_FILES['login_bg']['tmp_name'],$dir.$file);

$stmt->execute(["login_bg","/uploads/system/".$file]);
}

header("Location: login-settings.php?success=1");
exit;
}

include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";
?>

<style>

.builder-wrapper{
display:grid;
grid-template-columns:420px 1fr;
gap:25px;
}

.preview-box{
border-radius:10px;
padding:20px;
height:600px;
display:flex;
align-items:center;
justify-content:center;
background-size:cover;
background-position:center;
}

.login-preview{
width:360px;
border-radius:18px;
box-shadow:0 10px 30px rgba(0,0,0,0.15);
text-align:center;
}

.login-preview h3{
font-weight:600;
margin-bottom:5px;
}

.login-preview p{
font-size:14px;
opacity:.7;
}

.preview-btn{
width:100%;
margin-top:15px;
padding:12px;
border:none;
border-radius:10px;
color:white;
font-weight:600;
}

.bg-preview{
width:100%;
height:120px;
border-radius:8px;
background-size:cover;
background-position:center;
margin-top:10px;
border:1px solid #ddd;
}

.drop-zone{
border:2px dashed #ccc;
border-radius:8px;
padding:15px;
text-align:center;
cursor:pointer;
}

 #previewIcon {
    width: 55px;
    height: 55px;
    background: white;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 4px 10px rgba(0, 0, 0, 0.15);
}

#previewSite {
    font-size: 26px;
    font-weight: 700;
    color: white;
    margin: 0;
}

#previewTagline{
    font-size: 14px;
    color: rgba(255, 255, 255, 0.9);
    margin: 0;
}

.login-card-header {
    background: linear-gradient(135deg, #1173d4 0%, #0d5cb6 100%);
    color: white;
    padding: 28px;
    text-align: center;
    border-radius: 10px 10px 0 0;
}

.login-card-body {
    padding: 35px;
    border-radius: 0 0 10px 10px;
}

</style>

<main class="app-main">

<div class="app-content-header">
<div class="container-fluid">
<h3>Login Page Builder</h3>
<p>Design your login screen visually</p>
</div>
</div>

<div class="container-fluid">

<?php if(isset($_GET['success'])): ?>
<div class="alert alert-success">Settings saved</div>
<?php endif; ?>

<form method="POST" enctype="multipart/form-data">

<div class="builder-wrapper">

<!-- SETTINGS -->

<div class="card">

<div class="card-header">
<h5>Design Settings</h5>
</div>

<div class="card-body">
    
<label>Site Name</label>
<input type="text"
class="form-control"
id="siteNameInput"
name="settings[business_name]"
value="<?= s('business_name','DisNaija') ?>">

<br>

<label>Tagline</label>
<input type="text"
class="form-control"
id="taglineInput"
name="settings[business_tagline]"
value="<?= s('business_tagline','Hospitality Rating') ?>">

<br>

<label>Login Logo</label>

<div class="drop-zone" id="logoDrop">
Click or drag logo here
<input type="file" name="login_logo" id="logoUpload" hidden>
</div>

<div class="bg-preview"
id="logoPreview"
style="background-image:url('<?= s('login_logo') ?>');
height:80px;width:80px;margin:auto;">
</div>

<br>

<label>Login Heading</label>
<input type="text" class="form-control"
id="headingInput"
name="settings[login_heading]"
value="<?= s('login_heading') ?>">

<br>

<label>Login Subtitle</label>
<input type="text" class="form-control"
id="subtitleInput"
name="settings[login_subtitle]"
value="<?= s('login_subtitle') ?>">

<br>

<label>Button Text</label>
<input type="text" class="form-control"
id="btnTextInput"
name="settings[login_button_text]"
value="<?= s('login_button_text') ?>">

<br>

<label>Button & Header Color</label>
<input type="color"
class="form-control form-control-color"
id="btnColorInput"
name="settings[login_button_color]"
value="<?= s('login_button_color','#1173d4') ?>">

<br>

<label>Card Color</label>
<input type="color"
class="form-control form-control-color"
id="cardColorInput"
name="settings[login_card_color]"
value="<?= s('login_card_color','#ffffff') ?>">

<br>

<label>Gradient Color 1</label>
<input type="color"
class="form-control form-control-color"
id="grad1"
name="settings[login_gradient1]"
value="<?= s('login_gradient1','#1173d4') ?>">

<br>

<label>Gradient Color 2</label>
<input type="color"
class="form-control form-control-color"
id="grad2"
name="settings[login_gradient2]"
value="<?= s('login_gradient2','#0d5cb6') ?>">

<br>

<label>Gradient 1 Opacity</label>
<input type="range"
min="0"
max="100"
id="grad1Opacity"
name="settings[login_gradient1_opacity]"
value="<?= s('login_gradient1_opacity',85) ?>"
class="form-range">

<br>

<label>Gradient 2 Opacity</label>
<input type="range"
min="0"
max="100"
id="grad2Opacity"
name="settings[login_gradient2_opacity]"
value="<?= s('login_gradient2_opacity',90) ?>"
class="form-range">

<br>

<label>Background Image</label>

<div class="drop-zone" id="dropZone">
Drag image here or click to upload
<input type="file" name="login_bg" id="bgUpload" hidden>
</div>

<div class="bg-preview"
id="bgPreview"
style="background-image:url('<?= s('login_bg') ?>')"></div>

</div>

<div class="card-footer text-end">
<button class="btn btn-primary">Save Design</button>
</div>

</div>

<!-- PREVIEW -->

<div class="preview-box flex" style="flex-direction:column;"
id="previewBackground"
style="background-image:url('<?= s('login_bg') ?>')">
    
    <div style="margin-bottom:15px; align-items:center; gap: 20px;" class="flex">

<div style="font-size:30px;margin-bottom:5px;">
<img id="previewLogo"
src="<?= s('login_logo') ?>"
style="width:60px;height:60px;object-fit:contain;background:white;padding:8px;border-radius:10px;">
</div>

<div>
<h3 id="previewSite"><?= s('business_name','DisNaija') ?></h3>
<p id="previewTagline"><?= s('business_tagline','Hospitality Rating') ?></p>
</div>
</div>

<div class="login-preview"
id="previewCard"
style="background:<?= s('login_card_color','#ffffff') ?>">

<div class="login-card-header" style="background:<?= s('login_button_color','#1173d4') ?>">
    
<h4 id="previewHeading"><?= s('login_heading') ?></h4>
<p id="previewSubtitle"><?= s('login_subtitle') ?></p>
</div>

<div class="login-card-body">
   <input type="text" class="form-control mb-2" placeholder="Username">
<input type="password" class="form-control" placeholder="Password">

<button type="button"
class="preview-btn"
id="previewButton"
style="background:<?= s('login_button_color','#1173d4') ?>">

<?= s('login_button_text') ?>

</button>  
</div>

</div>

</div>

</div>

</form>

</div>

</main>

<script>

/* HEX → RGBA */

function hexToRgba(hex,opacity){
    hex = hex.replace('#','');

    let r = parseInt(hex.substring(0,2),16);
    let g = parseInt(hex.substring(2,4),16);
    let b = parseInt(hex.substring(4,6),16);

    return `rgba(${r},${g},${b},${opacity})`;
}

/* UPDATE PREVIEW */

function updatePreview(){

    let heading = headingInput.value;
    let subtitle = subtitleInput.value;
    let btnText = btnTextInput.value;
    let btnColor = btnColorInput.value;
    let cardColor = cardColorInput.value;
    let siteName = siteNameInput.value;
    let tagline = taglineInput.value;

    let g1 = grad1.value;
    let g2 = grad2.value;

    let o1 = grad1Opacity.value / 100;
    let o2 = grad2Opacity.value / 100;

    let rgba1 = hexToRgba(g1,o1);
    let rgba2 = hexToRgba(g2,o2);

    previewHeading.innerText = heading;
    previewSubtitle.innerText = subtitle;
    previewButton.innerText = btnText;

    previewSite.innerText = siteName;
    previewTagline.innerText = tagline;

    previewButton.style.background = btnColor;
    previewCard.style.background = cardColor;

    /* combine gradient + image */

    previewBackground.style.background =
    `linear-gradient(${rgba1},${rgba2}),
    url('${bgPreview.style.backgroundImage.replace('url("','').replace('")','')}')`;

    previewBackground.style.backgroundSize="cover";
}

/* LISTENERS */

document.querySelectorAll(
"#siteNameInput,#taglineInput,#headingInput,#subtitleInput,#btnTextInput,#btnColorInput,#cardColorInput,#grad1,#grad2,#grad1Opacity,#grad2Opacity"
).forEach(el=>{
    el.addEventListener("input",updatePreview);
});

/* BACKGROUND UPLOAD */

const dropZone = document.getElementById("dropZone");
const fileInput = document.getElementById("bgUpload");

dropZone.onclick = ()=>fileInput.click();

fileInput.onchange = function(){

    const file = this.files[0];
    const reader = new FileReader();

    reader.onload = e=>{
        bgPreview.style.backgroundImage = `url(${e.target.result})`;
        updatePreview();
    };

    reader.readAsDataURL(file);
};

/* LOGO UPLOAD (SEPARATE ✅) */

const logoDrop = document.getElementById("logoDrop");
const logoInput = document.getElementById("logoUpload");

logoDrop.onclick = ()=>logoInput.click();

logoInput.onchange = function(){

    const file = this.files[0];
    const reader = new FileReader();

    reader.onload = e=>{
        document.getElementById("previewLogo").src = e.target.result;
        document.getElementById("logoPreview").style.backgroundImage = `url(${e.target.result})`;
    };

    reader.readAsDataURL(file);
};

/* INITIAL LOAD */

document.addEventListener("DOMContentLoaded",updatePreview);

</script>
<?php include "../../includes/footer.php"; ?>