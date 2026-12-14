<?php
// User-submitted cover proposals API
ini_set('display_errors', 0);
error_reporting(E_ALL);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

require_once dirname(__FILE__) . '/inc/track_cover_proposals.php';
require_once dirname(__FILE__) . '/inc/seo.php';

// Set up error logging
error_log('=== track_cover_propose.php: START ===');

function tcp_respond($code, $data)
{
    error_log('Response: code=' . $code . ', data=' . json_encode($data));
    header('HTTP/1.1 ' . $code, true, $code);
    echo json_encode($data);
    exit;
}

function tcp_bearer()
{
    $keys = array('HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION');
    foreach ($keys as $key) {
        if (isset($_SERVER[$key]) && preg_match('/Bearer\s+(.*)$/i', $_SERVER[$key], $m)) {
            return trim($m[1]);
        }
    }
    return isset($_SERVER['HTTP_X_AUTH_TOKEN']) ? trim($_SERVER['HTTP_X_AUTH_TOKEN']) : '';
}

function tcp_user($token)
{
    $dirs = lr_data_dirs();
    error_log('Looking for token in directories: ' . json_encode($dirs));
    
    foreach ($dirs as $dir) {
        $file = $dir . 'playlists/tokens.txt';
        error_log('Checking token file: ' . $file . ' (exists: ' . (is_file($file) ? 'yes' : 'no') . ')');
        
        if (!is_file($file)) {
            continue;
        }
        
        $lines = @file($file);
        if (!is_array($lines)) {
            error_log('Failed to read tokens file: ' . $file);
            continue;
        }
        
        error_log('Token file has ' . count($lines) . ' lines');
        
        foreach ($lines as $line) {
            $parts = explode('|', trim($line));
            if (count($parts) < 3 || trim($parts[0]) !== $token) {
                continue;
            }
            $expiration = (int)trim($parts[2]);
            if ($expiration < time()) {
                error_log('Token expired: ' . $expiration . ' < ' . time());
                return '';
            }
            error_log('Token validated for user: ' . trim($parts[1]));
            return trim($parts[1]);
        }
    }
    return '';
}

if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    tcp_respond(405, array('ok' => false, 'error' => 'method_not_allowed'));
}

// Log raw POST data for debugging
error_log('=== POST Data Debug ===');
error_log('$_POST keys: ' . implode(', ', array_keys($_POST)));
if (isset($_POST['track'])) {
    error_log('Raw $_POST[track]: "' . $_POST['track'] . '" (length: ' . strlen($_POST['track']) . ')');
}
error_log('$_FILES keys: ' . implode(', ', array_keys($_FILES)));
error_log('=== End POST Debug ===');

$token = tcp_bearer();
error_log('Bearer token found: ' . (empty($token) ? 'NO' : 'YES (length: ' . strlen($token) . ')'));

$user = tcp_user($token);
if ($user === '') {
    error_log('Authentication failed for token: ' . substr($token, 0, 20) . '...');
    tcp_respond(401, array('ok' => false, 'error' => 'authentication_required'));
}

error_log('User authenticated: ' . $user);

$track = isset($_POST['track']) && is_string($_POST['track']) ? trim($_POST['track']) : '';
if ($track === '' || strlen($track) > 300) {
    tcp_respond(400, array('ok' => false, 'error' => 'invalid_track'));
}

error_log('Track: ' . $track);
error_log('Track length: ' . strlen($track));
error_log('Track bytes: ' . json_encode(array_map('ord', str_split(substr($track, 0, 50)))));

// Try to find track
$found = lr_find_track($track);
if ($found === false) {
    // Log available tracks for debugging
    error_log('Track not found! Searching for similar tracks...');
    $catalogue = lr_catalogue_rows();
    if ($catalogue !== null) {
        error_log('Catalogue has ' . count($catalogue) . ' tracks');
        foreach ($catalogue as $i => $fields) {
            $name = trim($fields[0]);
            if ($i < 5) {  // Log first 5 for reference
                error_log('Sample track ' . $i . ': "' . substr($name, 0, 60) . '"');
            }
            // Check if it's a similar name
            if (stripos($name, $track) !== false || stripos($track, $name) !== false) {
                error_log('FOUND SIMILAR: "' . $name . '" (track_requested: "' . $track . '")');
            }
        }
    }
    tcp_respond(400, array('ok' => false, 'error' => 'track_not_found', 'track' => $track));
}

error_log('Track found: ' . $found['name']);

// Get the uploaded file
if (!isset($_FILES['cover']) || $_FILES['cover']['error'] !== UPLOAD_ERR_OK) {
    $error_code = isset($_FILES['cover']) ? $_FILES['cover']['error'] : -1;
    error_log('File upload error: ' . $error_code);
    tcp_respond(400, array('ok' => false, 'error' => 'cover_upload_failed'));
}

$file = $_FILES['cover']['tmp_name'];
error_log('Temp file: ' . $file . ' (exists: ' . (file_exists($file) ? 'yes' : 'no') . ', size: ' . filesize($file) . ')');

$imageData = @file_get_contents($file);
if ($imageData === false || strlen($imageData) === 0 || strlen($imageData) > 5242880) {
    error_log('Image read error: file=' . $file . ', read_size=' . (strlen($imageData) ?: 'read_failed'));
    tcp_respond(413, array('ok' => false, 'error' => 'cover_size_invalid'));
}

error_log('Image data read: ' . strlen($imageData) . ' bytes');

// Validate image type using basic magic bytes check
$validMagic = array(
    "\xFF\xD8\xFF" => 'image/jpeg',  // JPEG
    "\x89\x50\x4E\x47" => 'image/png', // PNG
    "\x47\x49\x46" => 'image/gif'      // GIF
);

$mimeType = 'application/octet-stream';
foreach ($validMagic as $magic => $type) {
    if (strpos($imageData, $magic) === 0) {
        $mimeType = $type;
        break;
    }
}

// Try to validate using finfo if available
if (function_exists('finfo_buffer')) {
    $finfo = @finfo_buffer(finfo_open(FILEINFO_MIME_TYPE), $imageData);
    if ($finfo && in_array($finfo, array('image/jpeg', 'image/png', 'image/gif'), true)) {
        $mimeType = $finfo;
    }
}

error_log('Detected MIME type: ' . $mimeType);

$validMimes = array('image/jpeg', 'image/png', 'image/gif');
if (!in_array($mimeType, $validMimes, true)) {
    tcp_respond(400, array('ok' => false, 'error' => 'cover_type_invalid'));
}

$result = tcp_propose_cover($found['name'], $user, $imageData);
if (!$result['ok']) {
    $statusCode = 503;
    if ($result['error'] === 'track_proposal_limit') {
        $statusCode = 429;
    } elseif ($result['error'] === 'user_proposal_limit') {
        $statusCode = 429;
    } elseif ($result['error'] === 'invalid_track' || $result['error'] === 'invalid_user') {
        $statusCode = 400;
    }
    tcp_respond($statusCode, $result);
}

error_log('=== track_cover_propose.php: SUCCESS ===');
tcp_respond(200, $result);
