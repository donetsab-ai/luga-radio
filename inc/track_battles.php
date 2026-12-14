<?php
// Track battle storage and domain helpers. Compatible with PHP 5.3.

function tb_root()
{
    $root = dirname(dirname(__FILE__));
    if (!empty($_SERVER['DOCUMENT_ROOT'])) {
        $documentRoot = rtrim($_SERVER['DOCUMENT_ROOT'], '/\\');
        if ($documentRoot !== '' && is_dir($documentRoot . '/data')) {
            return $documentRoot;
        }
    }
    return $root;
}

function tb_storage_directory($create)
{
    $directory = tb_root() . '/data/track_battles';
    if (!is_dir($directory) && $create && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
        return false;
    }
    if (!is_dir($directory)) {
        return false;
    }
    $deny = $directory . '/.htaccess';
    $index = $directory . '/index.html';
    if (!is_file($deny) && $create &&
            @file_put_contents($deny, "Options -Indexes\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n") === false) {
        return false;
    }
    if (!is_file($index) && $create && @file_put_contents($index, '') === false) {
        return false;
    }
    if (!is_file($deny) || !is_file($index)) {
        return false;
    }
    return $directory;
}

function tb_story_directory($create)
{
    $storage = tb_storage_directory($create);
    if ($storage === false) {
        return false;
    }
    $directory = $storage . '/stories';
    if (!is_dir($directory) && $create && !@mkdir($directory, 0755) && !is_dir($directory)) {
        return false;
    }
    if (!is_dir($directory)) {
        return false;
    }
    $deny = $directory . '/.htaccess';
    $index = $directory . '/index.html';
    if (!is_file($deny) && $create &&
            @file_put_contents($deny, "Options -Indexes\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n") === false) {
        return false;
    }
    if (!is_file($index) && $create && @file_put_contents($index, '') === false) {
        return false;
    }
    if (!is_file($deny) || !is_file($index)) {
        return false;
    }
    return $directory;
}

function tb_story_file_path($id)
{
    if (!is_string($id) || !preg_match('/^[A-Za-z0-9_-]{1,80}$/', $id)) {
        return false;
    }
    $directory = tb_story_directory(false);
    return $directory === false ? false : $directory . '/' . hash('sha256', $id) . '.png';
}

function tb_story_url($id, $version)
{
    $battleUrl = tb_public_url($id);
    $parts = parse_url($battleUrl);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host']) || empty($parts['path'])) {
        return '';
    }
    $directory = rtrim(dirname($parts['path']), '/\\');
    $path = ($directory === '' || $directory === '.') ? '' : $directory;
    $url = $parts['scheme'] . '://' . $parts['host'];
    if (isset($parts['port'])) {
        $url .= ':' . (int)$parts['port'];
    }
    return $url . $path . '/track_battle_story.php?id=' . rawurlencode($id) .
        '&v=' . (int)$version;
}

function tb_secret()
{
    $directory = tb_storage_directory(true);
    if ($directory === false) {
        return '';
    }
    $path = $directory . '/secret.key';
    if (is_file($path)) {
        $secret = trim((string)@file_get_contents($path));
        if (strlen($secret) >= 48) {
            return $secret;
        }
    }
    $bytes = false;
    if (function_exists('openssl_random_pseudo_bytes')) {
        $bytes = @openssl_random_pseudo_bytes(32);
    }
    $secret = $bytes !== false && strlen($bytes) === 32 ? bin2hex($bytes) : md5(uniqid(mt_rand(), true)) . md5(uniqid(mt_rand(), true));
    if (@file_put_contents($path, $secret, LOCK_EX) === false) {
        return '';
    }
    @chmod($path, 0600);
    return $secret;
}

function tb_read_store()
{
    $directory = tb_storage_directory(false);
    if ($directory === false) {
        return array('battles' => array(), 'rate' => array());
    }
    $path = $directory . '/battles.json';
    $lock = @fopen($directory . '/battles.lock', 'c');
    if (!$lock || !@flock($lock, LOCK_SH)) {
        if ($lock) {
            fclose($lock);
        }
        return false;
    }
    $contents = is_file($path) ? @file_get_contents($path) : '';
    @flock($lock, LOCK_UN);
    fclose($lock);
    if ($contents === '') {
        return array('battles' => array(), 'rate' => array());
    }
    $store = $contents === false ? null : json_decode($contents, true);
    if (!is_array($store) || !isset($store['battles']) || !is_array($store['battles'])) {
        return false;
    }
    if (!isset($store['rate']) || !is_array($store['rate'])) {
        $store['rate'] = array();
    }
    return $store;
}

function tb_update_store($callback)
{
    $directory = tb_storage_directory(true);
    if ($directory === false) {
        return array('ok' => false, 'error' => 'storage_unavailable');
    }
    $path = $directory . '/battles.json';
    $lock = @fopen($directory . '/battles.lock', 'c');
    if (!$lock || !@flock($lock, LOCK_EX)) {
        if ($lock) {
            fclose($lock);
        }
        return array('ok' => false, 'error' => 'storage_unavailable');
    }
    $contents = '';
    if (is_file($path)) {
        $contents = @file_get_contents($path);
        if ($contents === false) {
            @flock($lock, LOCK_UN);
            fclose($lock);
            return array('ok' => false, 'error' => 'storage_unavailable');
        }
    }
    $store = $contents === false || trim($contents) === '' ?
        array('battles' => array(), 'rate' => array()) : json_decode($contents, true);
    if (!is_array($store) || !isset($store['battles']) || !is_array($store['battles'])) {
        @flock($lock, LOCK_UN);
        fclose($lock);
        return array('ok' => false, 'error' => 'storage_corrupt');
    }
    if (!isset($store['rate']) || !is_array($store['rate'])) {
        $store['rate'] = array();
    }
    $arguments = array(&$store);
    $result = call_user_func_array($callback, $arguments);
    if (!is_array($result) || empty($result['ok'])) {
        @flock($lock, LOCK_UN);
        fclose($lock);
        return is_array($result) ? $result : array('ok' => false, 'error' => 'update_failed');
    }
    $json = json_encode($store);
    $temporary = $path . '.tmp_' . md5(uniqid(mt_rand(), true));
    $written = $json === false ? false : @file_put_contents($temporary, $json, LOCK_EX);
    if ($written === false || $written !== strlen($json) || !@chmod($temporary, 0600) ||
            !@rename($temporary, $path)) {
        if (file_exists($temporary)) {
            @unlink($temporary);
        }
        @flock($lock, LOCK_UN);
        fclose($lock);
        return array('ok' => false, 'error' => 'storage_unavailable');
    }
    @flock($lock, LOCK_UN);
    fclose($lock);
    return $result;
}

function tb_clean_text($value, $maximum)
{
    if (!is_string($value) && !is_numeric($value)) {
        return '';
    }
    $text = trim(preg_replace('/[\x00-\x1F\x7F]/', ' ', (string)$value));
    $text = preg_replace('/\s+/', ' ', $text);
    return function_exists('mb_substr') ? mb_substr($text, 0, $maximum, 'UTF-8') : substr($text, 0, $maximum);
}

function tb_valid_cover($value)
{
    $cover = tb_clean_text($value, 500);
    if ($cover === '') {
        return 'assets/img/lugaradio_white.jpg';
    }
    if (preg_match('/^(https:\/\/[A-Za-z0-9.-]+(?::[0-9]+)?\/[^\s]*)$/i', $cover) ||
            (preg_match('/^(?!\/)[A-Za-z0-9_][A-Za-z0-9_.\/?=&#-]*$/', $cover) &&
                !preg_match('/(^|\/)\.\.(\/|$)/', $cover))) {
        return $cover;
    }
    return '';
}

function tb_clean_track($input)
{
    if (!is_array($input)) {
        return false;
    }
    $artist = tb_clean_text(isset($input['artist']) ? $input['artist'] : '', 120);
    $title = tb_clean_text(isset($input['title']) ? $input['title'] : '', 160);
    $genre = tb_clean_text(isset($input['genre']) ? $input['genre'] : '', 60);
    $cover = tb_valid_cover(isset($input['cover']) ? $input['cover'] : '');
    $source = tb_clean_text(isset($input['source']) ? $input['source'] : '', 255);
    if ($artist === '' || $title === '' || $cover === '' || strpos($source, '|') !== false) {
        return false;
    }
    return array('artist' => $artist, 'title' => $title, 'genre' => $genre, 'cover' => $cover, 'source' => $source);
}

function tb_parse_datetime($value)
{
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value)) {
        return false;
    }
    $zone = new DateTimeZone('Europe/Nicosia');
    $date = DateTime::createFromFormat('!Y-m-d\TH:i', $value, $zone);
    if (!$date || $date->format('Y-m-d\TH:i') !== $value) {
        return false;
    }
    return $date->getTimestamp();
}

function tb_status($battle, $now)
{
    if (!isset($battle['status'])) {
        return 'draft';
    }
    if ($battle['status'] === 'draft' || $battle['status'] === 'cancelled') {
        return $battle['status'];
    }
    $start = isset($battle['starts_at']) ? (int)$battle['starts_at'] : 0;
    $end = isset($battle['ends_at']) ? (int)$battle['ends_at'] : 0;
    if ($end > 0 && $now >= $end) {
        return 'completed';
    }
    if ($start > 0 && $now >= $start && $end > $now) {
        return 'active';
    }
    return 'scheduled';
}

function tb_vote_totals($battle)
{
    $a = 0;
    $b = 0;
    if (isset($battle['votes']) && is_array($battle['votes'])) {
        foreach ($battle['votes'] as $vote) {
            if (isset($vote['track']) && $vote['track'] === 'a') {
                $a++;
            } elseif (isset($vote['track']) && $vote['track'] === 'b') {
                $b++;
            }
        }
    }
    return array($a, $b);
}

function tb_normalize_top40_track($value)
{
    $value = trim(preg_replace('/^\xEF\xBB\xBF/', '', (string)$value));
    $value = preg_replace('/\.mp3$/i', '', $value);
    $value = preg_replace('/\s+/', ' ', $value);
    return strtolower($value);
}

function tb_collect_top40_credits(&$totals, $battle)
{
    if (empty($battle['top40_bonus']['credits'])) {
        return;
    }
    foreach ($battle['top40_bonus']['credits'] as $side => $amount) {
        $track = $battle[$side === 'a' ? 'track_a' : 'track_b'];
        $name = !empty($track['source']) ? $track['source'] : $track['artist'] . ' - ' . $track['title'];
        $key = tb_normalize_top40_track($name);
        $totals[$key] = (isset($totals[$key]) ? $totals[$key] : 0) + (int) $amount;
    }
}

function tb_top40_bonuses()
{
    $store = tb_read_store();
    if ($store === false) {
        return array();
    }
    $totals = isset($store['deleted_top40_credits']) ? $store['deleted_top40_credits'] : array();
    foreach ($store['battles'] as $battle) {
        tb_collect_top40_credits($totals, $battle);
    }
    return $totals;
}

function tb_increment_top40_track($track, $amount)
{
    $path = tb_root() . '/data/top40.txt';
    if (!is_file($path) || !is_readable($path) || !is_writable($path)) {
        return array('ok' => false, 'error' => 'top40_unavailable');
    }
    $trackName = isset($track['source']) ? tb_clean_text($track['source'], 255) : '';
    if ($trackName === '') {
        $trackName = tb_clean_text($track['artist'] . ' - ' . $track['title'] . '.mp3', 255);
    }
    if ($trackName === '' || strpos($trackName, '|') !== false) {
        return array('ok' => false, 'error' => 'invalid_top40_track');
    }

    $file = @fopen($path, 'c+');
    if (!$file || !@flock($file, LOCK_EX)) {
        if ($file) {
            fclose($file);
        }
        return array('ok' => false, 'error' => 'top40_lock_failed');
    }
    rewind($file);
    $contents = stream_get_contents($file);
    if ($contents === false) {
        @flock($file, LOCK_UN);
        fclose($file);
        return array('ok' => false, 'error' => 'top40_read_failed');
    }
    $lines = preg_split("/\r\n|\n|\r/", $contents);
    while (count($lines) && trim($lines[count($lines) - 1]) === '') {
        array_pop($lines);
    }

    $target = tb_normalize_top40_track($trackName);
    $found = false;
    for ($i = 0; $i < count($lines); $i++) {
        if (trim($lines[$i]) === '') {
            continue;
        }
        $parts = explode('|', $lines[$i]);
        while (count($parts) && $parts[count($parts) - 1] === '') {
            array_pop($parts);
        }
        if (count($parts) < 2 || tb_normalize_top40_track($parts[1]) !== $target) {
            continue;
        }
        while (count($parts) < 4) {
            $parts[] = '';
        }
        $count = (int)preg_replace('/^\xEF\xBB\xBF/', '', trim($parts[0]));
        $parts[0] = (string)(max(0, $count) + (int)$amount);
        $lines[$i] = implode('|', array_slice($parts, 0, 4)) . '|';
        $found = true;
        break;
    }
    if (!$found) {
        $genre = isset($track['genre']) ? tb_clean_text($track['genre'], 60) : '';
        $lines[] = (int)$amount . '|' . $trackName . '|' . time() . '|' . $genre . '|';
    }

    $updated = implode("\n", $lines) . "\n";
    $written = @ftruncate($file, 0) && @rewind($file) && @fwrite($file, $updated) === strlen($updated);
    @fflush($file);
    @flock($file, LOCK_UN);
    fclose($file);
    if (!$written) {
        return array('ok' => false, 'error' => 'top40_write_failed');
    }
    return array('ok' => true);
}

function tb_settle_completed_battles()
{
    $snapshot = tb_read_store();
    if ($snapshot === false) {
        return array('ok' => false, 'error' => 'storage_unavailable');
    }
    $now = time();
    $pending = false;
    foreach ($snapshot['battles'] as $battle) {
        if (tb_status($battle, $now) === 'completed' && !isset($battle['top40_bonus'])) {
            $pending = true;
            break;
        }
    }
    if (!$pending) {
        return array('ok' => true);
    }
    return tb_update_store(function (&$store) {
        $now = time();
        foreach ($store['battles'] as $index => $battle) {
            if (tb_status($battle, $now) !== 'completed' || isset($battle['top40_bonus'])) {
                continue;
            }
            $totals = tb_vote_totals($battle);
            $credits = array();
            if ($totals[0] + $totals[1] > 2) {
                if ($totals[0] >= $totals[1]) {
                    $credits['a'] = 3;
                }
                if ($totals[1] >= $totals[0]) {
                    $credits['b'] = 3;
                }
            }
            foreach ($credits as $choice => $amount) {
                $trackKey = $choice === 'a' ? 'track_a' : 'track_b';
                $credit = tb_increment_top40_track($battle[$trackKey], $amount);
                if (empty($credit['ok'])) {
                    return array('ok' => false, 'error' => $credit['error']);
                }
            }
            $battle['top40_bonus'] = array(
                'checked_at' => time(),
                'votes_a' => $totals[0],
                'votes_b' => $totals[1],
                'credits' => $credits
            );
            $store['battles'][$index] = $battle;
        }
        return array('ok' => true);
    });
}

function tb_public_battle($battle, $identity)
{
    $now = time();
    $status = tb_status($battle, $now);
    $totals = tb_vote_totals($battle);
    $all = $totals[0] + $totals[1];
    $percentA = $all ? (int)round($totals[0] * 100 / $all) : 0;
    $percentB = $all ? 100 - $percentA : 0;
    $leader = $all === 0 || $totals[0] === $totals[1] ? ($all ? 'draw' : 'none') : ($totals[0] > $totals[1] ? 'a' : 'b');
    $votedTrack = '';
    $identities = tb_identity_parts($identity);
    if (count($identities) && isset($battle['votes']) && is_array($battle['votes'])) {
        foreach ($battle['votes'] as $vote) {
            $aliases = isset($vote['identity_aliases']) && is_array($vote['identity_aliases']) ?
                $vote['identity_aliases'] : (isset($vote['identity']) ? array($vote['identity']) : array());
            foreach ($identities as $candidateIdentity) {
                if (in_array($candidateIdentity, $aliases, true)) {
                    $votedTrack = isset($vote['track']) ? $vote['track'] : '';
                    break 2;
                }
            }
        }
    }
    $startDate = '';
    if (!empty($battle['starts_at'])) {
        $date = new DateTime('@' . (int)$battle['starts_at']);
        $date->setTimezone(new DateTimeZone('Europe/Nicosia'));
        $startDate = $date->format('Y-m-d');
    }
    $trackA = isset($battle['track_a']) ? $battle['track_a'] : array();
    $trackB = isset($battle['track_b']) ? $battle['track_b'] : array();
    unset($trackA['source']);
    unset($trackB['source']);
    $public = array(
        'battle_id' => isset($battle['id']) ? (string)$battle['id'] : '',
        'title' => isset($battle['title']) ? $battle['title'] : '',
        'date' => $startDate,
        'track_a' => $trackA,
        'track_b' => $trackB,
        'track_a_percent' => $percentA,
        'track_b_percent' => $percentB,
        'has_votes' => $all > 0,
        'leader' => $leader,
        'status' => $status,
        'can_vote' => $status === 'active' && $votedTrack === '',
        'user_voted' => $votedTrack !== '',
        'voted_track' => $votedTrack,
        'starts_at' => isset($battle['starts_at']) ? (int)$battle['starts_at'] : 0,
        'ends_at' => isset($battle['ends_at']) ? (int)$battle['ends_at'] : 0
    );
    return $public;
}

function tb_find_battle($store, $id)
{
    foreach ($store['battles'] as $index => $battle) {
        if (isset($battle['id']) && (string)$battle['id'] === (string)$id) {
            return array($index, $battle);
        }
    }
    return false;
}

function tb_active_battle($store, $now)
{
    foreach ($store['battles'] as $battle) {
        if (tb_status($battle, $now) === 'active') {
            return $battle;
        }
    }
    return null;
}

function tb_voter_identity()
{
    $secret = tb_secret();
    if ($secret === '') {
        return '';
    }
    $userIdentity = '';
    $authorization = '';
    if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
        $authorization = trim($_SERVER['HTTP_AUTHORIZATION']);
    } elseif (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        $authorization = trim($_SERVER['REDIRECT_HTTP_AUTHORIZATION']);
    }
    if (preg_match('/^Bearer\s+([A-Za-z0-9]+)$/i', $authorization, $matches)) {
        $tokensFile = tb_root() . '/data/playlists/tokens.txt';
        $usersFile = tb_root() . '/data/log_base.txt';
        if (is_readable($tokensFile) && is_readable($usersFile)) {
            $username = '';
            foreach (file($tokensFile, FILE_IGNORE_NEW_LINES) as $line) {
                $fields = explode('|', trim($line));
                if (count($fields) >= 3 && trim($fields[0]) === $matches[1] && (int)trim($fields[2]) >= time()) {
                    $username = trim($fields[1]);
                    break;
                }
            }
            if ($username !== '') {
                foreach (file($usersFile, FILE_IGNORE_NEW_LINES) as $line) {
                    $fields = explode('|', trim($line));
                    $recordUsername = isset($fields[0]) ? preg_replace('/^\xEF\xBB\xBF/', '', trim($fields[0])) : '';
                    if ($recordUsername === $username) {
                        $userIdentity = hash_hmac('sha256', 'user:' . $username, $secret);
                        break;
                    }
                }
                if ($userIdentity !== '') {
                    $aliasFile = tb_root() . '/data/account_aliases.txt';
                    if (is_readable($aliasFile)) {
                        foreach (file($aliasFile, FILE_IGNORE_NEW_LINES) as $aliasLine) {
                            $aliasFields = explode('|', trim($aliasLine), 2);
                            if (count($aliasFields) === 2 && trim($aliasFields[0]) === $username &&
                                    preg_match('/^[A-Za-z0-9_]{3,30}$/', trim($aliasFields[1]))) {
                                $userIdentity .= ':' . hash_hmac('sha256', 'user:' . trim($aliasFields[1]), $secret);
                            }
                        }
                    }
                }
            }
        }
    }
    $cookieName = 'lradio_battle_voter';
    $cookie = isset($_COOKIE[$cookieName]) ? (string)$_COOKIE[$cookieName] : '';
    if (!preg_match('/^([a-f0-9]{64})\.([a-f0-9]{64})$/', $cookie, $parts) ||
            !tb_equals(hash_hmac('sha256', $parts[1], $secret), $parts[2])) {
        $nonce = '';
        if (function_exists('openssl_random_pseudo_bytes')) {
            $bytes = @openssl_random_pseudo_bytes(32);
            if ($bytes !== false) {
                $nonce = bin2hex($bytes);
            }
        }
        if ($nonce === '') {
            $nonce = md5(uniqid(mt_rand(), true)) . md5(uniqid(mt_rand(), true));
        }
        $signature = hash_hmac('sha256', $nonce, $secret);
        $cookie = $nonce . '.' . $signature;
        $script = isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '/';
        $cookiePath = rtrim(dirname($script), '/\\');
        $cookiePath = $cookiePath === '' || $cookiePath === '.' ? '/' : $cookiePath . '/';
        $secure = !empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off';
        if (!$secure && isset($_SERVER['REQUEST_SCHEME']) && strtolower($_SERVER['REQUEST_SCHEME']) === 'https') {
            $secure = true;
        }
        header('Set-Cookie: ' . $cookieName . '=' . $cookie . '; expires=' . gmdate('D, d M Y H:i:s', time() + 31536000) . ' GMT; path=' . $cookiePath . '; HttpOnly; SameSite=Lax' . ($secure ? '; Secure' : ''));
    }
    $guestIdentity = hash_hmac('sha256', 'guest:' . $cookie, $secret);
    return $userIdentity === '' ? $guestIdentity : $userIdentity . ':' . $guestIdentity;
}

function tb_identity_parts($identity)
{
    $parts = explode(':', (string)$identity);
    $identities = array();
    foreach ($parts as $part) {
        if (preg_match('/^[a-f0-9]{64}$/', $part)) {
            $identities[] = $part;
        }
    }
    return $identities;
}

function tb_csrf_token($identity)
{
    $secret = tb_secret();
    if ($secret === '' || $identity === '') {
        return '';
    }
    $stamp = (string)time();
    $nonce = md5(uniqid(mt_rand(), true));
    $ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
    return $stamp . '.' . $nonce . '.' . hash_hmac('sha256', $stamp . '.' . $nonce . '.' . $identity . '.' . $ip, $secret);
}

function tb_check_csrf($token, $identity)
{
    $parts = explode('.', (string)$token);
    if (count($parts) !== 3 || !ctype_digit($parts[0]) || !preg_match('/^[a-f0-9]{32}$/', $parts[1])) {
        return false;
    }
    $age = time() - (int)$parts[0];
    if ($age < 0 || $age > 7200) {
        return false;
    }
    $ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
    $expected = hash_hmac('sha256', $parts[0] . '.' . $parts[1] . '.' . $identity . '.' . $ip, tb_secret());
    return tb_equals($expected, $parts[2]);
}

function tb_equals($left, $right)
{
    $left = (string)$left;
    $right = (string)$right;
    $difference = strlen($left) ^ strlen($right);
    $length = min(strlen($left), strlen($right));
    for ($i = 0; $i < $length; $i++) {
        $difference |= ord($left[$i]) ^ ord($right[$i]);
    }
    return $difference === 0;
}

function tb_public_url($id)
{
    $script = isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '/index.php';
    $path = rtrim(dirname($script), '/\\');
    $path = ($path === '' || $path === '.') ? '' : $path;
    $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '';
    if (!preg_match('/^[A-Za-z0-9.-]+(?::[0-9]{1,5})?$/', $host)) {
        $host = 'www.lradio.in';
    }
    $https = !empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off';
    if (!$https && isset($_SERVER['REQUEST_SCHEME']) && strtolower($_SERVER['REQUEST_SCHEME']) === 'https') {
        $https = true;
    }
    $scheme = $https ? 'https' : 'http';
    $url = $scheme . '://' . $host . $path . '/index.php?page=battle';
    return (string)$id === '' ? $url : $url . '&id=' . rawurlencode((string)$id);
}

function tb_history($store, $page, $identity)
{
    $finished = array();
    $now = time();
    foreach ($store['battles'] as $battle) {
        if (tb_status($battle, $now) === 'completed') {
            $finished[] = $battle;
        }
    }
    usort($finished, 'tb_sort_battles_desc');
    $perPage = 10;
    $page = min(10000, max(1, (int)$page));
    $items = array();
    $offset = ($page - 1) * $perPage;
    for ($i = $offset; $i < count($finished) && count($items) < $perPage; $i++) {
        $items[] = tb_public_battle($finished[$i], $identity);
    }
    return array('items' => $items, 'page' => $page, 'has_more' => $offset + count($items) < count($finished));
}

function tb_sort_battles_desc($left, $right)
{
    $a = isset($left['starts_at']) ? (int)$left['starts_at'] : 0;
    $b = isset($right['starts_at']) ? (int)$right['starts_at'] : 0;
    if ($a === $b) {
        return 0;
    }
    return $a > $b ? -1 : 1;
}

function tb_yesterday_winner($store, $battle, $identity)
{
    $zone = new DateTimeZone('Europe/Nicosia');
    $date = new DateTime('@' . (int)$battle['starts_at']);
    $date->setTimezone($zone);
    $date->modify('-1 day');
    $yesterday = $date->format('Y-m-d');
    foreach ($store['battles'] as $candidate) {
        if (tb_status($candidate, time()) !== 'completed' || !isset($candidate['starts_at'])) {
            continue;
        }
        $candidateDate = new DateTime('@' . (int)$candidate['starts_at']);
        $candidateDate->setTimezone($zone);
        if ($candidateDate->format('Y-m-d') === $yesterday) {
            return tb_public_battle($candidate, $identity);
        }
    }
    return null;
}

function tb_track_catalog($maximum = 2000)
{
    $paths = array(tb_root() . '/data/base.txt', tb_root() . '/OLD/data/base.txt');
    $file = '';
    foreach ($paths as $path) {
        if (is_readable($path)) {
            $file = $path;
            break;
        }
    }
    if ($file === '') {
        return false;
    }
    $tracks = array();
    foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
        $fields = explode('|', trim($line));
        if (!isset($fields[0]) || trim($fields[0]) === '') {
            continue;
        }
        // Skip tracks flagged inactive by the admin "Update Base" scan (the mp3 is gone).
        if (isset($fields[4]) && trim($fields[4]) === 'inactive') {
            continue;
        }
        $name = tb_clean_text(trim($fields[0]), 255);
        $parts = explode(' - ', preg_replace('/\.mp3$/i', '', $name), 2);
        $tracks[] = array(
            'source' => $name,
            'artist' => isset($parts[0]) ? tb_clean_text($parts[0], 120) : '',
            'title' => isset($parts[1]) ? tb_clean_text($parts[1], 160) : tb_clean_text($name, 160),
            'genre' => isset($fields[3]) ? tb_clean_text($fields[3], 60) : '',
            'cover' => 'assets/img/lugaradio_white.jpg'
        );
        if ($maximum > 0 && count($tracks) >= $maximum) {
            break;
        }
    }
    return $tracks;
}

function tb_generate_daily_battle($adminRequest)
{
    $zone = new DateTimeZone('Europe/Nicosia');
    $startDate = new DateTime('now', $zone);
    $dateKey = $startDate->format('Y-m-d');
    $startDate->setTime(0, 0, 0);
    $endDate = clone $startDate;
    $endDate->modify('+1 day');
    $endDate->modify('-1 second');
    $start = $startDate->getTimestamp();
    $end = $endDate->getTimestamp();
    $existingStore = tb_read_store();
    if ($existingStore === false) {
        return array('ok' => false, 'error' => 'storage_unavailable');
    }
    if (!$adminRequest && isset($existingStore['deleted_battle_dates']) &&
            !empty($existingStore['deleted_battle_dates'][$dateKey])) {
        return array('ok' => true, 'battle_id' => '', 'created' => false);
    }
    $existing = tb_existing_daily_battle($existingStore, $dateKey, $adminRequest);
    if ($existing !== null) {
        if (!empty($existing['battle_id'])) {
            tb_sync_daily_nomination($existingStore, $existing['battle_id']);
        }
        return $existing;
    }
    $catalog = tb_track_catalog();
    if ($catalog === false) {
        return array('ok' => false, 'error' => 'catalog_unavailable');
    }

    $tracks = array();
    $seen = array();
    foreach ($catalog as $track) {
        $cleanTrack = tb_clean_track($track);
        if (!$cleanTrack) {
            continue;
        }
        $key = strtolower($cleanTrack['artist'] . '|' . $cleanTrack['title']);
        if (isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $tracks[] = $cleanTrack;
    }
    if (count($tracks) < 2) {
        return array('ok' => false, 'error' => 'catalog_unavailable');
    }

    $queuedNomination = null;
    require_once dirname(__FILE__) . '/track_nominations.php';
    $queuedNomination = tn_next_queued_track();
    if ($queuedNomination === false) {
        error_log('Track Battle nomination queue could not be read; generating a catalogue battle instead.');
        $queuedNomination = null;
    }
    if ($queuedNomination !== null) {
        $trackA = tb_clean_track(array(
            'source' => $queuedNomination['source'],
            'artist' => $queuedNomination['artist'],
            'title' => $queuedNomination['title'],
            'genre' => $queuedNomination['genre'],
            'cover' => $queuedNomination['cover']
        ));
        if (!$trackA) {
            return array('ok' => false, 'error' => 'catalog_unavailable');
        }
        $opponents = array();
        foreach ($tracks as $candidate) {
            if (strtolower($candidate['artist'] . '|' . $candidate['title']) !==
                    strtolower($trackA['artist'] . '|' . $trackA['title'])) {
                $opponents[] = $candidate;
            }
        }
        if (!$opponents) {
            return array('ok' => false, 'error' => 'catalog_unavailable');
        }
        $trackB = $opponents[mt_rand(0, count($opponents) - 1)];
    } else {
        $firstIndex = mt_rand(0, count($tracks) - 1);
        $secondIndex = mt_rand(0, count($tracks) - 2);
        if ($secondIndex >= $firstIndex) {
            $secondIndex++;
        }
        $trackA = $tracks[$firstIndex];
        $trackB = $tracks[$secondIndex];
    }
    if ($trackA['artist'] === $trackB['artist'] && $trackA['title'] === $trackB['title']) {
        return array('ok' => false, 'error' => 'catalog_unavailable');
    }

    $nominationId = $queuedNomination !== null ? $queuedNomination['id'] : '';
    $result = tb_update_store(function (&$store) use ($dateKey, $start, $end, $trackA, $trackB, $adminRequest, $nominationId) {
        if (!$adminRequest && isset($store['deleted_battle_dates']) &&
                !empty($store['deleted_battle_dates'][$dateKey])) {
            return array('ok' => true, 'battle_id' => '', 'created' => false);
        }
        $existing = tb_existing_daily_battle($store, $dateKey, $adminRequest);
        if ($existing !== null) {
            return $existing;
        }
        $battleId = 'bt' . gmdate('ymdHis') . substr(md5(uniqid(mt_rand(), true)), 0, 8);
        $store['battles'][] = array(
            'id' => $battleId,
            'title' => 'Track Battle of the Day',
            'track_a' => $trackA,
            'track_b' => $trackB,
            'starts_at' => $start,
            'ends_at' => $end,
            'status' => 'scheduled',
            'automatic' => true,
            'votes' => array(),
            'created_at' => time(),
            'updated_at' => time()
        );
        if ($nominationId !== '') {
            $store['battles'][count($store['battles']) - 1]['nomination_id'] = $nominationId;
        }
        return array('ok' => true, 'battle_id' => $battleId, 'created' => true);
    });
    if (!empty($result['ok']) && !empty($result['battle_id'])) {
        $currentStore = tb_read_store();
        if ($currentStore !== false) {
            tb_sync_daily_nomination($currentStore, $result['battle_id']);
        }
    }
    return $result;
}

function tb_sync_daily_nomination($store, $battleId)
{
    foreach ($store['battles'] as $battle) {
        if (!isset($battle['id']) || $battle['id'] !== $battleId ||
                empty($battle['automatic']) || empty($battle['nomination_id'])) {
            continue;
        }
        require_once dirname(__FILE__) . '/track_nominations.php';
        $result = tn_mark_used($battle['nomination_id'], $battleId);
        if (empty($result['ok'])) {
            error_log('Automatic Track Battle created but its nomination could not be marked as used: ' .
                (isset($result['error']) ? $result['error'] : 'nomination_update_failed'));
        }
        return $result;
    }
    return array('ok' => true);
}

function tb_existing_daily_battle($store, $dateKey, $adminRequest)
{
    foreach ($store['battles'] as $battle) {
        if (empty($battle['starts_at'])) {
            continue;
        }
        $battleDate = new DateTime('@' . (int)$battle['starts_at']);
        $battleDate->setTimezone(new DateTimeZone('Europe/Nicosia'));
        if ($battleDate->format('Y-m-d') !== $dateKey) {
            continue;
        }
        if (!empty($battle['automatic'])) {
            if ($adminRequest && tb_status($battle, time()) === 'cancelled' && empty($battle['votes'])) {
                continue;
            }
            return array('ok' => true, 'battle_id' => $battle['id'], 'created' => false);
        }
        $status = tb_status($battle, time());
        if ($status !== 'draft' && $status !== 'cancelled') {
            if ($adminRequest) {
                return array('ok' => false, 'error' => 'manual_battle_exists');
            }
            return array('ok' => true, 'battle_id' => $battle['id'], 'created' => false);
        }
    }
    return null;
}

function tb_admin_get($section)
{
    if ($section !== 'track_battles') {
        return null;
    }
    $store = tb_read_store();
    if ($store === false) {
        return array(503, array('ok' => false, 'error' => 'storage_unavailable'));
    }
    $now = time();
    $records = array();
    foreach ($store['battles'] as $battle) {
        $totals = tb_vote_totals($battle);
        $all = $totals[0] + $totals[1];
        $public = tb_public_battle($battle, '');
        $records[] = array(
            'battle' => $public,
            'track_a_source' => isset($battle['track_a']['source']) ? $battle['track_a']['source'] : '',
            'track_b_source' => isset($battle['track_b']['source']) ? $battle['track_b']['source'] : '',
            'nomination_id' => isset($battle['nomination_id']) ? $battle['nomination_id'] : '',
            'automatic' => !empty($battle['automatic']),
            'status' => tb_status($battle, $now),
            'votes_a' => $totals[0],
            'votes_b' => $totals[1],
            'total_votes' => $all
        );
    }
    usort($records, 'tb_sort_admin_battles');
    $catalog = tb_track_catalog();
    $zone = new DateTimeZone('Europe/Nicosia');
    $defaultStart = new DateTime('now', $zone);
    $defaultStart->setTime(0, 0, 0);
    $defaultEnd = clone $defaultStart;
    $defaultEnd->setTime(23, 59, 0);
    return array(200, array(
        'ok' => true,
        'battles' => $records,
        'catalog' => $catalog === false ? array() : $catalog,
        'catalog_available' => $catalog !== false,
        'default_starts_at' => $defaultStart->format('Y-m-d\TH:i'),
        'default_ends_at' => $defaultEnd->format('Y-m-d\TH:i')
    ));
}

function tb_sort_admin_battles($left, $right)
{
    return tb_sort_battles_desc($left['battle'], $right['battle']);
}

function tb_admin_save($input)
{
    $id = isset($input['id']) ? tb_clean_text($input['id'], 80) : '';
    $title = tb_clean_text(isset($input['title']) ? $input['title'] : '', 120);
    $trackA = tb_clean_track(isset($input['track_a']) ? $input['track_a'] : null);
    $trackB = tb_clean_track(isset($input['track_b']) ? $input['track_b'] : null);
    $start = tb_parse_datetime(isset($input['starts_at']) ? $input['starts_at'] : '');
    $end = tb_parse_datetime(isset($input['ends_at']) ? $input['ends_at'] : '');
    if ($end !== false) {
        $end += 59;
    }
    $status = isset($input['status']) ? (string)$input['status'] : 'draft';
    $nominationId = isset($input['nomination_id']) ? tb_clean_text($input['nomination_id'], 64) : '';
    if ($title === '' || !$trackA || !$trackB || $start === false || $end === false || $end <= $start ||
            ($trackA['source'] !== '' && $trackA['source'] === $trackB['source']) ||
            ($trackA['artist'] === $trackB['artist'] && $trackA['title'] === $trackB['title']) ||
            !in_array($status, array('draft', 'scheduled'), true) ||
            ($nominationId !== '' && !preg_match('/^[a-f0-9]{64}$/', $nominationId))) {
        return array('ok' => false, 'error' => 'invalid_battle');
    }
    if ($status === 'scheduled' && $end <= time()) {
        return array('ok' => false, 'error' => 'invalid_schedule');
    }
    $result = tb_update_store(function (&$store) use ($id, $title, $trackA, $trackB, $start, $end, $status, $nominationId) {
        $index = -1;
        $old = null;
        if ($id !== '') {
            $found = tb_find_battle($store, $id);
            if ($found === false) {
                return array('ok' => false, 'error' => 'battle_not_found');
            }
            $index = $found[0];
            $old = $found[1];
            $oldStatus = tb_status($old, time());
            if ($oldStatus === 'active' || $oldStatus === 'completed' || $oldStatus === 'cancelled' ||
                    !empty($old['votes'])) {
                return array('ok' => false, 'error' => 'battle_locked');
            }
        }
        if ($status === 'scheduled') {
            foreach ($store['battles'] as $otherIndex => $other) {
                if (isset($old['id']) && $other['id'] === $old['id']) {
                    continue;
                }
                $otherStatus = tb_status($other, time());
                if (($otherStatus === 'active' || $otherStatus === 'scheduled') &&
                        $start < (int)$other['ends_at'] && $end > (int)$other['starts_at']) {
                    if (!empty($other['automatic'])) {
                        if (!empty($other['votes'])) {
                            return array('ok' => false, 'error' => 'battle_locked');
                        }
                        $other['status'] = 'cancelled';
                        $other['updated_at'] = time();
                        $store['battles'][$otherIndex] = $other;
                        continue;
                    }
                    return array('ok' => false, 'error' => 'schedule_overlap');
                }
            }
        }
        $battleId = $old ? $old['id'] : 'bt' . gmdate('ymdHis') . substr(md5(uniqid(mt_rand(), true)), 0, 8);
        $battle = array(
            'id' => $battleId,
            'title' => $title,
            'track_a' => $trackA,
            'track_b' => $trackB,
            'starts_at' => $start,
            'ends_at' => $end,
            'status' => $status,
            'votes' => $old && isset($old['votes']) ? $old['votes'] : array(),
            'created_at' => $old && isset($old['created_at']) ? $old['created_at'] : time(),
            'updated_at' => time()
        );
        if ($index >= 0) {
            if ($nominationId !== '') {
                $battle['nomination_id'] = $nominationId;
            } elseif (isset($old['nomination_id'])) {
                $battle['nomination_id'] = $old['nomination_id'];
            }
            $store['battles'][$index] = $battle;
        } else {
            if ($nominationId !== '') {
                $battle['nomination_id'] = $nominationId;
            }
            $store['battles'][] = $battle;
        }
        return array('ok' => true, 'battle_id' => $battleId);
    });
    return $result;
}

function tb_admin_action($input)
{
    $action = isset($input['action']) ? (string)$input['action'] : '';
    if ($action === 'battle_generate') {
        return tb_generate_daily_battle(true);
    }
    if ($action === 'battle_save') {
        return tb_admin_save($input);
    }
    $id = isset($input['id']) ? tb_clean_text($input['id'], 80) : '';
    if ($id === '') {
        return array('ok' => false, 'error' => 'invalid_battle');
    }
    $deletedStoryPath = false;
    $result = tb_update_store(function (&$store) use ($action, $id, &$deletedStoryPath) {
        $found = tb_find_battle($store, $id);
        if ($found === false) {
            return array('ok' => false, 'error' => 'battle_not_found');
        }
        $index = $found[0];
        $battle = $found[1];
        $status = tb_status($battle, time());
        if ($action === 'battle_cancel') {
            if ($status === 'completed' || $status === 'cancelled') {
                return array('ok' => false, 'error' => 'battle_locked');
            }
            $battle['status'] = 'cancelled';
        } elseif ($action === 'battle_delete') {
            $battleDate = new DateTime('@' . (int)$battle['starts_at']);
            $battleDate->setTimezone(new DateTimeZone('Europe/Nicosia'));
            $dateKey = $battleDate->format('Y-m-d');
            if (!isset($store['deleted_battle_dates']) || !is_array($store['deleted_battle_dates'])) {
                $store['deleted_battle_dates'] = array();
            }
            $store['deleted_battle_dates'][$dateKey] = true;
            if (!isset($store['deleted_top40_credits'])) {
                $store['deleted_top40_credits'] = array();
            }
            tb_collect_top40_credits($store['deleted_top40_credits'], $battle);
            $deletedStoryPath = tb_story_file_path($id);
            array_splice($store['battles'], $index, 1);
            return array('ok' => true);
        } elseif ($action === 'battle_activate') {
            if ($status === 'active' || $status === 'completed' || $status === 'cancelled') {
                return array('ok' => false, 'error' => 'battle_locked');
            }
            if ((int)$battle['ends_at'] <= time()) {
                return array('ok' => false, 'error' => 'invalid_schedule');
            }
            foreach ($store['battles'] as $otherIndex => $other) {
                if ($other['id'] === $id) {
                    continue;
                }
                $otherStatus = tb_status($other, time());
                if (($otherStatus === 'active' || $otherStatus === 'scheduled') &&
                        time() < (int)$other['ends_at'] && (int)$battle['ends_at'] > (int)$other['starts_at']) {
                    if (!empty($other['automatic'])) {
                        if (!empty($other['votes'])) {
                            return array('ok' => false, 'error' => 'battle_locked');
                        }
                        $other['status'] = 'cancelled';
                        $other['updated_at'] = time();
                        $store['battles'][$otherIndex] = $other;
                        continue;
                    }
                    return array('ok' => false, 'error' => 'schedule_overlap');
                }
            }
            $battle['starts_at'] = time();
            $battle['status'] = 'scheduled';
        } else {
            return array('ok' => false, 'error' => 'unknown_action');
        }
        $battle['updated_at'] = time();
        $store['battles'][$index] = $battle;
        return array('ok' => true);
    });
    if (!empty($result['ok']) && $deletedStoryPath !== false && is_file($deletedStoryPath) &&
            !@unlink($deletedStoryPath)) {
        error_log('Track Battle Story image could not be removed after battle deletion.');
    }
    return $result;
}
