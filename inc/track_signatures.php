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

// --- Signature database: data/signatures.txt ------------------------------------------------
// Public text base of the waveform signatures (PNG) available on the site, so the broadcasting
// PC can check in one request which signatures exist and which are missing.
// Refreshed by listeners_sampler.php (at most once every 5 minutes) and on demand by
// signatures_db.php.
//
// File format (UTF-8, LF): "# ..." comments, then rows
//   status|kind|genre|name|size|mtime|path
//   status = ok (PNG exists) | missing (catalogue track/episode has no PNG)
//   kind   = base (music track: base/<genre>/Waves) | podcast (mixshow: podcast/Waves)
//   genre  = genre folder for base, empty for podcast
//   name   = track/episode title without .mp3 (compare case-insensitively)
//   size   = PNG size in bytes, mtime = unix time (0 for missing)
//   path   = path relative to the document root, empty for missing

function ts_database_path($dataDirectory)
{
    return rtrim($dataDirectory, '/\\') . '/signatures.txt';
}

function ts_database_stamp_path($dataDirectory)
{
    return rtrim($dataDirectory, '/\\') . '/signatures_db.stamp';
}

// One database field: no pipes, no line breaks, collapsed spaces.
function ts_database_clean($value)
{
    $value = str_replace(array('|', "\r", "\n"), ' ', (string)$value);
    return trim(preg_replace('/\s+/', ' ', $value));
}

function ts_database_sort_by_name($a, $b)
{
    return strcasecmp($a['name'], $b['name']);
}

function ts_database_sort_by_genre($a, $b)
{
    $cmp = strcasecmp($a['genre'], $b['genre']);
    return $cmp !== 0 ? $cmp : strcasecmp($a['name'], $b['name']);
}

// Scans every Waves folder for available signature PNGs.
// Returns array('available' => array(kind => key => true), 'base' => rows, 'podcast' => rows).
function ts_database_scan($documentRoot)
{
    $mainDir = ts_main_directory($documentRoot);
    $available = array('base' => array(), 'podcast' => array());
    $baseRows = array();
    $podcastRows = array();

    // Music tracks: mp3_lradio/main/base/<genre>/Waves/*.png
    $baseDir = $mainDir . '/base';
    if (is_dir($baseDir)) {
        $folders = @scandir($baseDir);
        if (is_array($folders)) {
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
                foreach ($files as $file) {
                    if (!preg_match('/\.png$/i', $file)) {
                        continue;
                    }
                    $full = $wavesDir . '/' . $file;
                    if (!is_file($full)) {
                        continue;
                    }
                    $title = ts_database_clean(preg_replace('/\.png$/i', '', $file));
                    $key = tc_key($title);
                    if ($title === '' || $key === '') {
                        continue;
                    }
                    $available['base'][$key] = true;
                    $baseRows[] = array(
                        'genre' => strtolower($folder),
                        'name' => $title,
                        'size' => (int)filesize($full),
                        'mtime' => (int)filemtime($full),
                        'path' => 'mp3_lradio/main/base/' . $folder . '/Waves/' . $file
                    );
                }
            }
        }
    }

    // Mixshow episodes: mp3_lradio/main/podcast/Waves/*.png
    $podcastWaves = $mainDir . '/podcast/Waves';
    if (is_dir($podcastWaves) && !is_link($podcastWaves)) {
        $files = @scandir($podcastWaves);
        if (is_array($files)) {
            foreach ($files as $file) {
                if (!preg_match('/\.png$/i', $file)) {
                    continue;
                }
                $full = $podcastWaves . '/' . $file;
                if (!is_file($full)) {
                    continue;
                }
                $title = ts_database_clean(preg_replace('/\.png$/i', '', $file));
                $key = tc_key($title);
                if ($title === '' || $key === '') {
                    continue;
                }
                $available['podcast'][$key] = true;
                $podcastRows[] = array(
                    'name' => $title,
                    'size' => (int)filesize($full),
                    'mtime' => (int)filemtime($full),
                    'path' => 'mp3_lradio/main/podcast/Waves/' . $file
                );
            }
        }
    }
    return array('available' => $available, 'base' => $baseRows, 'podcast' => $podcastRows);
}

// Builds the database rows: available signatures first, then catalogue tracks/episodes
// that have no signature. Returns array('rows' => list of database lines, 'counts' => totals).
function ts_database_rows($documentRoot, $dataDirectory)
{
    $counts = array('ok_base' => 0, 'ok_podcast' => 0, 'missing_base' => 0, 'missing_podcast' => 0);
    $scan = ts_database_scan($documentRoot);
    $available = $scan['available'];
    $baseRows = $scan['base'];
    $podcastRows = $scan['podcast'];

    // Catalogue tracks without a signature (data/base.txt, "inactive" rows skipped).
    $missingBase = array();
    $baseFile = rtrim($dataDirectory, '/\\') . '/base.txt';
    $lines = is_readable($baseFile) ? @file($baseFile, FILE_IGNORE_NEW_LINES) : false;
    if (is_array($lines)) {
        foreach ($lines as $line) {
            $fields = array_pad(explode('|', $line), 5, '');
            $name = trim(preg_replace('/^\xEF\xBB\xBF/', '', $fields[0]));
            if ($name === '' || strcasecmp($name, 'Thumbs.db') === 0 || !preg_match('/\.mp3$/i', $name)) {
                continue;
            }
            if (trim($fields[4]) === 'inactive') {
                continue;
            }
            $key = tc_key($name);
            if ($key === '' || isset($available['base'][$key])) {
                continue;
            }
            $missingBase[] = array(
                'genre' => ts_database_clean($fields[3]),
                'name' => ts_database_clean(preg_replace('/\.mp3$/i', '', $name))
            );
        }
    }

    // Mixshow episodes without a signature (data/main.txt, "removed" rows skipped).
    $missingPodcast = array();
    $mainFile = rtrim($dataDirectory, '/\\') . '/main.txt';
    $lines = is_readable($mainFile) ? @file($mainFile, FILE_IGNORE_NEW_LINES) : false;
    if (is_array($lines)) {
        foreach ($lines as $line) {
            $fields = array_pad(explode('|', $line), 5, '');
            $name = trim(preg_replace('/^\xEF\xBB\xBF/', '', $fields[0]));
            if ($name === '' || !preg_match('/\.mp3$/i', $name)) {
                continue;
            }
            if (trim($fields[4]) === 'removed') {
                continue;
            }
            $key = tc_key($name);
            if ($key === '' || isset($available['podcast'][$key])) {
                continue;
            }
            $missingPodcast[] = array('name' => ts_database_clean(preg_replace('/\.mp3$/i', '', $name)));
        }
    }

    usort($baseRows, 'ts_database_sort_by_genre');
    usort($missingBase, 'ts_database_sort_by_genre');
    usort($podcastRows, 'ts_database_sort_by_name');
    usort($missingPodcast, 'ts_database_sort_by_name');

    $rows = array();
    foreach ($baseRows as $row) {
        $rows[] = 'ok|base|' . $row['genre'] . '|' . $row['name'] . '|' . $row['size'] . '|' . $row['mtime'] . '|' . $row['path'];
        $counts['ok_base']++;
    }
    foreach ($podcastRows as $row) {
        $rows[] = 'ok|podcast||' . $row['name'] . '|' . $row['size'] . '|' . $row['mtime'] . '|' . $row['path'];
        $counts['ok_podcast']++;
    }
    foreach ($missingBase as $row) {
        $rows[] = 'missing|base|' . $row['genre'] . '|' . $row['name'] . '|0|0|';
        $counts['missing_base']++;
    }
    foreach ($missingPodcast as $row) {
        $rows[] = 'missing|podcast||' . $row['name'] . '|0|0|';
        $counts['missing_podcast']++;
    }
    return array('rows' => $rows, 'counts' => $counts);
}

// Writes data/signatures.txt (temp file + rename, so readers never see a half-written base).
// Returns a summary array or false when the data directory is not writable.
function ts_write_database($documentRoot, $dataDirectory)
{
    $dir = rtrim($dataDirectory, '/\\');
    if ($dir === '' || !is_dir($dir) || !is_writable($dir)) {
        return false;
    }
    $collected = ts_database_rows($documentRoot, $dataDirectory);
    $counts = $collected['counts'];
    $now = time();
    $lines = array();
    $lines[] = '# LUGA RADIO - signature database (waveform PNG)';
    $lines[] = '# generated: ' . date('Y-m-d H:i:s', $now) . ' (unix ' . $now . ')';
    $lines[] = '# totals: ok=' . ($counts['ok_base'] + $counts['ok_podcast']) .
        ' (base ' . $counts['ok_base'] . ', podcast ' . $counts['ok_podcast'] . '), missing=' .
        ($counts['missing_base'] + $counts['missing_podcast']) . ' (base ' . $counts['missing_base'] .
        ', podcast ' . $counts['missing_podcast'] . ')';
    $lines[] = '# fields: status|kind|genre|name|size|mtime|path';
    $lines[] = '#   status=ok: signature file exists; status=missing: catalogue track/episode has no signature';
    $lines[] = '#   kind=base: music track (mp3_lradio/main/base/<genre>/Waves); kind=podcast: mixshow (mp3_lradio/main/podcast/Waves)';
    $lines[] = '#   name: track/episode title without extension, compare case-insensitively';
    $lines[] = '#   path: file path relative to the site root, empty for missing rows';
    foreach ($collected['rows'] as $row) {
        $lines[] = $row;
    }
    $text = implode("\n", $lines) . "\n";
    $target = ts_database_path($dir);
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
        'ok' => $counts['ok_base'] + $counts['ok_podcast'],
        'missing' => $counts['missing_base'] + $counts['missing_podcast'],
        'ok_base' => $counts['ok_base'],
        'ok_podcast' => $counts['ok_podcast'],
        'missing_base' => $counts['missing_base'],
        'missing_podcast' => $counts['missing_podcast'],
        'bytes' => strlen($text),
        'updated' => $now
    );
}

// Refreshes data/signatures.txt at most once per $intervalSeconds (used by the sampler cron).
// Returns the ts_write_database() summary, null when the current base is still fresh,
// or false when the file could not be written.
function ts_database_maybe_refresh($documentRoot, $dataDirectory, $intervalSeconds = 300)
{
    $stamp = ts_database_stamp_path($dataDirectory);
    $now = time();
    if (is_file($stamp) && $now - (int)@file_get_contents($stamp) < (int)$intervalSeconds) {
        return null;
    }
    $result = ts_write_database($documentRoot, $dataDirectory);
    if ($result === false) {
        return false;
    }
    @file_put_contents($stamp, (string)$now, LOCK_EX);
    return $result;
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
