<?php
ini_set('display_errors', 0);
error_reporting(E_ALL);
header('X-Content-Type-Options: nosniff');
require_once dirname(__FILE__) . '/inc/seo.php';

function social_share_respond($status, $payload)
{
    $reason = 'Bad Request';
    if ($status === 200) {
        $reason = 'OK';
    } elseif ($status === 403) {
        $reason = 'Forbidden';
    } elseif ($status === 405) {
        $reason = 'Method Not Allowed';
    } elseif ($status === 413) {
        $reason = 'Payload Too Large';
    } elseif ($status === 415) {
        $reason = 'Unsupported Media Type';
    } elseif ($status === 429) {
        $reason = 'Too Many Requests';
    } elseif ($status === 503) {
        $reason = 'Service Unavailable';
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('HTTP/1.1 ' . $status . ' ' . $reason);
    echo json_encode($payload);
    exit;
}

function social_share_set_status($status, $reason)
{
    header('HTTP/1.1 ' . (int)$status . ' ' . $reason);
}

function social_share_random_id()
{
    $bytes = false;
    if (function_exists('openssl_random_pseudo_bytes')) {
        $strong = false;
        $bytes = @openssl_random_pseudo_bytes(16, $strong);
    }
    if ($bytes !== false && strlen($bytes) === 16) {
        return bin2hex($bytes);
    }
    return md5(uniqid(mt_rand(), true) . mt_rand() . microtime(true));
}

function social_share_origin()
{
    $base = defined('LR_BASE_URL') ? rtrim(LR_BASE_URL, '/') : '';
    $parts = parse_url($base);
    if (!is_array($parts) || !isset($parts['scheme']) || !isset($parts['host']) ||
            !in_array(strtolower($parts['scheme']), array('http', 'https'), true) ||
            !preg_match('/^[A-Za-z0-9.-]+(?::[0-9]{1,5})?$/', $parts['host'])) {
        return '';
    }
    return strtolower($parts['scheme']) . '://' . $parts['host'] . (isset($parts['port']) ? ':' . (int)$parts['port'] : '');
}

function social_share_script_url()
{
    $origin = social_share_origin();
    if ($origin === '') {
        return '';
    }
    return $origin . lr_root() . 'social_share.php';
}

function social_share_directory($create)
{
    $documentRoot = isset($_SERVER['DOCUMENT_ROOT']) ? rtrim($_SERVER['DOCUMENT_ROOT'], '/\\') : '';
    $root = $documentRoot !== '' && is_dir($documentRoot . '/data') ? $documentRoot : dirname(__FILE__);
    $directory = $root . '/data/social_shares';
    if (!is_dir($directory) && $create && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
        return false;
    }
    if (!is_dir($directory)) {
        return false;
    }
    $deny = $directory . '/.htaccess';
    $index = $directory . '/index.html';
    if (!is_file($deny) && $create && @file_put_contents($deny,
            "Options -Indexes\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n") === false) {
        return false;
    }
    if (!is_file($index) && $create && @file_put_contents($index, '') === false) {
        return false;
    }
    return is_file($deny) && is_file($index) ? $directory : false;
}

function social_share_id_is_valid($id)
{
    return is_string($id) && preg_match('/^[a-f0-9]{32}$/', $id);
}

function social_share_load($directory, $id)
{
    if (!social_share_id_is_valid($id)) {
        return false;
    }
    $path = $directory . '/' . $id . '.json';
    if (!is_readable($path)) {
        return false;
    }
    $metadata = json_decode((string)@file_get_contents($path), true);
    if (!is_array($metadata) || !isset($metadata['expires_at']) || (int)$metadata['expires_at'] <= time()) {
        return false;
    }
    return $metadata;
}

function social_share_rate_allowed($directory)
{
    $lock = @fopen($directory . '/rate.lock', 'c+');
    if (!$lock || !flock($lock, LOCK_EX)) {
        if ($lock) {
            fclose($lock);
        }
        return false;
    }
    $path = $directory . '/rate.json';
    $contents = is_readable($path) ? @file_get_contents($path) : '';
    $rates = json_decode($contents === false ? '' : $contents, true);
    if (!is_array($rates)) {
        $rates = array();
    }
    $now = time();
    $ip = isset($_SERVER['REMOTE_ADDR']) ? (string)$_SERVER['REMOTE_ADDR'] : 'unknown';
    $key = hash('sha256', $ip);
    $attempts = isset($rates[$key]) && is_array($rates[$key]) ? $rates[$key] : array();
    $attempts = array_values(array_filter($attempts, function ($stamp) use ($now) {
        return (int)$stamp > $now - 3600;
    }));
    if (count($attempts) >= 20) {
        flock($lock, LOCK_UN);
        fclose($lock);
        return false;
    }
    $attempts[] = $now;
    $rates = array($key => $attempts);
    rewind($lock);
    $written = ftruncate($lock, 0) && fwrite($lock, json_encode($rates)) !== false && fflush($lock);
    flock($lock, LOCK_UN);
    fclose($lock);
    return $written;
}

function social_share_clean_expired($directory)
{
    $files = glob($directory . '/*.json');
    if (!is_array($files)) {
        return;
    }
    foreach ($files as $metadataPath) {
        $metadata = json_decode((string)@file_get_contents($metadataPath), true);
        if (is_array($metadata) && isset($metadata['expires_at']) && (int)$metadata['expires_at'] > time()) {
            continue;
        }
        $id = basename($metadataPath, '.json');
        if (social_share_id_is_valid($id)) {
            @unlink($directory . '/' . $id . '.png');
        }
        @unlink($metadataPath);
    }
}

function social_share_escape($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$directory = social_share_directory(false);
$method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET';
$id = isset($_GET['id']) ? (string)$_GET['id'] : '';
$imageParameter = isset($_GET['image']) ? (string)$_GET['image'] : '';
$imageRequest = $imageParameter !== '';
if ($imageRequest && $imageParameter !== '1') {
    $id = $imageParameter;
}

if ($method === 'GET') {
    if ($directory === false || !social_share_id_is_valid($id)) {
            social_share_set_status(404, 'Not Found');
        exit;
    }
    $metadata = social_share_load($directory, $id);
    $imagePath = $directory . '/' . $id . '.png';
    if ($metadata === false || !is_readable($imagePath)) {
        social_share_set_status(404, 'Not Found');
        exit;
    }
    $scriptUrl = social_share_script_url();
    if ($scriptUrl === '') {
        social_share_set_status(400, 'Bad Request');
        exit;
    }
    $shareUrl = $scriptUrl . '?id=' . rawurlencode($id);
    if ($imageRequest) {
        $image = @file_get_contents($imagePath);
        if ($image === false) {
            http_response_code(404);
            exit;
        }
        $cacheSeconds = max(0, min(3600, (int)$metadata['expires_at'] - time()));
        header('Content-Type: image/png');
        header('Content-Length: ' . strlen($image));
        header('Content-Disposition: inline; filename="luga-radio-share.png"');
        header('Cache-Control: public, max-age=' . $cacheSeconds);
        echo $image;
        exit;
    }
    $imageUrl = $scriptUrl . '?image=' . rawurlencode($id);
    $title = social_share_escape($metadata['title']);
    $description = social_share_escape($metadata['description']);
    $trackUrl = social_share_escape($metadata['track_url']);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: public, max-age=300');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">' .
        '<meta name="viewport" content="width=device-width, initial-scale=1">' .
        '<meta name="robots" content="noindex, nofollow">' .
        '<title>' . $title . ' — LUGA RADIO</title>' .
        '<meta name="description" content="' . $description . '">' .
        '<meta property="og:type" content="website"><meta property="og:url" content="' . social_share_escape($shareUrl) . '">' .
        '<meta property="og:title" content="' . $title . '"><meta property="og:description" content="' . $description . '">' .
        '<meta property="og:image" content="' . social_share_escape($imageUrl) . '">' .
        '<meta property="og:image:secure_url" content="' . social_share_escape($imageUrl) . '">' .
        '<meta property="og:image:type" content="image/png"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630">' .
        '<meta property="og:image:alt" content="' . $title . '">' .
        '<meta name="twitter:card" content="summary_large_image"><meta name="twitter:title" content="' . $title . '">' .
        '<meta name="twitter:description" content="' . $description . '"><meta name="twitter:image" content="' . social_share_escape($imageUrl) . '">' .
        '<meta name="twitter:image:alt" content="' . $title . '">' .
        '<link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">' .
        '<link rel="icon" href="assets/img/favicon-32.png" type="image/png" sizes="32x32">' .
        '</head><body><main><img src="' . social_share_escape($imageUrl) . '" alt="' . $title . '" style="display:block;width:min(100%,1200px);height:auto">' .
        '<p><a href="' . $trackUrl . '">Listen to ' . $title . ' on LUGA RADIO</a></p></main></body></html>';
    exit;
}

if ($method !== 'POST') {
    social_share_respond(405, array('ok' => false, 'error' => 'method_not_allowed'));
}
$contentType = isset($_SERVER['CONTENT_TYPE']) ? strtolower(trim($_SERVER['CONTENT_TYPE'])) : '';
if (!preg_match('/^application\/json(?:\s*;|$)/', $contentType)) {
    social_share_respond(415, array('ok' => false, 'error' => 'json_required'));
}
$origin = isset($_SERVER['HTTP_ORIGIN']) ? parse_url($_SERVER['HTTP_ORIGIN']) : false;
$requestHost = isset($_SERVER['HTTP_HOST']) ? strtolower(trim($_SERVER['HTTP_HOST'])) : '';
if ($origin !== false && (!isset($origin['host']) || strtolower($origin['host'] . (isset($origin['port']) ? ':' . $origin['port'] : '')) !== $requestHost)) {
    social_share_respond(403, array('ok' => false, 'error' => 'invalid_origin'));
}
$length = isset($_SERVER['CONTENT_LENGTH']) ? (int)$_SERVER['CONTENT_LENGTH'] : 0;
if ($length > 7000000) {
    social_share_respond(413, array('ok' => false, 'error' => 'request_too_large'));
}
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    social_share_respond(400, array('ok' => false, 'error' => 'invalid_request'));
}
$title = isset($input['title']) ? trim(strip_tags((string)$input['title'])) : '';
$description = isset($input['description']) ? trim(strip_tags((string)$input['description'])) : '';
$trackUrl = isset($input['track_url']) ? trim((string)$input['track_url']) : '';
$encoded = isset($input['image']) && is_string($input['image']) ? $input['image'] : '';
$host = isset($_SERVER['HTTP_HOST']) ? strtolower(trim($_SERVER['HTTP_HOST'])) : '';
$canonicalHost = strtolower((string)parse_url(LR_BASE_URL, PHP_URL_HOST));
$trackParts = parse_url($trackUrl);
$trackHost = is_array($trackParts) && isset($trackParts['host']) ? strtolower($trackParts['host'] . (isset($trackParts['port']) ? ':' . $trackParts['port'] : '')) : '';
if ($title === '' || strlen($title) > 200 || $description === '' || strlen($description) > 500 ||
        !filter_var($trackUrl, FILTER_VALIDATE_URL) || !is_array($trackParts) ||
        !isset($trackParts['scheme']) || !in_array(strtolower($trackParts['scheme']), array('http', 'https'), true) ||
        $trackHost !== $host && $trackHost !== $canonicalHost || !preg_match('/^data:image\/png;base64,/', $encoded) || strlen($encoded) > 6700000) {
    social_share_respond(400, array('ok' => false, 'error' => 'invalid_share_data'));
}
$image = base64_decode(substr($encoded, strpos($encoded, ',') + 1), true);
if ($image === false || strlen($image) < 24 || strlen($image) > 5000000 || substr($image, 0, 8) !== "\x89PNG\r\n\x1a\n" ||
        substr($image, 12, 4) !== 'IHDR') {
    social_share_respond(400, array('ok' => false, 'error' => 'invalid_share_image'));
}
$dimensions = unpack('Nwidth/Nheight', substr($image, 16, 8));
if (!is_array($dimensions) || $dimensions['width'] !== 1200 || $dimensions['height'] !== 630) {
    social_share_respond(400, array('ok' => false, 'error' => 'invalid_share_dimensions'));
}
$directory = social_share_directory(true);
if ($directory === false) {
    social_share_respond(503, array('ok' => false, 'error' => 'share_storage_unavailable'));
}
if (!social_share_rate_allowed($directory)) {
    social_share_respond(429, array('ok' => false, 'error' => 'rate_limited'));
}
social_share_clean_expired($directory);
$id = social_share_random_id();
$imagePath = $directory . '/' . $id . '.png';
$metadataPath = $directory . '/' . $id . '.json';
$expires = time() + 604800;
$metadata = array(
    'title' => $title,
    'description' => $description,
    'track_url' => $trackUrl,
    'expires_at' => $expires
);
$imageWritten = @file_put_contents($imagePath . '.tmp', $image, LOCK_EX);
$metadataJson = json_encode($metadata);
$metadataWritten = $metadataJson === false ? false : @file_put_contents($metadataPath . '.tmp', $metadataJson, LOCK_EX);
if ($imageWritten !== strlen($image) || $metadataWritten === false || $metadataWritten !== strlen($metadataJson) ||
        !@chmod($imagePath . '.tmp', 0600) || !@chmod($metadataPath . '.tmp', 0600) ||
        !@rename($imagePath . '.tmp', $imagePath) || !@rename($metadataPath . '.tmp', $metadataPath)) {
    @unlink($imagePath . '.tmp');
    @unlink($metadataPath . '.tmp');
    @unlink($imagePath);
    @unlink($metadataPath);
    social_share_respond(503, array('ok' => false, 'error' => 'share_storage_unavailable'));
}
$scriptUrl = social_share_script_url();
if ($scriptUrl === '') {
    @unlink($imagePath);
    @unlink($metadataPath);
    social_share_respond(400, array('ok' => false, 'error' => 'invalid_host'));
}
social_share_respond(200, array('ok' => true, 'url' => $scriptUrl . '?id=' . rawurlencode($id), 'expires_at' => $expires));