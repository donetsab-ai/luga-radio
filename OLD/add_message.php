<?php
// add_message.php (PHP 5.2+)
// Добавляет сообщение в data/mesage.db
// Формат строки: user^time^message
// Дополнительно:
//  - проверка существования пользователя в data/log_base.txt
//  - лимит: 1 сообщение / 2 секунды на IP

ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json; charset=UTF-8');

function set_status($code) {
    $codes = array(
        200 => 'OK',
        400 => 'Bad Request',
        403 => 'Forbidden',
        429 => 'Too Many Requests',
        500 => 'Internal Server Error'
    );
    $text = isset($codes[$code]) ? $codes[$code] : 'OK';
    header("HTTP/1.1 " . $code . " " . $text);
}

function respond($ok, $data = array(), $code = 200) {
    set_status($code);
    echo json_encode(array_merge(array('ok' => $ok), $data), JSON_UNESCAPED_UNICODE);
    exit;
}

function get_client_ip() {
    return isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '0.0.0.0';
}

function sanitize_for_filename($s) {
    return preg_replace('/[^0-9A-Za-z._-]/', '_', $s);
}

// ===== Параметры (GET) =====
$user = isset($_GET['user']) ? trim($_GET['user']) : '';
$time = isset($_GET['time']) ? trim($_GET['time']) : '';
$msg  = isset($_GET['msg'])  ? trim($_GET['msg'])  : '';

if ($user === '' || $time === '' || $msg === '') {
    respond(false, array('error' => 'missing_params', 'need' => 'user,time,msg'), 400);
}

// user формат
if (!preg_match('/^[A-Za-z0-9._\\-@]+$/', $user)) {
    respond(false, array('error' => 'bad_user_format'), 400);
}

// time HH:MM:SS
if (!preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9]$/', $time)) {
    respond(false, array('error' => 'bad_time_format', 'need' => 'HH:MM:SS'), 400);
}

// msg: убираем переносы и разделитель ^
$msg = str_replace("\r", " ", $msg);
$msg = str_replace("\n", " ", $msg);
$msg = str_replace("^",  " ", $msg);

// ограничим длину
$maxLen = 300;
if (strlen($msg) > $maxLen) {
    $msg = substr($msg, 0, $maxLen);
}

// ===== Пути к файлам =====
$root = isset($_SERVER['DOCUMENT_ROOT']) ? $_SERVER['DOCUMENT_ROOT'] : '';
$usersDbPath = rtrim($root, '/') . '/data/log_base.txt';
$msgDbPath   = rtrim($root, '/') . '/data/mesage.db';

// Папка для rate-limit
$rateDir = rtrim($root, '/') . '/data/chat_rate/';
if (!is_dir($rateDir)) {
    @mkdir($rateDir, 0755, true);
}

// ===== Проверка пользователя =====
if (!file_exists($usersDbPath) || !is_readable($usersDbPath)) {
    respond(false, array('error' => 'users_db_unavailable', 'path' => $usersDbPath), 500);
}

$uLines = file($usersDbPath, FILE_IGNORE_NEW_LINES);
if ($uLines === false) {
    respond(false, array('error' => 'cannot_read_users_db'), 500);
}

$userExists = false;
for ($i = 0; $i < count($uLines); $i++) {
    $line = $uLines[$i];
    if ($line === '') continue;

    $parts = explode('|', $line);
    if (!isset($parts[0])) continue;

    $u0 = $parts[0];
    $u0 = preg_replace('/^\\xEF\\xBB\\xBF/', '', $u0); // BOM
    $u0 = trim(str_replace("\r", "", $u0));

    if ($u0 === $user) {
        $userExists = true;
        break;
    }
}

if (!$userExists) {
    respond(false, array('error' => 'user_not_found', 'user' => $user), 403);
}

// ===== Rate limit: 1 сообщение / 2 секунды на IP =====
$ip = get_client_ip();
$ipFile = $rateDir . sanitize_for_filename($ip) . '.txt';

$now = time();
$last = 0;

if (is_file($ipFile)) {
    $txt = @file_get_contents($ipFile);
    $txt = trim((string)$txt);
    if ($txt !== '' && ctype_digit($txt)) {
        $last = (int)$txt;
    }
}

if (($now - $last) < 2) {
    respond(false, array(
        'error' => 'rate_limited',
        'need_wait_sec' => 2 - ($now - $last)
    ), 429);
}

// сразу пишем отметку времени (чтобы параллельные запросы не пролезли)
@file_put_contents($ipFile, (string)$now, LOCK_EX);

// ===== Запись сообщения =====
if (!file_exists($msgDbPath)) {
    $dir = dirname($msgDbPath);
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    @file_put_contents($msgDbPath, "");
}

if (!is_writable($msgDbPath)) {
    respond(false, array('error' => 'messages_db_not_writable', 'path' => $msgDbPath), 500);
}

$line = $user . '^' . $time . '^' . $msg . "\n";

$fp = fopen($msgDbPath, 'a');
if (!$fp) {
    respond(false, array('error' => 'cannot_open_messages_db'), 500);
}

if (!flock($fp, LOCK_EX)) {
    fclose($fp);
    respond(false, array('error' => 'cannot_lock_messages_db'), 500);
}

$w = fwrite($fp, $line);
fflush($fp);

flock($fp, LOCK_UN);
fclose($fp);

if ($w === false) {
    respond(false, array('error' => 'cannot_write_messages_db'), 500);
}

respond(true, array(
    'saved' => $user . '^' . $time . '^' . $msg
), 200);
