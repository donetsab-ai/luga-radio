<?php
ini_set('display_errors', 0);
error_reporting(E_ALL);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

require_once dirname(__FILE__) . '/inc/track_dislikes.php';

function td_respond($code, $data)
{
    header('X-PHP-Response-Code: ' . $code, true, $code);
    echo json_encode($data);
    exit;
}

if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    td_respond(405, array('ok' => false, 'error' => 'method_not_allowed'));
}
$root = td_data_root();
if ($root === '') {
    td_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
}
$user = td_user($root);
if ($user === '') {
    td_respond(401, array('ok' => false, 'error' => 'login_required'));
}
$raw = file_get_contents('php://input', false, null, 0, 2049);
$body = $raw === false || strlen($raw) > 2048 ? null : json_decode($raw, true);
$track = is_array($body) && isset($body['track']) && is_string($body['track']) ? $body['track'] : '';
$found = $track === '' ? false : lr_find_track($track);
if ($found === false) {
    td_respond(400, array('ok' => false, 'error' => 'track_not_found'));
}
$result = td_dislike($root, $user, td_is_admin($root, $user), $found['name'], !empty($found['catalogue']) ? $found['likes'] : null);
if (empty($result['ok'])) {
    td_respond($result['error'] === 'cooldown' ? 429 : 503, $result);
}
td_respond(200, $result);
