<?php
// Mixshow (podcast) upload helpers: MP3 validation, scheduled activation queue, rename/delete.
// Compatible with PHP 5.3. Files: mp3_lradio/main/podcast/<episode>.mp3, signatures in podcast/Waves/.
require_once dirname(__FILE__) . '/seo.php';
require_once dirname(__FILE__) . '/resident_dj.php';
require_once dirname(__FILE__) . '/track_covers.php';

function pu_root($documentRoot)
{
    return rtrim((string)$documentRoot, '/\\');
}

function pu_data_dir($dataDirectory)
{
    return rtrim((string)$dataDirectory, '/\\');
}

function pu_podcast_dir($documentRoot)
{
    return pu_root($documentRoot) . '/mp3_lradio/main/podcast';
}

function pu_waves_dir($documentRoot)
{
    return pu_podcast_dir($documentRoot) . '/Waves';
}

function pu_uploads_dir($dataDirectory)
{
    return pu_data_dir($dataDirectory) . '/podcast_uploads';
}

// --- MP3 frame parsing (Layer III only; returns bitrate in kbps) ---
function pu_parse_frame_header($bytes)
{
    if (strlen($bytes) < 4) {
        return null;
    }
    $b0 = ord($bytes[0]);
    $b1 = ord($bytes[1]);
    $b2 = ord($bytes[2]);
    if ($b0 !== 0xFF || ($b1 & 0xE0) !== 0xE0) {
        return null;
    }
    $versionBits = ($b1 >> 3) & 0x03; // 3 = MPEG1, 2 = MPEG2, 0 = MPEG2.5, 1 = reserved
    $layerBits = ($b1 >> 1) & 0x03;   // 1 = Layer III
    if ($versionBits === 1 || $layerBits !== 1) {
        return null;
    }
    $bitrateIndex = ($b2 >> 4) & 0x0F;
    $sampleIndex = ($b2 >> 2) & 0x03;
    $padding = ($b2 >> 1) & 0x01;
    if ($bitrateIndex < 1 || $bitrateIndex > 14 || $sampleIndex === 3) {
        return null;
    }
    $isMpeg1 = $versionBits === 3;
    $table = $isMpeg1
        ? array(0, 32, 40, 48, 56, 64, 80, 96, 112, 128, 160, 192, 224, 256, 320, 0)
        : array(0, 8, 16, 24, 32, 40, 48, 56, 64, 80, 96, 112, 128, 144, 160, 0);
    $bitrate = $table[$bitrateIndex];
    if ($bitrate <= 0) {
        return null;
    }
    if ($isMpeg1) {
        $rates = array(44100, 48000, 32000);
    } elseif ($versionBits === 2) {
        $rates = array(22050, 24000, 16000);
    } else {
        $rates = array(11025, 12000, 8000);
    }
    $samplerate = $rates[$sampleIndex];
    if ($isMpeg1) {
        $length = (int)floor(144 * $bitrate * 1000 / $samplerate) + $padding;
    } else {
        $length = (int)floor(72 * $bitrate * 1000 / $samplerate) + $padding;
    }
    if ($length < 24) {
        return null;
    }
    return array(
        'bitrate' => $bitrate,
        'samplerate' => $samplerate,
        'length' => $length,
        'mpeg' => $isMpeg1 ? 1 : ($versionBits === 2 ? 2 : 25)
    );
}

// Validates that the file is an MP3 (MPEG Layer III) and averages the bitrate of the first frames.
// Returns array('ok'=>bool, 'error'=>''|'not_mp3'|'bitrate_too_low'|..., 'bitrate'=>kbps, 'duration'=>sec).
function pu_analyze_mp3($path)
{
    $result = array('ok' => false, 'error' => 'not_mp3', 'bitrate' => 0, 'duration' => 0);
    if (!is_file($path) || !is_readable($path)) {
        $result['error'] = 'file_unavailable';
        return $result;
    }
    $size = (int)filesize($path);
    if ($size <= 0) {
        $result['error'] = 'empty_file';
        return $result;
    }
    $handle = @fopen($path, 'rb');
    if (!$handle) {
        $result['error'] = 'file_unavailable';
        return $result;
    }
    // Skip ID3v2 tag if present.
    $offset = 0;
    $head = fread($handle, 10);
    if (is_string($head) && strlen($head) >= 10 && substr($head, 0, 3) === 'ID3') {
        $b1 = ord($head[6]) & 0x7F;
        $b2 = ord($head[7]) & 0x7F;
        $b3 = ord($head[8]) & 0x7F;
        $b4 = ord($head[9]) & 0x7F;
        $tagSize = ($b1 << 21) | ($b2 << 14) | ($b3 << 7) | $b4;
        $flags = ord($head[5]);
        $offset = 10 + $tagSize;
        if (($flags & 0x10) !== 0) {
            $offset += 10; // footer
        }
    }
    fseek($handle, $offset);
    $buffer = fread($handle, 524288);
    fclose($handle);
    if (!is_string($buffer) || strlen($buffer) < 8) {
        return $result;
    }
    $len = strlen($buffer);
    $pos = 0;
    $firstPos = -1;
    $bitrates = array();
    $frames = 0;
    $samplerate = 0;
    while ($pos + 4 <= $len && $frames < 48) {
        if (ord($buffer[$pos]) !== 0xFF || (ord($buffer[$pos + 1]) & 0xE0) !== 0xE0) {
            if ($firstPos < 0) {
                $pos++;
                continue;
            }
            break;
        }
        $header = pu_parse_frame_header(substr($buffer, $pos, 4));
        if (!$header) {
            if ($firstPos < 0) {
                $pos++;
                continue;
            }
            break;
        }
        if ($firstPos < 0) {
            $firstPos = $pos;
        }
        $bitrates[] = $header['bitrate'];
        $samplerate = $header['samplerate'];
        $frames++;
        $pos += $header['length'];
    }
    if ($frames < 2) {
        return $result;
    }
    $average = array_sum($bitrates) / count($bitrates);
    $bitrate = (int)round($average);
    $duration = $bitrate > 0 ? (int)round(($size - $offset) * 8 / ($bitrate * 1000)) : 0;
    $result['bitrate'] = $bitrate;
    $result['duration'] = max(0, $duration);
    $result['frames'] = $frames;
    $result['samplerate'] = $samplerate;
    $result['error'] = '';
    $result['ok'] = true;
    if ($bitrate < 128) {
        $result['ok'] = false;
        $result['error'] = 'bitrate_too_low';
    }
    return $result;
}

// Cleans one part of an episode file name (no separators, Windows-unsafe or control characters).
function pu_clean_part($value, $maxLength = 160)
{
    $value = (string)$value;
    $value = preg_replace('/[\x00-\x1F\x7F]/', ' ', $value);
    $value = str_replace(array('|', '/', '\\', ':', '*', '?', '"', '<', '>'), ' ', $value);
    $value = lr_utf8($value);
    $value = trim(preg_replace('/\s+/u', ' ', $value));
    $value = trim($value, " .\t");
    if (lr_length($value) > $maxLength) {
        $value = rtrim(lr_substr($value, $maxLength));
    }
    return $value;
}

function pu_episode_title($name)
{
    return preg_replace('/\.mp3$/i', '', trim((string)$name));
}

// Removes the first $prefixLength characters (UTF-8 aware); lr_substr() can only cut from the start.
function pu_drop_prefix($text, $prefixLength)
{
    $text = (string)$text;
    $prefixLength = (int)$prefixLength;
    if ($prefixLength <= 0) {
        return $text;
    }
    if (function_exists('mb_substr')) {
        return mb_substr($text, $prefixLength, lr_length($text), 'UTF-8');
    }
    return (string)substr($text, $prefixLength);
}

// "Author - Show title 113 Extra" -> array('number' => '113', 'extra' => 'Extra').
function pu_split_episode_title($episodeTitle, $showAuthor, $showTitle)
{
    $title = trim((string)$episodeTitle);
    $author = trim((string)$showAuthor);
    $show = trim((string)$showTitle);
    $rest = '';
    if ($author !== '' && $show !== '') {
        $prefix = lr_lower($author) . ' - ' . lr_lower($show);
        $prefixLength = lr_length($prefix);
        if (lr_lower(lr_substr($title, $prefixLength)) === $prefix) {
            $rest = trim(pu_drop_prefix($title, $prefixLength));
        }
    }
    if ($rest === '') {
        $pos = strpos($title, ' - ');
        $candidate = $pos !== false ? trim(substr($title, $pos + 3)) : '';
        if ($candidate !== '') {
            // The prefix can differ in case/spacing: still strip the known show title so the number is found.
            if ($show !== '' && lr_lower(lr_substr($candidate, lr_length($show))) === lr_lower($show)) {
                $candidate = trim(pu_drop_prefix($candidate, lr_length($show)));
            }
            $rest = $candidate;
        }
    }
    $number = '';
    $extra = '';
    if ($rest !== '') {
        if (preg_match('/^(?:episode|ep\.?|vol\.?|#)?\s*([0-9]{1,6})\b\s*(.*)$/i', $rest, $match)) {
            $number = $match[1];
            $extra = trim($match[2]);
        } else {
            $extra = $rest;
        }
        $extra = trim($extra, " -–—:\t");
        $extra = trim(preg_replace('/\s+/u', ' ', $extra));
    }
    return array('number' => $number, 'extra' => $extra);
}

// Builds "Author - Show title Number Extra.mp3" (matches the existing podcast naming convention).
function pu_build_episode_name($showAuthor, $showTitle, $number, $extra)
{
    $author = pu_clean_part($showAuthor, 120);
    $show = pu_clean_part($showTitle, 140);
    $number = pu_clean_part($number, 12);
    $extra = pu_clean_part($extra, 140);
    $name = trim($author . ' - ' . $show);
    if ($number !== '') {
        $name .= ' ' . $number;
    }
    if ($extra !== '') {
        $name .= ' ' . $extra;
    }
    $name = pu_clean_part($name, 180);
    if ($name === '') {
        $name = 'mix';
    }
    return $name . '.mp3';
}

// Show row matching an episode name (uses the same rules as the site: lr_episode_matches_show).
function pu_episode_show($dataDirectory, $episodeName)
{
    $shown = lr_match_show_for_episode(array('title' => pu_episode_title($episodeName)));
    return $shown ? $shown : false;
}

// Mirrors the site schedule rotation (same as weekNumber() in app.js).
function pu_week_index($date)
{
    $yearStart = new DateTime($date->format('Y') . '-01-01 00:00:00', $date->getTimezone());
    $dayOfYear = (int)$date->format('z');
    $week = (int)floor(($dayOfYear + (int)$yearStart->format('w')) / 7);
    if ((int)$yearStart->format('w') === 0) {
        $week++;
    }
    return $week === 0 ? 0 : ($week - 1) % 4;
}

// Nearest future broadcast of the show in the Air Schedule (Cyprus time). Returns array(ts, local, label) or null.
function pu_next_air_time($dataDirectory, $showAuthor, $showTitle)
{
    $path = pu_data_dir($dataDirectory) . '/air_base.txt';
    if (!is_file($path) || !is_readable($path)) {
        return null;
    }
    $authorKey = lr_lower(trim((string)$showAuthor));
    $titleKey = lr_lower(trim((string)$showTitle));
    $rows = array();
    $lines = file($path, FILE_IGNORE_NEW_LINES);
    if (!is_array($lines)) {
        return null;
    }
    foreach ($lines as $line) {
        if (trim($line) === '') {
            continue;
        }
        $fields = explode('|', $line);
        if (count($fields) < 8) {
            continue;
        }
        $day = (int)$fields[0];
        $time = trim($fields[1]);
        if ($day < 1 || $day > 7 || !preg_match('/^([01][0-9]|2[0-3]):([0-5][0-9])$/', $time, $tm)) {
            continue;
        }
        if (lr_lower(trim($fields[3])) !== $authorKey || lr_lower(trim($fields[2])) !== $titleKey) {
            continue;
        }
        $rows[] = array(
            'day' => $day,
            'hour' => (int)$tm[1],
            'minute' => (int)$tm[2],
            'weeks' => array(trim($fields[4]), trim($fields[5]), trim($fields[6]), trim($fields[7]))
        );
    }
    if (!$rows) {
        return null;
    }
    try {
        $tz = new DateTimeZone('Europe/Nicosia');
    } catch (Exception $e) {
        $tz = new DateTimeZone('UTC');
    }
    $now = new DateTime('now', $tz);
    $nowTs = $now->getTimestamp();
    $bestRotation = null;
    $bestAny = null;
    for ($offset = 0; $offset <= 56; $offset++) {
        $base = clone $now;
        if ($offset > 0) {
            $base->modify('+' . $offset . ' day');
        }
        $weekday = (int)$base->format('N');
        $weekIndex = pu_week_index($base);
        foreach ($rows as $row) {
            if ($row['day'] !== $weekday) {
                continue;
            }
            $candidate = clone $base;
            $candidate->setTime($row['hour'], $row['minute'], 0);
            if ($candidate->getTimestamp() <= $nowTs + 60) {
                continue;
            }
            if ($bestAny === null || $candidate->getTimestamp() < $bestAny->getTimestamp()) {
                $bestAny = clone $candidate;
            }
            if ($row['weeks'][$weekIndex] === '1' &&
                    ($bestRotation === null || $candidate->getTimestamp() < $bestRotation->getTimestamp())) {
                $bestRotation = clone $candidate;
            }
        }
    }
    $pick = $bestRotation !== null ? $bestRotation : $bestAny;
    if ($pick === null) {
        return null;
    }
    return array(
        'ts' => $pick->getTimestamp(),
        'local' => $pick->format('Y-m-d\TH:i'),
        'label' => $pick->format('D, j M Y H:i') . ' (Cyprus)'
    );
}

// Parses "YYYY-MM-DDTHH:MM" as Cyprus time. Returns a unix timestamp or 0.
function pu_parse_local_datetime($value)
{
    $value = trim((string)$value);
    if ($value === '') {
        return 0;
    }
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})/', $value, $m)) {
        try {
            $tz = new DateTimeZone('Europe/Nicosia');
        } catch (Exception $e) {
            $tz = new DateTimeZone('UTC');
        }
        $dt = new DateTime('now', $tz);
        $dt->setDate((int)$m[1], (int)$m[2], (int)$m[3]);
        $dt->setTime((int)$m[4], (int)$m[5], 0);
        return $dt->getTimestamp();
    }
    return 0;
}

// Formats a unix timestamp as "YYYY-MM-DDTHH:MM" in Cyprus time (for datetime-local inputs).
function pu_format_local_datetime($timestamp)
{
    $timestamp = (int)$timestamp;
    if ($timestamp <= 0) {
        return '';
    }
    try {
        $tz = new DateTimeZone('Europe/Nicosia');
    } catch (Exception $e) {
        $tz = new DateTimeZone('UTC');
    }
    $dt = new DateTime('@' . $timestamp);
    $dt->setTimezone($tz);
    return $dt->format('Y-m-d\TH:i');
}

// --- Scheduled activation queue: data/podcast_queue.txt ---
// Line format: activate_ts|name|username|author|show_title|created_ts
function pu_queue_path($dataDirectory)
{
    return pu_data_dir($dataDirectory) . '/podcast_queue.txt';
}

function pu_queue_parse($content)
{
    $rows = array();
    $lines = explode("\n", str_replace("\r", '', (string)$content));
    foreach ($lines as $line) {
        if (trim($line) === '') {
            continue;
        }
        $fields = explode('|', $line);
        if (count($fields) < 6) {
            continue;
        }
        $name = trim($fields[1]);
        if ($name === '') {
            continue;
        }
        $rows[] = array(
            'activate' => (int)$fields[0],
            'name' => $name,
            'username' => trim($fields[2]),
            'author' => trim($fields[3]),
            'title' => trim($fields[4]),
            'created' => (int)$fields[5]
        );
    }
    return $rows;
}

function pu_queue_serialize($rows)
{
    $lines = array();
    foreach ($rows as $row) {
        $lines[] = (int)$row['activate'] . '|' . $row['name'] . '|' . pu_clean_part($row['username'], 64) . '|' .
            pu_clean_part(isset($row['author']) ? $row['author'] : '', 120) . '|' .
            pu_clean_part(isset($row['title']) ? $row['title'] : '', 140) . '|' .
            (int)(isset($row['created']) ? $row['created'] : time());
    }
    return count($lines) ? implode("\n", $lines) . "\n" : '';
}

function pu_read_queue($dataDirectory)
{
    $path = pu_queue_path($dataDirectory);
    if (!is_file($path) || !is_readable($path)) {
        return array();
    }
    $text = @file_get_contents($path);
    return pu_queue_parse($text === false ? '' : $text);
}

function pu_queue_mutate($dataDirectory, $callback)
{
    $path = pu_queue_path($dataDirectory);
    $dir = dirname($path);
    if (!is_dir($dir) || (!is_file($path) && !is_writable($dir)) || (is_file($path) && !is_writable($path))) {
        return false;
    }
    $handle = @fopen($path, 'c+');
    if (!$handle) {
        return false;
    }
    if (!flock($handle, LOCK_EX)) {
        fclose($handle);
        return false;
    }
    $content = stream_get_contents($handle);
    $rows = pu_queue_parse($content === false ? '' : $content);
    $rows = call_user_func($callback, $rows);
    ftruncate($handle, 0);
    rewind($handle);
    fwrite($handle, pu_queue_serialize($rows));
    fflush($handle);
    flock($handle, LOCK_UN);
    fclose($handle);
    return true;
}

function pu_queue_add($dataDirectory, $row)
{
    return pu_queue_mutate($dataDirectory, function ($rows) use ($row) {
        foreach ($rows as $index => $existing) {
            if ($existing['name'] === $row['name']) {
                $rows[$index] = $row;
                return $rows;
            }
        }
        $rows[] = $row;
        return $rows;
    });
}

function pu_queue_remove_name($dataDirectory, $name)
{
    return pu_queue_mutate($dataDirectory, function ($rows) use ($name) {
        $kept = array();
        foreach ($rows as $row) {
            if ($row['name'] !== $name) {
                $kept[] = $row;
            }
        }
        return $kept;
    });
}

function pu_queue_entry_by_name($dataDirectory, $name)
{
    foreach (pu_read_queue($dataDirectory) as $row) {
        if ($row['name'] === $name) {
            return $row;
        }
    }
    return false;
}

function pu_queue_rename($dataDirectory, $oldName, $newName)
{
    return pu_queue_mutate($dataDirectory, function ($rows) use ($oldName, $newName) {
        foreach ($rows as $index => $row) {
            if ($row['name'] === $oldName) {
                $rows[$index]['name'] = $newName;
            }
        }
        return $rows;
    });
}

// Moves a queued (not yet published) mix to another activation time.
// Returns true, 'not_found' (the mix is not waiting in the queue) or false (storage error).
function pu_queue_set_activate($dataDirectory, $name, $timestamp)
{
    $found = false;
    $ok = pu_queue_mutate($dataDirectory, function ($rows) use ($name, $timestamp, &$found) {
        foreach ($rows as $index => $row) {
            if ($row['name'] === $name) {
                $rows[$index]['activate'] = (int)$timestamp;
                $found = true;
            }
        }
        return $rows;
    });
    if (!$ok) {
        return false;
    }
    return $found ? true : 'not_found';
}

// --- Temporary uploads: data/podcast_uploads/<token>.mp3 + <token>.json ---
function pu_valid_token($token)
{
    return (bool)preg_match('/^[a-f0-9]{32}$/', (string)$token);
}

function pu_upload_path($dataDirectory, $token)
{
    return pu_uploads_dir($dataDirectory) . '/' . $token . '.mp3';
}

// Partially uploaded file (chunked upload): data/podcast_uploads/<token>.part
function pu_upload_part_path($dataDirectory, $token)
{
    return pu_uploads_dir($dataDirectory) . '/' . $token . '.part';
}

function pu_upload_meta_path($dataDirectory, $token)
{
    return pu_uploads_dir($dataDirectory) . '/' . $token . '.json';
}

function pu_upload_write_meta($dataDirectory, $token, $meta)
{
    $dir = pu_uploads_dir($dataDirectory);
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return false;
    }
    return @file_put_contents(pu_upload_meta_path($dataDirectory, $token), json_encode($meta)) !== false;
}

function pu_upload_read_meta($dataDirectory, $token)
{
    if (!pu_valid_token($token)) {
        return false;
    }
    $path = pu_upload_meta_path($dataDirectory, $token);
    if (!is_file($path) || !is_readable($path)) {
        return false;
    }
    $meta = json_decode((string)@file_get_contents($path), true);
    if (!is_array($meta) || !is_file(pu_upload_path($dataDirectory, $token))) {
        return false;
    }
    return $meta;
}

function pu_upload_delete($dataDirectory, $token)
{
    if (!pu_valid_token($token)) {
        return;
    }
    $file = pu_upload_path($dataDirectory, $token);
    if (is_file($file)) {
        @unlink($file);
    }
    $meta = pu_upload_meta_path($dataDirectory, $token);
    if (is_file($meta)) {
        @unlink($meta);
    }
}

function pu_cleanup_temp_uploads($dataDirectory, $ageSeconds = 86400)
{
    $dir = pu_uploads_dir($dataDirectory);
    if (!is_dir($dir) || !is_readable($dir)) {
        return;
    }
    $entries = @scandir($dir);
    if (!is_array($entries)) {
        return;
    }
    $limit = time() - (int)$ageSeconds;
    foreach ($entries as $entry) {
        if (!preg_match('/^[a-f0-9]{32}\.(?:mp3|json|part)$/i', $entry)) {
            continue;
        }
        $file = $dir . '/' . $entry;
        if (!is_file($file) || (int)@filemtime($file) >= $limit) {
            continue;
        }
        if (preg_match('/^[a-f0-9]{32}\.json$/i', $entry)) {
            // A cover attached to an abandoned upload is dropped together with it.
            $meta = json_decode((string)@file_get_contents($file), true);
            if (is_array($meta) && isset($meta['cover_key']) && strpos($meta['cover_key'], 'mixupload:') === 0) {
                pu_delete_cover_key(isset($_SERVER['DOCUMENT_ROOT']) ? $_SERVER['DOCUMENT_ROOT'] : '', $meta['cover_key']);
            }
        }
        @unlink($file);
    }
}

// --- Per-mix covers ----------------------------------------------------------------
// A mix can have its own cover: img/covers/<md5 of key>.jpg + the shared index
// data/track_covers.txt (the key is the episode name without .mp3, normalised like tc_key()).
// The public manifest track_covers.php exposes these covers to the site the same way.

function pu_cover_key($episodeName)
{
    return tc_key($episodeName);
}

// Key used while the mix is still in the upload form; moved to the episode key on publish.
function pu_upload_cover_key($token)
{
    return 'mixupload:' . trim((string)$token);
}

// URL of the cover attached to one mix, or '' when the mix uses the mixshow logo.
function pu_cover_url($documentRoot, $episodeName)
{
    if (trim((string)$episodeName) === '') {
        return '';
    }
    tc_set_document_root(pu_root($documentRoot));
    return tc_find($episodeName, false);
}

// Moves a stored cover to another key (rename of a mix, publish of an uploaded mix).
function pu_rekey_cover($documentRoot, $oldKey, $newKey)
{
    $oldKey = trim((string)$oldKey);
    $newKey = trim((string)$newKey);
    if ($oldKey === '' || $newKey === '' || $oldKey === $newKey) {
        return true;
    }
    tc_set_document_root(pu_root($documentRoot));
    $dir = tc_directory();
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

function pu_delete_cover_key($documentRoot, $key)
{
    $key = trim((string)$key);
    if ($key === '') {
        return;
    }
    tc_set_document_root(pu_root($documentRoot));
    $hash = md5($key);
    $file = tc_directory() . '/' . $hash . '.jpg';
    if (is_file($file)) {
        @unlink($file);
    }
    tc_index_remove_hash($hash);
}

function pu_delete_episode_cover($documentRoot, $episodeName)
{
    $key = pu_cover_key($episodeName);
    if ($key === '') {
        return;
    }
    pu_delete_cover_key($documentRoot, $key);
}

// Bytes of a stored cover (img/covers/<md5 key>.jpg) for embedding into ID3 tags.
// Returns array('data' => bytes, 'mime' => 'image/jpeg') or false.
function pu_cover_image_data($documentRoot, $key)
{
    $key = trim((string)$key);
    if ($key === '') {
        return false;
    }
    tc_set_document_root(pu_root($documentRoot));
    $file = tc_directory() . '/' . md5($key) . '.jpg';
    if (!is_file($file) || !is_readable($file)) {
        return false;
    }
    $size = (int)@filesize($file);
    if ($size <= 0 || $size > 2097152) {
        return false;
    }
    $data = @file_get_contents($file);
    if (!is_string($data) || $data === '') {
        return false;
    }
    return array('data' => $data, 'mime' => 'image/jpeg');
}

// --- main.txt (data/main.txt: name|likes|date||removed) ---
function pu_main_path($dataDirectory)
{
    return pu_data_dir($dataDirectory) . '/main.txt';
}

// Returns list of rows: array(name, likes, date, removed, line) in file order.
function pu_main_rows($dataDirectory)
{
    $rows = array();
    $path = pu_main_path($dataDirectory);
    if (!is_file($path) || !is_readable($path)) {
        return $rows;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES);
    if (!is_array($lines)) {
        return $rows;
    }
    foreach ($lines as $line) {
        if (trim($line) === '') {
            continue;
        }
        $fields = array_pad(explode('|', $line), 5, '');
        $name = trim(preg_replace('/^\xEF\xBB\xBF/', '', $fields[0]));
        if ($name === '') {
            continue;
        }
        $rows[] = array(
            'name' => $name,
            'likes' => (int)$fields[1],
            'date' => (int)$fields[2],
            'removed' => trim($fields[4]) === 'removed',
            'line' => $line
        );
    }
    return $rows;
}

function pu_main_has($dataDirectory, $name)
{
    foreach (pu_main_rows($dataDirectory) as $row) {
        if ($row['name'] === $name) {
            return true;
        }
    }
    return false;
}

// Locked rewrite of main.txt (uses the same lock file as admin_tools.php).
function pu_main_mutate($dataDirectory, $callback)
{
    $path = pu_main_path($dataDirectory);
    $result = rd_write_locked($path, function ($content) use ($callback) {
        $lines = preg_split("/\r\n|\n|\r/", $content);
        $kept = array();
        foreach ($lines as $line) {
            if (trim($line) !== '') {
                $kept[] = $line;
            }
        }
        $kept = call_user_func($callback, $kept);
        return array(
            'content' => count($kept) ? implode("\n", $kept) . "\n" : '',
            'response' => array('ok' => true)
        );
    });
    return $result !== false;
}

// Adds (or reactivates) an episode row: name|0|date|.
function pu_main_add($dataDirectory, $name, $date)
{
    return pu_main_mutate($dataDirectory, function ($lines) use ($name, $date) {
        $found = false;
        $updated = array();
        foreach ($lines as $line) {
            $fields = array_pad(explode('|', $line), 5, '');
            $existing = trim(preg_replace('/^\xEF\xBB\xBF/', '', $fields[0]));
            if ($existing === $name) {
                $found = true;
                if (trim($fields[4]) === 'removed') {
                    $line = implode('|', array_slice($fields, 0, 4));
                }
            }
            $updated[] = $line;
        }
        if (!$found) {
            $updated[] = $name . '|0|' . (int)$date . '|';
        }
        return $updated;
    });
}

function pu_main_remove($dataDirectory, $name)
{
    return pu_main_mutate($dataDirectory, function ($lines) use ($name) {
        $kept = array();
        foreach ($lines as $line) {
            $fields = explode('|', $line);
            $existing = isset($fields[0]) ? trim(preg_replace('/^\xEF\xBB\xBF/', '', $fields[0])) : '';
            if ($existing === $name) {
                continue;
            }
            $kept[] = $line;
        }
        return $kept;
    });
}

// Renames an episode row; returns true, 'exists' (target is taken), 'missing' or false (storage error).
function pu_main_rename($dataDirectory, $oldName, $newName)
{
    if ($oldName === $newName) {
        return true;
    }
    $exists = false;
    $changed = false;
    $ok = pu_main_mutate($dataDirectory, function ($lines) use ($oldName, $newName, &$exists, &$changed) {
        $updated = array();
        foreach ($lines as $line) {
            $fields = array_pad(explode('|', $line), 5, '');
            $existing = trim(preg_replace('/^\xEF\xBB\xBF/', '', $fields[0]));
            if ($existing === $newName) {
                $exists = true;
            }
            if ($existing === $oldName) {
                $fields[0] = $newName;
                if (trim($fields[4]) !== '') {
                    $line = implode('|', array_slice($fields, 0, 5));
                } else {
                    $line = implode('|', array_slice($fields, 0, 4));
                }
                $changed = true;
            }
            $updated[] = $line;
        }
        return $updated;
    });
    if (!$ok) {
        return false;
    }
    if ($exists) {
        return 'exists';
    }
    return $changed ? true : 'missing';
}

// True when the episode name is already used by main.txt, the activation queue or a podcast file.
function pu_name_taken($documentRoot, $dataDirectory, $name, $exceptName = '')
{
    if ($name !== $exceptName) {
        if (pu_main_has($dataDirectory, $name)) {
            return true;
        }
        if (pu_queue_entry_by_name($dataDirectory, $name) !== false) {
            return true;
        }
        $file = pu_podcast_dir($documentRoot) . '/' . $name;
        if (is_file($file)) {
            return true;
        }
    }
    return false;
}

// Activates queued episodes whose time has come and cleans up stale temporary uploads.
function pu_process_queue($documentRoot, $dataDirectory)
{
    $dir = pu_data_dir($dataDirectory);
    $root = pu_root($documentRoot);
    $queue = pu_read_queue($dir);
    if (!$queue) {
        pu_cleanup_temp_uploads($dir);
        return 0;
    }
    $now = time();
    $processed = 0;
    pu_queue_mutate($dir, function ($rows) use ($root, $dir, $now, &$processed) {
        $remaining = array();
        foreach ($rows as $row) {
            if ((int)$row['activate'] > $now) {
                $remaining[] = $row;
                continue;
            }
            $file = pu_podcast_dir($root) . '/' . $row['name'];
            if (is_file($file)) {
                pu_main_add($dir, $row['name'], (int)$row['activate']);
            }
            $processed++;
        }
        return $remaining;
    });
    pu_cleanup_temp_uploads($dir);
    return $processed;
}

function pu_comment_file($dataDirectory, $episodeName)
{
    return pu_data_dir($dataDirectory) . '/track_comments_' . md5(strtolower(trim((string)$episodeName))) . '.txt';
}

// Deletes an episode everywhere: main.txt row, queue entry, mp3, signature PNG and its comments file.
function pu_delete_episode($documentRoot, $dataDirectory, $name)
{
    $name = trim((string)$name);
    if ($name === '') {
        return false;
    }
    $ok = pu_main_remove($dataDirectory, $name);
    pu_queue_remove_name($dataDirectory, $name);
    $podcastDir = pu_podcast_dir($documentRoot);
    $file = $podcastDir . '/' . $name;
    if (is_file($file) && !@unlink($file)) {
        $ok = false;
    }
    $signature = pu_waves_dir($documentRoot) . '/' . pu_episode_title($name) . '.png';
    if (is_file($signature) && !@unlink($signature)) {
        $ok = false;
    }
    $comments = pu_comment_file($dataDirectory, $name);
    if (is_file($comments)) {
        @unlink($comments);
    }
    // The cover attached to this mix is removed together with its file.
    pu_delete_episode_cover($documentRoot, $name);
    return $ok;
}

// Renames an episode everywhere. Returns true, 'exists' or false.
function pu_rename_episode($documentRoot, $dataDirectory, $oldName, $newName)
{
    $oldName = trim((string)$oldName);
    $newName = trim((string)$newName);
    if ($oldName === '' || $newName === '') {
        return false;
    }
    if ($oldName === $newName) {
        return true;
    }
    if (pu_name_taken($documentRoot, $dataDirectory, $newName, $oldName)) {
        return 'exists';
    }
    $mainResult = pu_main_rename($dataDirectory, $oldName, $newName);
    if ($mainResult === false || $mainResult === 'exists') {
        return $mainResult === 'exists' ? 'exists' : false;
    }
    pu_queue_rename($dataDirectory, $oldName, $newName);
    $podcastDir = pu_podcast_dir($documentRoot);
    $oldFile = $podcastDir . '/' . $oldName;
    $newFile = $podcastDir . '/' . $newName;
    if (is_file($oldFile) && !@rename($oldFile, $newFile)) {
        return false;
    }
    $wavesDir = pu_waves_dir($documentRoot);
    $oldSignature = $wavesDir . '/' . pu_episode_title($oldName) . '.png';
    $newSignature = $wavesDir . '/' . pu_episode_title($newName) . '.png';
    if (is_file($oldSignature) && !@rename($oldSignature, $newSignature)) {
        return false;
    }
    $oldComments = pu_comment_file($dataDirectory, $oldName);
    if (is_file($oldComments)) {
        @rename($oldComments, pu_comment_file($dataDirectory, $newName));
    }
    // The cover follows the renamed mix (its key is the episode name).
    pu_rekey_cover($documentRoot, pu_cover_key($oldName), pu_cover_key($newName));
    return true;
}

function pu_episode_matches_shows($episodeName, $shows)
{
    $title = pu_episode_title($episodeName);
    foreach ((array)$shows as $show) {
        if (lr_episode_matches_show(array('title' => $title), $show)) {
            return true;
        }
    }
    return false;
}

// Keeps at most $limit mixes of the resident (active episodes of the bound shows + queued uploads).
// The oldest ones are fully deleted (main.txt, queue, mp3, signature). $keepName is never removed.
function pu_prune_user_mixes($documentRoot, $dataDirectory, $username, $limit = 5, $keepName = '')
{
    $dir = pu_data_dir($dataDirectory);
    $root = pu_root($documentRoot);
    $bound = array();
    foreach (rd_user_shows($username, $dir) as $binding) {
        $show = rd_find_show($binding['author'], $binding['title']);
        if ($show) {
            $bound[] = $show;
        }
    }
    if (!$bound) {
        return array();
    }
    $key = strtolower(trim((string)$username));
    $items = array();
    $seen = array();
    foreach (pu_main_rows($dir) as $row) {
        if ($row['removed'] || !preg_match('/\.mp3$/i', $row['name'])) {
            continue;
        }
        if (!pu_episode_matches_shows($row['name'], $bound)) {
            continue;
        }
        $seen[$row['name']] = true;
        $items[] = array('name' => $row['name'], 'time' => (int)$row['date']);
    }
    foreach (pu_read_queue($dir) as $queued) {
        $owned = strtolower(trim($queued['username'])) === $key || pu_episode_matches_shows($queued['name'], $bound);
        if (!$owned || isset($seen[$queued['name']])) {
            continue;
        }
        $seen[$queued['name']] = true;
        $items[] = array('name' => $queued['name'], 'time' => (int)$queued['activate']);
    }
    $removed = array();
    while (count($items) > $limit) {
        $pickIndex = -1;
        $pickTime = null;
        foreach ($items as $index => $item) {
            if ($item['name'] === $keepName) {
                continue;
            }
            if ($pickTime === null || $item['time'] < $pickTime) {
                $pickTime = $item['time'];
                $pickIndex = $index;
            }
        }
        if ($pickIndex < 0) {
            break;
        }
        $victim = $items[$pickIndex];
        pu_delete_episode($root, $dir, $victim['name']);
        $removed[] = $victim['name'];
        array_splice($items, $pickIndex, 1);
    }
    return $removed;
}

// --- ID3 tags (ID3v1.1 + ID3v2.3) ---
function pu_id3_synchsafe($size)
{
    $size = (int)$size;
    return chr(($size >> 21) & 0x7F) . chr(($size >> 14) & 0x7F) . chr(($size >> 7) & 0x7F) . chr($size & 0x7F);
}

// ID3v2 text frame payload: UTF-16LE with BOM (encoding 0x01), ASCII fallback when iconv/mbstring are missing.
function pu_id3_text_payload($text)
{
    $text = (string)$text;
    if (function_exists('iconv')) {
        $converted = @iconv('UTF-8', 'UTF-16LE', $text);
        if ($converted !== false) {
            return "\x01\xFF\xFE" . $converted;
        }
    }
    if (function_exists('mb_convert_encoding')) {
        $converted = @mb_convert_encoding($text, 'UTF-16LE', 'UTF-8');
        if (is_string($converted)) {
            return "\x01\xFF\xFE" . $converted;
        }
    }
    return "\x00" . preg_replace('/[^\x20-\x7E]/', '?', $text);
}

function pu_id3_frame($id, $payload)
{
    return $id . pack('N', strlen($payload)) . "\x00\x00" . $payload;
}

// ID3v2.3 APIC frame payload: ISO-8859-1 empty description, picture type 3 (front cover).
function pu_id3_apic_payload($imageData, $imageMime)
{
    $mime = strtolower(trim((string)$imageMime));
    if ($mime !== 'image/png') {
        $mime = 'image/jpeg';
    }
    return "\x00" . $mime . "\x00\x03\x00" . $imageData;
}

// ID3v2.3 tag: TIT2 (Title), TPE1 (Artist), TYER (Year), TPUB (Publisher), WXXX (URL), APIC (cover).
function pu_id3v2_tag($title, $artist, $year, $publisher, $url, $imageData = '', $imageMime = 'image/jpeg')
{
    $frames = pu_id3_frame('TIT2', pu_id3_text_payload($title)) .
        pu_id3_frame('TPE1', pu_id3_text_payload($artist)) .
        pu_id3_frame('TYER', "\x00" . preg_replace('/[^0-9]/', '', (string)$year)) .
        pu_id3_frame('TPUB', pu_id3_text_payload($publisher)) .
        pu_id3_frame('WXXX', "\x00\x00" . preg_replace('/[^\x20-\x7E]/', '', (string)$url));
    if (is_string($imageData) && $imageData !== '') {
        $frames .= pu_id3_frame('APIC', pu_id3_apic_payload($imageData, $imageMime));
    }
    return 'ID3' . "\x03\x00\x00" . pu_id3_synchsafe(strlen($frames)) . $frames;
}

// Fixed-width ID3v1 field: UTF-8 safe cut + null padding.
function pu_id3v1_field($text, $length)
{
    $text = (string)$text;
    if (strlen($text) > $length) {
        $text = substr($text, 0, $length);
        while ($text !== '' && !preg_match('//u', $text)) {
            $text = substr($text, 0, -1);
        }
    }
    return $text . str_repeat("\x00", $length - strlen($text));
}

// ID3v1.1 tag (128 bytes): Title, Artist, Album (empty), Year, Comment, track 0, genre 255.
function pu_id3v1_tag($title, $artist, $year, $comment)
{
    return 'TAG' . pu_id3v1_field($title, 30) . pu_id3v1_field($artist, 30) . pu_id3v1_field('', 30) .
        pu_id3v1_field($year, 4) . pu_id3v1_field($comment, 28) . "\x00\x00\xFF";
}

// "Show title 113 Extra text" - the value written to the Title tag.
function pu_id3_title($showTitle, $number, $extra)
{
    $parts = array(trim((string)$showTitle));
    if (trim((string)$number) !== '') {
        $parts[] = trim((string)$number);
    }
    if (trim((string)$extra) !== '') {
        $parts[] = trim((string)$extra);
    }
    return trim(preg_replace('/\s+/u', ' ', implode(' ', $parts)));
}

// Rewrites ID3v2 (start of file) and ID3v1 (end of file) tags keeping the audio frames untouched.
// Returns true on success or false on storage errors.
function pu_write_id3_tags($path, $title, $artist, $year, $publisher, $url, $imageData = '', $imageMime = 'image/jpeg')
{
    if (!is_file($path) || !is_readable($path) || !is_writable(dirname($path))) {
        return false;
    }
    $size = (int)filesize($path);
    if ($size <= 0) {
        return false;
    }
    $in = @fopen($path, 'rb');
    if (!$in) {
        return false;
    }
    // Skip existing ID3v2 tag(s) at the beginning of the file.
    $start = 0;
    $guard = 0;
    while ($guard < 4) {
        if ($start + 10 > $size) {
            break;
        }
        fseek($in, $start);
        $head = fread($in, 10);
        if (!is_string($head) || strlen($head) < 10 || substr($head, 0, 3) !== 'ID3') {
            break;
        }
        $b1 = ord($head[6]) & 0x7F;
        $b2 = ord($head[7]) & 0x7F;
        $b3 = ord($head[8]) & 0x7F;
        $b4 = ord($head[9]) & 0x7F;
        $tagSize = ($b1 << 21) | ($b2 << 14) | ($b3 << 7) | $b4;
        $footer = (ord($head[5]) & 0x10) ? 10 : 0;
        $start += 10 + $tagSize + $footer;
        $guard++;
    }
    // Skip existing ID3v1 tag at the end of the file.
    $end = $size;
    if ($end - $start >= 128) {
        fseek($in, $end - 128);
        $tail = fread($in, 128);
        if (is_string($tail) && strlen($tail) === 128 && substr($tail, 0, 3) === 'TAG') {
            $end -= 128;
        }
    }
    if ($end < $start) {
        $end = $start;
    }
    $comment = trim((string)$publisher . ' ' . (string)$url);
    $tagv2 = pu_id3v2_tag($title, $artist, $year, $publisher, $url, $imageData, $imageMime);
    $tagv1 = pu_id3v1_tag($title, $artist, $year, $comment);
    $temp = $path . '.id3tmp_' . md5(uniqid('', true));
    $out = @fopen($temp, 'wb');
    if (!$out) {
        fclose($in);
        return false;
    }
    $ok = fwrite($out, $tagv2) !== false;
    if ($ok) {
        fseek($in, $start);
        $remaining = $end - $start;
        while ($remaining > 0) {
            $chunk = fread($in, $remaining > 1048576 ? 1048576 : $remaining);
            if ($chunk === false || $chunk === '') {
                break;
            }
            if (fwrite($out, $chunk) === false) {
                $ok = false;
                break;
            }
            $remaining -= strlen($chunk);
        }
    }
    if ($ok) {
        $ok = fwrite($out, $tagv1) !== false;
    }
    fclose($in);
    fclose($out);
    if (!$ok) {
        @unlink($temp);
        return false;
    }
    $permissions = @fileperms($path);
    if ($permissions !== false) {
        @chmod($temp, $permissions & 0777);
    }
    if (!@rename($temp, $path)) {
        if (!@copy($temp, $path)) {
            @unlink($temp);
            return false;
        }
        @unlink($temp);
    }
    return true;
}

// Keeps at most $limit mixes of ONE mixshow (active episodes + queued uploads) for both residents
// and admins. The oldest ones (by activation date) are deleted completely (main.txt, queue, mp3,
// signature, comments). $keepName (the freshly published episode) is never removed.
function pu_prune_show_mixes($documentRoot, $dataDirectory, $showAuthor, $showTitle, $limit = 5, $keepName = '')
{
    $dir = pu_data_dir($dataDirectory);
    $root = pu_root($documentRoot);
    $author = trim((string)$showAuthor);
    $title = trim((string)$showTitle);
    if ($author === '' || $title === '') {
        return array();
    }
    $show = array('author' => $author, 'title' => $title);
    $authorKey = lr_lower($author);
    $titleKey = lr_lower($title);
    $items = array();
    $seen = array();
    foreach (pu_main_rows($dir) as $row) {
        if ($row['removed'] || !preg_match('/\.mp3$/i', $row['name'])) {
            continue;
        }
        if (!lr_episode_matches_show(array('title' => pu_episode_title($row['name'])), $show)) {
            continue;
        }
        $seen[$row['name']] = true;
        $items[] = array('name' => $row['name'], 'time' => (int)$row['date']);
    }
    foreach (pu_read_queue($dir) as $queued) {
        $queuedAuthor = lr_lower(trim(isset($queued['author']) ? $queued['author'] : ''));
        $queuedTitle = lr_lower(trim(isset($queued['title']) ? $queued['title'] : ''));
        $matches = ($queuedAuthor === $authorKey && $queuedTitle === $titleKey) ||
            lr_episode_matches_show(array('title' => pu_episode_title($queued['name'])), $show);
        if (!$matches || isset($seen[$queued['name']])) {
            continue;
        }
        $seen[$queued['name']] = true;
        $items[] = array('name' => $queued['name'], 'time' => (int)$queued['activate']);
    }
    $removed = array();
    while (count($items) > $limit) {
        $pickIndex = -1;
        $pickTime = null;
        foreach ($items as $index => $item) {
            if ($item['name'] === $keepName) {
                continue;
            }
            if ($pickTime === null || $item['time'] < $pickTime) {
                $pickTime = $item['time'];
                $pickIndex = $index;
            }
        }
        if ($pickIndex < 0) {
            break;
        }
        $victim = $items[$pickIndex];
        pu_delete_episode($root, $dir, $victim['name']);
        $removed[] = $victim['name'];
        array_splice($items, $pickIndex, 1);
    }
    return $removed;
}

// Returns array('data' => bytes, 'mime' => 'image/jpeg') with the show logo from the site repository
// (img/shows/<author>.jpg / .jpeg / .png; OLD/img/shows fallback), else the station logo.
function pu_show_logo_image($documentRoot, $showAuthor)
{
    $author = trim((string)$showAuthor);
    if ($author === '') {
        return false;
    }
    $root = rtrim((string)$documentRoot, '/\\');
    $siteRoot = dirname(dirname(__FILE__));
    $dirs = array();
    if ($root !== '') {
        $dirs[] = $root . '/img/shows/';
        $dirs[] = $root . '/OLD/img/shows/';
    }
    $dirs[] = $siteRoot . '/img/shows/';
    $dirs[] = $siteRoot . '/OLD/img/shows/';
    $extensions = array('jpg', 'jpeg', 'png');
    if (strpos($author, '/') === false && strpos($author, '\\') === false && strpos($author, '..') === false) {
        foreach ($dirs as $dir) {
            foreach ($extensions as $ext) {
                $file = $dir . $author . '.' . $ext;
                if (!is_file($file) || !is_readable($file)) {
                    continue;
                }
                $size = (int)@filesize($file);
                if ($size <= 0 || $size > 2097152) {
                    continue;
                }
                $info = @getimagesize($file);
                if (!$info || !isset($info['mime']) || ($info['mime'] !== 'image/jpeg' && $info['mime'] !== 'image/png')) {
                    continue;
                }
                $data = @file_get_contents($file);
                if (is_string($data) && $data !== '') {
                    return array('data' => $data, 'mime' => $info['mime']);
                }
            }
        }
    }
    // Fallback: station logo stored in the site repository.
    $fallbacks = array($siteRoot . '/assets/img/lugaradio_white.jpg', $siteRoot . '/assets/img/mainlogo_m.png');
    foreach ($fallbacks as $file) {
        if (!is_file($file) || !is_readable($file)) {
            continue;
        }
        $size = (int)@filesize($file);
        if ($size <= 0 || $size > 2097152) {
            continue;
        }
        $info = @getimagesize($file);
        $data = @file_get_contents($file);
        if (is_string($data) && $data !== '' && $info && isset($info['mime'])) {
            return array('data' => $data, 'mime' => $info['mime']);
        }
    }
    return false;
}

// Writes the standard station tags for a mixshow episode:
// Title = show title + number + extra text, Artist = show author, Year = current year,
// Publisher = Lugaradio, URL = www.lradio.in; optional APIC cover (show logo).
function pu_write_episode_tags($path, $showTitle, $showAuthor, $number, $extra, $imageData = '', $imageMime = 'image/jpeg')
{
    return pu_write_id3_tags(
        $path,
        pu_id3_title($showTitle, $number, $extra),
        trim((string)$showAuthor),
        date('Y'),
        'Lugaradio',
        'www.lradio.in',
        $imageData,
        $imageMime
    );
}
