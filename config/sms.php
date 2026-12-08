<?php
require_once __DIR__ . '/db.php';

function sendSMS($phone, $message, $template_id = null)
{
    global $db;

    $settings = $db->query("SELECT * FROM notification_settings LIMIT 1")
                   ->fetch(PDO::FETCH_ASSOC);

    $sid   = $settings['sms_provider']; // ACCOUNT SID
    $token = $settings['sms_api_key'];  // AUTH TOKEN
    $from  = $settings['sms_sender'];

    $url = "https://api.twilio.com/2010-04-01/Accounts/$sid/Messages.json";

    $data = [
        'From' => $from,
        'To'   => $phone,
        'Body' => $message
    ];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERPWD => "$sid:$token",
        CURLOPT_POSTFIELDS => http_build_query($data)
    ]);

    $response = curl_exec($ch);
    $error = curl_error($ch);
    curl_close($ch);

    if ($error) {
        logNotification($template_id, $phone, 'sms', 'failed', $error);
        return false;
    }

    logNotification($template_id, $phone, 'sms', 'sent', $response);
    return true;
}
