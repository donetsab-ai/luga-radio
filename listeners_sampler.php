<?php
// Records listener counts every 15 seconds into data/listeners_15s.txt (ts|total|192|128)
// and keeps the current track peak plus recognized mixshow peaks in data/.
// Once an hour it also rebuilds data/top40.txt, m3u/5from40.m3u and m3u/new_track.m3u (old 5from40.php / new_track.php).
// Run from cron once a minute (the script takes 4 samples per run):
//   * * * * * php /path/to/site/listeners_sampler.php /path/to/document_root
$webMode = php_sapi_name() !== 'cli';
if ($webMode) {
    // Opened in a browser: take at most one sample (so the page works without cron) and show the status
    header('Content-Type: text/html; charset=utf-8');
}

$interval = 15;
$samplesPerRun = $webMode ? 1 : 4;
$retentionSeconds = 25 * 3600;

$samplerDir = dirname(__FILE__);
$root = $webMode ? $samplerDir : (isset($argv[1]) ? $argv[1] : getenv('LRADIO_DOCUMENT_ROOT'));
$root = $root ? rtrim($root, '/\\') : '';
$parentRoot = '';
if ($webMode && isset($_SERVER['DOCUMENT_ROOT'])) {
    $documentRoot = rtrim($_SERVER['DOCUMENT_ROOT'], '/\\');
    if ($documentRoot !== '' && $documentRoot !== $root) {
        $parentRoot = $documentRoot;
    }
}
if ($root !== '' && $webMode && !is_dir($root . '/data')) {
    @mkdir($root . '/data', 0775);
}
if ($root === '' || !is_dir($root . '/data') || !is_writable($root . '/data')) {
    if ($webMode) {
        define('SAMPLER_ERROR', 'The data/ directory is missing or not writable');
        require $samplerDir . '/listeners_status.php';
        exit;
    }
    fwrite(STDERR, "Data directory is not available\n");
    exit(1);
}
$file = $root . '/data/listeners_15s.txt';
$currentTrackFile = $root . '/data/current_track.txt';
$mixshowPeakFile = $root . '/data/mixshow_peaks.txt';

// Prevents overlapping runs
$lock = fopen($root . '/data/listeners_sampler.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    if ($webMode) {
        require $samplerDir . '/listeners_status.php';
    }
    exit(0);
}

// Scheduled mixshow uploads: publishes queued episodes into data/main.txt when their time comes.
require_once $samplerDir . '/inc/podcast_upload.php';
pu_process_queue($root, $root . '/data');

function sampler_http($url)
{
    $handle = curl_init($url);
    if (!$handle) {
        return null;
    }
    curl_setopt($handle, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($handle, CURLOPT_CONNECTTIMEOUT, 4);
    curl_setopt($handle, CURLOPT_TIMEOUT, 8);
    curl_setopt($handle, CURLOPT_USERAGENT, 'LugaRadioSampler/1.0');
    $body = curl_exec($handle);
    $status = (int)curl_getinfo($handle, CURLINFO_HTTP_CODE);
    if (!defined('PHP_VERSION_ID') || PHP_VERSION_ID < 80500) {
        curl_close($handle);
    }
    return (is_string($body) && $status === 200) ? $body : null;
}

// Public Shoutcast stats (no admin password): listeners per stream and the current track
function sampler_stream_stats($port)
{
    $host = getenv('LRADIO_SHOUTCAST_HOST');
    if (!$host) {
        $host = '91.200.41.23';
    }
    $body = sampler_http('http://' . $host . ':' . (int)$port . '/stats?sid=1&json=1');
    $data = $body === null ? null : json_decode($body, true);
    if (!is_array($data) || !isset($data['currentlisteners'])) {
        return null;
    }
    return array(
        'listeners' => (int)$data['currentlisteners'],
        'song' => isset($data['songtitle']) ? (string)$data['songtitle'] : ''
    );
}

// Returns array(total, 192, 128, song)
function sampler_fetch()
{
    $s192 = sampler_stream_stats(8000);
    $s128 = sampler_stream_stats(8002);
    if ($s192 !== null || $s128 !== null) {
        $a = $s192 ? $s192['listeners'] : 0;
        $b = $s128 ? $s128['listeners'] : 0;
        return array($a + $b, $a, $b, $s192 ? $s192['song'] : ($s128 ? $s128['song'] : ''));
    }
    // Fallback: the legacy chart page
    $body = sampler_http('https://lradio.in/chart/chartadmin_m.php');
    if ($body === null) {
        return null;
    }
    $text = strip_tags($body);
    if (!preg_match('/Total\s*[-:]\s*([0-9]+)/i', $text, $total)) {
        return null;
    }
    $a = preg_match('/192\s*kbps\s*[-:]\s*([0-9]+)/i', $text, $m) ? (int)$m[1] : 0;
    $b = preg_match('/128\s*kbps\s*[-:]\s*([0-9]+)/i', $text, $m) ? (int)$m[1] : 0;
    return array((int)$total[1], $a, $b, '');
}

// "LUGARADIO\\ Artist - Title" -> "Artist - Title"
function sampler_track_name($song)
{
    $parts = preg_split('/\\\\+/', (string)$song);
    $name = trim(end($parts));
    $name = preg_replace('/[\x00-\x1F|]/', ' ', $name);
    return trim(preg_replace('/\s+/', ' ', $name));
}

function sampler_write_peak_record($file, $name, $listeners, $timestamp, $keepHistory)
{
    if (!is_dir(dirname($file)) || !is_writable(dirname($file))) {
        return;
    }
    $handle = fopen($file, 'c+');
    if (!$handle) {
        return;
    }
    if (flock($handle, LOCK_EX)) {
        $content = stream_get_contents($handle);
        $lines = preg_split("/\r\n|\n|\r/", (string)$content);
        $records = array();
        $found = false;
        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }
            $fields = explode('|', $line);
            if (!isset($fields[0]) || trim($fields[0]) !== $name) {
                if ($keepHistory) {
                    $records[] = $line;
                }
                continue;
            }
            if (!$found) {
                $peak = max($listeners, isset($fields[1]) ? (int)$fields[1] : 0);
                $firstSeen = isset($fields[2]) && (int)$fields[2] > 0 ? (int)$fields[2] : $timestamp;
                $records[] = $name . '|' . $peak . '|' . $firstSeen . '|' . $timestamp . '|';
                $found = true;
            }
        }
        if (!$found) {
            $records[] = $name . '|' . $listeners . '|' . $timestamp . '|' . $timestamp . '|';
        }
        if (!$keepHistory) {
            $records = array(end($records));
        }
        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, implode("\n", $records) . "\n");
        flock($handle, LOCK_UN);
    }
    fclose($handle);
}

function sampler_update_track_peak($currentTrackFile, $mixshowPeakFile, $song, $listeners)
{
    $name = sampler_track_name($song);
    if ($name === '') {
        return;
    }
    $now = time();
    sampler_write_peak_record($currentTrackFile, $name, $listeners, $now, false);

    if (preg_match('/\b(?:mix[\s_-]*show|radio[\s_-]*show|radioshow|guest[\s_-]*mix|dj[\s_-]*set|in[\s_-]+the[\s_-]+mix)\b/i', $name)) {
        sampler_write_peak_record($mixshowPeakFile, $name, $listeners, $now, true);
    }
}

function sampler_trim($file, $retentionSeconds)
{
    $lines = file($file, FILE_IGNORE_NEW_LINES);
    if (!is_array($lines) || count($lines) < 6000) {
        return;
    }
    $since = time() - $retentionSeconds;
    $kept = array();
    foreach ($lines as $line) {
        $fields = explode('|', $line);
        if (count($fields) >= 4 && (int)$fields[0] >= $since) {
            $kept[] = $line;
        }
    }
    file_put_contents($file, implode("\n", $kept) . "\n", LOCK_EX);
}

$lastLine = '';
if (is_file($file)) {
    $tail = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $lastLine = $tail ? end($tail) : '';
}
$lastFields = explode('|', $lastLine);
$lastTs = isset($lastFields[0]) ? (int)$lastFields[0] : 0;
$lastSample = null;

// Legacy statistics file (data/peak.txt, written by the old chartme.php): "ts|max|head" row plus
// "ts|count|bitrate" rows every 5 minutes. Same format and 5-minute gate, so the app statistics keep working.
function sampler_legacy_peak($peakFile, $sample)
{
    if ($sample === null || !is_file($peakFile) || !is_writable($peakFile)) {
        return;
    }
    $handle = fopen($peakFile, 'c+');
    if (!$handle) {
        return;
    }
    if (flock($handle, LOCK_EX)) {
        $content = stream_get_contents($handle);
        $lines = preg_split("/\r\n|\n|\r/", (string)$content);
        $head = null;
        $rows = array();
        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }
            $f = explode('|', $line);
            if (isset($f[2]) && trim($f[2]) === 'head') {
                $head = $f;
            } else {
                $rows[] = $line;
            }
        }
        $now = time();
        if ($head !== null && $now >= (int)$head[0] + 300) {
            $max = max((int)$head[1], (int)$sample[0]);
            $rows[] = $now . '|' . (int)$sample[1] . '|192';
            $rows[] = $now . '|' . (int)$sample[2] . '|128';
            $rows[] = $now . '|0|256';
            $rows[] = $now . '|0|64';
            $limit = 287 * 4;
            if (count($rows) > $limit) {
                $rows = array_slice($rows, count($rows) - $limit);
            }
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, $now . '|' . $max . "|head\n" . implode("\n", $rows) . "\n");
        }
        flock($handle, LOCK_UN);
    }
    fclose($handle);
}

$lastAttemptAt = 0;
for ($i = 0; $i < $samplesPerRun; $i++) {
    $wait = 0;
    if ($lastTs > 0) {
        $wait = max($wait, $interval - (time() - $lastTs));
    }
    if ($lastAttemptAt > 0) {
        $wait = max($wait, $interval - (microtime(true) - $lastAttemptAt));
    }
    if ($wait > 0) {
        if ($webMode) {
            break;
        }
        usleep((int)ceil($wait * 1000000));
    }
    $lastAttemptAt = microtime(true);
    $sample = sampler_fetch();
    if ($sample !== null) {
        $lastSample = $sample;
        $lastTs = time();
        file_put_contents($file, $lastTs . '|' . $sample[0] . '|' . $sample[1] . '|' . $sample[2] . "\n", FILE_APPEND | LOCK_EX);
        sampler_update_track_peak($currentTrackFile, $mixshowPeakFile, $sample[3], $sample[0]);
    }
}
sampler_trim($file, $retentionSeconds);

function sampler_cmp_score($a, $b)
{
    return $b['score'] - $a['score'];
}

function sampler_cmp_added($a, $b)
{
    return $b['added'] - $a['added'];
}

function sampler_is_new_track($added, $now)
{
    if ($added <= 0 || $added > $now) {
        return false;
    }

    $expires = new DateTime('@' . $added);
    $dayAdded = (int)$expires->format('j');
    $expires->setDate((int)$expires->format('Y'), (int)$expires->format('n') + 4, 1);
    $expires->setDate((int)$expires->format('Y'), (int)$expires->format('n'),
        min($dayAdded, (int)$expires->format('t')));

    return $now <= $expires->getTimestamp();
}

// Hourly: rebuild the chart and its SAM playlist, then select a new track for playback.
function sampler_m3u_entry($track)
{
    $genre = $track['genre'] === 'house' ? 'House' : ($track['genre'] === 'trance' ? 'Trance' : $track['genre']);
    return '#EXTINF:200,' . $track['name'] . "\n" . 'C:\\SAM\\Music\\' . $genre . '\\' . $track['name'] . "\n";
}

function sampler_hourly_status($file, $status)
{
    file_put_contents($file, time() . '|' . $status, LOCK_EX);
}

function sampler_hourly_playlists($root, $parentRoot)
{
    $stamp = $root . '/data/hourly_playlists.stamp';
    $statusFile = $root . '/data/hourly_playlists.status';
    if (is_file($stamp) && time() - (int)@file_get_contents($stamp) < 3600) {
        return;
    }

    $now = time();
    // Apply the first age penalty when the 90-day NEW bonus expires.
    $agePenaltyPeriod = 90 * 86400;
    $newTrackCutoff = $now - $agePenaltyPeriod;
    $baseFiles = array($root . '/data/base.txt', $root . '/OLD/data/base.txt');
    if ($parentRoot !== '') {
        $baseFiles[] = $parentRoot . '/data/base.txt';
    }
    $tracks = array();
    $catalogRows = 0;
    foreach ($baseFiles as $baseFile) {
        $lines = is_readable($baseFile) ? file($baseFile, FILE_IGNORE_NEW_LINES) : false;
        if (!is_array($lines)) {
            continue;
        }
        $candidateTracks = array();
        foreach ($lines as $line) {
            $f = explode('|', trim($line));
            if (count($f) < 4 || $f[0] === '' || $f[0] === 'Thumbs.db') {
                continue;
            }
            // Tracks whose mp3 disappeared from the server are flagged inactive and skipped.
            if (isset($f[4]) && trim($f[4]) === 'inactive') {
                continue;
            }
            $added = (int)$f[2];
            $agePenalty = 2 * (int)floor(max(0, $now - $added) / $agePenaltyPeriod);
            $score = (int)$f[1] - 3 - $agePenalty;
            if ($added > 0 && $added > $newTrackCutoff && $added <= $now) {
                $score += 3;
            }
            $candidateTracks[] = array('name' => $f[0], 'score' => max(0, $score), 'added' => $added, 'genre' => strtolower($f[3]));
        }
        $catalogRows = max($catalogRows, count($candidateTracks));
        if (count($candidateTracks) >= 3) {
            $tracks = $candidateTracks;
            break;
        }
    }
    if (count($tracks) < 3) {
        sampler_hourly_status($statusFile, $catalogRows ? 'catalog_has_fewer_than_3_tracks' : 'catalog_unavailable');
        return;
    }

    $playlistDirs = array($root . '/m3u', $root . '/OLD/m3u');
    if ($parentRoot !== '') {
        $playlistDirs[] = $parentRoot . '/m3u';
    }
    $playlistDir = '';
    foreach ($playlistDirs as $candidateDir) {
        if (is_dir($candidateDir) && is_writable($candidateDir)) {
            $playlistDir = $candidateDir;
            break;
        }
    }
    if ($playlistDir === '') {
        foreach ($playlistDirs as $candidateDir) {
            if (!is_dir($candidateDir)) {
                @mkdir($candidateDir, 0775, true);
            }
            if (is_dir($candidateDir) && is_writable($candidateDir)) {
                $playlistDir = $candidateDir;
                break;
            }
        }
    }
    if ($playlistDir === '') {
        sampler_hourly_status($statusFile, 'playlist_directory_unavailable');
        return;
    }

    $ranked = $tracks;
    usort($ranked, 'sampler_cmp_score');
    $top40 = array_slice($ranked, 0, 40);
    $topLines = '';
    foreach ($top40 as $track) {
        $topLines .= $track['score'] . '|' . $track['name'] . '|' . $track['added'] . '|' . $track['genre'] . "|\n";
    }
    $top40Written = file_put_contents($root . '/data/top40.txt', $topLines, LOCK_EX);

    $picked = (array)array_rand($top40, min(3, count($top40)));
    shuffle($picked);
    $jingle = mt_rand(1, 2);
    $list = "#EXTM3U\n#EXTINF:200,sttop3_" . $jingle . ".mp3\nC:\\SAM\\Music\\Sound FX\\Top\\sttop3_" . $jingle . ".mp3\n";
    foreach ($picked as $index) {
        $list .= sampler_m3u_entry($top40[$index]);
    }
    $list .= "#EXTINF:200,intop3.mp3\nC:\\SAM\\Music\\Sound FX\\Top\\intop3.mp3\n";
    $topPlaylistWritten = file_put_contents($playlistDir . '/5from40.m3u', $list, LOCK_EX);

    $fresh = array();
    foreach ($tracks as $track) {
        if (($track['genre'] === 'house' || $track['genre'] === 'trance') &&
                sampler_is_new_track($track['added'], $now)) {
            $fresh[] = $track;
        }
    }
    usort($fresh, 'sampler_cmp_added');
    $fresh = array_slice($fresh, 0, 40);
    $newTrackList = "#EXTM3U\n";
    if ($fresh) {
        $newTrackList .= sampler_m3u_entry($fresh[array_rand($fresh)]);
    }
    $newTrackWritten = file_put_contents($playlistDir . '/new_track.m3u', $newTrackList, LOCK_EX);
    if ($top40Written === false || $topPlaylistWritten === false || $newTrackWritten === false) {
        sampler_hourly_status($statusFile, 'write_failed');
        return;
    }
    file_put_contents($stamp, (string)$now, LOCK_EX);
    sampler_hourly_status($statusFile, 'updated');
}

// Listener geography: refreshed inside this run, at most once every 5 minutes,
// so no separate cron entry is needed while the sampler is running.
$geoLibraryDir = is_file($samplerDir . '/inc/geo.php') ? $samplerDir : $root;
if (is_file($geoLibraryDir . '/inc/geo.php')) {
    require_once $geoLibraryDir . '/inc/geo.php';
    if (function_exists('geo_sampler_maybe_collect')) {
        geo_sampler_maybe_collect($root . '/data/', 300);
    }
}

// Signature database (data/signatures.txt): the waveform signatures available on the site
// plus catalogue tracks/episodes that have none. Refreshed at most once every 5 minutes,
// so the broadcasting PC can compare its files against a single small text file.
$signatureLibraryDir = is_file($samplerDir . '/inc/track_signatures.php') ? $samplerDir : $root;
if (is_file($signatureLibraryDir . '/inc/track_signatures.php')) {
    require_once $signatureLibraryDir . '/inc/track_signatures.php';
    if (function_exists('ts_database_maybe_refresh')) {
        ts_database_maybe_refresh($root, $root . '/data', 300);
    }
}

// Tracks database (data/tracks.txt): every music track available for air, so the broadcasting
// PC does not list the server folders but compares its local folders against this file.
$tracksLibraryDir = is_file($samplerDir . '/inc/tracks_db.php') ? $samplerDir : $root;
if (is_file($tracksLibraryDir . '/inc/tracks_db.php')) {
    require_once $tracksLibraryDir . '/inc/tracks_db.php';
    if (function_exists('trdb_maybe_refresh')) {
        trdb_maybe_refresh($root, $root . '/data', 300);
    }
}

sampler_hourly_playlists($root, $parentRoot);
sampler_legacy_peak($root . '/data/peak.txt', $lastSample);
if ($webMode) {
    flock($lock, LOCK_UN);
    require $samplerDir . '/listeners_status.php';
}
