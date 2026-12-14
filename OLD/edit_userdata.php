<?php
// edit_userdata.php (PHP 5.2+)
// Формат: user|pass|type|email|reg_ts|last_login|country|

ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json; charset=UTF-8');

function set_status($code) {
    $codes = array(
        200 => 'OK',
        400 => 'Bad Request',
        404 => 'Not Found',
        500 => 'Internal Server Error'
    );
    $text = isset($codes[$code]) ? $codes[$code] : 'OK';
    header("HTTP/1.1 " . $code . " " . $text);
}

function jesc($s) {
    // очень простой JSON-escape без json_encode
    $s = (string)$s;
    $s = str_replace("\\", "\\\\", $s);
    $s = str_replace("\"", "\\\"", $s);
    $s = str_replace("\r", "\\r", $s);
    $s = str_replace("\n", "\\n", $s);
    $s = str_replace("\t", "\\t", $s);
    return $s;
}

function respond_ok($extra = '', $code = 200, $result = 'Saved') {
    set_status($code);
    // extra должен быть уже в формате: ,"key":"value",...
    echo '{"ok":true,"result":"' . jesc($result) . '"' . $extra . '}';
    exit;
}

function respond_err($err_code, $err_desc, $http_code = 400, $extra = '') {
    set_status($http_code);
    echo '{"ok":false,"result":"Error","error_code":"' . jesc($err_code) .
         '","error_desc":"' . jesc($err_desc) . '"' . $extra . '}';
    exit;
}

// ===== user =====
$user = isset($_GET['user']) ? trim($_GET['user']) : '';
if ($user === '') respond_err('missing_user', 'Параметр user не указан', 400);
if (!preg_match('/^[A-Za-z0-9._\\-@]+$/', $user)) respond_err('bad_user_format', 'Недопустимый формат user', 400);

// ===== режим =====
// Удаление пользователя: delete=1 (или action=delete)
$isDelete = false;
if (isset($_GET['delete'])) {
    $v = trim((string)$_GET['delete']);
    $isDelete = ($v === '1' || strcasecmp($v, 'true') === 0 || strcasecmp($v, 'yes') === 0);
}
if (!$isDelete && isset($_GET['action'])) {
    $a = trim((string)$_GET['action']);
    if (strcasecmp($a, 'delete') === 0 || strcasecmp($a, 'remove') === 0) $isDelete = true;
}

// ===== поля =====
$hasAny = false;
$pass = null; $type = null; $email = null; $reg_ts = null; $last_ts = null; $country = null;

if (isset($_GET['pass'])) {
    $pass = (string)$_GET['pass'];
    $hasAny = true;
    if (strpos($pass, '|') !== false || strpos($pass, "\n") !== false || strpos($pass, "\r") !== false)
        respond_err('bad_pass_format', 'Пароль содержит недопустимые символы', 400);
}

if (isset($_GET['type'])) {
    $type = trim($_GET['type']);
    $hasAny = true;
    if (!ctype_digit($type)) respond_err('bad_type_format', 'type должен быть числом', 400);
    $t = (int)$type;
    if ($t < 1 || $t > 3) respond_err('bad_type_range', 'type должен быть 1..3', 400);
    $type = (string)$t;
}

if (isset($_GET['email'])) {
    $email = trim($_GET['email']);
    $hasAny = true;
    if ($email === '') respond_err('bad_email_empty', 'email пустой', 400);
    if (strpos($email, '|') !== false || strpos($email, "\n") !== false || strpos($email, "\r") !== false)
        respond_err('bad_email_format', 'email содержит недопустимые символы', 400);
    if (!preg_match('/^[^@\\s]+@[^@\\s]+\\.[^@\\s]+$/', $email))
        respond_err('bad_email', 'Неверный формат email', 400);
}

if (isset($_GET['reg_ts'])) {
    $reg_ts = trim($_GET['reg_ts']);
    $hasAny = true;
    if (!ctype_digit($reg_ts) || (int)$reg_ts <= 0) respond_err('bad_reg_ts', 'reg_ts должен быть unix timestamp > 0', 400);
    $reg_ts = (string)((int)$reg_ts);
}

if (isset($_GET['last_ts'])) {
    $last_ts = trim($_GET['last_ts']);
    $hasAny = true;
    if (!ctype_digit($last_ts) || (int)$last_ts <= 0) respond_err('bad_last_ts', 'last_ts должен быть unix timestamp > 0', 400);
    $last_ts = (string)((int)$last_ts);
}

if (isset($_GET['country'])) {
    $country = trim($_GET['country']);
    $hasAny = true;
    if (!preg_match('/^[A-Za-z]{2,16}$/', $country)) respond_err('bad_country_format', 'country должен содержать только буквы (2..16)', 400);
    $country = strtoupper($country);
}

if (!$isDelete && !$hasAny) respond_err('no_fields_to_update', 'Не передано ни одного поля для обновления', 400);

// ===== база =====
$root = isset($_SERVER['DOCUMENT_ROOT']) ? $_SERVER['DOCUMENT_ROOT'] : '';
$dbPath = rtrim($root, '/') . '/data/log_base.txt';

if (!file_exists($dbPath)) respond_err('db_not_found', 'Файл базы не найден', 500, ',"path":"' . jesc($dbPath) . '"');
if (!is_readable($dbPath)) respond_err('db_not_readable', 'База недоступна для чтения', 500);
if (!is_writable($dbPath)) respond_err('db_not_writable', 'База недоступна для записи', 500);

// ===== lock+read =====
$fp = fopen($dbPath, 'c+');
if (!$fp) respond_err('cannot_open_db', 'Не удалось открыть базу', 500);
if (!flock($fp, LOCK_EX)) { fclose($fp); respond_err('cannot_lock_db', 'Не удалось заблокировать базу', 500); }

rewind($fp);
$content = stream_get_contents($fp);
if ($content === false) $content = '';
$lines = preg_split("/\r\n|\n|\r/", $content);

$found = false;
$lineIndex = -1;

for ($i = 0; $i < count($lines); $i++) {
    $line = $lines[$i];
    if ($line === '') continue;

    $parts = explode('|', $line);
    while (count($parts) > 0 && $parts[count($parts)-1] === '') array_pop($parts);
    while (count($parts) < 7) $parts[] = '';

    $u0 = preg_replace('/^\\xEF\\xBB\\xBF/', '', $parts[0]);
    $u0 = trim(str_replace("\r", "", $u0));

    if ($u0 === $user) {
        $found = true;
        $lineIndex = $i;

        if ($isDelete) {
            // удаляем строку пользователя из базы
            unset($lines[$i]);
        } else {
            if ($pass !== null)    $parts[1] = $pass;
            if ($type !== null)    $parts[2] = $type;
            if ($email !== null)   $parts[3] = $email;
            if ($reg_ts !== null)  $parts[4] = $reg_ts;
            if ($last_ts !== null) $parts[5] = $last_ts;
            if ($country !== null) $parts[6] = $country;

            $lines[$i] = implode('|', array_slice($parts, 0, 7)) . '|';
        }
        break;
    }
}

if (!$found) {
    flock($fp, LOCK_UN);
    fclose($fp);
    respond_err('user_not_found', 'Пользователь не найден', 404, ',"user":"' . jesc($user) . '"');
}

// ===== write =====
// после unset при удалении индексы будут "дырявые" — приводим к нормальному массиву
$lines = array_values($lines);
$newContent = implode("\n", $lines) . "\n";

ftruncate($fp, 0);
rewind($fp);
$w = fwrite($fp, $newContent);
fflush($fp);

flock($fp, LOCK_UN);
fclose($fp);

if ($w === false) respond_err('cannot_write_db', 'Не удалось записать изменения в базу', 500);

if ($isDelete) {
    respond_ok(',"user":"' . jesc($user) . '","line":' . (int)$lineIndex, 200, 'Deleted');
}

respond_ok(',"user":"' . jesc($user) . '","line":' . (int)$lineIndex, 200, 'Saved');
