<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";
require_once "../../admin/helpers/mailer.php";

header('Content-Type: application/json');

$action = $_POST['action'] ?? '';

/* Registration fee received outside the app (bank transfer, cash, …) */
if ($action === 'mark_paid') {
    $serviceId = (int) ($_POST['service_id'] ?? 0);
    if ($serviceId > 0) {
        $db->prepare("UPDATE services SET payment_status = 'paid', next_payment_date = NULL WHERE id = ?")
            ->execute([$serviceId]);
    }
    $back = $_SERVER['HTTP_REFERER'] ?? 'all-services.php';
    if (!str_contains($back, '/admin/superadmin/')) {
        $back = 'all-services.php';
    }
    header('Content-Type: text/html; charset=utf-8');
    header('Location: ' . $back);
    exit;
}

if($action==='set_status'){

    $serviceId = (int)($_POST['service_id'] ?? 0);
    $status = $_POST['status'] ?? '';

    if(!$serviceId || !in_array($status,['approved','pending','rejected'])){
        echo json_encode(['error'=>'Invalid input']);
        exit;
    }

    /* UPDATE STATUS */
    // Approved businesses become visible to end users.
    $stmt = $db->prepare("UPDATE services SET status = ?, is_public = IF(? = 'approved', 1, is_public) WHERE id = ?");
    $stmt->execute([$status, $status, $serviceId]);

    /* GET OWNER + SERVICE INFO */
    $info = $db->prepare("
        SELECT 
            sv.business_name,
            u.full_name,
            u.email
        FROM services sv
        JOIN users u ON u.id = sv.owner_id
        WHERE sv.id=?
    ");

    $info->execute([$serviceId]);
    $data = $info->fetch(PDO::FETCH_ASSOC);

    if($data){

        if($status === 'approved'){
            sendEmailTemplate(
                $db,
                "service",
                "Service Approved",
                $data['email'],
                [
                    "name"=>$data['full_name'],
                    "service_name"=>$data['business_name']
                ]
            );
        }

        if($status === 'pending'){
            sendEmailTemplate(
                $db,
                "service",
                "Service Pending",
                $data['email'],
                [
                    "name"=>$data['full_name'],
                    "service_name"=>$data['business_name']
                ]
            );
        }

        if($status === 'rejected'){
            sendEmailTemplate(
                $db,
                "service",
                "Service Rejected",
                $data['email'],
                [
                    "name"=>$data['full_name'],
                    "service_name"=>$data['business_name']
                ]
            );
        }
    }

    echo json_encode(['success'=>true]);
    exit;
}

echo json_encode(['error'=>'Invalid action']);
