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
