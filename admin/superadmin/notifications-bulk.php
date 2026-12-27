<?php
$page_title = "Bulk Notifications";
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

/* ======================================================
   FETCH FILTER DATA
====================================================== */
$roles = $db->query("SELECT id, name FROM roles")->fetchAll(PDO::FETCH_ASSOC);
$states = $db->query("SELECT id, name FROM states")->fetchAll(PDO::FETCH_ASSOC);

/* ======================================================
   FETCH API KEYS
====================================================== */
function getApiKey($db, $provider)
{
    $stmt = $db->prepare("
        SELECT api_key, secret_key 
        FROM api_keys 
        WHERE provider=? AND status=1
        LIMIT 1
    ");
    $stmt->execute([$provider]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

$twilio = getApiKey($db, 'twilio');

/* ======================================================
   SEND EMAIL
====================================================== */
require_once __DIR__ . '/../../config/mail_transport.php';

function sendEmail($to, $subject, $message)
{
    try {
        $mail = createMailer();
        $mail->addAddress($to);
        $mail->Subject = $subject;
        $mail->Body = $message;
        return $mail->send();
    } catch (Throwable $e) {
        error_log('Bulk email failed: ' . $e->getMessage());
        return false;
    }
}

/* ======================================================
   SEND SMS (TWILIO)
====================================================== */
function sendSMS($to, $message, $twilio)
{
    if (!$twilio)
        return false;

    $sid = $twilio['api_key'];
    $token = $twilio['secret_key'];

    $url = "https://api.twilio.com/2010-04-01/Accounts/$sid/Messages.json";

    $data = http_build_query([
        'From' => '+1234567890', // your Twilio number
        'To' => $to,
        'Body' => $message
    ]);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $data,
        CURLOPT_USERPWD => "$sid:$token",
        CURLOPT_RETURNTRANSFER => true
    ]);

    curl_exec($ch);
    curl_close($ch);
    return true;
}

/* ======================================================
   HANDLE POST
====================================================== */
$result = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $channel = $_POST['channel'];
    $target = $_POST['target'];
    $message = trim($_POST['message']);
    $send_type = $_POST['send_type'];
    $schedule = $_POST['schedule_at'] ?? null;

    /* Recipient Query */
    $sql = "SELECT id, email, phone, full_name FROM users WHERE status=1";
    $params = [];

    if ($target === 'role') {
        $sql .= " AND role=?";
        $params[] = $_POST['role_id'];
    }
    if ($target === 'state') {
        $sql .= " AND state_id=?";
        $params[] = $_POST['state_id'];
    }
    if ($target === 'status') {
        $sql .= " AND status=?";
        $params[] = $_POST['user_status'];
    }

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /* ================= SEND NOW ================= */
    if ($send_type === 'now') {

        foreach ($users as $u) {

            $finalMessage = str_replace(
                ['{name}', '{email}'],
                [$u['full_name'], $u['email']],
                $message
            );

            $sent = false;

            if ($channel === 'email') {
                $sent = sendEmail($u['email'], "Notification from DisNaija", $finalMessage);
            }

            if ($channel === 'sms') {
                $sent = sendSMS($u['phone'], $finalMessage, $twilio);
            }

            // Log
            $db->prepare("
                INSERT INTO notification_logs
                (user_id, channel, message, status)
                VALUES (?,?,?,?)
            ")->execute([
                        $u['id'],
                        $channel,
                        $finalMessage,
                        $sent ? 'sent' : 'failed'
                    ]);
        }

        $result = "Notification sent to " . count($users) . " users.";

    } else {

        // ================= SCHEDULE =================
        $db->prepare("
            INSERT INTO scheduled_notifications
            (channel, payload, schedule_at, created_at)
            VALUES (?,?,?,NOW())
        ")->execute([
                    $channel,
                    json_encode($_POST),
                    $schedule
                ]);

        $result = "Notification scheduled successfully.";
    }
}

include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";
?>

<div class="container py-4">

    <h3>Bulk Notifications</h3>
    <p class="text-muted">Send Email or SMS to users in bulk</p>

    <?php if ($result): ?>
        <div class="alert alert-success"><?= $result ?></div>
    <?php endif; ?>

    <form method="POST">

        <div class="accordion" id="notifyAccordion">

            <!-- CHANNEL -->
            <div class="accordion-item">
                <h2 class="accordion-header">
                    <button class="accordion-button" data-bs-toggle="collapse" data-bs-target="#ch">
                        1️⃣ Channel
                    </button>
                </h2>
                <div id="ch" class="accordion-collapse collapse show">
                    <div class="accordion-body">
                        <select name="channel" class="form-control">
                            <option value="email">Email</option>
                            <option value="sms">SMS</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- TARGET -->
            <div class="accordion-item">
                <h2 class="accordion-header">
                    <button class="accordion-button collapsed" data-bs-toggle="collapse" data-bs-target="#tg">
                        2️⃣ Audience
                    </button>
                </h2>
                <div id="tg" class="accordion-collapse collapse">
                    <div class="accordion-body">

                        <select name="target" id="targetSelect" class="form-control mb-2">
                            <option value="all">All Users</option>
                            <option value="role">By Role</option>
                            <option value="state">By State</option>
                            <option value="status">By Status</option>
                        </select>

                        <select name="role_id" id="roleBox" class="form-control mb-2 d-none">
                            <?php foreach ($roles as $r): ?>
                                <option value="<?= $r['id'] ?>"><?= $r['name'] ?></option>
                            <?php endforeach; ?>
                        </select>

                        <select name="state_id" id="stateBox" class="form-control mb-2 d-none">
                            <?php foreach ($states as $s): ?>
                                <option value="<?= $s['id'] ?>"><?= $s['name'] ?></option>
                            <?php endforeach; ?>
                        </select>

                        <select name="user_status" id="statusBox" class="form-control mb-2 d-none">
                            <option value="1">Active</option>
                            <option value="0">Inactive</option>
                        </select>

                    </div>
                </div>
            </div>

            <!-- MESSAGE -->
            <div class="accordion-item">
                <h2 class="accordion-header">
                    <button class="accordion-button collapsed" data-bs-toggle="collapse" data-bs-target="#msg">
                        3️⃣ Message
                    </button>
                </h2>
                <div id="msg" class="accordion-collapse collapse">
                    <div class="accordion-body">
                        <textarea name="message" rows="6" class="form-control" required></textarea>
                        <small class="text-muted">Supports {name}, {email}</small>
                    </div>
                </div>
            </div>

            <!-- SCHEDULE -->
            <div class="accordion-item">
                <h2 class="accordion-header">
                    <button class="accordion-button collapsed" data-bs-toggle="collapse" data-bs-target="#sc">
                        4️⃣ Delivery
                    </button>
                </h2>
                <div id="sc" class="accordion-collapse collapse">
                    <div class="accordion-body">

                        <select name="send_type" id="sendType" class="form-control mb-2">
                            <option value="now">Send Now</option>
                            <option value="schedule">Schedule</option>
                        </select>

                        <input type="datetime-local" name="schedule_at" id="scheduleBox" class="form-control d-none">

                    </div>
                </div>
            </div>

        </div>

        <div class="mt-4 text-end">
            <button class="btn btn-danger btn-lg">
                <i class="fa fa-paper-plane"></i> Send Notification
            </button>
        </div>

    </form>

</div>

<script>
    const target = document.getElementById('targetSelect');
    const roleBox = document.getElementById('roleBox');
    const stateBox = document.getElementById('stateBox');
    const statusBox = document.getElementById('statusBox');
    const sendType = document.getElementById('sendType');
    const scheduleBox = document.getElementById('scheduleBox');

    target.onchange = () => {
        roleBox.classList.add('d-none');
        stateBox.classList.add('d-none');
        statusBox.classList.add('d-none');
        if (target.value === 'role') roleBox.classList.remove('d-none');
        if (target.value === 'state') stateBox.classList.remove('d-none');
        if (target.value === 'status') statusBox.classList.remove('d-none');
    };

    sendType.onchange = () => {
        scheduleBox.classList.toggle('d-none', sendType.value !== 'schedule');
    };
</script>

<?php include "../../includes/footer.php"; ?>