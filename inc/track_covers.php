<?php
// Admin-managed track covers. Files: <docroot>/img/covers/<md5 of key>.jpg, index: <docroot>/data/track_covers.txt ("md5|key" per line).
// The key is the track name without .mp3, lower-cased with collapsed spaces (the browser builds the same key).
require_once dirname(__FILE__) . '/seo.php';

$GLOBALS['tc_cached_root'] = null;

function tc_key($name)
{
    $name = preg_replace('/\.mp3$/i', '', trim((string)$name));
    return lr_lower(trim(preg_replace('/\s+/', ' ', $name)));
}

function tc_set_document_root($root)
{
    $GLOBALS['tc_cached_root'] = ($root === '' ? null : rtrim($root, '/\\'));
}

function tc_document_root()
{
    if ($GLOBALS['tc_cached_root'] !== null) {
        return $GLOBALS['tc_cached_root'];
    }
    return isset($_SERVER['DOCUMENT_ROOT']) ? rtrim($_SERVER['DOCUMENT_ROOT'], '/\\') : '';
}

function tc_directory($root = '')
{
    if ($root === '') {
        $root = tc_document_root();
    }
    return $root === '' ? '' : $root . '/img/covers';
}

function tc_index_path($root = '')
{
    if ($root === '') {
        $root = tc_document_root();
    }
    return $root === '' ? '' : $root . '/data/track_covers.txt';
}

function tc_file_name($key)
{
    return md5($key) . '.jpg';
}

// Returns array(key => file mtime) for covers whose file still exists.
function tc_list()
{
    $path = tc_index_path();
    $dir = tc_directory();
    $list = array();
    if ($path === '' || !is_file($path)) {
        return $list;
    }
    $text = @file_get_contents($path);
    if ($text === false) {
        return $list;
    }
    foreach (explode("\n", str_replace("\r", '', $text)) as $line) {
        $parts = explode('|', $line, 2);
        if (count($parts) !== 2 || !preg_match('/^[a-f0-9]{32}$/', $parts[0]) || $parts[1] === '') {
            continue;
        }
        $file = $dir . '/' . $parts[0] . '.jpg';
        if (is_file($file)) {
            $list[$parts[1]] = (int)filemtime($file);
        }
    }
    return $list;
}

function tc_url($key, $mtime, $absolute)
{
    return ($absolute ? LR_MEDIA_URL : '') . '/img/covers/' . tc_file_name($key) . '?v=' . (int)$mtime;
}

// Local cover URL for a track name, or '' when none was uploaded.
function tc_find($name, $absolute)
{
    $key = tc_key($name);
    $list = tc_list();
    return isset($list[$key]) ? tc_url($key, $list[$key], $absolute) : '';
}

// Keys of every track known to the catalogues (base.txt, top40.txt).
// With $activeOnly hidden ("inactive") base rows are skipped: covers/signatures of such tracks
// are no longer used by rotation or the player.
function tc_catalog_keys($dataDirectory, $activeOnly = false)
{
    $keys = array();
    foreach (array('base.txt' => 0, 'top40.txt' => 1) as $file => $column) {
        $path = rtrim($dataDirectory, '/\\') . '/' . $file;
        if (!is_readable($path)) {
            continue;
        }
        $lines = @file($path, FILE_IGNORE_NEW_LINES);
        if (!is_array($lines)) {
            continue;
        }
        foreach ($lines as $line) {
            $fields = explode('|', $line);
            if (!isset($fields[$column])) {
                continue;
            }
            if ($activeOnly && $file === 'base.txt' && isset($fields[4]) && trim($fields[4]) === 'inactive') {
                continue;
            }
            $name = trim(preg_replace('/^\xEF\xBB\xBF/', '', $fields[$column]));
            if ($name === '') {
                continue;
            }
            $key = tc_key($name);
            if ($key !== '') {
                $keys[$key] = true;
            }
        }
    }
    return $keys;
}

// All rows of the cover index as hash => key, including rows whose image file is gone.
function tc_index_entries()
{
    $path = tc_index_path();
    $entries = array();
    if ($path === '' || !is_file($path)) {
        return $entries;
    }
    $text = @file_get_contents($path);
    if ($text === false) {
        return $entries;
    }
    foreach (explode("\n", str_replace("\r", '', $text)) as $line) {
        $parts = explode('|', $line, 2);
        if (count($parts) !== 2 || !preg_match('/^[a-f0-9]{32}$/', $parts[0]) || trim($parts[1]) === '') {
            continue;
        }
        $entries[$parts[0]] = trim($parts[1]);
    }
    return $entries;
}

// Drops one index row (matched by its md5 hash) under an exclusive lock.
function tc_index_remove_hash($hash)
{
    $path = tc_index_path();
    if ($path === '' || !is_file($path)) {
        return true;
    }
    $fp = @fopen($path, 'c+');
    if (!$fp) {
        return false;
    }
    if (!flock($fp, LOCK_EX)) {
        fclose($fp);
        return false;
    }
    $text = stream_get_contents($fp);
    $out = '';
    foreach (explode("\n", str_replace("\r", '', $text === false ? '' : $text)) as $line) {
        if ($line !== '' && strpos($line, $hash . '|') !== 0) {
            $out .= $line . "\n";
        }
    }
    ftruncate($fp, 0);
    rewind($fp);
    $written = fwrite($fp, $out);
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    return $written !== false;
}

// Keys of base.txt rows flagged "inactive" (mp3 file is gone, likes are kept).
function tc_inactive_catalog_keys($dataDirectory)
{
    $keys = array();
    $path = rtrim($dataDirectory, '/\\') . '/base.txt';
    if (!is_readable($path)) {
        return $keys;
    }
    $lines = @file($path, FILE_IGNORE_NEW_LINES);
    if (!is_array($lines)) {
        return $keys;
    }
    foreach ($lines as $line) {
        $fields = explode('|', $line);
        if (!isset($fields[4]) || trim($fields[4]) !== 'inactive') {
            continue;
        }
        $name = trim(preg_replace('/^\xEF\xBB\xBF/', '', $fields[0]));
        if ($name === '') {
            continue;
        }
        $key = tc_key($name);
        if ($key !== '') {
            $keys[$key] = true;
        }
    }
    return $keys;
}

// Stored covers whose track is still in base.txt but flagged inactive.
function tc_inactive_cover_list($dataDirectory)
{
    $inactiveKeys = tc_inactive_catalog_keys($dataDirectory);
    $entries = tc_index_entries();
    $dir = tc_directory();

    $covers = array();
    foreach ($entries as $hash => $key) {
        $lookup = tc_key($key);
        if ($lookup === '' || !isset($inactiveKeys[$lookup])) {
            continue;
        }
        $file = $dir === '' ? '' : $dir . '/' . $hash . '.jpg';
        $exists = $file !== '' && is_file($file);
        $covers[] = array(
            'file' => $hash . '.jpg',
            'hash' => $hash,
            'key' => $key,
            'name' => $key,
            'url' => '/img/covers/' . $hash . '.jpg',
            'size' => $exists ? (int)filesize($file) : 0,
            'file_exists' => $exists,
            'indexed' => true
        );
    }

    usort($covers, function ($a, $b) {
        return strcasecmp($a['name'], $b['name']);
    });
    return $covers;
}

// Covers stored on the server (or left in the index) whose track is no longer in any catalogue row.
function tc_orphan_covers($dataDirectory)
{
    $catalogKeys = tc_catalog_keys($dataDirectory);
    $entries = tc_index_entries();
    $dir = tc_directory();

    $hashes = array_keys($entries);
    if ($dir !== '' && is_dir($dir)) {
        $files = @scandir($dir);
        if (is_array($files)) {
            foreach ($files as $entry) {
                if (preg_match('/^([a-f0-9]{32})\.jpg$/', $entry, $match) && !isset($entries[$match[1]])) {
                    $hashes[] = $match[1];
                }
            }
        }
    }

    $orphans = array();
    foreach (array_unique($hashes) as $hash) {
        $key = isset($entries[$hash]) ? $entries[$hash] : '';
        if ($key !== '' && isset($catalogKeys[tc_key($key)])) {
            continue;
        }
        $file = $dir === '' ? '' : $dir . '/' . $hash . '.jpg';
        $exists = $file !== '' && is_file($file);
        $orphans[] = array(
            'file' => $hash . '.jpg',
            'hash' => $hash,
            'key' => $key,
            'name' => $key !== '' ? $key : $hash . '.jpg',
            'url' => '/img/covers/' . $hash . '.jpg',
            'size' => $exists ? (int)filesize($file) : 0,
            'file_exists' => $exists,
            'indexed' => $key !== ''
        );
    }

    usort($orphans, function ($a, $b) {
        return strcasecmp($a['name'], $b['name']);
    });
    return $orphans;
}

// Deletes a cover image by its hash and drops it from the index.
function tc_delete_hash($hash)
{
    if (!preg_match('/^[a-f0-9]{32}$/', $hash)) {
        return false;
    }
    $ok = true;
    $dir = tc_directory();
    if ($dir !== '') {
        $file = $dir . '/' . $hash . '.jpg';
        if (is_file($file) && !@unlink($file)) {
            $ok = false;
        }
    }
    if (!tc_index_remove_hash($hash)) {
        $ok = false;
    }
    return $ok;
}

// Adds or removes an index line under an exclusive lock. Returns false on storage failure.
function tc_index_update($key, $add)
{
    $path = tc_index_path();
    if ($path === '') {
        return false;
    }
    
    // Ensure directory exists
    $dir = dirname($path);
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return false;
    }
    
    $fp = @fopen($path, 'c+');
    if (!$fp) {
        return false;
    }
    if (!flock($fp, LOCK_EX)) {
        fclose($fp);
        return false;
    }
    $text = stream_get_contents($fp);
    $hash = md5($key);
    $out = '';
    foreach (explode("\n", str_replace("\r", '', $text === false ? '' : $text)) as $line) {
        if ($line !== '' && strpos($line, $hash . '|') !== 0) {
            $out .= $line . "\n";
        }
    }
    if ($add) {
        $out .= $hash . '|' . $key . "\n";
    }
    ftruncate($fp, 0);
    rewind($fp);
    $written = fwrite($fp, $out);
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    return $written !== false;
}
