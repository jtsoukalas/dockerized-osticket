<?php
/*********************************************************************
    app-assets.php

    The Asset Manager for the React panel: images kept in /images/ so they
    can be used by their full URL (in e-mail templates, pages, signatures).
    Included by app-admin.php (administrators only) for the routes:

        GET  r=adminassets                          the list
        POST r=adminassetupload   (multipart)       files[] - one or more images
        POST r=adminassetdelete   {name}            delete one
**********************************************************************/
if (!defined('OSTSCPINC') || !isset($thisstaff))
    die('Access Denied');

$au_dir = dirname(__DIR__) . '/images/';
// Build URLs from the configured helpdesk URL, never from the Host header
$au_url = rtrim($cfg->getBaseUrl(), '/') . '/images/';
// Raster images only. SVG is excluded on purpose (it can carry script and is
// served from the helpdesk origin); anything executable must never get in.
$au_types = array(
    'jpg' => array('image/jpeg'), 'jpeg' => array('image/jpeg'), 'png' => array('image/png'),
    'gif' => array('image/gif'), 'webp' => array('image/webp'),
);
$au_max = 5 * 1024 * 1024;

// the safe stored name for an upload, or an error
function au_check($file, $types, $max, &$safe) {
    if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']))
        return __('The operation failed.');
    if ($file['size'] > $max)
        return __('File is too large (maximum 5 MB).');
    $name = basename((string) $file['name']);
    if ($name === 'blob' || $name === '')
        $name = 'pasted_' . date('Ymd_His') . '.png';
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $bad = __('Only JPG, PNG, GIF and WebP images are allowed.');
    if (!isset($types[$ext]))
        return $bad;
    // The real content must be an image of the type the extension claims
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!in_array($mime, $types[$ext], true) || @getimagesize($file['tmp_name']) === false)
        return $bad;
    // Keep only one dot (the extension): "a.php.png" -> "a_php.png"
    $base = trim(preg_replace('/[^a-zA-Z0-9_-]/', '_', pathinfo($name, PATHINFO_FILENAME)), '_');
    $safe = substr($base === '' ? 'image' : $base, 0, 100) . '.' . $ext;
    return null;
}

if ($route === 'adminassets') {
    $out = array();
    if (is_dir($au_dir))
        foreach (scandir($au_dir) as $f) {
            if ($f[0] === '.' || !is_file($au_dir . $f)) continue;
            $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
            $out[] = array('name' => $f, 'image' => isset($au_types[$ext]), 'url' => $au_url . rawurlencode($f), 'size' => (int) filesize($au_dir . $f));
        }
    app_json(array('rows' => $out, 'csrf' => $ost->getCSRFToken()));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST')
    app_json(array('error' => 'method', 'message' => 'POST required'), 405);

if ($route === 'adminassetupload') {
    $files = array();
    if (!empty($_FILES['files']['name'])) {
        foreach ((array) $_FILES['files']['name'] as $i => $n)
            $files[] = array('name' => $n, 'tmp_name' => $_FILES['files']['tmp_name'][$i], 'size' => $_FILES['files']['size'][$i], 'error' => $_FILES['files']['error'][$i]);
    }
    if (!$files)
        app_json(array('error' => 'invalid', 'message' => __('The operation failed.')), 422);
    if (!is_dir($au_dir)) @mkdir($au_dir, 0775, true);
    $done = 0; $errors = array();
    foreach ($files as $f) {
        $safe = null;
        $e = au_check($f, $au_types, $au_max, $safe);
        if (!$e && !move_uploaded_file($f['tmp_name'], $au_dir . $safe)) $e = __('The operation failed.');
        if ($e) { $errors[] = basename((string) $f['name']) . ': ' . $e; continue; }
        @chmod($au_dir . $safe, 0644);
        $done++;
    }
    if (!$done)
        app_json(array('error' => 'invalid', 'message' => implode(' ', $errors)), 422);
    app_json(array('ok' => true, 'done' => $done, 'message' => __('File uploaded successfully.')) + ($errors ? array('warn' => implode(' ', $errors)) : array()));
}

if ($route === 'adminassetdelete') {
    $in = app_body();
    $name = basename((string) ($in['name'] ?? ''));
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    // Only managed asset types, never dotfiles such as the folder's .htaccess
    if ($name === '' || $name[0] === '.' || !isset($au_types[$ext]) || !is_file($au_dir . $name) || !@unlink($au_dir . $name))
        app_json(array('error' => 'invalid', 'message' => __('The operation failed.')), 422);
    app_json(array('ok' => true, 'message' => __('File deleted.')));
}

app_json(array('error' => 'route', 'message' => 'Unknown route'), 404);
