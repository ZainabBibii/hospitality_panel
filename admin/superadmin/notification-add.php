<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

if($_SERVER['REQUEST_METHOD']=='POST'){
    $db->prepare("
        INSERT INTO notification_templates (type,title,subject,content,status)
        VALUES (?,?,?,?,?)
    ")->execute([
        $_POST['type'],
        $_POST['title'],
        $_POST['subject'],
        $_POST['content'],
        $_POST['status']
    ]);
    header("Location: notifications.php"); exit;
}

include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";
?>

<div class="container py-4">
<h3>Add Notification Template</h3>

<form method="POST" class="col-md-8">
<select name="type" class="form-control mb-3">
<option value="email">Email</option>
<option value="sms">SMS</option>
</select>

<input name="title" class="form-control mb-3" placeholder="Template title">

<input name="subject" class="form-control mb-3" placeholder="Email subject (optional)">

<textarea name="content" class="form-control mb-3" rows="6"
placeholder="Message content with placeholders"></textarea>

<select name="status" class="form-control mb-3">
<option value="1">Active</option>
<option value="0">Inactive</option>
</select>

<button class="btn btn-primary">Save Template</button>
</form>
</div>
