<?php
// New track uploads for the Track base admin: temporary storage in data/track_uploads,
// metadata editing, cover search and confirmation into mp3_lradio/main/base/<style>/ + base.txt.
// Compatible with PHP 5.3.
require_once dirname(__FILE__) . '/seo.php';
require_once dirname(__FILE__) . '/track_covers.php';
require_once dirname(__FILE__) . '/podcast_upload.php';

function tu_root($documentRoot)
{
    return rtrim((string)$documentRoot, '/\\');
}

function tu_data_dir($dataDirectory)
{
    return rtrim((string)$dataDirectory, '/\\');
}

function tu_uploads_dir($dataDirectory)
{
    return tu_data_dir($dataDirectory) . '/track_uploads';
}

function tu_valid_token($token)
{
    return (bool)preg_match('/^[a-f0-9]{32}$/', (string)$token);
}

function tu_upload_path($dataDirectory, $token)
{
    return tu_uploads_dir($dataDirectory) . '/' . $token . '.mp3';
}

function tu_part_path($dataDirectory, $token)
{
    return tu_uploads_dir($dataDirectory) . '/' . $token . '.part';
}

function tu_meta_path($dataDirectory, $token)
{
    return tu_uploads_dir($dataDirectory) . '/' . $token . '.json';
}

function tu_read_meta($dataDirectory, $token)
{
    if (!tu_valid_token($token)) {
        return false;
    }
    $path = tu_meta_path($dataDirectory, $token);
    if (!is_file($path) || !is_readable($path)) {
        return false;
    }
    $meta = json_decode((string)@file_get_contents($path), true);
    if (!is_array($meta)) {
        return false;
    }
    $meta['token'] = $token;
    return $meta;
}

function tu_write_meta($dataDirectory, $token, $meta)
{
    $dir = tu_uploads_dir($dataDirectory);
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return false;
    }
    $meta['token'] = $token;
    return @file_put_contents(tu_meta_path($dataDirectory, $token), json_encode($meta)) !== false;
}

function tu_clean_text($value, $maxLength)
{
    // Same restrictions as episode names: no path separators or unsafe characters.
    return pu_clean_part($value, $maxLength);
}

// Parses the original file name: "Artist - Title.mp3" -> artist + title (no dash -> title only).
function tu_parse_original($original)
{
    $base = preg_replace('/\.mp3$/i', '', trim((string)$original));
    $base = tu_clean_text($base, 200);
    $artist = '';
    $title = $base;
    $pos = strpos($base, ' - ');
    if ($pos !== false) {
        $artist = trim(substr($base, 0, $pos));
        $title = trim(substr($base, $pos + 3));
    }
    if ($title === '') {
        $title = $base;
    }
    return array('artist' => $artist, 'title' => $title);
}

// Final file name in the track base: "Artist - Title.mp3" (or "Title.mp3" without an artist).
function tu_build_name($artist, $title)
{
    $artist = tu_clean_text($artist, 120);
    $title = tu_clean_text($title, 160);
    $name = $artist !== '' ? ($artist . ' - ' . $title) : $title;
    $name = tu_clean_text($name, 190);
    if ($name === '') {
        $name = 'track';
    }
    return $name . '.mp3';
}

// Artist/title for a freshly uploaded file: the file name "Artist - Title.mp3" wins,
// otherwise the ID3 tags of the file are used.
function tu_detect_fields($originalName, $tags)
{
    $parsed = tu_parse_original($originalName);
    $artist = $parsed['artist'];
    $title = $parsed['title'];
    $tagArtist = isset($tags['artist']) ? tu_clean_text($tags['artist'], 120) : '';
    $tagTitle = isset($tags['title']) ? tu_clean_text($tags['title'], 160) : '';
    if ($artist === '') {
        if ($tagArtist !== '' && $tagTitle !== '') {
            $artist = $tagArtist;
            $title = $tagTitle;
        } elseif ($tagTitle !== '') {
            $title = $tagTitle;
        }
    }
    if ($title === '') {
        $title = $parsed['title'];
    }
    return array('artist' => $artist, 'title' => $title);
}

// Available styles: folders in mp3_lradio/main/base (excluding Waves) + genres from base.txt.
function tu_genres($documentRoot, $dataDirectory)
{
    $genres = array();
    $baseDir = tu_root($documentRoot) . '/mp3_lradio/main/base';
    if (is_dir($baseDir)) {
        $dirs = @scandir($baseDir);
        if (is_array($dirs)) {
            foreach ($dirs as $entry) {
                if ($entry === '.' || $entry === '..' || $entry === 'Waves') {
                    continue;
                }
                if (is_link($baseDir . '/' . $entry) || !is_dir($baseDir . '/' . $entry)) {
                    continue;
                }
                $genre = trim($entry);
                if ($genre !== '') {
                    $genres[$genre] = true;
                }
            }
        }
    }
    $baseFile = tu_data_dir($dataDirectory) . '/base.txt';
    if (is_file($baseFile) && is_readable($baseFile)) {
        $lines = @file($baseFile, FILE_IGNORE_NEW_LINES);
        if (is_array($lines)) {
            foreach ($lines as $line) {
                if (trim($line) === '') {
                    continue;
                }
                $fields = explode('|', $line);
                $genre = isset($fields[3]) ? trim(preg_replace('/^\xEF\xBB\xBF/', '', $fields[3])) : '';
                if ($genre !== '') {
                    $genres[$genre] = true;
                }
            }
        }
    }
    $list = array_keys($genres);
    sort($list, SORT_STRING);
    if (!$list) {
        $list = array('trance', 'house', 'chill');
    }
    return $list;
}

function tu_default_genre($documentRoot, $dataDirectory)
{
    $genres = tu_genres($documentRoot, $dataDirectory);
    foreach ($genres as $genre) {
        if (strtolower($genre) === 'trance') {
            return $genre;
        }
    }
    return $genres ? $genres[0] : 'trance';
}

function tu_clean_genre($genre, $genres)
{
    $genre = trim((string)$genre);
    foreach ((array)$genres as $allowed) {
        if (strcasecmp($allowed, $genre) === 0) {
            return $allowed;
        }
    }
    // A new style folder is allowed too, but only as a short safe name.
    return pu_clean_part($genre, 30);
}

// Reads what the existing MP3 metadata says: bitrate, duration, ID3 title/artist.
function tu_file_info($filePath)
{
    $info = array('bitrate' => 0, 'duration' => 0, 'title' => '', 'artist' => '');
    if (!is_file($filePath)) {
        return $info;
    }
    $analysis = pu_analyze_mp3($filePath);
    if (is_array($analysis)) {
        $info['bitrate'] = isset($analysis['bitrate']) ? (int)$analysis['bitrate'] : 0;
        $info['duration'] = isset($analysis['duration']) ? (int)$analysis['duration'] : 0;
    }
    $tags = tu_read_id3_texts($filePath);
    $info['title'] = $tags['title'];
    $info['artist'] = $tags['artist'];
    return $info;
}

// Minimal ID3v2.2/2.3/2.4 text frame reader (TIT2 / TT2, TPE1 / TP1) used for the upload preview.
function tu_read_id3_texts($filePath)
{
    $result = array('title' => '', 'artist' => '');
    $handle = @fopen($filePath, 'rb');
    if (!$handle) {
        return $result;
    }
    $head = fread($handle, 10);
    if (strlen($head) < 10 || substr($head, 0, 3) !== 'ID3') {
        fclose($handle);
        return $result;
    }
    $version = ord($head[3]);
    $flags = ord($head[5]);
    $size = ((ord($head[6]) & 0x7F) << 21) | ((ord($head[7]) & 0x7F) << 14)
        | ((ord($head[8]) & 0x7F) << 7) | (ord($head[9]) & 0x7F);
    $size = min($size, 1024 * 1024);
    $data = $size > 0 ? fread($handle, $size) : '';
    fclose($handle);
    if (strlen($data) < 10) {
        return $result;
    }
    $offset = 0;
    if ($flags & 0x40 && strlen($data) >= 10) {
        // Extended header: size is not synchsafe in ID3v2.3
        $extSize = $version >= 4
            ? (((ord($data[0]) & 0x7F) << 21) | ((ord($data[1]) & 0x7F) << 14) | ((ord($data[2]) & 0x7F) << 7) | (ord($data[3]) & 0x7F))
            : (((ord($data[0]) << 24) | (ord($data[1]) << 16) | (ord($data[2]) << 8) | ord($data[3])) + 4);
        $offset = $version >= 4 ? $extSize : ($extSize + 4);
    }
    $dataLen = strlen($data);
    while ($offset + 10 <= $dataLen) {
        $frameId = substr($data, $offset, $version <= 2 ? 3 : 4);
        if (trim($frameId, "\0") === '' || !preg_match('/^[A-Z0-9]{3,4}$/', $frameId)) {
            break;
        }
        if ($version <= 2) {
            $frameSize = (ord($data[$offset + 3]) << 16) | (ord($data[$offset + 4]) << 8) | ord($data[$offset + 5]);
            $bodyStart = $offset + 6;
        } elseif ($version >= 4) {
            $frameSize = ((ord($data[$offset + 4]) & 0x7F) << 21) | ((ord($data[$offset + 5]) & 0x7F) << 14)
                | ((ord($data[$offset + 6]) & 0x7F) << 7) | (ord($data[$offset + 7]) & 0x7F);
            $bodyStart = $offset + 10;
        } else {
            $frameSize = (ord($data[$offset + 4]) << 24) | (ord($data[$offset + 5]) << 16)
                | (ord($data[$offset + 6]) << 8) | ord($data[$offset + 7]);
            $bodyStart = $offset + 10;
        }
        if ($frameSize <= 0 || $bodyStart + $frameSize > $dataLen + 1) {
            break;
        }
        $body = substr($data, $bodyStart, $frameSize);
        if ($frameId === 'TIT2' || $frameId === 'TT2') {
            $result['title'] = tu_decode_id3_text($body);
        } elseif ($frameId === 'TPE1' || $frameId === 'TP1') {
            $result['artist'] = tu_decode_id3_text($body);
        }
        $offset = $bodyStart + $frameSize;
    }
    return $result;
}

function tu_decode_id3_text($body)
{
    if (strlen($body) < 2) {
        return '';
    }
    $encoding = ord($body[0]);
    $raw = substr($body, 1);
    if ($encoding === 0) {
        // ISO-8859-1
        $text = function_exists('mb_convert_encoding') ? @mb_convert_encoding($raw, 'UTF-8', 'ISO-8859-1') : $raw;
    } elseif ($encoding === 3) {
        $text = $raw;
    } else {
        // UTF-16 with BOM / UTF-16BE
        if (substr($raw, 0, 2) === "\xFF\xFE") {
            $from = 'UTF-16LE';
            $raw = substr($raw, 2);
        } elseif (substr($raw, 0, 2) === "\xFE\xFF") {
            $from = 'UTF-16BE';
            $raw = substr($raw, 2);
        } else {
            $from = $encoding === 2 ? 'UTF-16BE' : 'UTF-16LE';
        }
        $text = function_exists('mb_convert_encoding') ? @mb_convert_encoding($raw, 'UTF-8', $from) : $raw;
    }
    $text = str_replace("\0", '', (string)$text);
    return trim($text);
}

function tu_base_dir($documentRoot)
{
    return tu_root($documentRoot) . '/mp3_lradio/main/base';
}

// Removes stale temporary uploads (meta + audio + unfinished parts) older than $ageSeconds.
function tu_cleanup_temp($dataDirectory, $ageSeconds = 86400)
{
    $dir = tu_uploads_dir($dataDirectory);
    if (!is_dir($dir) || !is_readable($dir)) {
        return;
    }
    $entries = @scandir($dir);
    if (!is_array($entries)) {
        return;
    }
    $limit = time() - (int)$ageSeconds;
    foreach ($entries as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $full = $dir . '/' . $entry;
        if (!is_file($full) || is_link($full)) {
            continue;
        }
        $mtime = @filemtime($full);
        if ($mtime !== false && $mtime < $limit) {
            @unlink($full);
        }
    }
}

function tu_delete_upload($dataDirectory, $token)
{
    if (!tu_valid_token($token)) {
        return;
    }
    foreach (array(tu_upload_path($dataDirectory, $token), tu_part_path($dataDirectory, $token),
            tu_meta_path($dataDirectory, $token)) as $path) {
        if (is_file($path)) {
            @unlink($path);
        }
    }
}

function tu_cover_url($root, $key)
{
    $mtime = 0;
    $file = tc_directory($root) . '/' . tc_file_name($key);
    if (is_file($file)) {
        $mtime = (int)filemtime($file);
    }
    return tc_url($key, $mtime, false);
}

// Moves a stored cover from one track key to another (the admin renamed the track before confirming).
function tu_rekey_cover($documentRoot, $oldKey, $newKey)
{
    $oldKey = trim((string)$oldKey);
    $newKey = trim((string)$newKey);
    if ($oldKey === '' || $newKey === '' || $oldKey === $newKey) {
        return true;
    }
    tc_set_document_root($documentRoot);
    $dir = tc_directory($documentRoot);
    $oldHash = md5($oldKey);
    $newHash = md5($newKey);
    $oldFile = $dir . '/' . $oldHash . '.jpg';
    $newFile = $dir . '/' . $newHash . '.jpg';
    if (is_file($oldFile)) {
        if (!@rename($oldFile, $newFile)) {
            if (!@copy($oldFile, $newFile)) {
                return false;
            }
            @unlink($oldFile);
        }
    }
    tc_index_remove_hash($oldHash);
    if (is_file($newFile)) {
        tc_index_update($newKey, true);
    }
    return true;
}

// Removes the cover of a not yet confirmed track, unless the catalog already knows that key.
function tu_discard_cover($documentRoot, $dataDirectory, $key)
{
    $key = trim((string)$key);
    if ($key === '') {
        return;
    }
    tc_set_document_root($documentRoot);
    $catalogKeys = tc_catalog_keys($dataDirectory, false);
    if (isset($catalogKeys[$key])) {
        return;
    }
    $hash = md5($key);
    $file = tc_directory($documentRoot) . '/' . $hash . '.jpg';
    if (is_file($file)) {
        @unlink($file);
    }
    tc_index_remove_hash($hash);
}

function tu_meta_name($meta)
{
    return tu_build_name(isset($meta['artist']) ? $meta['artist'] : '', isset($meta['title']) ? $meta['title'] : '');
}

// Normalises the editable fields of one pending upload.
// $fields: array('artist'=>..,'title'=>..,'genre'=>..); missing keys keep their stored value.
function tu_update_fields($documentRoot, $dataDirectory, $token, $fields)
{
    $meta = tu_read_meta($dataDirectory, $token);
    if (!$meta) {
        return false;
    }
    $genres = tu_genres($documentRoot, $dataDirectory);
    $oldKey = isset($meta['cover_key']) ? (string)$meta['cover_key'] : '';
    if (isset($fields['artist'])) {
        $meta['artist'] = tu_clean_text($fields['artist'], 120);
    }
    if (isset($fields['title'])) {
        $meta['title'] = tu_clean_text($fields['title'], 160);
    }
    if (isset($fields['genre'])) {
        $cleanGenre = tu_clean_genre($fields['genre'], $genres);
        if ($cleanGenre !== '') {
            $meta['genre'] = $cleanGenre;
        }
    }
    if (!isset($meta['artist'])) {
        $meta['artist'] = '';
    }
    if (!isset($meta['title'])) {
        $meta['title'] = '';
    }
    if (!isset($meta['genre']) || trim($meta['genre']) === '') {
        $meta['genre'] = tu_default_genre($documentRoot, $dataDirectory);
    }
    $name = tu_meta_name($meta);
    $newKey = tc_key($name);
    $meta['name'] = $name;
    if ($oldKey !== '' && $oldKey !== $newKey) {
        tu_rekey_cover($documentRoot, $oldKey, $newKey);
    }
    if ($oldKey !== '') {
        $meta['cover_key'] = $newKey;
    }
    if (!tu_write_meta($dataDirectory, $token, $meta)) {
        return false;
    }
    return $meta;
}

// Finds and stores a cover for a pending upload (same search as the automatic cover finder).
function tu_find_cover($documentRoot, $dataDirectory, $token)
{
    $meta = tu_read_meta($dataDirectory, $token);
    if (!$meta) {
        return 'upload_not_found';
    }
    $name = tu_meta_name($meta);
    require_once dirname(__FILE__) . '/cover_auto_finder.php';
    $finder = new CoverAutoFinder($documentRoot);
    if (!$finder->findCover($name)) {
        return 'cover_not_found';
    }
    $key = tc_key($name);
    $meta['cover_key'] = $key;
    if (!tu_write_meta($dataDirectory, $token, $meta)) {
        return 'storage_unavailable';
    }
    return true;
}

// Saves an uploaded/pasted cover image for a pending upload (600x600 JPEG, same storage as Track covers).
function tu_save_cover_image($documentRoot, $dataDirectory, $token, $tmpFile, $fileSize)
{
    $meta = tu_read_meta($dataDirectory, $token);
    if (!$meta) {
        return 'upload_not_found';
    }
    $name = tu_meta_name($meta);
    $key = tc_key($name);
    if ($key === '') {
        return 'invalid_name';
    }
    tc_set_document_root($documentRoot);
    $targetDirectory = tc_directory($documentRoot);
    if (!is_dir($targetDirectory) && !@mkdir($targetDirectory, 0755, true)) {
        return 'storage_unavailable';
    }
    if (!is_writable($targetDirectory)) {
        return 'storage_unavailable';
    }
    if ((int)$fileSize > 10485760 || (int)$fileSize <= 0) {
        return 'invalid_image';
    }
    $info = @getimagesize($tmpFile);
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
    if (!$source) {
        return 'invalid_image';
    }
    $size = 600;
    $side = min($info[0], $info[1]);
    $output = imagecreatetruecolor($size, $size);
    imagefill($output, 0, 0, imagecolorallocate($output, 255, 255, 255));
    imagecopyresampled($output, $source, 0, 0, (int)(($info[0] - $side) / 2), (int)(($info[1] - $side) / 2),
        $size, $size, $side, $side);
    $target = $targetDirectory . '/' . tc_file_name($key);
    $temporary = $target . '.tmp_' . md5(uniqid('', true));
    $saved = imagejpeg($output, $temporary, 82);
    imagedestroy($source);
    imagedestroy($output);
    if (!$saved || !@rename($temporary, $target)) {
        @unlink($temporary);
        return 'storage_unavailable';
    }
    if (!tc_index_update($key, true)) {
        @unlink($target);
        return 'cover_index_unavailable';
    }
    $meta['cover_key'] = $key;
    if (!tu_write_meta($dataDirectory, $token, $meta)) {
        return 'storage_unavailable';
    }
    return true;
}

// One pending upload as the admin page expects it.
function tu_upload_entry($documentRoot, $dataDirectory, $token, $meta)
{
    $name = tu_meta_name($meta);
    $key = tc_key($name);
    $coverKey = isset($meta['cover_key']) ? trim((string)$meta['cover_key']) : '';
    $cover = '';
    if ($coverKey !== '') {
        $file = tc_directory($documentRoot) . '/' . tc_file_name($coverKey);
        if (is_file($file)) {
            $cover = tc_url($coverKey, (int)filemtime($file), false);
        }
    }
    return array(
        'token' => $token,
        'original' => isset($meta['original']) ? (string)$meta['original'] : '',
        'bitrate' => isset($meta['bitrate']) ? (int)$meta['bitrate'] : 0,
        'duration' => isset($meta['duration']) ? (int)$meta['duration'] : 0,
        'size' => isset($meta['size']) ? (int)$meta['size'] : 0,
        'artist' => isset($meta['artist']) ? (string)$meta['artist'] : '',
        'title' => isset($meta['title']) ? (string)$meta['title'] : '',
        'genre' => isset($meta['genre']) ? (string)$meta['genre'] : '',
        'name' => $name,
        'key' => $key,
        'audio' => 'data/track_uploads/' . $token . '.mp3',
        'cover' => $cover,
        'cover_key' => $coverKey,
        'time' => isset($meta['time']) ? (int)$meta['time'] : 0
    );
}

// Every pending upload, newest first.
function tu_list_uploads($documentRoot, $dataDirectory)
{
    tu_cleanup_temp($dataDirectory);
    $list = array();
    $dir = tu_uploads_dir($dataDirectory);
    if (!is_dir($dir) || !is_readable($dir)) {
        return $list;
    }
    $entries = @scandir($dir);
    if (!is_array($entries)) {
        return $list;
    }
    foreach ($entries as $entry) {
        if (!preg_match('/^([a-f0-9]{32})\.mp3$/', $entry, $match)) {
            continue;
        }
        $token = $match[1];
        $meta = tu_read_meta($dataDirectory, $token);
        if (!$meta) {
            continue;
        }
        $list[] = tu_upload_entry($documentRoot, $dataDirectory, $token, $meta);
    }
    usort($list, function ($a, $b) {
        if ($a['time'] === $b['time']) {
            return strcasecmp($a['name'], $b['name']);
        }
        return ($a['time'] < $b['time']) ? 1 : -1;
    });
    return $list;
}

// Moves one pending upload into mp3_lradio/main/base/<genre>/ and writes its ID3 tags.
// The base.txt record itself is written by the caller (admin_tools_write_locked).
function tu_publish_track($documentRoot, $dataDirectory, $token)
{
    $result = array('ok' => false, 'error' => '', 'token' => $token, 'name' => '', 'title' => '',
        'artist' => '', 'genre' => '', 'path' => '', 'replaced' => false, 'tagged' => false);
    $meta = tu_read_meta($dataDirectory, $token);
    if (!$meta) {
        $result['error'] = 'upload_not_found';
        return $result;
    }
    $source = tu_upload_path($dataDirectory, $token);
    if (!is_file($source)) {
        $result['error'] = 'file_missing';
        return $result;
    }
    $artist = isset($meta['artist']) ? tu_clean_text($meta['artist'], 120) : '';
    $title = isset($meta['title']) ? tu_clean_text($meta['title'], 160) : '';
    if ($title === '' && $artist === '') {
        $result['error'] = 'invalid_name';
        return $result;
    }
    $genre = isset($meta['genre']) ? tu_clean_genre($meta['genre'], tu_genres($documentRoot, $dataDirectory)) : '';
    if ($genre === '') {
        $genre = tu_default_genre($documentRoot, $dataDirectory);
    }
    $name = tu_build_name($artist, $title);
    $genreDir = tu_base_dir($documentRoot) . '/' . $genre;
    if (!is_dir($genreDir) && !@mkdir($genreDir, 0755, true)) {
        $result['error'] = 'storage_unavailable';
        return $result;
    }
    if (!is_writable($genreDir)) {
        $result['error'] = 'storage_unavailable';
        return $result;
    }
    $target = $genreDir . '/' . $name;
    $result['replaced'] = is_file($target);
    $moved = @rename($source, $target);
    if (!$moved) {
        $moved = @copy($source, $target) && @unlink($source);
    }
    if (!$moved) {
        $result['error'] = 'storage_unavailable';
        return $result;
    }
    // ID3v2 + ID3v1: Title = track title, Artist = artist, Year = current year,
    // Publisher = Lugaradio, URL = www.lradio.in.
    @set_time_limit(120);
    $id3Title = $title !== '' ? $title : $name;
    $result['tagged'] = pu_write_id3_tags($target, $id3Title, $artist, date('Y'), 'Lugaradio', 'www.lradio.in');
    // The cover is stored under the final track key; keep it in sync when it differs.
    $oldKey = isset($meta['cover_key']) ? trim((string)$meta['cover_key']) : '';
    $newKey = tc_key($name);
    if ($oldKey !== '' && $oldKey !== $newKey) {
        tu_rekey_cover($documentRoot, $oldKey, $newKey);
    }
    tu_delete_upload($dataDirectory, $token);
    $result['ok'] = true;
    $result['name'] = $name;
    $result['title'] = $title;
    $result['artist'] = $artist;
    $result['genre'] = $genre;
    $result['path'] = 'mp3_lradio/main/base/' . $genre . '/' . $name;
    return $result;
}
