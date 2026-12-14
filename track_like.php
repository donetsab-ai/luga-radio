<?php
// track_like.php (PHP 5.3+)
// Counter for likes/dislikes in both catalogues:
//   data/base.txt  name|likes|added|genre|flag
//   data/main.txt  name|likes|added|flag
// Query: ?track=...&delta=1 or delta=-1
//
// A row that is flagged ("inactive" in base.txt, "removed" in main.txt) has no file on the server.
// The flag lives in the last field, so the counter must NOT rebuild the row from a fixed number of
// fields - otherwise a liked hidden track would silently reappear in every list.

ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json; charset=UTF-8');

function tl_status($code)
{
    $codes = array(200 => 'OK', 400 => 'Bad Request', 404 => 'Not Found', 500 => 'Internal Server Error');
    header('HTTP/1.1 ' . $code . ' ' . (isset($codes[$code]) ? $codes[$code] : 'OK'));
}

function tl_escape($value)
{
    return str_replace(array('\\', '"', "\r", "\n", "\t"),
        array('\\\\', '\\"', '\\r', '\\n', '\\t'), (string)$value);
}

function tl_ok($extra = '')
{
    tl_status(200);
    echo '{"ok":true,"result":"Saved"' . $extra . '}';
    exit;
}

function tl_error($code, $message, $http = 400, $extra = '')
{
    tl_status($http);
    echo '{"ok":false,"result":"Error","error_code":"' . tl_escape($code) .
        '","error_desc":"' . tl_escape($message) . '"' . $extra . '}';
    exit;
}

function tl_key($value)
{
    $value = strtolower(trim((string)$value));
    $value = preg_replace('/^\xEF\xBB\xBF/', '', $value);
    $value = preg_replace('/\.mp3$/i', '', $value);
    return preg_replace('/\s+/', ' ', $value);
}

$track = isset($_GET['track']) ? trim($_GET['track']) : '';
$delta = isset($_GET['delta']) ? trim($_GET['delta']) : '';

if ($track === '' || $delta === '') {
    tl_error('missing_params', 'Params track and delta are required');
}
if (strpos($track, "\n") !== false || strpos($track, "\r") !== false || strpos($track, '|') !== false) {
    tl_error('bad_track', 'Bad track name');
}
if (!preg_match('/^-?[0-9]+$/', $delta)) {
    tl_error('bad_delta', 'delta must be an integer');
}
$deltaValue = (int)$delta;
if ($deltaValue === 0) {
    tl_error('bad_delta', 'delta must not be zero');
}

$needle = tl_key($track);
$root = isset($_SERVER['DOCUMENT_ROOT']) ? rtrim($_SERVER['DOCUMENT_ROOT'], '/\\') : rtrim(dirname(__FILE__), '/\\');
$files = array($root . '/data/base.txt', $root . '/data/main.txt');

// Rewrites one row in place; keeps every field (including the hidden flag) and a trailing pipe.
function tl_update_file($path, $track, $needle, $deltaValue)
{
    if (!is_file($path) || !is_readable($path) || !is_writable($path)) {
        return array('ok' => false, 'skip' => true, 'reason' => 'not_available', 'path' => $path);
    }
    $handle = fopen($path, 'c+');
    if (!$handle) {
        return array('ok' => false, 'skip' => false, 'reason' => 'cannot_open', 'path' => $path);
    }
    if (!flock($handle, LOCK_EX)) {
        fclose($handle);
        return array('ok' => false, 'skip' => false, 'reason' => 'cannot_lock', 'path' => $path);
    }
    rewind($handle);
    $content = (string)stream_get_contents($handle);
    $lines = preg_split("/\r\n|\n|\r/", $content);
    while (count($lines) > 0 && trim($lines[count($lines) - 1]) === '') {
        array_pop($lines);
    }

    $found = false;
    $matched = '';
    $oldLikes = 0;
    $newLikes = 0;
    for ($i = 0; $i < count($lines); $i++) {
        $line = $lines[$i];
        if ($line === '') {
            continue;
        }
        $fields = explode('|', $line);
        $name = preg_replace('/^\xEF\xBB\xBF/', '', trim(str_replace("\r", '', $fields[0])));
        $hit = (strcasecmp($name, $track) === 0) || (tl_key($name) === $needle && $needle !== '');
        if (!$hit) {
            continue;
        }
        $found = true;
        $matched = $name;
        $likeValue = isset($fields[1]) ? trim($fields[1]) : '0';
        $oldLikes = ctype_digit($likeValue) ? (int)$likeValue : 0;
        $newLikes = max(0, $oldLikes + $deltaValue);
        while (count($fields) < 2) {
            $fields[] = '';
        }
        $fields[1] = (string)$newLikes;
        $lines[$i] = implode('|', $fields);
        break;
    }

    if (!$found) {
        flock($handle, LOCK_UN);
        fclose($handle);
        return array('ok' => false, 'skip' => true, 'reason' => 'track_not_found', 'path' => $path);
    }

    $written = false;
    if (ftruncate($handle, 0)) {
        rewind($handle);
        $written = fwrite($handle, implode("\n", $lines) . "\n");
        fflush($handle);
    }
    flock($handle, LOCK_UN);
    fclose($handle);
    if ($written === false) {
        return array('ok' => false, 'skip' => false, 'reason' => 'cannot_write', 'path' => $path);
    }
    return array('ok' => true, 'path' => $path, 'track' => $matched, 'old_likes' => $oldLikes, 'new_likes' => $newLikes);
}

$updates = array();
$updated = false;
foreach ($files as $file) {
    $result = tl_update_file($file, $track, $needle, $deltaValue);
    $updates[] = $result;
    if (!empty($result['ok'])) {
        $updated = true;
    }
    if (empty($result['ok']) && isset($result['skip']) && $result['skip'] === false) {
        tl_error('db_error', 'Catalogue is not writable: ' . $result['reason'], 500,
            ',"path":"' . tl_escape($result['path']) . '"');
    }
}

if (!$updated) {
    tl_error('track_not_found', 'Track not found in any catalogue', 404, ',"track":"' . tl_escape($track) . '"');
}

$extra = ',"track":"' . tl_escape($track) . '","delta":' . $deltaValue . ',"db_updates":[';
for ($i = 0; $i < count($updates); $i++) {
    $row = $updates[$i];
    if ($i > 0) {
        $extra .= ',';
    }
    if (!empty($row['ok'])) {
        $extra .= '{"ok":true,"path":"' . tl_escape($row['path']) . '","track":"' . tl_escape($row['track']) .
            '","old_likes":' . (int)$row['old_likes'] . ',"new_likes":' . (int)$row['new_likes'] . '}';
    } else {
        $extra .= '{"ok":false,"path":"' . tl_escape($row['path']) . '","reason":"' . tl_escape($row['reason']) . '"}';
    }
}
$extra .= ']';
tl_ok($extra);

