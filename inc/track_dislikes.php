<?php
// Track dislikes. A dislike subtracts one point from the track's score (likes) in <data>/base.txt and <data>/top40.txt.
// Storage: <data>/track_dislikes.txt keeps per-user cooldowns ("u") and deductions
// against the remote catalogue ("d") when base.txt cannot be updated locally.
// Old "t|<md5 of track>|<count>" lines from the former separate counter are ignored and dropped on the next write.
require_once dirname(__FILE__) . '/seo.php';

define('TD_COOLDOWN', 21600);

function td_data_root()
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

function td_track_key($track)
{
    return md5(lr_lower(preg_replace('/\.mp3$/i', '', trim($track))));
}

function td_bearer()
{
    $keys = array('HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION');
    foreach ($keys as $key) {
        if (isset($_SERVER[$key]) && preg_match('/Bearer\s+(.*)$/i', $_SERVER[$key], $m)) {
            return trim($m[1]);
        }
    }
    return isset($_SERVER['HTTP_X_AUTH_TOKEN']) ? trim($_SERVER['HTTP_X_AUTH_TOKEN']) : '';
}

function td_user($root)
{
    $token = td_bearer();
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
        return (int) trim($parts[2]) < time() ? '' : trim($parts[1]);
    }
    return '';
}

function td_is_admin($root, $user)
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

function td_parse($text)
{
    $data = array('d' => array(), 'u' => array());
    foreach (explode("\n", str_replace("\r", '', $text)) as $line) {
        $parts = explode('|', $line);
        if (count($parts) === 3 && isset($data[$parts[0]]) && preg_match('/^[a-f0-9]{32}$/', $parts[1]) && ctype_digit($parts[2])) {
            $data[$parts[0]][$parts[1]] = (int) $parts[2];
        }
    }
    return $data;
}

function td_top40_dislikes()
{
    $file = @fopen(td_data_root() . 'track_dislikes.txt', 'r');
    if (!$file) {
        return array();
    }
    $text = '';
    if (flock($file, LOCK_SH)) {
        $text = stream_get_contents($file);
        flock($file, LOCK_UN);
    }
    fclose($file);
    $data = td_parse($text === false ? '' : $text);
    return $data['d'];
}

function td_norm_name($name)
{
    return lr_lower(preg_replace('/\.mp3$/i', '', trim($name)));
}

// Changes the score (likes) of one track in a catalogue file in place, never below 0.
// $scoreColumn / $nameColumn are field indexes (base.txt: name|likes|..., top40.txt: score|name|...).
// Returns array('ok'=>bool,'found'=>bool,'value'=>int); 'ok' is false only when the file exists but cannot be updated.
function td_adjust_score($path, $scoreColumn, $nameColumn, $needle, $delta)
{
    $none = array('ok' => true, 'found' => false, 'value' => 0);
    $failed = array('ok' => false, 'found' => false, 'value' => 0);
    if ($path === '' || !is_file($path)) {
        return $none;
    }
    if (!is_readable($path) || !is_writable($path)) {
        return $failed;
    }
    $fp = fopen($path, 'c+');
    if (!$fp) {
        return $failed;
    }
    if (!flock($fp, LOCK_EX)) {
        fclose($fp);
        return $failed;
    }
    $text = stream_get_contents($fp);
    if ($text === false) {
        flock($fp, LOCK_UN);
        fclose($fp);
        return $failed;
    }
    $eol = strpos($text, "\r\n") !== false ? "\r\n" : "\n";
    $lines = preg_split('/\r\n|\n|\r/', $text);
    $found = false;
    $old = 0;
    $value = 0;
    $lastColumn = max($scoreColumn, $nameColumn);
    foreach ($lines as $index => $line) {
        if (trim($line) === '') {
            continue;
        }
        $fields = explode('|', $line);
        if (count($fields) <= $lastColumn) {
            continue;
        }
        $name = preg_replace('/^\xEF\xBB\xBF/', '', trim($fields[$nameColumn]));
        if (td_norm_name($name) !== $needle) {
            continue;
        }
        $score = preg_replace('/^\xEF\xBB\xBF/', '', trim($fields[$scoreColumn]));
        $old = ctype_digit($score) ? (int) $score : 0;
        $value = max(0, $old + $delta);
        $fields[$scoreColumn] = (string) $value;
        $lines[$index] = implode('|', $fields);
        $found = true;
        break;
    }
    $ok = true;
    if ($found && $value !== $old) {
        $output = implode($eol, $lines);
        ftruncate($fp, 0);
        rewind($fp);
        $written = fwrite($fp, $output);
        fflush($fp);
        $ok = $written !== false && $written === strlen($output);
    }
    flock($fp, LOCK_UN);
    fclose($fp);
    return array('ok' => $ok, 'found' => $found, 'value' => $value);
}

// A dislike takes one point away from the track's accumulated score (the likes) instead of being counted separately.
// Returns array('ok'=>true,'likes'=>n) or array('ok'=>false,'error'=>code,'retry_after'=>seconds).
function td_dislike($root, $user, $isAdmin, $track, $catalogueLikes = null)
{
    $fp = fopen($root . 'track_dislikes.txt', 'c+');
    if (!$fp) {
        return array('ok' => false, 'error' => 'storage_unavailable');
    }
    if (!flock($fp, LOCK_EX)) {
        fclose($fp);
        return array('ok' => false, 'error' => 'storage_unavailable');
    }
    $text = stream_get_contents($fp);
    $data = td_parse($text === false ? '' : $text);
    $now = time();
    $userKey = md5(strtolower($user));
    if (!$isAdmin && isset($data['u'][$userKey]) && $now - $data['u'][$userKey] < TD_COOLDOWN) {
        flock($fp, LOCK_UN);
        fclose($fp);
        return array('ok' => false, 'error' => 'cooldown', 'retry_after' => TD_COOLDOWN - ($now - $data['u'][$userKey]));
    }
    // Take one point away from the accumulated score: base.txt (name|likes|...) and the chart top40.txt (score|name|...).
    $needle = td_norm_name($track);
    $base = td_adjust_score(lr_data_file('base.txt'), 1, 0, $needle, -1);
    $chart = td_adjust_score(lr_data_file('top40.txt'), 0, 1, $needle, -1);
    if (!$base['ok'] || !$chart['ok'] || (!$base['found'] && !$chart['found'] && $catalogueLikes === null)) {
        flock($fp, LOCK_UN);
        fclose($fp);
        return array('ok' => false, 'error' => $base['ok'] && $chart['ok'] ? 'track_not_found' : 'storage_unavailable');
    }
    $likes = $base['found'] ? $base['value'] : $chart['value'];
    $trackKey = td_track_key($track);
    $deductions = isset($data['d'][$trackKey]) ? $data['d'][$trackKey] : 0;
    if (!$base['found'] && $catalogueLikes !== null) {
        $likes = max(0, $catalogueLikes - $deductions);
        if ($likes > 0) {
            $data['d'][$trackKey] = $deductions + 1;
            --$likes;
        }
    } elseif ($base['found']) {
        $likes = max(0, $likes - $deductions);
    }

    if (!$isAdmin) {
        $data['u'][$userKey] = $now;
    }
    $out = '';
    foreach ($data['d'] as $key => $value) {
        $out .= 'd|' . $key . '|' . $value . "\n";
    }
    foreach ($data['u'] as $key => $value) {
        if ($now - $value < TD_COOLDOWN) {
            $out .= 'u|' . $key . '|' . $value . "\n";
        }
    }
    ftruncate($fp, 0);
    rewind($fp);
    $written = fwrite($fp, $out);
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    if ($written === false) {
        return array('ok' => false, 'error' => 'storage_unavailable');
    }
    return array('ok' => true, 'likes' => $likes);
}
