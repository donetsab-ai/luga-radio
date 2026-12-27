<?php
// Cleanup helpers for track signatures (waveform PNG images stored next to the audio files).
// Signatures live in <docroot>/mp3_lradio/main/base/<genre>/Waves/<track>.png
// and <docroot>/mp3_lradio/main/podcast/Waves/<episode>.png.
// Compatible with PHP 5.3 (production server runs 5.3.29).

require_once dirname(__FILE__) . '/track_covers.php';

function ts_main_directory($documentRoot)
{
    return rtrim($documentRoot, '/\\') . '/mp3_lradio/main';
}

// Keys of every podcast episode listed in main.txt. With $activeOnly hidden ("removed") rows are skipped.
function ts_podcast_keys($dataDirectory, $activeOnly = false)
{
    $keys = array();
    $path = rtrim($dataDirectory, '/\\') . '/main.txt';
    if (!is_readable($path)) {
        return $keys;
    }
    $lines = @file($path, FILE_IGNORE_NEW_LINES);
    if (!is_array($lines)) {
        return $keys;
    }
    foreach ($lines as $line) {
        $fields = explode('|', $line);
        if (!isset($fields[0])) {
            continue;
        }
        if ($activeOnly && isset($fields[4]) && trim($fields[4]) === 'removed') {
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

function ts_encode_path($relative)
{
    $parts = explode('/', $relative);
    foreach ($parts as $index => $part) {
        $parts[$index] = rawurlencode($part);
    }
    return implode('/', $parts);
}

// Scans every Waves folder and returns PNG files whose track is no longer in the catalogues.
// Result: array('orphans' => list, 'total' => scanned png count, 'folders' => per-folder stats).
function ts_orphans($documentRoot, $dataDirectory)
{
    $mainDir = ts_main_directory($documentRoot);
    $baseKeys = tc_catalog_keys($dataDirectory, true);
    $podcastKeys = ts_podcast_keys($dataDirectory, true);
    $orphans = array();
    $total = 0;
    $folders = array();

    // Music tracks: mp3_lradio/main/base/<genre>/Waves/*.png
    $baseDir = $mainDir . '/base';
    if (is_dir($baseDir)) {
        $genres = @scandir($baseDir);
        if (is_array($genres)) {
            foreach ($genres as $genre) {
                if ($genre === '.' || $genre === '..' || $genre === 'Waves') {
                    continue;
                }
                $genreDir = $baseDir . '/' . $genre;
                if (!is_dir($genreDir) || is_link($genreDir)) {
                    continue;
                }
                $wavesDir = $genreDir . '/Waves';
                if (!is_dir($wavesDir) || is_link($wavesDir)) {
                    continue;
                }
                ts_collect_orphans($wavesDir, 'base/' . $genre . '/Waves', $baseKeys, $orphans, $total, $folders);
            }
        }
    }

    // Podcast episodes: mp3_lradio/main/podcast/Waves/*.png
    $podcastWaves = $mainDir . '/podcast/Waves';
    if (is_dir($podcastWaves) && !is_link($podcastWaves)) {
        ts_collect_orphans($podcastWaves, 'podcast/Waves', $podcastKeys, $orphans, $total, $folders);
    }

    usort($orphans, function ($a, $b) {
        $cmp = strcasecmp($a['folder'], $b['folder']);
        return $cmp !== 0 ? $cmp : strcasecmp($a['name'], $b['name']);
    });

    return array('orphans' => $orphans, 'total' => $total, 'folders' => $folders);
}

function ts_collect_orphans($wavesDir, $relativeFolder, $catalogKeys, &$orphans, &$total, &$folders)
{
    $files = @scandir($wavesDir);
    if (!is_array($files)) {
        return;
    }
    $folderTotal = 0;
    $folderOrphans = 0;
    foreach ($files as $entry) {
        if ($entry === '.' || $entry === '..' || !preg_match('/\.png$/i', $entry)) {
            continue;
        }
        $full = $wavesDir . '/' . $entry;
        if (!is_file($full) || is_link($full)) {
            continue;
        }
        $folderTotal++;
        $total++;
        $key = tc_key(preg_replace('/\.png$/i', '', $entry));
        if ($key !== '' && isset($catalogKeys[$key])) {
            continue;
        }
        $folderOrphans++;
        $relative = $relativeFolder . '/' . $entry;
        $orphans[] = array(
            'file' => $relative,
            'folder' => $relativeFolder,
            'name' => $entry,
            'key' => $key,
            'size' => (int)filesize($full),
            'url' => '/mp3_lradio/main/' . ts_encode_path($relative)
        );
    }
    $folders[] = array('folder' => $relativeFolder, 'total' => $folderTotal, 'orphans' => $folderOrphans);
}

// Scans mp3_lradio/main/base/<genre>/Waves/ once.
// Returns array(genreLower => array(track key => true)).
function ts_signature_index($documentRoot)
{
    $index = array();
    $baseDir = ts_main_directory($documentRoot) . '/base';
    if (!is_dir($baseDir) || !is_readable($baseDir)) {
        return $index;
    }
    $folders = @scandir($baseDir);
    if (!is_array($folders)) {
        return $index;
    }
    foreach ($folders as $folder) {
        if ($folder === '.' || $folder === '..' || $folder === 'Waves') {
            continue;
        }
        $wavesDir = $baseDir . '/' . $folder . '/Waves';
        if (!is_dir($wavesDir) || is_link($wavesDir)) {
            continue;
        }
        $files = @scandir($wavesDir);
        if (!is_array($files)) {
            continue;
        }
        $genreKey = strtolower($folder);
        if (!isset($index[$genreKey])) {
            $index[$genreKey] = array();
        }
        foreach ($files as $file) {
            if (!preg_match('/\.png$/i', $file)) {
                continue;
            }
            $key = tc_key(preg_replace('/\.png$/i', '', $file));
            if ($key !== '') {
                $index[$genreKey][$key] = true;
            }
        }
    }
    return $index;
}

// Checks every track of data/base.txt for its signature PNG.
// Returns array('total' => int, 'missing_total' => int, 'missing' => list, 'names' => name => bool).
function ts_catalog_signature_report($documentRoot, $dataDirectory)
{
    $report = array('total' => 0, 'missing_total' => 0, 'missing' => array(), 'names' => array());
    $index = ts_signature_index($documentRoot);
    $file = rtrim($dataDirectory, '/\\') . '/base.txt';
    if (!is_readable($file)) {
        return $report;
    }
    $lines = @file($file, FILE_IGNORE_NEW_LINES);
    if (!is_array($lines)) {
        return $report;
    }
    foreach ($lines as $line) {
        $fields = array_pad(explode('|', $line), 5, '');
        $name = trim(preg_replace('/^\xEF\xBB\xBF/', '', $fields[0]));
        if ($name === '' || strcasecmp($name, 'Thumbs.db') === 0 || !preg_match('/\.mp3$/i', $name)) {
            continue;
        }
        if (trim($fields[4]) === 'inactive') {
            continue;
        }
        $genre = trim($fields[3]);
        $genreKey = strtolower($genre);
        $key = tc_key($name);
        if ($key === '') {
            continue;
        }
        $present = ($genreKey !== '' && isset($index[$genreKey][$key]));
        if (!$present && $genreKey === '') {
            // No genre in the record: accept a signature from any Waves folder.
            foreach ($index as $keys) {
                if (isset($keys[$key])) {
                    $present = true;
                    break;
                }
            }
        }
        $report['total']++;
        $report['names'][$name] = $present;
        if (!$present) {
            $folder = $genre !== '' ? $genre : 'trance';
            $trackBase = preg_replace('/\.mp3$/i', '', $name);
            $report['missing'][] = array(
                'name' => $name,
                'genre' => $genre,
                'active' => trim($fields[4]) !== 'inactive',
                'expected' => 'base/' . $folder . '/Waves/' . $trackBase . '.png'
            );
            $report['missing_total']++;
        }
    }
    return $report;
}

// Deletes one signature PNG by its path relative to mp3_lradio/main.
// Returns true on success or an error code string.
function ts_delete($documentRoot, $relative)
{
    $relative = trim((string)$relative);
    if ($relative === '' || strpos($relative, '\\') !== false || strpos($relative, "\0") !== false) {
        return 'invalid_file';
    }
    if (preg_match('#(^|/)\.\.(/|$)#', $relative)) {
        return 'invalid_file';
    }
    if (!preg_match('#^(?:base/[^/]+|podcast)/Waves/[^/]+\.png$#i', $relative)) {
        return 'invalid_file';
    }
    $mainDir = ts_main_directory($documentRoot);
    $realMain = realpath($mainDir);
    $real = realpath($mainDir . '/' . $relative);
    if ($realMain === false || $real === false || !is_file($real)) {
        return 'not_found';
    }
    $prefix = rtrim($realMain, '/\\') . DIRECTORY_SEPARATOR;
    if (strpos($real, $prefix) !== 0 || basename(dirname($real)) !== 'Waves') {
        return 'invalid_file';
    }
    if (!@unlink($real)) {
        return 'storage_unavailable';
    }
    return true;
}
