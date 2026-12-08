<?php
function logNotification($template_id, $recipient, $channel, $status, $response)
{
    global $db;

    $db->prepare("
        INSERT INTO notification_logs
        (template_id, recipient, channel, status, response)
        VALUES (?,?,?,?,?)
    ")->execute([
        $template_id,
        $recipient,
        $channel,
        $status,
        $response
    ]);
}

