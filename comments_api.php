<?php
// Track comments API (chat-style). Reading is public; posting and deleting require the existing login token.
// Storage: plain text files data/track_comments_<md5 of track>.txt, one comment per line: time^id^author^message
ini_set('display_errors', 0);
error_reporting(E_ALL);
date_default_timezone_set('UTC');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once dirname(__FILE__) . '/inc/seo.php';
require_once dirname(__FILE__) . '/inc/resident_dj.php';

define('LRC_MAX_LENGTH', 300);
define('LRC_MAX_PER_TRACK', 500);
define('LRC_MIN_INTERVAL', 5);

function lrc_respond($code, $data)
{
    header('X-PHP-Response-Code: ' . $code, true, $code);
    echo json_encode($data);
    exit;
}

function lrc_data_root()
{
    $dirs = lr_data_dirs();
    foreach ($dirs as $dir) {
        if (is_file($dir . 'playlists/tokens.txt')) {
            return $dir;
        }
    }
    foreach ($dirs as $dir) {
        if (is_dir($dir)) {
            return $dir;
        }
    }
    return '';
}

function lrc_bearer()
{
    $keys = array('HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION');
    foreach ($keys as $key) {
        if (isset($_SERVER[$key]) && preg_match('/Bearer\s+(.*)$/i', $_SERVER[$key], $m)) {
            return trim($m[1]);
        }
    }
    // Some Apache/CGI setups strip the Authorization header.
    return isset($_SERVER['HTTP_X_AUTH_TOKEN']) ? trim($_SERVER['HTTP_X_AUTH_TOKEN']) : '';
}

function lrc_user($root)
{
    $token = lrc_bearer();
    $file = $root . 'playlists/tokens.txt';
    if ($token === '' || !is_file($file)) {
        return '';
    }
    $lines = file($file);
    if (!is_array($lines)) {
        return '';
    }
    foreach ($lines as $line) {
        $parts = explode('|', trim($line));
        if (count($parts) < 3 || trim($parts[0]) !== $token) {
            continue;
        }
        if ((int) trim($parts[2]) < time()) {
            return '';
        }
        return trim($parts[1]);
    }
    return '';
}

function lrc_parse($text)
{
    $items = array();
    $lines = explode("\n", str_replace("\r", '', $text));
    foreach ($lines as $line) {
        $parts = explode('^', $line, 6);
        if (count($parts) < 6 || !ctype_digit($parts[0]) || !ctype_digit($parts[3]) || !ctype_digit($parts[4])) {
            continue;
        }
        $items[] = array('ts' => (int) $parts[0], 'id' => $parts[1], 'u' => $parts[2], 'pos' => (int) $parts[3], 'dur' => (int) $parts[4], 't' => $parts[5]);
    }
    return $items;
}

function lrc_serialize($items)
{
    $out = '';
    foreach ($items as $row) {
        $out .= $row['ts'] . '^' . $row['id'] . '^' . $row['u'] . '^' . $row['pos'] . '^' . $row['dur'] . '^' . $row['t'] . "\n";
    }
    return $out;
}

function lrc_public($items, $user)
{
    $list = array();
    foreach ($items as $row) {
        $list[] = array(
            'id' => $row['id'],
            'user' => $row['u'],
            'text' => $row['t'],
            'time' => $row['ts'],
            'pos' => $row['pos'],
            'dur' => $row['dur'],
            'mine' => ($user !== '' && strtolower($user) === strtolower($row['u']))
        );
    }
    return array_reverse($list);
}

function lrc_is_admin($root, $user)
{
    $file = $root . 'log_base.txt';
    if ($user === '' || !is_file($file)) {
        return false;
    }
    $lines = file($file);
    if (!is_array($lines)) {
        return false;
    }
    foreach ($lines as $line) {
        $fields = explode('|', trim($line));
        if (count($fields) < 3) {
            continue;
        }
        $login = preg_replace('/^\xEF\xBB\xBF/', '', trim($fields[0]));
        if ($login === $user && (int) trim($fields[2]) === 1) {
            return true;
        }
    }
    return false;
}

// Map md5(track) => track name for every catalog entry, to label comment files.
function lrc_track_names()
{
    $map = array();
    $base = lr_read_rows('base.txt', 4);
    if ($base !== null) {
        foreach ($base as $fields) {
            $map[md5(strtolower(trim($fields[0])))] = trim($fields[0]);
        }
    }
    $episodes = lr_episodes();
    if ($episodes !== null) {
        foreach ($episodes as $episode) {
            $map[md5(strtolower($episode['name']))] = $episode['name'];
        }
    }
    $chart = lr_read_rows('top40.txt', 4);
    if ($chart !== null) {
        foreach ($chart as $fields) {
            $key = md5(strtolower(trim($fields[1])));
            if (!isset($map[$key])) {
                $map[$key] = trim($fields[1]);
            }
        }
    }
    return $map;
}

// Admins (level 1) moderate every comment; Resident DJs (level 2) only comments on their mixshow episodes.
function lrc_moderation_level($root, $user)
{
    $level = rd_user_level($user, $root);
    return ($level === 1 || $level === 2) ? $level : 0;
}

function lrc_allowed_hashes($root, $user)
{
    $hashes = array();
    foreach (rd_user_show_episodes($user, $root) as $episode) {
        $hashes[$episode['hash']] = true;
    }
    return $hashes;
}

function lrc_admin($method, $root, $user)
{
    if ($user === '') {
        lrc_respond(401, array('error' => 'authentication_required'));
    }
    $level = lrc_moderation_level($root, $user);
    if ($level < 1) {
        lrc_respond(403, array('error' => 'admin_required'));
    }
    $allowed = $level === 1 ? null : lrc_allowed_hashes($root, $user);
    if ($method === 'GET') {
        $names = lrc_track_names();
        $out = array();
        $files = glob($root . 'track_comments_*.txt');
        if (!is_array($files)) {
            $files = array();
        }
        foreach ($files as $path) {
            if (!preg_match('/track_comments_([a-f0-9]{32})\.txt$/', $path, $m)) {
                continue;
            }
            if ($allowed !== null && !isset($allowed[$m[1]])) {
                continue;
            }
            $text = file_get_contents($path);
            $items = lrc_parse($text === false ? '' : $text);
            if (!count($items)) {
                continue;
            }
            $list = array();
            foreach ($items as $row) {
                $list[] = array('id' => $row['id'], 'user' => $row['u'], 'text' => $row['t'], 'time' => $row['ts'], 'pos' => $row['pos'], 'dur' => $row['dur']);
            }
            $out[] = array('hash' => $m[1], 'track' => isset($names[$m[1]]) ? $names[$m[1]] : '(unknown track)', 'comments' => $list);
        }
        lrc_respond(200, array('ok' => true, 'tracks' => $out));
    }
    if ($method !== 'POST') {
        lrc_respond(405, array('error' => 'method_not_allowed'));
    }
    $body = json_decode(file_get_contents('php://input'), true);
    $hash = is_array($body) && isset($body['hash']) ? (string) $body['hash'] : '';
    $id = is_array($body) && isset($body['id']) ? (string) $body['id'] : '';
    $action = is_array($body) && isset($body['action']) ? $body['action'] : '';
    if (!preg_match('/^[a-f0-9]{32}$/', $hash) || $id === '' || ($action !== 'admin_delete' && $action !== 'admin_edit')) {
        lrc_respond(400, array('error' => 'bad_request'));
    }
    if ($allowed !== null && !isset($allowed[$hash])) {
        lrc_respond(403, array('error' => 'forbidden_track'));
    }
    $path = $root . 'track_comments_' . $hash . '.txt';
    if (!is_file($path)) {
        lrc_respond(404, array('error' => 'not_found'));
    }
    $message = '';
    if ($action === 'admin_edit') {
        $message = lr_utf8(isset($body['text']) ? (string) $body['text'] : '');
        $message = trim(preg_replace('/\s+/u', ' ', strip_tags($message)));
        if ($message === '') {
            lrc_respond(400, array('error' => 'empty'));
        }
        if (lr_length($message) > LRC_MAX_LENGTH) {
            $message = lr_substr($message, LRC_MAX_LENGTH);
        }
    }
    $handle = @fopen($path, 'c+');
    if (!$handle) {
        lrc_respond(500, array('error' => 'write_failed'));
    }
    flock($handle, LOCK_EX);
    $text = stream_get_contents($handle);
    $items = lrc_parse($text === false ? '' : $text);
    $kept = array();
    $found = false;
    foreach ($items as $row) {
        if ($row['id'] === $id) {
            $found = true;
            if ($action === 'admin_edit') {
                $row['t'] = $message;
                $kept[] = $row;
            }
        } else {
            $kept[] = $row;
        }
    }
    if (!$found) {
        flock($handle, LOCK_UN);
        fclose($handle);
        lrc_respond(404, array('error' => 'not_found'));
    }
    rewind($handle);
    ftruncate($handle, 0);
    fwrite($handle, lrc_serialize($kept));
    fflush($handle);
    flock($handle, LOCK_UN);
    fclose($handle);
    lrc_respond(200, array('ok' => true, 'text' => $message));
}

$method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET';
if (isset($_GET['admin'])) {
    $adminRoot = lrc_data_root();
    if ($adminRoot === '') {
        lrc_respond(500, array('error' => 'storage_unavailable'));
    }
    lrc_admin($method, $adminRoot, lrc_user($adminRoot));
}
$name =  isset($_GET['t']) ? trim($_GET['t']) : '';
if ($name === '' || strlen($name) > 300) {
    lrc_respond(400, array('error' => 'bad_track'));
}
$track = lr_find_track($name);
if (!$track) {
    $episode = lr_find_episode($name);
    $track = $episode ? array('name' => $episode['name']) : false;
}
if (!$track) {
    lrc_respond(404, array('error' => 'track_not_found'));
}
$root = lrc_data_root();
if ($root === '') {
    lrc_respond(500, array('error' => 'storage_unavailable'));
}
$file = $root . 'track_comments_' . md5(strtolower($track['name'])) . '.txt';
$user = lrc_user($root);

if ($method === 'GET') {
    $text = is_file($file) ? file_get_contents($file) : '';
    lrc_respond(200, array('comments' => lrc_public(lrc_parse($text === false ? '' : $text), $user), 'user' => $user));
}
if ($method !== 'POST') {
    lrc_respond(405, array('error' => 'method_not_allowed'));
}
if ($user === '') {
    lrc_respond(401, array('error' => 'login_required'));
}
$body = json_decode(file_get_contents('php://input'), true);
if (!is_array($body)) {
    lrc_respond(400, array('error' => 'bad_request'));
}
$action = isset($body['action']) ? $body['action'] : 'add';

$handle = @fopen($file, 'c+');
if (!$handle) {
    lrc_respond(500, array('error' => 'write_failed'));
}
flock($handle, LOCK_EX);
$text = stream_get_contents($handle);
$items = lrc_parse($text === false ? '' : $text);

if ($action === 'delete') {
    $id = isset($body['id']) ? (string) $body['id'] : '';
    $kept = array();
    $removed = false;
    foreach ($items as $row) {
        if ($row['id'] === $id && strtolower($row['u']) === strtolower($user)) {
            $removed = true;
        } else {
            $kept[] = $row;
        }
    }
    if (!$removed) {
        lrc_respond(404, array('error' => 'not_found'));
    }
    $items = $kept;
} else {
    $message = isset($body['text']) ? lr_utf8((string) $body['text']) : '';
    $message = trim(preg_replace('/\s+/u', ' ', strip_tags($message)));
    if ($message === '') {
        lrc_respond(400, array('error' => 'empty'));
    }
    if (lr_length($message) > LRC_MAX_LENGTH) {
        $message = lr_substr($message, LRC_MAX_LENGTH);
    }
    $now = time();
    for ($i = count($items) - 1; $i >= 0; $i--) {
        if (strtolower($items[$i]['u']) === strtolower($user)) {
            if ($now - $items[$i]['ts'] < LRC_MIN_INTERVAL) {
                lrc_respond(429, array('error' => 'too_fast'));
            }
            break;
        }
    }
    $pos = isset($body['pos']) ? (int) $body['pos'] : 0;
    $dur = isset($body['dur']) ? (int) $body['dur'] : 0;
    if ($dur < 1 || $dur > 86400 || $pos < 0 || $pos > $dur) {
        $pos = 0;
        $dur = 0;
    }
    $items[] = array('ts' => $now, 'id' => substr(md5(uniqid(mt_rand(), true)), 0, 10), 'u' => str_replace(array('^', "\n", "\r"), '', $user), 'pos' => $pos, 'dur' => $dur, 't' => $message);
    if (count($items) > LRC_MAX_PER_TRACK) {
        $items = array_slice($items, -LRC_MAX_PER_TRACK);
    }
}

rewind($handle);
ftruncate($handle, 0);
fwrite($handle, lrc_serialize($items));
fflush($handle);
flock($handle, LOCK_UN);
fclose($handle);
lrc_respond(200, array('ok' => true, 'comments' => lrc_public($items, $user), 'user' => $user));
