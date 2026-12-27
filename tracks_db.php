<?php
// Standalone tracks-database run: rebuilds data/tracks.txt - the list of music tracks
// available for air on the site (mp3_lradio/main/base/<genre>/*.mp3).
// listeners_sampler.php already refreshes it every 5 minutes, so this file is for manual
// checks (or hosts without cron):
//   php tracks_db.php /path/to/document_root
$webMode = php_sapi_name() !== 'cli';
if ($webMode) {
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
}
ini_set('display_errors', $webMode ? 1 : 0);
error_reporting(E_ALL);
@set_time_limit(120);

// The script may run from a copy (e.g. /new) whose DOCUMENT_ROOT points at the live tree.
$scriptDir = str_replace('\\', '/', dirname(__FILE__));
$docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT']), '/') : '';
$argRoot = ($webMode === false && isset($argv[1])) ? rtrim(str_replace('\\', '/', $argv[1]), '/') : '';

$libraryDir = '';
foreach (array($scriptDir, $argRoot, $docRoot) as $candidate) {
    if ($candidate !== '' && is_file($candidate . '/inc/tracks_db.php')) {
        $libraryDir = $candidate;
        break;
    }
}
if ($libraryDir === '') {
    echo "inc/tracks_db.php was not found next to the script - upload it first\n";
    exit(1);
}
require_once $libraryDir . '/inc/tracks_db.php';

$root = '';
foreach (array($argRoot, $docRoot, $scriptDir) as $candidate) {
    if ($candidate !== '' && is_dir($candidate . '/data') && is_writable($candidate . '/data')) {
        $root = $candidate;
        break;
    }
}
if ($root === '') {
    echo "no writable data directory found (looked in document root and next to the script)\n";
    exit(1);
}

$summary = trdb_write($root, $root . '/data');
if ($summary === false) {
    echo "failed to write data/tracks.txt\n";
    exit(1);
}
echo 'file: ' . $summary['file'] . "\r\n";
$genreParts = array();
foreach ($summary['genres'] as $genre => $count) {
    $genreParts[] = $genre . ' ' . $count;
}
echo 'tracks: ' . $summary['total'] . ($genreParts ? ' (' . implode(', ', $genreParts) . ')' : '') . "\r\n";
echo 'size: ' . $summary['bytes'] . " bytes\r\n";
echo 'done: ' . date('Y-m-d H:i:s', $summary['updated']) . "\r\n";
