<?php
// Resident DJ helpers (access level 2): mixshow bindings, show descriptions and episode comments.
// Compatible with PHP 5.3.

if (!function_exists('lr_lower')) {
    require_once dirname(dirname(__FILE__)) . '/inc/seo.php';
}

function rd_data_dir()
{
    if (function_exists('lr_data_dirs')) {
        $dirs = lr_data_dirs();
        foreach ($dirs as $dir) {
            if (is_file($dir . 'log_base.txt') || is_file($dir . 'air_base.txt')) {
                return $dir;
            }
        }
        foreach ($dirs as $dir) {
            if (is_dir($dir)) {
                return $dir;
            }
        }
    }
    return dirname(dirname(__FILE__)) . '/data/';
}

function rd_dir($dir)
{
    if ($dir === null || $dir === '') {
        return rd_data_dir();
    }
    return rtrim($dir, '/\\') . '/';
}

function rd_document_root()
{
    if (!empty($_SERVER['DOCUMENT_ROOT'])) {
        return rtrim($_SERVER['DOCUMENT_ROOT'], '/\\');
    }
    return dirname(dirname(__FILE__));
}

function rd_clean($value)
{
    return trim(str_replace(array('|', "\r", "\n"), ' ', (string)$value));
}

// Bindings file: data/resident_djs.txt, one line per mixshow: username|author|title.
function rd_bindings($dir = null)
{
    $path = rd_dir($dir) . 'resident_djs.txt';
    $list = array();
    if (!is_file($path) || !is_readable($path)) {
        return $list;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES);
    if (!is_array($lines)) {
        return $list;
    }
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || substr($line, 0, 1) === '#') {
            continue;
        }
        $fields = explode('|', $line);
        if (count($fields) < 3) {
            continue;
        }
        $username = rd_clean($fields[0]);
        $author = rd_clean($fields[1]);
        $title = rd_clean($fields[2]);
        if ($username === '' || $author === '' || $title === '') {
            continue;
        }
        $list[] = array('username' => $username, 'author' => $author, 'title' => $title);
    }
    return $list;
}

function rd_user_shows($username, $dir = null)
{
    $shows = array();
    $seen = array();
    $key = strtolower(trim((string)$username));
    if ($key === '') {
        return $shows;
    }
    foreach (rd_bindings($dir) as $row) {
        if (strtolower($row['username']) !== $key) {
            continue;
        }
        $showKey = strtolower($row['author'] . '|' . $row['title']);
        if (isset($seen[$showKey])) {
            continue;
        }
        $seen[$showKey] = true;
        $shows[] = array('author' => $row['author'], 'title' => $row['title']);
    }
    return $shows;
}

// Replaces the mixshows bound to one username. Unknown shows (not in the Air Schedule) are dropped.
function rd_set_user_shows($username, $shows, $dir = null)
{
    $dataDir = rd_dir($dir);
    $path = $dataDir . 'resident_djs.txt';
    $username = rd_clean($username);
    if ($username === '' || (!is_file($path) && !is_writable($dataDir)) || (is_file($path) && !is_writable($path))) {
        return false;
    }
    $key = strtolower($username);
    $lines = array();
    $seen = array();
    foreach (rd_bindings($dir) as $row) {
        if (strtolower($row['username']) === $key) {
            continue;
        }
        $rowKey = strtolower($row['username'] . '|' . $row['author'] . '|' . $row['title']);
        if (isset($seen[$rowKey])) {
            continue;
        }
        $seen[$rowKey] = true;
        $lines[] = $row['username'] . '|' . $row['author'] . '|' . $row['title'];
    }
    foreach ((array)$shows as $show) {
        if (!is_array($show)) {
            continue;
        }
        $canonical = rd_find_show(isset($show['author']) ? $show['author'] : '', isset($show['title']) ? $show['title'] : '');
        if (!$canonical) {
            continue;
        }
        $showKey = strtolower($username . '|' . $canonical['author'] . '|' . $canonical['title']);
        if (isset($seen[$showKey])) {
            continue;
        }
        $seen[$showKey] = true;
        $lines[] = $username . '|' . rd_clean($canonical['author']) . '|' . rd_clean($canonical['title']);
    }
    $content = count($lines) ? implode("\n", $lines) . "\n" : '';
    return @file_put_contents($path, $content, LOCK_EX) !== false;
}

function rd_find_show($author, $title)
{
    if (!function_exists('lr_unique_shows')) {
        return false;
    }
    $shows = lr_unique_shows();
    if ($shows === null) {
        return false;
    }
    $authorKey = lr_lower(trim((string)$author));
    $titleKey = lr_lower(trim((string)$title));
    if ($authorKey === '') {
        return false;
    }
    foreach ($shows as $show) {
        if (lr_lower($show['author']) === $authorKey && ($titleKey === '' || lr_lower($show['title']) === $titleKey)) {
            return $show;
        }
    }
    return false;
}

function rd_all_shows()
{
    $list = array();
    if (!function_exists('lr_unique_shows')) {
        return $list;
    }
    $shows = lr_unique_shows();
    if ($shows === null) {
        return $list;
    }
    foreach ($shows as $show) {
        $list[] = array('author' => $show['author'], 'title' => $show['title']);
    }
    return $list;
}

// Raw description of a scheduled show, with <br> converted back to newlines (same as the admin editor).
function rd_show_description_raw($author, $title, $dir = null)
{
    $path = rd_dir($dir) . 'air_base.txt';
    if (!is_file($path) || !is_readable($path)) {
        return '';
    }
    $authorKey = lr_lower(trim((string)$author));
    $titleKey = lr_lower(trim((string)$title));
    $lines = file($path, FILE_IGNORE_NEW_LINES);
    if (!is_array($lines)) {
        return '';
    }
    foreach ($lines as $line) {
        if (trim($line) === '') {
            continue;
        }
        $fields = explode('|', $line);
        if (count($fields) < 4) {
            continue;
        }
        if (lr_lower(trim($fields[3])) === $authorKey && lr_lower(trim($fields[2])) === $titleKey) {
            $description = isset($fields[8]) ? trim($fields[8]) : '';
            return str_replace('<br>', "\n", $description);
        }
    }
    return '';
}

// Updates the description of every schedule row of the show. Returns the number of changed rows or false.
function rd_update_show_description($author, $title, $storedDescription, $dir = null)
{
    $path = rd_dir($dir) . 'air_base.txt';
    $authorKey = lr_lower(trim((string)$author));
    $titleKey = lr_lower(trim((string)$title));
    $changed = 0;
    $response = rd_write_locked($path, function ($content) use ($authorKey, $titleKey, $storedDescription, &$changed) {
        $lines = preg_split("/\r\n|\n|\r/", $content);
        $updated = array();
        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }
            $fields = explode('|', $line);
            if (count($fields) >= 4 && lr_lower(trim($fields[3])) === $authorKey && lr_lower(trim($fields[2])) === $titleKey) {
                $fields = array_pad(array_slice($fields, 0, 9), 9, '');
                $fields[8] = $storedDescription;
                $line = implode('|', $fields) . '|';
                $changed++;
            }
            $updated[] = $line;
        }
        return array(
            'content' => count($updated) ? implode("\n", $updated) . "\n" : '',
            'response' => array('ok' => true)
        );
    });
    if ($response === false) {
        return false;
    }
    return $changed;
}

function rd_episode_hash($episode)
{
    $name = is_array($episode) ? (isset($episode['name']) ? $episode['name'] : '') : (string)$episode;
    return md5(strtolower($name));
}

// Comment files use the same format as comments_api.php: ts^id^user^pos^dur^text.
function rd_parse_comments($text)
{
    $items = array();
    $lines = explode("\n", str_replace("\r", '', (string)$text));
    foreach ($lines as $line) {
        $parts = explode('^', $line, 6);
        if (count($parts) < 6 || !ctype_digit($parts[0]) || !ctype_digit($parts[3]) || !ctype_digit($parts[4])) {
            continue;
        }
        $items[] = array(
            'ts' => (int)$parts[0],
            'id' => $parts[1],
            'u' => $parts[2],
            'pos' => (int)$parts[3],
            'dur' => (int)$parts[4],
            't' => $parts[5]
        );
    }
    return $items;
}

function rd_serialize_comments($items)
{
    $out = '';
    foreach ($items as $row) {
        $out .= $row['ts'] . '^' . $row['id'] . '^' . $row['u'] . '^' . $row['pos'] . '^' . $row['dur'] . '^' . $row['t'] . "\n";
    }
    return $out;
}

function rd_episode_comments($episode, $dir = null)
{
    $path = rd_dir($dir) . 'track_comments_' . rd_episode_hash($episode) . '.txt';
    if (!is_file($path) || !is_readable($path)) {
        return array();
    }
    $text = file_get_contents($path);
    return rd_parse_comments($text === false ? '' : $text);
}

// Episodes that belong to the mixshows bound to the user, with their comment file hash.
function rd_user_show_episodes($username, $dir = null)
{
    $episodes = array();
    $seen = array();
    if (!function_exists('lr_show_episodes')) {
        return $episodes;
    }
    foreach (rd_user_shows($username, $dir) as $binding) {
        $show = rd_find_show($binding['author'], $binding['title']);
        if (!$show) {
            continue;
        }
        foreach (lr_show_episodes($show) as $episode) {
            $hash = rd_episode_hash($episode);
            if (isset($seen[$hash])) {
                continue;
            }
            $seen[$hash] = true;
            $episodes[] = array(
                'hash' => $hash,
                'name' => $episode['name'],
                'title' => $episode['title'],
                'date' => $episode['date'],
                'show_author' => $show['author'],
                'show_title' => $show['title']
            );
        }
    }
    return $episodes;
}

function rd_seen_path($dir = null)
{
    return rd_dir($dir) . 'resident_dj_seen.txt';
}

function rd_last_seen($username, $dir = null)
{
    $path = rd_seen_path($dir);
    $key = strtolower(trim((string)$username));
    if ($key === '' || !is_file($path) || !is_readable($path)) {
        return 0;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES);
    if (!is_array($lines)) {
        return 0;
    }
    foreach ($lines as $line) {
        $fields = explode('|', trim($line));
        if (count($fields) >= 2 && strtolower(trim($fields[0])) === $key) {
            return (int)trim($fields[1]);
        }
    }
    return 0;
}

function rd_mark_seen($username, $dir = null, $timestamp = null)
{
    $path = rd_seen_path($dir);
    $username = rd_clean($username);
    $key = strtolower($username);
    if ($key === '') {
        return false;
    }
    $timestamp = $timestamp === null ? time() : (int)$timestamp;
    $lines = array();
    if (is_file($path) && is_readable($path)) {
        $existing = file($path, FILE_IGNORE_NEW_LINES);
        if (is_array($existing)) {
            foreach ($existing as $line) {
                $fields = explode('|', trim($line));
                if (count($fields) >= 2 && strtolower(trim($fields[0])) === $key) {
                    continue;
                }
                if (trim($line) !== '') {
                    $lines[] = trim($line);
                }
            }
        }
    }
    $lines[] = $username . '|' . $timestamp;
    return @file_put_contents($path, implode("\n", $lines) . "\n", LOCK_EX) !== false;
}

// Comment totals for one show: all comments and comments newer than the user's last visit.
function rd_show_comment_stats($show, $username, $dir = null)
{
    $seen = rd_last_seen($username, $dir);
    $own = lr_lower(trim((string)$username));
    $total = 0;
    $fresh = 0;
    if (!function_exists('lr_show_episodes')) {
        return array('comments' => 0, 'new' => 0);
    }
    foreach (lr_show_episodes($show) as $episode) {
        foreach (rd_episode_comments($episode, $dir) as $row) {
            $total++;
            if ($row['ts'] > $seen && lr_lower(trim($row['u'])) !== $own) {
                $fresh++;
            }
        }
    }
    return array('comments' => $total, 'new' => $fresh);
}

// All comments on the user's episodes that arrived after the last "mark seen" (own comments excluded).
function rd_user_new_comments($username, $dir = null)
{
    $seen = rd_last_seen($username, $dir);
    $own = lr_lower(trim((string)$username));
    $count = 0;
    $items = array();
    foreach (rd_user_show_episodes($username, $dir) as $episode) {
        foreach (rd_episode_comments($episode, $dir) as $row) {
            if ($row['ts'] <= $seen || lr_lower(trim($row['u'])) === $own) {
                continue;
            }
            $count++;
            $items[] = array(
                'key' => $episode['hash'] . ':' . $row['id'],
                'hash' => $episode['hash'],
                'id' => $row['id'],
                'track' => $episode['title'],
                'user' => $row['u'],
                'text' => $row['t'],
                'ts' => $row['ts']
            );
        }
    }
    usort($items, function ($a, $b) {
        return $a['ts'] === $b['ts'] ? 0 : ($a['ts'] > $b['ts'] ? -1 : 1);
    });
    if (count($items) > 100) {
        $items = array_slice($items, 0, 100);
    }
    return array('count' => $count, 'items' => $items);
}

// Access level from data/log_base.txt: 1 = Admin, 2 = Resident DJ, 0 = User, -1 = not found.
function rd_user_level($username, $dir = null)
{
    $file = rd_dir($dir) . 'log_base.txt';
    $username = trim((string)$username);
    if ($username === '' || !is_file($file) || !is_readable($file)) {
        return -1;
    }
    $lines = file($file, FILE_IGNORE_NEW_LINES);
    if (!is_array($lines)) {
        return -1;
    }
    foreach ($lines as $line) {
        if (trim($line) === '') {
            continue;
        }
        $fields = explode('|', trim($line));
        if (count($fields) < 3) {
            continue;
        }
        $login = preg_replace('/^\xEF\xBB\xBF/', '', trim($fields[0]));
        if ($login === $username) {
            return (int)trim($fields[2]);
        }
    }
    return -1;
}

// Atomic locked rewrite of a data file (same lock file as admin_tools.php, so both never collide).
function rd_write_locked($path, $callback)
{
    if (!is_file($path) || !is_readable($path) || !is_writable($path)) {
        return false;
    }
    $lockPath = $path . '.admin_lock';
    $lock = @fopen($lockPath, 'c');
    if (!$lock || !flock($lock, LOCK_EX)) {
        if ($lock) {
            fclose($lock);
        }
        return false;
    }
    $content = file_get_contents($path);
    if ($content === false) {
        flock($lock, LOCK_UN);
        fclose($lock);
        return false;
    }
    $result = call_user_func($callback, $content);
    if (!is_array($result) || !isset($result['content'])) {
        flock($lock, LOCK_UN);
        fclose($lock);
        return false;
    }
    $temporary = $path . '.tmp_' . md5(uniqid('', true));
    $written = file_put_contents($temporary, $result['content']);
    $permissions = fileperms($path);
    if ($written === false || $written !== strlen($result['content']) ||
            ($permissions !== false && !@chmod($temporary, $permissions & 0777)) ||
            !@rename($temporary, $path)) {
        if (file_exists($temporary)) {
            @unlink($temporary);
        }
        flock($lock, LOCK_UN);
        fclose($lock);
        return false;
    }
    flock($lock, LOCK_UN);
    fclose($lock);
    return isset($result['response']) ? $result['response'] : array('ok' => true);
}

// Saves $_FILES['avatar'] as a square JPEG. Returns true or an error code string.
function rd_save_uploaded_square_jpeg($targetDirectory, $name, $size = 512)
{
    if (!isset($_FILES['avatar']) || $_FILES['avatar']['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($_FILES['avatar']['tmp_name'])) {
        return 'upload_failed';
    }
    if (!is_dir($targetDirectory)) {
        @mkdir($targetDirectory, 0755, true);
    }
    $tmpFile = $_FILES['avatar']['tmp_name'];
    $info = (int)$_FILES['avatar']['size'] <= 10485760 ? @getimagesize($tmpFile) : false;
    if (!$info || $info[0] < 1 || $info[1] < 1 || $info[0] > 10000 || $info[1] > 10000 || $info[0] * $info[1] > 40000000) {
        return 'invalid_image';
    }
    if (!function_exists('imagecreatetruecolor') || !function_exists('imagejpeg')) {
        return 'image_processing_unavailable';
    }
    $creators = array('image/jpeg' => 'imagecreatefromjpeg', 'image/png' => 'imagecreatefrompng', 'image/gif' => 'imagecreatefromgif');
    if (!isset($creators[$info['mime']]) || !function_exists($creators[$info['mime']])) {
        return 'unsupported_image_format';
    }
    $source = @call_user_func($creators[$info['mime']], $tmpFile);
    if (!$source || !is_dir($targetDirectory) || !is_writable($targetDirectory)) {
        return 'image_storage_unavailable';
    }
    $side = min($info[0], $info[1]);
    $output = imagecreatetruecolor($size, $size);
    imagefill($output, 0, 0, imagecolorallocate($output, 255, 255, 255));
    imagecopyresampled($output, $source, 0, 0, (int)(($info[0] - $side) / 2), (int)(($info[1] - $side) / 2), $size, $size, $side, $side);
    $target = $targetDirectory . '/' . $name . '.jpg';
    $temporary = $target . '.tmp_' . md5(uniqid('', true));
    $saved = imagejpeg($output, $temporary, 82);
    imagedestroy($source);
    imagedestroy($output);
    if (!$saved || !@rename($temporary, $target)) {
        @unlink($temporary);
        return 'image_save_failed';
    }
    return true;
}
