<?php
function parsePlaceholders($content, $data)
{
    foreach ($data as $key => $value) {
        $content = str_replace('{' . $key . '}', $value, $content);
    }
    return $content;
}
