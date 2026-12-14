<?php
// add_user.php (PHP 5.2+)
// Добавляет нового пользователя в data/log_base.txt
// Формат строки:
// user|pass|type|email|reg_ts|last_login|country|

ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json; charset=UTF-8');

function set_status($code) {
    $codes = array(
        200 => 'OK',
        400 => 'Bad Request',
        401 => 'Unauthorized',
        403 => 'Forbidden',
        404 => 'Not Found',
        405 => 'Method Not Allowed',
        409 => 'Conflict',
        500 => 'Internal Server Error'
    );
    $text = isset($codes[$code]) ? $codes[$code] : '';
    if (function_exists('http_response_code')) {
        http_response_code($code);
    } else {
        header('HTTP/1.1 ' . $code . ' ' . $text);
    }
}

function respond($ok, $data, $http = 200) {
    set_status($http);
    echo json_encode(array(
        'ok'   => $ok ? 1 : 0,
        'data' => $data
    ));
    exit;
}

// ===== ONLY POST =====
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(false, array('error' => 'method_not_allowed'), 405);
}

// ===== INPUT =====
$user    = isset($_POST['user']) ? trim($_POST['user']) : '';
$pass    = isset($_POST['pass']) ? trim($_POST['pass']) : '';
$type    = isset($_POST['type']) ? trim($_POST['type']) : '';
$email   = isset($_POST['email']) ? trim($_POST['email']) : '';
$country = isset($_POST['country']) ? trim($_POST['country']) : '';

// ===== VALIDATION =====
if ($user === '' || $pass === '' || $type === '' || $email === '') {
    respond(false, array('error' => 'missing_fields'), 400);
}

if (!preg_match('/^[a-zA-Z0-9._-]{3,64}$/', $user)) {
    respond(false, array('error' => 'bad_user'), 400);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    respond(false, array('error' => 'bad_email'), 400);
}

// ===== FILE PATH =====
$file = __DIR__ . '/data/log_base.txt';

// ===== OPEN/LOCK =====
$fp = @fopen($file, 'c+'); // create if not exists
if (!$fp) {
    respond(false, array('error' => 'cannot_open_file'), 500);
}

if (!flock($fp, LOCK_EX)) {
    fclose($fp);
    respond(false, array('error' => 'cannot_lock_file'), 500);
}

// ===== READ EXISTING =====
$size = filesize($file);
$content = '';
if ($size > 0) {
    $content = fread($fp, $size);
}

// split lines safely
$lines = preg_split("/\r\n|\n|\r/", $content);

// ===== ПРОВЕРКА НА СУЩЕСТВОВАНИЕ (user и email) =====
$email_lc = strtolower($email);

for ($i = 0; $i < count($lines); $i++) {
    if ($lines[$i] === '') continue;

    $parts = explode('|', $lines[$i]);

    // user
    $u0 = isset($parts[0]) ? $parts[0] : '';
    $u0 = preg_replace('/^\xEF\xBB\xBF/', '', $u0); // BOM
    $u0 = trim(str_replace("\r", "", $u0));

    if ($u0 === $user) {
        flock($fp, LOCK_UN);
        fclose($fp);
        respond(false, array('error' => 'user_exists', 'user' => $user), 409);
    }

    // email (формат: user|pass|type|email|...)
    $e0 = isset($parts[3]) ? trim(str_replace("\r", "", $parts[3])) : '';
    if ($e0 !== '' && strtolower($e0) === $email_lc) {
        flock($fp, LOCK_UN);
        fclose($fp);
        respond(false, array('error' => 'email_exists', 'email' => $email), 409);
    }
}

// ===== ДОБАВЛЕНИЕ СТРОКИ (| В КОНЦЕ!) =====
$reg_ts  = time();
$last_ts = 0;

$newLine =
    $user    . '|' .
    $pass    . '|' .
    $type    . '|' .
    $email   . '|' .
    $reg_ts  . '|' .
    $last_ts . '|' .
    $country . '|';

if (trim($content) === '') {
    $newContent = $newLine . "\n";
} else {
    $endsNl = (substr($content, -1) === "\n" || substr($content, -1) === "\r");
    $newContent = $content . ($endsNl ? '' : "\n") . $newLine . "\n";
}

// ===== WRITE BACK =====
ftruncate($fp, 0);
rewind($fp);
fwrite($fp, $newContent);
fflush($fp);

flock($fp, LOCK_UN);
fclose($fp);

// ===== OK =====
respond(true, array(
    'user'    => $user,
    'type'    => $type,
    'email'   => $email,
    'country' => $country
), 200);
