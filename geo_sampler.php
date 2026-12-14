<?php
// Standalone listener-geography run. listeners_sampler.php already performs the same
// collection every 5 minutes, so this file is only for manual checks (or hosts without cron):
//   php geo_sampler.php /path/to/document_root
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
    if ($candidate !== '' && is_file($candidate . '/inc/geo.php')) {
        $libraryDir = $candidate;
        break;
    }
}
if ($libraryDir === '') {
    echo "inc/geo.php was not found next to the script - upload it first\n";
    exit;
}
require_once $libraryDir . '/inc/geo.php';

$root = '';
foreach (array($docRoot, $argRoot, $scriptDir) as $candidate) {
    if ($candidate !== '' && is_dir($candidate . '/data') && is_writable($candidate . '/data')) {
        $root = $candidate;
        break;
    }
}
if ($root === '') {
    echo "no writable data directory found (looked in document root and next to the script)\n";
    exit;
}

$summary = geo_collect($root . '/data/');

if ($webMode) {
    echo 'streams answered: ' . $summary['answered'] . "/2\r\n";
    echo 'source: ' . ($summary['via'] === 'proxy' ? 'tls proxy 8443' : ($summary['via'] === 'direct' ? 'plain stream ports' : '-')) . "\r\n";
    foreach ($summary['errors'] as $line) {
        echo 'error: ' . $line . "\r\n";
    }
    if (!empty($summary['skipped'])) {
        echo 'skipped: ' . $summary['skipped'] . "\r\n";
    } else {
        echo 'listeners: ' . $summary['listeners'] . ', located: ' . $summary['located'] .
            ', queued: ' . $summary['queued'] . "\r\n";
    }
    echo 'password source: ' . (getenv('LRADIO_SHOUTCAST_PASSWORD') ? 'env'
        : (is_file($root . '/data/shoutcast_admin.txt') ? 'file' : 'default')) . "\r\n";
    echo 'PHP: ' . phpversion() . ', cURL: ' . (function_exists('curl_init') ? 'yes' : 'no') . "\r\n";
    echo 'done: ' . date('Y-m-d H:i:s') . "\r\n";
}
