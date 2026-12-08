<?php

function getSettings($db)
{
    $stmt = $db->query("SELECT setting_key, setting_value FROM app_settings");
    $settings = [];

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }

    return $settings;
}