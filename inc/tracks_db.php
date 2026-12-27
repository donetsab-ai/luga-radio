<?php
// Tracks database: data/tracks.txt - every music track available for air on the site
// (mp3_lradio/main/base/<genre>/*.mp3). Refreshed by listeners_sampler.php (at most once per
// 5 minutes) and on demand by tracks_db.php, so the broadcasting PC compares its local
// folders against one small text file instead of listing the server folders.
// Compatible with PHP 5.3.
//
// File format (UTF-8, LF): "# ..." comments, then rows
//   genre|name|size|mtime|path
//   genre = folder under mp3_lradio/main/base (chill, house, trance, re)
//   name  = file name with .mp3 (compare case-insensitively)
//   size  = file size in bytes, mtime = unix time of the file
//   path  = path relative to the document root

function trdb_path($dataDirectory)
{
    return rtrim($dataDirectory, '/\\') . '/tracks.txt';
}

function trdb_stamp_path($dataDirectory)
{
    return rtrim($dataDirectory, '/\\') . '/tracks_db.stamp';
}

// One database field: no pipes, no line breaks, collapsed spaces.
function trdb_clean($value)
{
    $value = str_replace(array('|', "\r", "\n"), ' ', (string)$value);
    return trim(preg_replace('/\s+/', ' ', $value));
}

function trdb_sort_by_name($a, $b)
{
    return strcasecmp($a['name'], $b['name']);
}

function trdb_sort_by_genre($a, $b)
{
    $cmp = strcasecmp($a['genre'], $b['genre']);
    return $cmp !== 0 ? $cmp : strcasecmp($a['name'], $b['name']);
}

// Scans mp3_lradio/main/base/<genre>/ for *.mp3 (the Waves folders and other files are skipped).
// Returns array('rows' => lines without genre sorting, 'genres' => array(genre => count), 'total' => n).
function trdb_rows($documentRoot)
{
    $baseDir = rtrim($documentRoot, '/\\') . '/mp3_lradio/main/base';
    $rows = array();
    $genres = array();
    $total = 0;
    if (!is_dir($baseDir) || !is_readable($baseDir)) {
        return array('rows' => $rows, 'genres' => $genres, 'total' => 0);
    }
    $folders = @scandir($baseDir);
    if (!is_array($folders)) {
        return array('rows' => $rows, 'genres' => $genres, 'total' => 0);
    }
    foreach ($folders as $folder) {
        if ($folder === '.' || $folder === '..') {
            continue;
        }
        $genreDir = $baseDir . '/' . $folder;
        if (!is_dir($genreDir) || is_link($genreDir)) {
            continue;
        }
        $files = @scandir($genreDir);
        if (!is_array($files)) {
            continue;
        }
        $genre = strtolower($folder);
        $genreRows = array();
        foreach ($files as $file) {
            if (!preg_match('/\.mp3$/i', $file)) {
                continue;
            }
            $full = $genreDir . '/' . $file;
            if (!is_file($full)) {
                continue;
            }
            $genreRows[] = array(
                'genre' => $genre,
                'name' => $file,
                'size' => (int)filesize($full),
                'mtime' => (int)filemtime($full),
                'path' => 'mp3_lradio/main/base/' . $folder . '/' . $file
            );
        }
        usort($genreRows, 'trdb_sort_by_name');
        foreach ($genreRows as $row) {
            $rows[] = $row;
            $total++;
        }
        if (count($genreRows) > 0) {
            $genres[$genre] = count($genreRows);
        }
    }
    usort($rows, 'trdb_sort_by_genre');
    ksort($genres);
    return array('rows' => $rows, 'genres' => $genres, 'total' => $total);
}

// Writes data/tracks.txt (temp file + rename, so readers never see a half-written base).
// Returns a summary array or false when the data directory is not writable.
function trdb_write($documentRoot, $dataDirectory)
{
    $dir = rtrim($dataDirectory, '/\\');
    if ($dir === '' || !is_dir($dir) || !is_writable($dir)) {
        return false;
    }
    $collected = trdb_rows($documentRoot);
    $now = time();
    $genreParts = array();
    foreach ($collected['genres'] as $genre => $count) {
        $genreParts[] = $genre . ' ' . $count;
    }
    $lines = array();
    $lines[] = '# LUGA RADIO - tracks database (music available for air)';
    $lines[] = '# generated: ' . date('Y-m-d H:i:s', $now) . ' (unix ' . $now . ')';
    $lines[] = '# totals: ' . $collected['total'] . ($genreParts ? ' (' . implode(', ', $genreParts) . ')' : '');
    $lines[] = '# fields: genre|name|size|mtime|path';
    $lines[] = '#   genre: folder under mp3_lradio/main/base; name: file name with .mp3 (case-insensitive)';
    $lines[] = '#   path: file path relative to the site root';
    foreach ($collected['rows'] as $row) {
        $lines[] = $row['genre'] . '|' . trdb_clean($row['name']) . '|' . $row['size'] . '|' . $row['mtime'] .
            '|' . trdb_clean($row['path']);
    }
    $text = implode("\n", $lines) . "\n";
    $target = trdb_path($dir);
    $temp = $target . '.tmp_' . md5(uniqid('', true));
    if (@file_put_contents($temp, $text) === false) {
        return false;
    }
    if (!@rename($temp, $target)) {
        @unlink($temp);
        return false;
    }
    return array(
        'file' => $target,
        'total' => $collected['total'],
        'genres' => $collected['genres'],
        'bytes' => strlen($text),
        'updated' => $now
    );
}

// Refreshes data/tracks.txt at most once per $intervalSeconds (used by the sampler cron).
// Returns the trdb_write() summary, null when the current base is still fresh,
// or false when the file could not be written.
function trdb_maybe_refresh($documentRoot, $dataDirectory, $intervalSeconds = 300)
{
    $stamp = trdb_stamp_path($dataDirectory);
    $now = time();
    if (is_file($stamp) && $now - (int)@file_get_contents($stamp) < (int)$intervalSeconds) {
        return null;
    }
    $result = trdb_write($documentRoot, $dataDirectory);
    if ($result === false) {
        return false;
    }
    @file_put_contents($stamp, (string)$now, LOCK_EX);
    return $result;
}
