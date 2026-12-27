<?php
ini_set('display_errors', 0);
error_reporting(E_ALL);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

function stats_respond($code, $payload)
{
    $messages = array(
        400 => 'Bad Request',
        401 => 'Unauthorized',
        403 => 'Forbidden',
        405 => 'Method Not Allowed',
        500 => 'Internal Server Error',
        503 => 'Service Unavailable'
    );
    $message = isset($messages[$code]) ? $messages[$code] : 'OK';
    header('HTTP/1.1 ' . $code . ' ' . $message);
    echo json_encode($payload);
    exit;
}

function stats_close_curl($handle)
{
    if ($handle && (!defined('PHP_VERSION_ID') || PHP_VERSION_ID < 80500)) {
        curl_close($handle);
    }
}

// data/listeners_15s.txt (written by listeners_sampler.php): unixtime|total|192|128, every 15 seconds
function stats_listeners_history_fine($file, $since)
{
    $points = array();
    if (!is_readable($file)) {
        return $points;
    }
    $lines = file($file, FILE_IGNORE_NEW_LINES);
    if (!is_array($lines)) {
        return $points;
    }
    for ($i = count($lines) - 1; $i >= 0; $i--) {
        $f = explode('|', trim($lines[$i]));
        if (count($f) < 4) {
            continue;
        }
        $ts = (int)$f[0];
        if ($ts < $since) {
            break;
        }
        $points[] = array($ts, (int)$f[1], (int)$f[2], (int)$f[3]);
    }
    return array_reverse($points);
}

// Full 15-second detail for the last 2 hours, one point per minute before that, to keep the payload small
function stats_downsample($points)
{
    $detailFrom = time() - 7200;
    $result = array();
    $lastMinute = null;
    foreach ($points as $point) {
        if ($point[0] >= $detailFrom) {
            $result[] = $point;
            continue;
        }
        $minute = (int)floor($point[0] / 60);
        if ($minute !== $lastMinute) {
            $result[] = $point;
            $lastMinute = $minute;
        }
    }
    return $result;
}

// Shoutcast v1 admin listener list (page=3): hostname (IP), useragent (player), connecttime (seconds online)
function stats_stream_listeners($port)
{
    $host = getenv('LRADIO_SHOUTCAST_HOST') ?: '91.200.41.23';
    $password = getenv('LRADIO_SHOUTCAST_PASSWORD');
    if (!$password) {
        $storedPassword = @file_get_contents(dirname(__FILE__) . '/data/shoutcast_admin.txt');
        $password = is_string($storedPassword) ? trim($storedPassword) : '';
    }
    if (!$password) {
        $password = 'lugaradio';
    }
    $handle = curl_init('http://' . $host . ':' . (int)$port . '/admin.cgi?sid=1&mode=viewxml&page=3');
    if (!$handle) {
        return null;
    }
    curl_setopt($handle, CURLOPT_USERPWD, 'admin:' . $password);
    curl_setopt($handle, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($handle, CURLOPT_CONNECTTIMEOUT, 4);
    curl_setopt($handle, CURLOPT_TIMEOUT, 6);
    curl_setopt($handle, CURLOPT_USERAGENT, 'LugaRadioAdminStats/1.0');
    $body = curl_exec($handle);
    $status = (int)curl_getinfo($handle, CURLINFO_HTTP_CODE);
    stats_close_curl($handle);
    if (!is_string($body) || $status !== 200) {
        return null;
    }
    $entries = array();
    if (preg_match_all('/<LISTENER>(.*?)<\/LISTENER>/is', $body, $blocks)) {
        foreach ($blocks[1] as $block) {
            $ip = preg_match('/<HOSTNAME>(.*?)<\/HOSTNAME>/is', $block, $m) ? trim($m[1]) : '';
            if ($ip === '' || !filter_var($ip, FILTER_VALIDATE_IP)) {
                continue;
            }
            $agent = preg_match('/<USERAGENT>(.*?)<\/USERAGENT>/is', $block, $m) ? trim(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8')) : '';
            $seconds = preg_match('/<CONNECTTIME>\s*([0-9]+)\s*<\/CONNECTTIME>/i', $block, $m) ? (int)$m[1] : 0;
            $entries[] = array('ip' => $ip, 'agent' => preg_replace('/[^\x20-\x7E]/', '', substr($agent, 0, 120)), 'seconds' => $seconds);
        }
    }
    usort($entries, function ($a, $b) {
        return $b['seconds'] - $a['seconds'];
    });
    return $entries;
}

function stats_public_chart_body($documentRoot)
{
    // Same-server HTTPS requests are often blocked, so run the local legacy script first
    $local = $documentRoot . '/chart/chartme.php';
    if (is_file($local) && is_readable($local)) {
        $run = function ($file) {
            if (!isset($_SERVER['HTTP_USER_AGENT'])) {
                $_SERVER['HTTP_USER_AGENT'] = 'LugaRadioAdminStats/1.0';
            }
            ob_start();
            try {
                include $file;
            } catch (Exception $e) {
            }
            return ob_get_clean();
        };
        $body = $run($local);
        if (is_string($body) && strpos($body, 'content_stat_') !== false) {
            return $body;
        }
    }
    foreach (array('https://lradio.in/chart/chartme.php', 'http://lradio.in/chart/chartme.php') as $url) {
        $handle = curl_init($url);
        if (!$handle) {
            continue;
        }
        curl_setopt($handle, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($handle, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($handle, CURLOPT_CONNECTTIMEOUT, 4);
        curl_setopt($handle, CURLOPT_TIMEOUT, 8);
        curl_setopt($handle, CURLOPT_USERAGENT, 'Mozilla/5.0 (compatible; LugaRadioAdminStats/1.0)');
        $body = curl_exec($handle);
        $status = (int)curl_getinfo($handle, CURLINFO_HTTP_CODE);
        stats_close_curl($handle);
        if (is_string($body) && $status === 200 && strpos($body, 'content_stat_') !== false) {
            return $body;
        }
    }
    return null;
}

// Fallback without admin credentials: parse the public station chart (same data as /chart/chart.php)
function stats_public_chart_listeners($documentRoot)
{
    $body = stats_public_chart_body($documentRoot);
    if ($body === null) {
        return null;
    }
    $result = array('192' => array(), '128' => array());
    $parts = preg_split('/content_stat_wis>[^<]*?(192|128)\s*</', $body, -1, PREG_SPLIT_DELIM_CAPTURE);
    for ($i = 1; $i + 1 < count($parts); $i += 2) {
        $stream = $parts[$i];
        $section = $parts[$i + 1];
        $graphPos = strpos($section, 'content_stat_graph');
        if ($graphPos !== false) {
            $section = substr($section, 0, $graphPos);
        }
        if (preg_match_all('/content_stat_ip>(.*?)<\/div>\s*<div class=content_stat_base>(.*?)<\/div>\s*<div class=content_stat_time>(\d+):(\d+):(\d+)<\/div>/s', $section, $rows, PREG_SET_ORDER)) {
            foreach ($rows as $row) {
                $ip = trim($row[1]);
                if (!filter_var($ip, FILTER_VALIDATE_IP)) {
                    continue;
                }
                $result[$stream][] = array(
                    'ip' => $ip,
                    'agent' => preg_replace('/[^\x20-\x7E]/', '', substr(trim(html_entity_decode(strip_tags($row[2]), ENT_QUOTES, 'UTF-8')), 0, 120)),
                    'seconds' => (int)$row[3] * 3600 + (int)$row[4] * 60 + (int)$row[5]
                );
            }
        }
    }
    foreach ($result as $stream => $entries) {
        usort($entries, function ($a, $b) {
            return $b['seconds'] - $a['seconds'];
        });
        $result[$stream] = $entries;
    }
    return $result;
}

if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'GET') {
    stats_respond(405, array('ok' => false, 'error' => 'method_not_allowed'));
}

$authorization = '';
if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
    $authorization = trim($_SERVER['HTTP_AUTHORIZATION']);
} elseif (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
    $authorization = trim($_SERVER['REDIRECT_HTTP_AUTHORIZATION']);
} elseif (function_exists('getallheaders')) {
    $headers = getallheaders();
    if (isset($headers['Authorization'])) {
        $authorization = trim($headers['Authorization']);
    } elseif (isset($headers['authorization'])) {
        $authorization = trim($headers['authorization']);
    }
}

if (!preg_match('/^Bearer\s+([A-Za-z0-9]+)$/i', $authorization, $matches)) {
    stats_respond(401, array('ok' => false, 'error' => 'authentication_required'));
}
$token = $matches[1];

if (!function_exists('curl_init')) {
    stats_respond(503, array('ok' => false, 'error' => 'curl_unavailable'));
}

$documentRoot = isset($_SERVER['DOCUMENT_ROOT']) ? rtrim($_SERVER['DOCUMENT_ROOT'], '/\\') : '';
$tokensFile = $documentRoot . '/data/playlists/tokens.txt';
$usersFile = $documentRoot . '/data/log_base.txt';
if ($documentRoot === '' || !is_readable($tokensFile) || !is_readable($usersFile)) {
    stats_respond(503, array('ok' => false, 'error' => 'account_data_unavailable'));
}

// Same local token lookup as admin_tools.php: token|user|expires
$username = '';
$tokenLines = file($tokensFile, FILE_IGNORE_NEW_LINES);
if (is_array($tokenLines)) {
    foreach ($tokenLines as $tokenLine) {
        $fields = explode('|', trim($tokenLine));
        if (count($fields) < 3 || trim($fields[0]) !== $token) {
            continue;
        }
        if ((int)trim($fields[2]) < time()) {
            stats_respond(401, array('ok' => false, 'error' => 'token_expired'));
        }
        $username = trim($fields[1]);
        break;
    }
}
if ($username === '') {
    stats_respond(401, array('ok' => false, 'error' => 'invalid_session'));
}

// Admins (1) and Resident DJs (2) may view listener statistics.
$userLevel = 0;
$userLines = file($usersFile, FILE_IGNORE_NEW_LINES);
if (is_array($userLines)) {
    foreach ($userLines as $userLine) {
        $fields = explode('|', trim($userLine));
        $name = preg_replace('/^\xEF\xBB\xBF/', '', trim($fields[0]));
        if (count($fields) < 3 || $name !== $username) {
            continue;
        }
        $userLevel = (int)trim($fields[2]);
        break;
    }
}
if ($userLevel !== 1 && $userLevel !== 2) {
    stats_respond(403, array('ok' => false, 'error' => 'admin_required'));
}

$days = isset($_GET['days']) ? (int)$_GET['days'] : 14;
if ($days !== 7 && $days !== 14 && $days !== 30) {
    stats_respond(400, array('ok' => false, 'error' => 'bad_range'));
}

$analyticsDirectory = $documentRoot . '/data/analitics';
if (isset($_GET['live'])) {
    $days = 1;
}
$analyticsReadable = is_dir($analyticsDirectory) && is_readable($analyticsDirectory);

$daily = array();
$availableDays = 0;
$uniqueInstalls = array();
$totals = array(
    'active_installs' => 0,
    'opens' => 0,
    'sessions' => 0,
    'total_time_sec' => 0
);

for ($offset = $days - 1; $offset >= 0; $offset--) {
    $date = gmdate('Y-m-d', time() - ($offset * 86400));
    $file = $analyticsDirectory . '/daily_' . $date . '.stats';
    $day = array(
        'date' => $date,
        'available' => false,
        'active_installs' => 0,
        'opens' => 0,
        'sessions' => 0,
        'total_time_sec' => 0
    );

    if ($analyticsReadable && is_readable($file)) {
        $day['available'] = true;
        $availableDays++;
        $lines = file($file);
        if (is_array($lines)) {
            foreach ($lines as $line) {
                $fields = explode('|', trim($line));
                if (count($fields) < 7 || trim($fields[1]) === '') {
                    continue;
                }
                $day['active_installs']++;
                $uniqueInstalls[trim($fields[1])] = true;
                $day['sessions'] += (int)$fields[3];
                $day['total_time_sec'] += (int)$fields[4];
                $day['opens'] += (int)$fields[5];
            }
        }
    }

    $daily[] = $day;
    $totals['active_installs'] += $day['active_installs'];
    $totals['opens'] += $day['opens'];
    $totals['sessions'] += $day['sessions'];
    $totals['total_time_sec'] += $day['total_time_sec'];
}

$totals['unique_installs'] = count($uniqueInstalls);
$totals['avg_daily_installs'] = $availableDays > 0 ? round($totals['active_installs'] / $availableDays, 1) : 0;
$totals['avg_session_sec'] = $totals['sessions'] > 0 ? (int)round($totals['total_time_sec'] / $totals['sessions']) : 0;

$fineFile = dirname(__FILE__) . '/data/listeners_15s.txt';
$history = stats_downsample(stats_listeners_history_fine($fineFile, time() - 24 * 3600));
$live = null;
if ($history) {
    $lastSample = $history[count($history) - 1];
    if (time() - $lastSample[0] <= 120) {
        $live = array('total' => $lastSample[1], 's192' => $lastSample[2], 's128' => $lastSample[3]);
    }
}
$detail192 = stats_stream_listeners(8000);
$detail128 = stats_stream_listeners(8002);
$listenerDetails = ($detail192 === null && $detail128 === null) ? stats_public_chart_listeners($documentRoot) : array(
    '192' => $detail192,
    '128' => $detail128
);
if (isset($_GET['live'])) {
    stats_respond(200, array(
        'ok' => true,
        'current_listeners' => $live ? $live['total'] : null,
        'streams' => $live ? array('192' => $live['s192'], '128' => $live['s128']) : null,
        'listeners_history' => $history,
        'listeners_detail' => $listenerDetails
    ));
}
stats_respond(200, array(
    'ok' => true,
    'days' => $days,
    'available_days' => $availableDays,
    'current_listeners' => $live ? $live['total'] : null,
    'streams' => $live ? array('192' => $live['s192'], '128' => $live['s128']) : null,
    'listeners_history' => $history,
    'listeners_detail' => $listenerDetails,
    'daily' => $daily,
    'totals' => $totals
));
