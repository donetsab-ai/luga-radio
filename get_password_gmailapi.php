<?php
/**
 * get_password_gmailapi.php  (NO SMTP, Gmail API via HTTPS)
 *
 * DB file: data/log_base.txt
 * Format per line:
 *   user|pass|type|email|reg_ts|last_ts|country|
 *
 * POST:
 *   key   = QaZwSxEdC1209
 *   query = username OR email
 *   debug = 1 (optional)
 *
 * Response JSON:
 *   { ok:bool, ver:"gmail_api_v1", mail_sent?:bool, error?:string, debug?:object }
 */

@error_reporting(0);
@ini_set('display_errors', '0');
if (!ob_get_level()) { @ob_start(); }

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

function respond($ok, $mailSent=null, $error=null, $debug=null) {
    while (ob_get_level() > 0) { @ob_end_clean(); }
    $r = array('ok'=>(bool)$ok, 'ver'=>'gmail_api_v1');
    if ($mailSent !== null) $r['mail_sent'] = (bool)$mailSent;
    if ($error !== null && $error !== '') $r['error'] = $error;
    if ($debug !== null) $r['debug'] = $debug;
    echo json_encode($r);
    exit;
}

function ensure_dir($dir) {
    if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
}

function log_line($s) {
    $logDir = pw_data_dir();
    ensure_dir($logDir);
    @file_put_contents($logDir . '/gmail_api_debug.log', '['.date('Y-m-d H:i:s').'] '.$s."\n", FILE_APPEND);
}

function http_post($url, $headers, $body, &$httpCode, &$respHeaders) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_TIMEOUT, 25);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);

    $raw = curl_exec($ch);
    if ($raw === false) {
        $httpCode = 0;
        $respHeaders = '';
        $err = curl_error($ch);
        curl_close($ch);
        return array(false, $err);
    }

    $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $respHeaders = substr($raw, 0, $headerSize);
    $respBody = substr($raw, $headerSize);

    curl_close($ch);
    return array(true, $respBody);
}

/**
 * Reads saved OAuth tokens from data/gmail_oauth.json:
 * {
 *   "client_id": "...",
 *   "client_secret": "...",
 *   "refresh_token": "...",
 *   "from_email": "your@gmail.com",
 *   "from_name": "LRadio"
 * }
 */
function load_oauth_config() {
    $config = array();
    $documentRoot = isset($_SERVER['DOCUMENT_ROOT']) ? rtrim($_SERVER['DOCUMENT_ROOT'], '/\\') : '';
    $configFiles = array();
    if ($documentRoot !== '') {
        $configFiles[] = $documentRoot . '/data/gmail_oauth.json';
    }
    $configFiles[] = __DIR__ . '/data/gmail_oauth.json';

    foreach ($configFiles as $file) {
        if (!is_readable($file)) continue;
        $raw = @file_get_contents($file);
        $saved = $raw === false ? null : json_decode($raw, true);
        if (!is_array($saved)) continue;
        foreach ($saved as $key => $value) {
            if ((!isset($config[$key]) || trim((string)$config[$key]) === '') &&
                    is_scalar($value) && trim((string)$value) !== '') {
                $config[$key] = $value;
            }
        }
    }

    $refreshTokenFiles = array();
    if ($documentRoot !== '') {
        $refreshTokenFiles[] = $documentRoot . '/data/refresh_token.txt';
    }
    $refreshTokenFiles[] = __DIR__ . '/data/refresh_token.txt';
    foreach ($refreshTokenFiles as $file) {
        if (!is_readable($file)) continue;
        $raw = @file_get_contents($file);
        if ($raw === false) continue;
        $token = trim($raw);
        $tokenResponse = json_decode($token, true);
        if (is_array($tokenResponse) && isset($tokenResponse['refresh_token']) &&
                is_string($tokenResponse['refresh_token'])) {
            $token = trim($tokenResponse['refresh_token']);
        }
        if ($token !== '' && strlen($token) <= 4096 &&
                !preg_match('/[\x00-\x20\x7f]/', $token)) {
            $config['refresh_token'] = $token;
            break;
        }
    }

    return $config ? $config : null;
}

/**
 * Gets access_token via refresh_token
 */
function gmail_get_access_token($clientId, $clientSecret, $refreshToken, &$dbg) {
    $dbg['token_url'] = 'https://oauth2.googleapis.com/token';

    $post = http_build_query(array(
        'client_id' => $clientId,
        'client_secret' => $clientSecret,
        'refresh_token' => $refreshToken,
        'grant_type' => 'refresh_token'
    ));

    $headers = array(
        'Content-Type: application/x-www-form-urlencoded'
    );

    $httpCode = 0; $respHeaders = '';
    list($ok, $bodyOrErr) = http_post('https://oauth2.googleapis.com/token', $headers, $post, $httpCode, $respHeaders);
    $dbg['token_http'] = $httpCode;

    if (!$ok) {
        $dbg['token_curl_error'] = $bodyOrErr;
        return array(false, null, 'token_network');
    }

    $dbg['token_resp'] = substr($bodyOrErr, 0, 800);

    if ($httpCode < 200 || $httpCode >= 300) {
        return array(false, null, 'token_http_'.$httpCode);
    }

    $j = json_decode($bodyOrErr, true);
    if (!is_array($j) || !isset($j['access_token'])) {
        return array(false, null, 'token_bad_json');
    }
    return array(true, $j['access_token'], null);
}

function base64url_encode($data) {
    $b64 = base64_encode($data);
    $b64 = str_replace(array('+','/','='), array('-','_',''), $b64);
    return $b64;
}

/**
 * Sends email via Gmail API: users.messages.send
 */
function gmail_send_message($accessToken, $fromEmail, $fromName, $toEmail, $subject, $textBody, &$dbg) {
    // Build RFC 2822 raw message
    $headers = array();
    $headers[] = 'From: ' . ($fromName ? ('"'.addslashes($fromName).'" ') : '') . "<$fromEmail>";
    $headers[] = "To: <$toEmail>";
    $headers[] = 'Subject: ' . $subject;
    $headers[] = 'MIME-Version: 1.0';
    $headers[] = 'Content-Type: text/plain; charset=UTF-8';
    $headers[] = 'Content-Transfer-Encoding: 8bit';

    $raw = implode("\r\n", $headers) . "\r\n\r\n" . $textBody . "\r\n";
    $payload = json_encode(array('raw' => base64url_encode($raw)));

    $apiUrl = 'https://gmail.googleapis.com/gmail/v1/users/me/messages/send';
    $dbg['send_url'] = $apiUrl;

    $reqHeaders = array(
        'Authorization: Bearer ' . $accessToken,
        'Content-Type: application/json'
    );

    $httpCode = 0; $respHeaders = '';
    list($ok, $bodyOrErr) = http_post($apiUrl, $reqHeaders, $payload, $httpCode, $respHeaders);
    $dbg['send_http'] = $httpCode;

    if (!$ok) {
        $dbg['send_curl_error'] = $bodyOrErr;
        return array(false, 'send_network');
    }

    $dbg['send_resp'] = substr($bodyOrErr, 0, 1200);

    if ($httpCode < 200 || $httpCode >= 300) {
        // possible 401/403 etc
        return array(false, 'send_http_'.$httpCode);
    }

    $j = json_decode($bodyOrErr, true);
    if (!is_array($j) || !isset($j['id'])) {
        return array(false, 'send_bad_json');
    }

    return array(true, null);
}

// -------------------- CONFIG --------------------
$EXPECTED_KEY = 'QaZwSxEdC1209';

// The data directory lives at the document root; these scripts may sit in a sub-folder.
// If several candidates exist, the biggest users file wins (a stale copy may be left over).
function pw_data_dir() {
    $dirs = array();
    if (!empty($_SERVER['DOCUMENT_ROOT'])) {
        $dirs[] = rtrim($_SERVER['DOCUMENT_ROOT'], '/\\') . '/data';
    }
    $dirs[] = __DIR__ . '/data';
    $dirs[] = dirname(__DIR__) . '/data';
    $best = '';
    $bestSize = -1;
    foreach ($dirs as $dir) {
        $file = $dir . '/log_base.txt';
        if (!is_file($file)) {
            continue;
        }
        $size = @filesize($file);
        if ($size !== false && $size > $bestSize) {
            $bestSize = $size;
            $best = $dir;
        }
    }
    if ($best !== '') {
        return $best;
    }
    foreach ($dirs as $dir) {
        if (is_dir($dir)) {
            return $dir;
        }
    }
    return __DIR__ . '/data';
}

$BASE_FILE = pw_data_dir() . '/log_base.txt';

// -------------------- REQUEST --------------------
$key   = isset($_POST['key']) ? trim($_POST['key']) : '';
$query = isset($_POST['query']) ? trim($_POST['query']) : '';
$debugFlag = (isset($_POST['debug']) && trim($_POST['debug']) === '1');

if ($key !== $EXPECTED_KEY) respond(false, null, 'bad_key');
if ($query === '') respond(false, null, 'empty_query');
if (!file_exists($BASE_FILE)) respond(false, null, 'base_not_found');

$lines = @file($BASE_FILE, FILE_IGNORE_NEW_LINES);
if (!$lines) respond(false, null, 'base_read_error');

$qLower = function_exists('mb_strtolower') ? mb_strtolower($query, 'UTF-8') : strtolower($query);

$foundUser = null; $foundEmail = null; $foundPass = null;
$checked = 0;

foreach ($lines as $line) {
    $line = trim($line);
    $line = preg_replace('/^\xEF\xBB\xBF/', '', $line);
    if ($line === '') continue;

    // user|pass|type|email|...
    $parts = explode('|', $line);
    if (count($parts) < 4) continue;

    $u = trim($parts[0]);
    $p = (string)$parts[1];
    $e = trim($parts[3]);

    if ($u === '' || $e === '') continue;

    $checked++;

    $uLower = function_exists('mb_strtolower') ? mb_strtolower($u, 'UTF-8') : strtolower($u);
    $eLower = function_exists('mb_strtolower') ? mb_strtolower($e, 'UTF-8') : strtolower($e);

    if ($qLower === $uLower || $qLower === $eLower) {
        $foundUser = $u; $foundEmail = $e; $foundPass = $p;
        break;
    }
}

if ($foundEmail === null || $foundPass === null) {
    if ($debugFlag) respond(true, false, 'not_found', array('query'=>$query, 'checked'=>$checked,
        'lines'=>count($lines), 'file'=>$BASE_FILE));
    // privacy mode: don't reveal not_found
    respond(true, false, null);
}

// Load OAuth config
$cfg = load_oauth_config();
if ($cfg === null) respond(false, null, 'gmail_oauth_missing');

$clientId = isset($cfg['client_id']) ? trim($cfg['client_id']) : '';
$clientSecret = isset($cfg['client_secret']) ? trim($cfg['client_secret']) : '';
$refreshToken = isset($cfg['refresh_token']) ? trim($cfg['refresh_token']) : '';
$fromEmail = isset($cfg['from_email']) ? trim($cfg['from_email']) : '';
$fromName  = isset($cfg['from_name']) ? trim($cfg['from_name']) : 'LRadio';

if ($clientId==='' || $clientSecret==='' || $refreshToken==='' || $fromEmail==='') {
    respond(false, null, 'gmail_oauth_incomplete');
}

$subject = 'LRadio password reminder';
$body = "Hello ".$foundUser.",\n\nYour password is: ".$foundPass."\n\nRegards,\nLRadio";

$dbg = array();
list($tokOk, $accessToken, $tokErr) = gmail_get_access_token($clientId, $clientSecret, $refreshToken, $dbg);
if (!$tokOk) {
    log_line("TOKEN_FAIL err=$tokErr dbg=" . json_encode($dbg));
    if ($debugFlag) respond(true, false, 'token_failed', $dbg);
    respond(true, false, null);
}

list($sendOk, $sendErr) = gmail_send_message($accessToken, $fromEmail, $fromName, $foundEmail, $subject, $body, $dbg);
if (!$sendOk) {
    log_line("SEND_FAIL err=$sendErr dbg=" . json_encode($dbg));
    if ($debugFlag) respond(true, false, 'send_failed', $dbg);
    respond(true, false, null);
}

log_line("SENT to=".$foundEmail." user=".$foundUser);
if ($debugFlag) respond(true, true, null, array('to'=>$foundEmail, 'user'=>$foundUser));
respond(true, true, null);
