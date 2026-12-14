<?php
ini_set('display_errors', 0);
error_reporting(E_ALL);
require_once dirname(__FILE__) . '/inc/track_battles.php';

header('X-Content-Type-Options: nosniff');
$id = isset($_GET['id']) ? (string)$_GET['id'] : '';
$version = isset($_GET['v']) ? (int)$_GET['v'] : 0;
if (!preg_match('/^[A-Za-z0-9_-]{1,80}$/', $id) || $version < 1) {
    header('HTTP/1.1 404 Not Found');
    exit;
}

$store = tb_read_store();
$found = is_array($store) ? tb_find_battle($store, $id) : false;
if ($found === false || !isset($found[1]['story_image']['expires_at']) ||
        (int)$found[1]['story_image']['expires_at'] !== $version || $version <= time()) {
    header('HTTP/1.1 404 Not Found');
    exit;
}

$path = tb_story_file_path($id);
if ($path === false || !is_file($path)) {
    header('HTTP/1.1 404 Not Found');
    exit;
}
$image = @file_get_contents($path);
if ($image === false) {
    error_log('Track Battle Story image could not be read.');
    header('HTTP/1.1 500 Internal Server Error');
    exit;
}

$cacheSeconds = min(86400, $version - time());
header('Content-Type: image/png');
header('Content-Length: ' . strlen($image));
header('Content-Disposition: inline; filename="luga-radio-track-battle-story.png"');
header('Cache-Control: public, max-age=' . $cacheSeconds);
header('Expires: ' . gmdate('D, d M Y H:i:s', time() + $cacheSeconds) . ' GMT');
echo $image;
