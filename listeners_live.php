<?php
// Live listener counter endpoint.
// Visibility is a station setting kept in data/live_counter.txt: off | admins | all.
// Admin detection uses the regular login token; guests may call it (needed for "all").
ini_set('display_errors', 0);
error_reporting(E_ALL);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once dirname(__FILE__) . '/inc/track_dislikes.php';

function llv_respond($code, $data)
{
    header('X-PHP-Response-Code: ' . $code, true, $code);
    echo json_encode($data);
    exit;
}

$root = td_data_root();
if ($root === '') {
    llv_respond(500, array('ok' => false, 'error' => 'storage_unavailable'));
}

$mode = 'admins';
$modeFile = $root . 'live_counter.txt';
if (is_file($modeFile)) {
    $stored = trim((string) @file_get_contents($modeFile));
    if (in_array($stored, array('off', 'admins', 'all'), true)) {
        $mode = $stored;
    }
}

$user = td_user($root);
$isAdmin = $user === '' ? false : td_is_admin($root, $user);
$allowed = ($mode === 'all') || ($mode === 'admins' && $isAdmin);

$payload = array('ok' => true, 'mode' => $mode, 'allowed' => $allowed, 'is_admin' => $isAdmin);
if (!$allowed) {
    llv_respond(200, $payload);
}

// Current value and the change against an hour ago, from the sampler history.
$current = null;
$reference = null;
$updated = 0;
$now = time();
$lines = @file($root . 'listeners_15s.txt', FILE_IGNORE_NEW_LINES);
if (is_array($lines)) {
    for ($i = count($lines) - 1; $i >= 0; $i--) {
        $parts = explode('|', trim($lines[$i]));
        if (count($parts) < 2 || !ctype_digit($parts[0])) {
            continue;
        }
        $ts = (int) $parts[0];
        if ($current === null && $now - $ts <= 120) {
            $current = (int) $parts[1];
            $updated = $ts;
        }
        if ($current !== null && $ts <= $now - 3600) {
            $reference = (int) $parts[1];
            break;
        }
    }
}

$payload['current'] = $current;
$payload['delta'] = ($current !== null && $reference !== null) ? $current - $reference : null;
$payload['updated'] = $updated;
llv_respond(200, $payload);
