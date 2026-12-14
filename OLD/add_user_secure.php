<?php
@ob_start();

/*
 * add_user_secure.php (PHP 5.3+ compatible)
 * Always returns HTTP 200 with a JSON body:
 *   { ok: bool, http_code: int, code: string, message: string, ... }
 */

ini_set('display_errors', 0);
error_reporting(0);

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

function respond_json($ok, $http_code, $code, $message, $extra = array()) {
    // Clear any accidental output buffers to avoid HTML/noise before JSON
    while (ob_get_level() > 0) { @ob_end_clean(); }

    // IMPORTANT: keep HTTP 200 to avoid hosting ErrorDocument HTML replacing our JSON
    header('HTTP/1.1 200 OK');

    $base = array(
        'ok'        => (bool)$ok,
        'http_code' => (int)$http_code,
        'code'      => (string)$code,
        'message'   => (string)$message
    );

    $out = array_merge($base, is_array($extra) ? $extra : array());
    echo json_encode($out); // JSON_UNESCAPED_UNICODE is PHP 5.4+, keep PHP 5.3 safe
    exit;
}

function safe_equals($a, $b) {
    $a = (string)$a;
    $b = (string)$b;
    if (strlen($a) !== strlen($b)) return false;
    $r = 0;
    $len = strlen($a);
    for ($i = 0; $i < $len; $i++) {
        $r |= ord($a[$i]) ^ ord($b[$i]);
    }
    return $r === 0;
}

/* ===== POST ONLY ===== */
if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond_json(false, 405, 'method_not_allowed', 'Only POST method is allowed');
}

/* ===== API KEY =====

/* ===== API KEY ===== */
define('ADD_USER_KEY', 'QaZwSxEdC1209');



$key = isset($_POST['key']) ? (string)$_POST['key'] : '';
if ($key === '' || !safe_equals($key, ADD_USER_KEY)) {
    respond_json(false, 401, 'unauthorized', 'Invalid API key');
}

/* ===== INPUT (PHP 5.3 safe) ===== */
$user    = isset($_POST['user'])    ? trim((string)$_POST['user'])    : '';
$pass    = isset($_POST['pass'])    ? trim((string)$_POST['pass'])    : '';
$type    = isset($_POST['type'])    ? trim((string)$_POST['type'])    : '';
$email   = isset($_POST['email'])   ? trim((string)$_POST['email'])   : '';
$reg_ts  = isset($_POST['reg_ts'])  ? trim((string)$_POST['reg_ts'])  : '';
$last_ts = isset($_POST['last_ts']) ? trim((string)$_POST['last_ts']) : '';
$country = isset($_POST['country']) ? trim((string)$_POST['country']) : '';

if ($user === '' || $pass === '' || $type === '' || $email === '' ||
    $reg_ts === '' || $last_ts === '' || $country === '') {
    respond_json(false, 400, 'missing_params', 'Required parameters are missing');
}

/* ===== VALIDATION ===== */
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    respond_json(false, 400, 'bad_email', 'Invalid email format');
}

/* ===== DATABASE ===== */
$db = (isset($_SERVER['DOCUMENT_ROOT']) ? $_SERVER['DOCUMENT_ROOT'] : '.') . '/data/log_base.txt';

// Ensure directory exists (optional; if your hosting forbids mkdir, it will just fail)
$dir = dirname($db);
if (!is_dir($dir)) {
    @mkdir($dir, 0755, true);
}

$fp = @fopen($db, 'c+'); // create if not exists
if (!$fp) {
    respond_json(false, 500, 'db_open_failed', 'Unable to open database');
}

@flock($fp, LOCK_EX);
@rewind($fp);

$content = stream_get_contents($fp);
$lines = preg_split("/\r\n|\n|\r/", (string)$content);

$email_lc = strtolower($email);

/* ===== DUPLICATE CHECK ===== */
foreach ($lines as $line) {
    if ($line === '') continue;
    $p = explode('|', $line);

    // username in column 0
    if (isset($p[0]) && trim($p[0]) === $user) {
        @flock($fp, LOCK_UN);
        @fclose($fp);
        respond_json(false, 409, 'user_exists', 'User with this username already exists');
    }

    // email in column 3
    if (isset($p[3]) && strtolower(trim($p[3])) === $email_lc) {
        @flock($fp, LOCK_UN);
        @fclose($fp);
        respond_json(false, 409, 'email_exists', 'User with this email already exists');
    }
}

/* ===== ADD USER ===== */
$new =
    $user . '|' .
    $pass . '|' .
    '0' . '|' .        // <-- статус всегда 0
    $email . '|' .
    $reg_ts . '|' .
    $last_ts . '|' .
    strtoupper($country) . '|';

// Append at end safely
@fseek($fp, 0, SEEK_END);
$ok = @fwrite($fp, $new . "\n");

@flock($fp, LOCK_UN);
@fclose($fp);

if ($ok === false) {
    respond_json(false, 500, 'db_write_failed', 'Unable to write to database');
}

respond_json(true, 200, 'ok', 'User successfully created', array(
    'user'  => $user,
    'email' => $email
));
