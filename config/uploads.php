<?php
/**
 * One place for every image upload on the site.
 *
 * Before this, each page copied its own upload code and most of them saved
 * the file under the name the browser sent (e.g. "shell.php" or
 * "../../x.jpg") without checking it was an image. These helpers:
 *   - accept only real JPEG / PNG / GIF / WebP images (checked by content),
 *   - enforce a size limit,
 *   - generate a random file name with the correct extension,
 *   - create the target folder if needed.
 *
 * Usage:
 *   $path = upload_image($_FILES['logo'], 'logos', 'logo');          // "uploads/logos/logo_ab12….png"
 *   foreach (uploaded_files($_FILES['images']) as $f) { … upload_image($f, 'services') … }
 */

class UploadException extends RuntimeException
{
}

const UPLOAD_IMAGE_TYPES = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/gif' => 'gif',
    'image/webp' => 'webp',
];

const UPLOAD_ICON_TYPES = [
    'image/x-icon' => 'ico',
    'image/vnd.microsoft.icon' => 'ico',
];

const UPLOAD_DEFAULT_MAX_BYTES = 5 * 1024 * 1024; // 5 MB

/** Absolute path of the web root (the folder that contains /uploads). */
function upload_web_root(): string
{
    return dirname(__DIR__);
}

/**
 * True when the form field actually contains a file (the browser sends an
 * empty entry when nothing was chosen).
 */
function upload_was_sent(?array $file): bool
{
    return is_array($file)
        && isset($file['error'])
        && !is_array($file['error'])
        && $file['error'] !== UPLOAD_ERR_NO_FILE
        && ($file['name'] ?? '') !== '';
}

/**
 * Turns PHP's multi-file layout (name[], type[], tmp_name[] …) into a list of
 * single-file arrays. Works for name="images[]" and, with $group, for nested
 * fields such as name="room_images[3][]".
 *
 * @return array<int|string, array{name:string,type:string,tmp_name:string,error:int,size:int}>
 */
function uploaded_files(?array $field, $group = null): array
{
    if (!is_array($field) || !isset($field['name'])) {
        return [];
    }

    $pick = function (string $key) use ($field, $group) {
        $value = $field[$key] ?? null;
        if ($group !== null) {
            $value = is_array($value) ? ($value[$group] ?? null) : null;
        }
        return $value;
    };

    $names = $pick('name');

    // single file input
    if (!is_array($names)) {
        $single = [
            'name' => (string) $names,
            'type' => (string) $pick('type'),
            'tmp_name' => (string) $pick('tmp_name'),
            'error' => (int) $pick('error'),
            'size' => (int) $pick('size'),
        ];
        return upload_was_sent($single) ? [$single] : [];
    }

    $types = (array) $pick('type');
    $tmp = (array) $pick('tmp_name');
    $errors = (array) $pick('error');
    $sizes = (array) $pick('size');

    $files = [];
    foreach ($names as $i => $name) {
        $file = [
            'name' => (string) $name,
            'type' => (string) ($types[$i] ?? ''),
            'tmp_name' => (string) ($tmp[$i] ?? ''),
            'error' => (int) ($errors[$i] ?? UPLOAD_ERR_NO_FILE),
            'size' => (int) ($sizes[$i] ?? 0),
        ];
        if (upload_was_sent($file)) {
            $files[$i] = $file;
        }
    }

    return $files;
}

/**
 * Validates and stores one uploaded image.
 *
 * @param array  $file    one entry from $_FILES (or from uploaded_files())
 * @param string $folder  sub-folder of /uploads, e.g. "services" or "certificates"
 * @param string $prefix  start of the generated file name
 * @return string         path relative to the web root, e.g. "uploads/services/img_….jpg"
 * @throws UploadException with a message that can be shown to the user
 */
function upload_image(array $file, string $folder, string $prefix = 'img', int $maxBytes = UPLOAD_DEFAULT_MAX_BYTES, array $extraTypes = []): string
{
    $types = UPLOAD_IMAGE_TYPES + $extraTypes;

    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error !== UPLOAD_ERR_OK) {
        $messages = [
            UPLOAD_ERR_INI_SIZE => 'The file is larger than the server allows.',
            UPLOAD_ERR_FORM_SIZE => 'The file is too large.',
            UPLOAD_ERR_PARTIAL => 'The file was only partly uploaded. Please try again.',
            UPLOAD_ERR_NO_FILE => 'No file was selected.',
        ];
        throw new UploadException($messages[$error] ?? 'The file could not be uploaded.');
    }

    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        throw new UploadException('The file could not be uploaded.');
    }

    $size = (int) ($file['size'] ?? filesize($tmp));
    if ($size <= 0 || $size > $maxBytes) {
        throw new UploadException('Images must be smaller than ' . round($maxBytes / 1048576, 1) . ' MB.');
    }

    // Decide by the file's real content, never by its name or the browser's claim.
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: '';
    if (!isset($types[$mime]) || @getimagesize($tmp) === false) {
        throw new UploadException('Only ' . strtoupper(implode(', ', array_unique($types))) . ' images are allowed.');
    }

    $folder = trim(preg_replace('/[^a-z0-9_\/-]/i', '', $folder), '/');
    $prefix = preg_replace('/[^a-z0-9_-]/i', '', $prefix) ?: 'img';
    if ($folder === '' || str_contains($folder, '..')) {
        throw new UploadException('Invalid upload folder.');
    }

    $dir = upload_web_root() . '/uploads/' . $folder;
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new UploadException('The upload folder could not be created.');
    }

    $name = $prefix . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(6)) . '.' . $types[$mime];

    if (!move_uploaded_file($tmp, $dir . '/' . $name)) {
        throw new UploadException('The file could not be saved.');
    }

    return 'uploads/' . $folder . '/' . $name;
}

/**
 * Stores every image in a multi-file field. Invalid files are skipped and
 * their messages collected in $errors, so one bad photo does not lose the rest.
 *
 * @return string[] stored paths, keyed like the input
 */
function upload_images(?array $field, string $folder, string $prefix = 'img', array &$errors = [], $group = null): array
{
    $paths = [];
    foreach (uploaded_files($field, $group) as $i => $file) {
        try {
            $paths[$i] = upload_image($file, $folder, $prefix);
        } catch (UploadException $e) {
            $errors[] = ($file['name'] !== '' ? $file['name'] . ': ' : '') . $e->getMessage();
        }
    }
    return $paths;
}

/** Deletes a previously stored upload (only inside /uploads). */
function upload_delete(?string $path): void
{
    $path = ltrim((string) $path, '/');
    if ($path === '' || !str_starts_with($path, 'uploads/') || str_contains($path, '..')) {
        return;
    }
    $full = upload_web_root() . '/' . $path;
    if (is_file($full)) {
        @unlink($full);
    }
}
