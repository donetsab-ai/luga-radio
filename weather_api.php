<?php
// Local listener weather for the header. The address is resolved to coordinates
// (ip-api.com) and the current condition comes from Open-Meteo; both are free and keyless.
// Results are cached per address for 15 minutes, city/country only - raw IPs never leave the cache.
ini_set('display_errors', 0);
error_reporting(E_ALL);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once dirname(__FILE__) . '/inc/geo.php';

function wth_respond($code, $data)
{
    header('X-PHP-Response-Code: ' . $code, true, $code);
    echo json_encode($data);
    exit;
}

// Small HTTP helper: libcurl first, PHP streams as fallback (some hosts block TLS in curl).
function wth_get($url, $timeout)
{
    if (function_exists('curl_init')) {
        $handle = curl_init($url);
        if ($handle) {
            curl_setopt($handle, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($handle, CURLOPT_CONNECTTIMEOUT, $timeout);
            curl_setopt($handle, CURLOPT_TIMEOUT, $timeout);
            curl_setopt($handle, CURLOPT_USERAGENT, 'LugaRadioWeather/1.0');
            if (strpos($url, 'https://') === 0) {
                curl_setopt($handle, CURLOPT_SSL_VERIFYPEER, false);
                curl_setopt($handle, CURLOPT_SSL_VERIFYHOST, false);
            }
            $body = curl_exec($handle);
            $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
            curl_close($handle);
            if ($status === 200 && is_string($body)) {
                return $body;
            }
        }
    }
    if (ini_get('allow_url_fopen')) {
        $context = stream_context_create(array(
            'http' => array('timeout' => $timeout, 'user_agent' => 'LugaRadioWeather/1.0'),
            'ssl' => array('verify_peer' => false, 'verify_peer_name' => false)
        ));
        $body = @file_get_contents($url, false, $context);
        if (is_string($body) && $body !== '') {
            return $body;
        }
    }
    return false;
}

// WMO weather code -> condition key the CSS understands.
function wth_condition($code)
{
    $code = (int) $code;
    if ($code === 0) {
        return 'clear';
    }
    if ($code === 1 || $code === 2) {
        return 'partly';
    }
    if ($code === 3) {
        return 'cloudy';
    }
    if ($code === 45 || $code === 48) {
        return 'fog';
    }
    if (($code >= 71 && $code <= 77) || $code === 85 || $code === 86) {
        return 'snow';
    }
    if (($code >= 51 && $code <= 67) || ($code >= 80 && $code <= 82)) {
        return 'rain';
    }
    if ($code >= 95) {
        return 'storm';
    }
    return 'cloudy';
}

// Meteorological season for the northern hemisphere; inverted below the equator.
function wth_season($latitude)
{
    $month = (int) date('n');
    $south = ((float) $latitude) < 0;
    if ($month === 12 || $month <= 2) {
        return $south ? 'summer' : 'winter';
    }
    if ($month <= 5) {
        return $south ? 'autumn' : 'spring';
    }
    if ($month <= 8) {
        return $south ? 'winter' : 'summer';
    }
    return $south ? 'spring' : 'autumn';
}

// Client address: proxy/CDN headers first, then the socket address.
function wth_client_ip()
{
    $keys = array('HTTP_CF_CONNECTING_IP', 'HTTP_TRUE_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR');
    $fallback = '';
    foreach ($keys as $key) {
        if (empty($_SERVER[$key])) {
            continue;
        }
        foreach (explode(',', (string) $_SERVER[$key]) as $part) {
            $ip = trim($part);
            if (!filter_var($ip, FILTER_VALIDATE_IP)) {
                continue;
            }
            if ($fallback === '') {
                $fallback = $ip;
            }
            if (geo_is_public_ip($ip)) {
                return $ip;
            }
        }
    }
    return $fallback;
}

// Coordinates for an address. IPv4 goes to ip-api, anything else (IPv6) to ipwho.is.
function wth_geolocate($ip)
{
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        $body = wth_get('http://ip-api.com/json/' . rawurlencode($ip) .
            '?fields=status,country,city,lat,lon', 5);
        $data = is_string($body) ? json_decode($body, true) : null;
        if (is_array($data) && isset($data['status']) && $data['status'] === 'success' &&
                isset($data['lat']) && isset($data['lon'])) {
            return array(
                'lat' => (float) $data['lat'],
                'lon' => (float) $data['lon'],
                'city' => isset($data['city']) ? $data['city'] : '',
                'country' => isset($data['country']) ? $data['country'] : ''
            );
        }
    }
    $body = wth_get('https://ipwho.is/' . rawurlencode($ip), 5);
    $data = is_string($body) ? json_decode($body, true) : null;
    if (is_array($data) && !empty($data['success']) && isset($data['latitude']) && isset($data['longitude'])) {
        return array(
            'lat' => (float) $data['latitude'],
            'lon' => (float) $data['longitude'],
            'city' => isset($data['city']) ? $data['city'] : '',
            'country' => isset($data['country']) ? $data['country'] : ''
        );
    }
    return null;
}

$root = geo_data_root();
if ($root === '') {
    wth_respond(500, array('ok' => false, 'error' => 'storage_unavailable'));
}

$debug = isset($_GET['debug']) && $_GET['debug'] === '1';
$ip = wth_client_ip();
$private = ($ip === '' || !geo_is_public_ip($ip));
$key = md5($ip . '|' . date('Y-m-d-H'));
$cacheFile = $root . 'weather_cache.txt';

function wth_fail($reason, $ip, $debug, $extra = array())
{
    $payload = array('ok' => true, 'available' => false, 'reason' => $reason);
    if ($debug) {
        $payload['ip'] = $ip;
        $payload['debug'] = $extra;
    }
    wth_respond(200, $payload);
}

// Cache format: key ^ timestamp ^ json payload.
$cacheLines = array();
if (is_file($cacheFile)) {
    $raw = @file($cacheFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (is_array($raw)) {
        $cacheLines = $raw;
    }
}
if (!$debug) {
    foreach ($cacheLines as $line) {
        $parts = explode('^', $line, 3);
        if (count($parts) === 3 && $parts[0] === $key && (int) $parts[1] >= time() - 900) {
            wth_respond(200, json_decode($parts[2], true));
        }
    }
}

if ($private) {
    // Local/preview access has no public address to locate.
    wth_fail('private_ip', $ip, $debug);
}

$geoData = wth_geolocate($ip);
if ($geoData === null) {
    wth_fail('geo_failed', $ip, $debug);
}

$lat = $geoData['lat'];
$lon = $geoData['lon'];
$url = 'https://api.open-meteo.com/v1/forecast?latitude=' . rawurlencode(sprintf('%.4F', $lat)) .
    '&longitude=' . rawurlencode(sprintf('%.4F', $lon)) .
    '&current=temperature_2m,weather_code,is_day&timezone=auto';
$weather = wth_get($url, 6);
$weatherData = is_string($weather) ? json_decode($weather, true) : null;
if (!is_array($weatherData) || !isset($weatherData['current']['weather_code'])) {
    wth_fail('weather_failed', $ip, $debug, array('open_meteo' => substr((string) $weather, 0, 200)));
}

$current = $weatherData['current'];
$payload = array(
    'ok' => true,
    'available' => true,
    'temp' => isset($current['temperature_2m']) ? (int) round($current['temperature_2m']) : null,
    'condition' => wth_condition($current['weather_code']),
    'is_day' => !empty($current['is_day']),
    'season' => wth_season($lat),
    'city' => isset($geoData['city']) ? geo_clean_text($geoData['city'], 48) : '',
    'country' => isset($geoData['country']) ? geo_clean_text($geoData['country'], 48) : ''
);

// Store the answer and keep the file small (a day of entries, up to 400 lines).
$cacheLines[] = $key . '^' . time() . '^' . json_encode($payload);
$keep = array();
foreach ($cacheLines as $line) {
    $parts = explode('^', $line, 3);
    if (count($parts) === 3 && (int) $parts[1] >= time() - 86400) {
        $keep[] = $line;
    }
}
geo_write_lines($cacheFile, array_slice($keep, -400));

wth_respond(200, $payload);
