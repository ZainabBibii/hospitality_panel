<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

$states = $db->query("SELECT * FROM states WHERE status=1")->fetchAll(PDO::FETCH_ASSOC);

if($_SERVER['REQUEST_METHOD']=='POST'){
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);

    $db->prepare("
        INSERT INTO users 
        (full_name,email,phone,password,role,assigned_state_id,assigned_lga_id,status)
        VALUES (?,?,?,?,3,?,?,1)
    ")->execute([
        $_POST['full_name'],
        $_POST['email'],
        $_POST['phone'],
        $password,
        $_POST['state_id'],
        $_POST['lga_id']
    ]);

    header("Location: agents.php"); exit;
}

include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";
?>

<div class="container py-4">
<h3>Add Agent</h3>

<form method="POST" class="col-md-6">
<input name="full_name" class="form-control mb-2" placeholder="Full Name" required>
<input name="email" class="form-control mb-2" placeholder="Email" required>
<input name="phone" class="form-control mb-2" placeholder="Phone" required>
<input type="password" name="password" class="form-control mb-2" placeholder="Password">

<select name="state_id" class="form-control mb-2" required>
<option value="">Select State</option>
<?php foreach($states as $s): ?>
<option value="<?= $s['id'] ?>"><?= $s['name'] ?></option>
<?php endforeach; ?>
</select>

<select name="lga_id" class="form-control mb-3" required>
<option value="">Select LGA</option>
</select>

<button class="btn btn-primary">Create Agent</button>
</form>
</div>

<script>
// Load LGAs dynamically
document.querySelector('[name="state_id"]').addEventListener('change', function(){
    fetch('/admin/ajax/lgas.php?state='+this.value)
      .then(res=>res.json())
      .then(data=>{
        let lga = document.querySelector('[name="lga_id"]');
        lga.innerHTML='';
        data.forEach(x=>{
            lga.innerHTML += `<option value="${x.id}">${x.name}</option>`;
        });
      });
});
</script>
