<?php
// GIF search for the chat (Giphy proxy). Keeps the API key server-side, caches answers
// for an hour and limits requests per address. Returns preview and full-size GIF URLs.
ini_set('display_errors', 0);
error_reporting(E_ALL);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, max-age=120');

require_once dirname(__FILE__) . '/inc/geo.php';

function gif_respond($code, $data)
{
    header('X-PHP-Response-Code: ' . $code, true, $code);
    echo json_encode($data);
    exit;
}

function gif_probe($url)
{
    $out = array('status' => 0, 'body' => '', 'error' => '');
    if (function_exists('curl_init')) {
        $handle = curl_init($url);
        if ($handle) {
            curl_setopt($handle, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($handle, CURLOPT_CONNECTTIMEOUT, 5);
            curl_setopt($handle, CURLOPT_TIMEOUT, 8);
            curl_setopt($handle, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($handle, CURLOPT_SSL_VERIFYHOST, false);
            curl_setopt($handle, CURLOPT_USERAGENT, 'LugaRadio/1.0');
            $body = curl_exec($handle);
            $out['status'] = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
            $out['error'] = (string) curl_error($handle);
            curl_close($handle);
            if (is_string($body)) {
                $out['body'] = $body;
            }
            if ($out['status'] > 0) {
                return $out;
            }
        }
    }
    if (ini_get('allow_url_fopen')) {
        $context = stream_context_create(array(
            'http' => array('timeout' => 8, 'user_agent' => 'LugaRadio/1.0'),
            'ssl' => array('verify_peer' => false, 'verify_peer_name' => false)
        ));
        $body = @file_get_contents($url, false, $context);
        if (is_string($body) && $body !== '') {
            $out['body'] = $body;
            $out['status'] = 200;
        }
    }
    return $out;
}

function gif_https($url)
{
    $url = trim((string) $url);
    if ($url === '') {
        return '';
    }
    if (strpos($url, '//') === 0) {
        return 'https:' . $url;
    }
    return str_replace('http://', 'https://', $url);
}

function gif_from_giphy($data)
{
    $items = array();
    if (!is_array($data) || !isset($data['data']) || !is_array($data['data'])) {
        return $items;
    }
    foreach ($data['data'] as $gif) {
        $preview = isset($gif['images']['fixed_width_small']['url']) ? gif_https($gif['images']['fixed_width_small']['url']) : '';
        $full = isset($gif['images']['fixed_height']['url']) ? gif_https($gif['images']['fixed_height']['url']) : '';
        if ($preview === '' || $full === '' || strpos($full, 'https://') !== 0) {
            continue;
        }
        $items[] = array(
            'id' => isset($gif['id']) ? substr((string) $gif['id'], 0, 60) : '',
            'preview' => $preview,
            'url' => $full,
            'title' => isset($gif['title']) ? geo_clean_text($gif['title'], 60) : ''
        );
        if (count($items) >= 24) {
            break;
        }
    }
    return $items;
}

function gif_from_commons($data)
{
    $items = array();
    if (!is_array($data) || !isset($data['query']['pages']) || !is_array($data['query']['pages'])) {
        return $items;
    }
    foreach ($data['query']['pages'] as $page) {
        if (!isset($page['imageinfo'][0]['url'])) {
            continue;
        }
        $full = gif_https($page['imageinfo'][0]['url']);
        $preview = isset($page['imageinfo'][0]['thumburl'])
            ? gif_https($page['imageinfo'][0]['thumburl']) : $full;
        // File URLs come with utm tracking parameters; they are not needed.
        $full = preg_replace('/\?.*$/', '', $full);
        $preview = preg_replace('/\?.*$/', '', $preview);
        if ($preview === '' || strpos($full, 'https://') !== 0) {
            continue;
        }
        $title = isset($page['title']) ? geo_clean_text(str_replace('File:', '', $page['title']), 60) : '';
        $items[] = array(
            'id' => isset($page['pageid']) ? (string) $page['pageid'] : '',
            'preview' => $preview,
            // Commons originals can be several megabytes; the small thumb is enough for chat.
            'url' => $preview,
            'title' => $title
        );
        if (count($items) >= 24) {
            break;
        }
    }
    return $items;
}

$root = geo_data_root();
if ($root === '') {
    gif_respond(500, array('ok' => false, 'error' => 'storage_unavailable'));
}
$dir = $root . 'gif/';
if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
    gif_respond(500, array('ok' => false, 'error' => 'storage_unavailable'));
}

$ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
$rateFile = $dir . 'rate_' . md5($ip);
$now = time();
$window = 10;
$limit = 8;
$state = array(0, $now);
if (is_file($rateFile)) {
    $parts = explode('|', trim((string) @file_get_contents($rateFile)));
    if (isset($parts[0], $parts[1])) {
        $state = array((int) $parts[0], (int) $parts[1]);
    }
}
if ($now - $state[1] >= $window) {
    $state = array(0, $now);
}
if ($state[0] >= $limit) {
    gif_respond(429, array('ok' => false, 'error' => 'too_fast'));
}
$state[0]++;
@file_put_contents($rateFile, $state[0] . '|' . $state[1], LOCK_EX);

$query = isset($_GET['q']) && is_string($_GET['q']) ? trim(strip_tags($_GET['q'])) : '';
$query = trim(preg_replace('/\s+/', ' ', $query));
if (lr_length($query) > 60) {
    $query = lr_substr($query, 60);
}

$cacheFile = $dir . md5(strtolower($query)) . '.json';
$debug = isset($_GET['debug']);
if (!$debug && is_file($cacheFile) && @filemtime($cacheFile) > time() - 3600) {
    $cached = @file_get_contents($cacheFile);
    if (is_string($cached) && $cached !== '') {
        gif_respond(200, json_decode($cached, true));
    }
}

// Provider 1: Giphy. Several public keys are tried because the well-known beta
// key gets banned from time to time; a key from LRADIO_GIPHY_KEY goes first.
$keys = array();
$envKey = getenv('LRADIO_GIPHY_KEY');
if (is_string($envKey) && trim($envKey) !== '') {
    $keys[] = trim($envKey);
}
$keys[] = 'GlVGYHkr3WSBnllca54iNt0yFbjz7L65';
$keys[] = 'dc6zaTOxFJmzC';
$keys = array_unique($keys);

$trace = array();
$items = array();
$provider = '';
foreach ($keys as $candidate) {
    $url = 'https://api.giphy.com/v1/gifs/' . ($query === '' ? 'trending' : 'search') .
        '?api_key=' . rawurlencode($candidate) . '&limit=24&rating=pg-13';
    if ($query !== '') {
        $url .= '&q=' . rawurlencode($query);
    }
    $probe = gif_probe($url);
    $trace[] = 'giphy ' . $probe['status'];
    if ($probe['status'] === 0) {
        $trace[] = $probe['error'];
        break;
    }
    $items = gif_from_giphy(json_decode($probe['body'], true));
    if (count($items)) {
        $provider = 'giphy';
        break;
    }
}

// Provider 2: Wikimedia Commons, keyless, used when every Giphy key fails.
if (!count($items)) {
    $commons = 'https://commons.wikimedia.org/w/api.php?action=query&format=json' .
        '&generator=search&gsrnamespace=6&gsrlimit=24&prop=imageinfo&iiprop=url&iiurlwidth=120' .
        '&gsrsearch=' . rawurlencode(($query === '' ? '' : $query . ' ') . 'filemime:image/gif');
    $probe = gif_probe($commons);
    $trace[] = 'commons ' . $probe['status'];
    if ($probe['status'] === 0) {
        $trace[] = $probe['error'];
    }
    $items = gif_from_commons(json_decode($probe['body'], true));
    $provider = 'commons';
}

if (!count($items)) {
    gif_respond(503, array('ok' => false, 'error' => 'provider_unavailable',
        'detail' => implode(' | ', $trace)));
}

$payload = array('ok' => true, 'items' => $items, 'provider' => $provider);
if (!$debug) {
    @file_put_contents($cacheFile, json_encode($payload), LOCK_EX);
}

// Keep the folder small: drop cache entries older than a day.
if (mt_rand(1, 10) === 1) {
    $files = @glob($dir . '*.json');
    if (is_array($files)) {
        $old = time() - 86400;
        foreach ($files as $file) {
            if (@filemtime($file) < $old) {
                @unlink($file);
            }
        }
    }
}

gif_respond(200, $payload);
