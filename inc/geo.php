<?php
// Aggregated listener geography. Raw IPs never leave the server: they are resolved to
// country/city through ip-api.com, cached, and only totals are published.
// Files (all in <data>/):
//   geo_cache.txt   ip^countryCode^country^city^timestamp   (30 days, "" code = unknown)
//   geo_pending.txt one IP per line waiting for a lookup
//   geo_current.txt ts^countryCode^country^city             (latest snapshot)
//   geo_hours.txt   hour^countryCode^country^samples        (24 h aggregate, 7 days kept)
// Compatible with PHP 5.3 (no closures, no short array syntax).
require_once dirname(__FILE__) . '/seo.php';

if (!defined('GEO_CACHE_TTL')) {
    define('GEO_CACHE_TTL', 2592000);
}
if (!defined('GEO_HOURS_TTL')) {
    define('GEO_HOURS_TTL', 604800);
}
if (!defined('GEO_MAX_PENDING')) {
    define('GEO_MAX_PENDING', 400);
}
if (!defined('GEO_BATCH')) {
    define('GEO_BATCH', 100);
}

function geo_data_root()
{
    $dirs = lr_data_dirs();
    foreach ($dirs as $dir) {
        if (is_file($dir . 'playlists/tokens.txt')) {
            return $dir;
        }
    }
    foreach ($dirs as $dir) {
        if (is_dir($dir)) {
            return $dir;
        }
    }
    return '';
}

function geo_file($root, $name)
{
    return $root . $name;
}

// Public IPv4/IPv6 only - private ranges carry no useful location.
function geo_is_public_ip($ip)
{
    if (!filter_var($ip, FILTER_VALIDATE_IP)) {
        return false;
    }
    $flags = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;
    return filter_var($ip, FILTER_VALIDATE_IP, $flags) !== false;
}

function geo_read_lines($path)
{
    if (!is_file($path)) {
        return array();
    }
    $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    return is_array($lines) ? $lines : array();
}

function geo_write_lines($path, $lines)
{
    return @file_put_contents($path, implode("\n", $lines) . (count($lines) ? "\n" : ''), LOCK_EX) !== false;
}

// cache: ip => array(cc, country, city, ts)
function geo_cache_read($root)
{
    $cache = array();
    foreach (geo_read_lines(geo_file($root, 'geo_cache.txt')) as $line) {
        $parts = explode('^', $line);
        if (count($parts) < 5 || !filter_var($parts[0], FILTER_VALIDATE_IP)) {
            continue;
        }
        $cache[$parts[0]] = array('cc' => $parts[1], 'country' => $parts[2], 'city' => $parts[3], 'ts' => (int) $parts[4]);
    }
    return $cache;
}

function geo_cache_write($root, $cache)
{
    $lines = array();
    foreach ($cache as $ip => $row) {
        $lines[] = $ip . '^' . $row['cc'] . '^' . $row['country'] . '^' . $row['city'] . '^' . (int) $row['ts'];
    }
    return geo_write_lines(geo_file($root, 'geo_cache.txt'), $lines);
}

function geo_cache_row($cache, $ip)
{
    if (!isset($cache[$ip])) {
        return null;
    }
    $row = $cache[$ip];
    return $row['ts'] < time() - GEO_CACHE_TTL ? null : $row;
}

function geo_clean_text($value, $max)
{
    $value = lr_utf8((string) $value);
    $value = preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value);
    $value = str_replace(array('^', '|'), ' ', $value);
    $value = trim(preg_replace('/\s+/', ' ', $value));
    return lr_length($value) > $max ? lr_substr($value, $max) : $value;
}

// Resolves a batch of addresses through ip-api.com (100 per request, HTTP only).
// Returns ip => array(cc, country, city); an empty country code means "unknown".
function geo_lookup($ips)
{
    $result = array();
    $payload = array();
    foreach (array_slice($ips, 0, GEO_BATCH) as $ip) {
        $payload[] = $ip;
    }
    if (!count($payload)) {
        return $result;
    }
    $body = json_encode($payload);
    $url = 'http://ip-api.com/batch?fields=status,country,countryCode,city,query';
    $response = false;
    if (function_exists('curl_init')) {
        $handle = curl_init($url);
        if ($handle) {
            curl_setopt($handle, CURLOPT_POST, true);
            curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
            curl_setopt($handle, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($handle, CURLOPT_CONNECTTIMEOUT, 5);
            curl_setopt($handle, CURLOPT_TIMEOUT, 12);
            curl_setopt($handle, CURLOPT_HTTPHEADER, array('Content-Type: application/json'));
            $response = curl_exec($handle);
            curl_close($handle);
        }
    }
    if ($response === false && ini_get('allow_url_fopen')) {
        $context = stream_context_create(array(
            'http' => array(
                'method' => 'POST',
                'timeout' => 12,
                'header' => "Content-Type: application/json\r\n",
                'content' => $body
            )
        ));
        $response = @file_get_contents($url, false, $context);
    }
    if (!is_string($response) || $response === '') {
        return $result;
    }
    $decoded = json_decode($response, true);
    if (!is_array($decoded)) {
        return $result;
    }
    foreach ($decoded as $entry) {
        if (!is_array($entry) || !isset($entry['query']) || !filter_var($entry['query'], FILTER_VALIDATE_IP)) {
            continue;
        }
        $ok = isset($entry['status']) && $entry['status'] === 'success';
        $result[$entry['query']] = array(
            'cc' => $ok && isset($entry['countryCode']) ? geo_clean_text(strtoupper($entry['countryCode']), 2) : '',
            'country' => $ok && isset($entry['country']) ? geo_clean_text($entry['country'], 60) : '',
            'city' => $ok && isset($entry['city']) ? geo_clean_text($entry['city'], 60) : ''
        );
    }
    return $result;
}

// Publishes one snapshot: known addresses become current rows and hourly samples.
// $rows: ip => array(cc, country, city).
function geo_store_snapshot($root, $rows)
{
    $now = time();
    $hour = $now - ($now % 3600);
    $current = array();
    $hours = array();
    foreach ($rows as $ip => $row) {
        $cc = $row['cc'];
        $country = $row['country'];
        $current[] = $now . '^' . $cc . '^' . $country . '^' . $row['city'];
        $key = $hour . '^' . $cc . '^' . $country;
        $hours[$key] = isset($hours[$key]) ? $hours[$key] + 1 : 1;
    }
    geo_write_lines(geo_file($root, 'geo_current.txt'), $current);

    // Merge the hourly bucket with what is already stored for this hour.
    $buckets = array();
    foreach (geo_read_lines(geo_file($root, 'geo_hours.txt')) as $line) {
        $parts = explode('^', $line);
        if (count($parts) < 4 || (int) $parts[0] < $now - GEO_HOURS_TTL) {
            continue;
        }
        $buckets[$parts[0] . '^' . $parts[1] . '^' . $parts[2]] = (int) $parts[3];
    }
    foreach ($hours as $key => $count) {
        $buckets[$key] = isset($buckets[$key]) ? $buckets[$key] + $count : $count;
    }
    $lines = array();
    foreach ($buckets as $key => $count) {
        $lines[] = $key . '^' . $count;
    }
    geo_write_lines(geo_file($root, 'geo_hours.txt'), array_slice($lines, -4000));
}

// Aggregated view for the API and the admin panel.
function geo_snapshot($root)
{
    $countries = array();
    $unknown = 0;
    $currentTotal = 0;
    $now = time();
    $rows = geo_read_lines(geo_file($root, 'geo_current.txt'));
    foreach ($rows as $line) {
        $parts = explode('^', $line);
        if (count($parts) < 4) {
            continue;
        }
        if ($parts[1] === '') {
            $unknown++;
            continue;
        }
        if (!isset($countries[$parts[1]])) {
            $countries[$parts[1]] = array('cc' => $parts[1], 'country' => $parts[2], 'current' => 0, 'today' => 0);
        }
        $countries[$parts[1]]['current']++;
        $currentTotal++;
    }
    $samples = 0;
    foreach (geo_read_lines(geo_file($root, 'geo_hours.txt')) as $line) {
        $parts = explode('^', $line);
        if (count($parts) < 4 || (int) $parts[0] < $now - 86400) {
            continue;
        }
        $cc = $parts[1];
        $count = (int) $parts[3];
        if ($cc === '') {
            continue;
        }
        $samples += $count;
        if (!isset($countries[$cc])) {
            $countries[$cc] = array('cc' => $cc, 'country' => $parts[2], 'current' => 0, 'today' => 0);
        }
        $countries[$cc]['today'] += $count;
    }
    $list = array_values($countries);
    usort($list, array('GeoSorter', 'byListeners'));
    $updated = 0;
    if (count($rows)) {
        $parts = explode('^', $rows[0]);
        $updated = (int) $parts[0];
    }
    return array(
        'countries' => $list,
        'current_total' => $currentTotal,
        'unknown' => $unknown,
        'samples_24h' => $samples,
        'countries_24h' => count($list),
        'updated' => $updated
    );
}

class GeoSorter
{
    public static function byListeners($a, $b)
    {
        if ($a['current'] === $b['current']) {
            return $b['today'] - $a['today'];
        }
        return $b['current'] - $a['current'];
    }
}

// ---------------------------------------------------------------------------
// Collection. Runs from listeners_sampler.php (throttled) or from geo_sampler.php.
// ---------------------------------------------------------------------------

function geo_host()
{
    $host = getenv('LRADIO_SHOUTCAST_HOST');
    return $host ? $host : '91.200.41.23';
}

function geo_ports()
{
    $port192 = getenv('LRADIO_SHOUTCAST_PORT_192');
    $port128 = getenv('LRADIO_SHOUTCAST_PORT_128');
    return array((int) ($port192 ? $port192 : 8000), (int) ($port128 ? $port128 : 8002));
}

// Password chain: environment, data/shoutcast_admin.txt, station default.
function geo_admin_password($root)
{
    $value = getenv('LRADIO_SHOUTCAST_PASSWORD');
    if (is_string($value) && trim($value) !== '') {
        return trim($value);
    }
    $file = $root . 'shoutcast_admin.txt';
    if (is_file($file)) {
        $stored = trim((string) @file_get_contents($file));
        if ($stored !== '') {
            return $stored;
        }
    }
    return 'lugaradio';
}

function geo_last_error()
{
    return isset($GLOBALS['geo_last_error']) ? $GLOBALS['geo_last_error'] : '';
}

// GET with the admin credentials. $mode "basic" sends HTTP auth, "query" uses ?pass=.
function geo_http($url, $password, $mode)
{
    $GLOBALS['geo_last_error'] = '';
    if (!function_exists('curl_init')) {
        $GLOBALS['geo_last_error'] = 'cURL is unavailable';
        return null;
    }
    $handle = curl_init($url);
    if (!$handle) {
        $GLOBALS['geo_last_error'] = 'curl_init failed';
        return null;
    }
    if ($mode === 'basic') {
        curl_setopt($handle, CURLOPT_USERPWD, 'admin:' . $password);
    }
    if (strpos($url, 'https://') === 0) {
        curl_setopt($handle, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($handle, CURLOPT_SSL_VERIFYHOST, false);
    }
    curl_setopt($handle, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($handle, CURLOPT_CONNECTTIMEOUT, 3);
    curl_setopt($handle, CURLOPT_TIMEOUT, 5);
    curl_setopt($handle, CURLOPT_USERAGENT, 'LugaRadioGeo/1.1');
    $body = curl_exec($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
    $errno = (int) curl_errno($handle);
    $error = (string) curl_error($handle);
    curl_close($handle);
    if ($status === 200 && is_string($body)) {
        return $body;
    }
    $GLOBALS['geo_last_error'] = 'HTTP ' . $status . ', errno ' . $errno . ($error !== '' ? ': ' . $error : '');
    return null;
}

// Public client addresses from one admin page. Behind the proxy the real client
// sits in <XFF>, while <HOSTNAME> is 127.0.0.1.
function geo_parse_listeners($body)
{
    $ips = array();
    if (!is_string($body) || !preg_match_all('/<LISTENER>(.*?)<\/LISTENER>/is', $body, $blocks)) {
        return $ips;
    }
    foreach ($blocks[1] as $block) {
        $candidate = preg_match('/<XFF>(.*?)<\/XFF>/is', $block, $xff) ? trim($xff[1]) : '';
        if (!geo_is_public_ip($candidate)) {
            $candidate = preg_match('/<HOSTNAME>(.*?)<\/HOSTNAME>/is', $block, $name) ? trim($name[1]) : '';
        }
        if (geo_is_public_ip($candidate)) {
            $ips[] = $candidate;
        }
    }
    return $ips;
}

// Tries every known way in (plain ports, then the TLS proxy on 8443).
function geo_fetch_listeners($host, $ports, $password)
{
    $result = array('ips' => array(), 'answered' => 0, 'via' => '', 'errors' => array());
    foreach ($ports as $port) {
        $base = 'http://' . $host . ':' . (int) $port . '/admin.cgi?sid=1&mode=viewxml&page=3';
        $body = geo_http($base, $password, 'basic');
        if ($body === null) {
            $body = geo_http($base . '&pass=' . rawurlencode($password), $password, 'query');
        }
        if ($body === null && $password !== 'lugaradio') {
            $body = geo_http($base, 'lugaradio', 'basic');
        }
        if ($body === null) {
            $result['errors'][] = 'port ' . $port . ': ' . geo_last_error();
            continue;
        }
        $result['answered']++;
        $result['ips'] = array_merge($result['ips'], geo_parse_listeners($body));
    }
    if ($result['answered'] === 0) {
        $body = geo_http('https://' . $host . ':8443/admin.cgi?sid=1&mode=viewxml&page=3', $password, 'basic');
        if ($body === null) {
            $result['errors'][] = 'proxy 8443: ' . geo_last_error();
        } else {
            $result['answered']++;
            $result['via'] = 'proxy';
            $result['ips'] = array_merge($result['ips'], geo_parse_listeners($body));
        }
    } else {
        $result['via'] = 'direct';
    }
    $result['ips'] = array_values(array_unique($result['ips']));
    return $result;
}

// One collection pass: fetch addresses, resolve the unknown ones, store the snapshot.
// $dataDir is the data directory with a trailing slash. Returns a summary array.
function geo_collect($dataDir)
{
    $dataDir = rtrim($dataDir, '/') . '/';
    $summary = array(
        'ok' => false, 'skipped' => '', 'answered' => 0, 'listeners' => 0,
        'located' => 0, 'queued' => 0, 'via' => '', 'errors' => array()
    );
    $lock = @fopen($dataDir . 'geo_sampler.lock', 'c');
    if (!$lock) {
        $summary['skipped'] = 'lock_unavailable';
        return $summary;
    }
    if (!flock($lock, LOCK_EX | LOCK_NB)) {
        fclose($lock);
        $summary['skipped'] = 'locked';
        return $summary;
    }

    $fetched = geo_fetch_listeners(geo_host(), geo_ports(), geo_admin_password($dataDir));
    $summary['answered'] = $fetched['answered'];
    $summary['via'] = $fetched['via'];
    $summary['errors'] = $fetched['errors'];
    if ($fetched['answered'] === 0) {
        geo_write_lines($dataDir . 'geo_status.txt',
            array(time() . '|0|' . implode('; ', $fetched['errors'])));
        flock($lock, LOCK_UN);
        fclose($lock);
        return $summary;
    }

    $wanted = array();
    foreach ($fetched['ips'] as $ip) {
        $wanted[$ip] = true;
    }
    $cache = geo_cache_read($dataDir);
    $rows = array();
    $pending = array();
    foreach (array_keys($wanted) as $ip) {
        $row = geo_cache_row($cache, $ip);
        if ($row !== null) {
            $rows[$ip] = $row;
        } else {
            $pending[] = $ip;
        }
    }

    $queue = array();
    foreach (geo_read_lines($dataDir . 'geo_pending.txt') as $ip) {
        if (!isset($wanted[$ip]) && geo_is_public_ip($ip)) {
            $queue[] = $ip;
        }
    }
    foreach ($pending as $ip) {
        if (!in_array($ip, $queue, true)) {
            $queue[] = $ip;
        }
    }
    $queue = array_slice($queue, -GEO_MAX_PENDING);

    $lookups = array_slice($pending, 0, GEO_BATCH);
    if (count($lookups)) {
        $now = time();
        foreach (geo_lookup($lookups) as $ip => $row) {
            $cache[$ip] = array('cc' => $row['cc'], 'country' => $row['country'], 'city' => $row['city'], 'ts' => $now);
            $rows[$ip] = $cache[$ip];
            $index = array_search($ip, $queue, true);
            if ($index !== false) {
                unset($queue[$index]);
            }
        }
        $queue = array_values($queue);
    }

    $limit = time() - GEO_CACHE_TTL;
    foreach ($cache as $ip => $row) {
        if ($row['ts'] < $limit) {
            unset($cache[$ip]);
        }
    }
    geo_cache_write($dataDir, $cache);
    geo_write_lines($dataDir . 'geo_pending.txt', $queue);
    geo_store_snapshot($dataDir, $rows);

    foreach ($rows as $row) {
        if ($row['cc'] !== '') {
            $summary['located']++;
        }
    }
    $summary['listeners'] = count($wanted);
    $summary['queued'] = count($queue);
    $summary['ok'] = true;

    // Last run summary for the admin panel: time|ok|via|listeners|located|queued
    geo_write_lines($dataDir . 'geo_status.txt', array(
        time() . '|1|' . $fetched['via'] . '|' . $summary['listeners'] . '|' .
        $summary['located'] . '|' . $summary['queued']
    ));

    flock($lock, LOCK_UN);
    fclose($lock);
    return $summary;
}

// Called from listeners_sampler.php: runs at most once per $throttle seconds.
function geo_sampler_maybe_collect($dataDir, $throttle = 300)
{
    $stamp = $dataDir . 'geo_sampler.stamp';
    $last = is_file($stamp) ? (int) @file_get_contents($stamp) : 0;
    if ($last > 0 && time() - $last < $throttle) {
        return array('ok' => false, 'skipped' => 'throttle');
    }
    @file_put_contents($stamp, (string) time(), LOCK_EX);
    return geo_collect($dataDir);
}



