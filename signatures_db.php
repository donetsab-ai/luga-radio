<?php
// Standalone signature-database run: rebuilds data/signatures.txt - the list of waveform
// signatures (PNG) available on the site plus the catalogue tracks/episodes that have none.
// listeners_sampler.php already refreshes it every 5 minutes, so this file is for manual
// checks (or hosts without cron):
//   php signatures_db.php /path/to/document_root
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
    if ($candidate !== '' && is_file($candidate . '/inc/track_signatures.php')) {
        $libraryDir = $candidate;
        break;
    }
}
if ($libraryDir === '') {
    echo "inc/track_signatures.php was not found next to the script - upload it first\n";
    exit(1);
}
require_once $libraryDir . '/inc/track_signatures.php';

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

$summary = ts_write_database($root, $root . '/data');
if ($summary === false) {
    echo "failed to write data/signatures.txt\n";
    exit(1);
}
echo 'file: ' . $summary['file'] . "\r\n";
echo 'signatures ok: ' . $summary['ok'] . ' (base ' . $summary['ok_base'] . ', podcast ' . $summary['ok_podcast'] . ")\r\n";
echo 'missing: ' . $summary['missing'] . ' (base ' . $summary['missing_base'] . ', podcast ' . $summary['missing_podcast'] . ")\r\n";
echo 'size: ' . $summary['bytes'] . " bytes\r\n";
echo 'done: ' . date('Y-m-d H:i:s', $summary['updated']) . "\r\n";
