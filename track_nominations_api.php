<?php
ini_set('display_errors', 0);
error_reporting(E_ALL);
require_once dirname(__FILE__) . '/inc/track_nominations.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Vary: Cookie, Authorization');

function tn_api_respond($status, $payload)
{
    $messages = array(
        200 => 'OK',
        400 => 'Bad Request',
        403 => 'Forbidden',
        405 => 'Method Not Allowed',
        409 => 'Conflict',
        413 => 'Payload Too Large',
        429 => 'Too Many Requests',
        503 => 'Service Unavailable'
    );
    header('HTTP/1.1 ' . $status . ' ' . (isset($messages[$status]) ? $messages[$status] : 'Internal Server Error'));
    echo json_encode($payload);
    exit;
}

$identity = tb_voter_identity();
if ($identity === '') {
    tn_api_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
}
$secret = tb_secret();
$ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
$ipKey = hash_hmac('sha256', 'nomination-ip:' . $ip, $secret);
$method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '';
$action = isset($_GET['action']) ? (string)$_GET['action'] : '';

if ($method === 'GET' && $action === 'search') {
    if (isset($_GET['q']) && is_string($_GET['q']) && strlen($_GET['q']) > 480) {
        tn_api_respond(400, array('ok' => false, 'error' => 'invalid_query'));
    }
    $excludedIds = array();
    if (isset($_GET['exclude'])) {
        if (!is_string($_GET['exclude']) || strlen($_GET['exclude']) > 700) {
            tn_api_respond(400, array('ok' => false, 'error' => 'invalid_query'));
        }
        foreach (explode(',', $_GET['exclude']) as $excludedId) {
            if ($excludedId !== '' && preg_match('/^[a-f0-9]{64}$/', $excludedId)) {
                $excludedIds[$excludedId] = true;
            }
        }
    }
    $query = isset($_GET['q']) && is_string($_GET['q']) ? tb_clean_text($_GET['q'], 120) : '';
    $normalized = tn_normalize($query);
    if (function_exists('mb_strlen')) {
        $queryLength = mb_strlen($normalized, 'UTF-8');
    } else {
        $queryLength = strlen($normalized);
    }
    if ($queryLength > 120) {
        tn_api_respond(400, array('ok' => false, 'error' => 'invalid_query'));
    }
    $allowed = tn_rate_limit('search_rate', $ipKey, 2000, 3600);
    if ($allowed === null) {
        tn_api_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
    }
    if ($allowed === false) {
        tn_api_respond(429, array('ok' => false, 'error' => 'rate_limited'));
    }
    $results = $normalized === '' ? tn_suggest_tracks(4, $excludedIds) : tn_search_tracks($query, 4);
    if ($results === false) {
        tn_api_respond(503, array('ok' => false, 'error' => 'catalog_unavailable'));
    }
    $publicResults = array();
    foreach ($results as $track) {
        $track['preview_name'] = $track['source'];
        unset($track['source']);
        unset($track['score']);
        $publicResults[] = $track;
    }
    tn_api_respond(200, array(
        'ok' => true,
        'csrf_token' => tb_csrf_token($identity),
        'results' => $publicResults
    ));
}

if ($method !== 'POST' || $action !== 'nominate') {
    tn_api_respond(405, array('ok' => false, 'error' => 'method_not_allowed'));
}
$length = isset($_SERVER['CONTENT_LENGTH']) ? (int)$_SERVER['CONTENT_LENGTH'] : 0;
if ($length > 2048) {
    tn_api_respond(413, array('ok' => false, 'error' => 'request_too_large'));
}
$raw = file_get_contents('php://input');
if ($raw === false || strlen($raw) > 2048) {
    tn_api_respond(413, array('ok' => false, 'error' => 'request_too_large'));
}
$input = json_decode($raw, true);
if (!is_array($input)) {
    tn_api_respond(400, array('ok' => false, 'error' => 'invalid_request'));
}
if (!tb_check_csrf(isset($input['csrf_token']) ? $input['csrf_token'] : '', $identity)) {
    tn_api_respond(403, array('ok' => false, 'error' => 'csrf_invalid'));
}
$allowed = tn_rate_limit('nomination_rate', $ipKey, 20, 86400);
if ($allowed === null) {
    tn_api_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
}
if ($allowed === false) {
    tn_api_respond(429, array('ok' => false, 'error' => 'rate_limited'));
}
$trackId = isset($input['track_id']) && is_string($input['track_id']) ? $input['track_id'] : '';
$track = tn_find_catalog_track($trackId);
if ($track === false) {
    tn_api_respond(400, array('ok' => false, 'error' => 'track_not_found'));
}
$result = tn_submit($track, $identity);
if (empty($result['ok'])) {
    $error = isset($result['error']) ? $result['error'] : 'nomination_failed';
    $status = $error === 'duplicate_nomination' ? 409 :
        ($error === 'rate_limited' ? 429 : ($error === 'storage_unavailable' || $error === 'storage_corrupt' ? 503 : 400));
    tn_api_respond($status, $result);
}
tn_api_respond(200, $result);
