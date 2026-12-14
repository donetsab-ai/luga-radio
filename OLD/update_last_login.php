<?php
// update_last_login.php (PHP 5.2+)
// Обновляет last_login (6-й столбик) и сохраняет country (7-й)
// Формат: user|pass|type|email|reg_ts|last_login|country|
//
// FIX: чистит "мусорные" строки (пробелы, пустой user, строки вида ||||||)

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
    $s = (string)$s;
    $s = str_replace("\\", "\\\\", $s);
    $s = str_replace("\"", "\\\"", $s);
    $s = str_replace("\r", "\\r", $s);
    $s = str_replace("\n", "\\n", $s);
    $s = str_replace("\t", "\\t", $s);
    return $s;
}

function respond_ok($extra = '', $code = 200) {
    set_status($code);
    echo '{"ok":true,"result":"Saved"' . $extra . '}';
    exit;
}

function respond_err($err_code, $err_desc, $http_code = 400, $extra = '') {
    set_status($http_code);
    echo '{"ok":false,"result":"Error","error_code":"' . jesc($err_code) .
         '","error_desc":"' . jesc($err_desc) . '"' . $extra . '}';
    exit;
}

function bom_strip($s) {
    return preg_replace('/^\\xEF\\xBB\\xBF/', '', $s);
}

// Нормализует запись до 7 полей + финальный |
// Возвращает '' если строка мусорная (пустая/пробелы/пустой user)
function normalize_record_line($line) {
    // убираем только переводы строк с конца
    $line = rtrim((string)$line, "\r\n");
    if (trim($line) === '') return '';

    // Быстрый фильтр на "||||||" и подобное
    if (preg_match('/^\\|+\\s*$/', $line)) return '';

    $parts = explode('|', $line);

    // убрать хвостовые пустые (из-за завершающего |)
    while (count($parts) > 0 && $parts[count($parts)-1] === '') array_pop($parts);

    // минимум 7 полей
    while (count($parts) < 7) $parts[] = '';

    $u0 = isset($parts[0]) ? $parts[0] : '';
    $u0 = trim(str_replace("\r", "", bom_strip($u0)));
    if ($u0 === '') return '';

    // строго 7 полей + закрывающий |
    return implode('|', array_slice($parts, 0, 7)) . '|';
}

// params
$user = isset($_GET['user']) ? trim($_GET['user']) : '';
$ts   = isset($_GET['ts']) ? trim($_GET['ts']) : '';

if ($user === '' || $ts === '') respond_err('missing_params', 'Нужны параметры user и ts', 400);
if (!preg_match('/^[A-Za-z0-9._\\-@]+$/', $user)) respond_err('bad_user_format', 'Недопустимый формат user', 400);
if (!ctype_digit($ts) || (int)$ts <= 0) respond_err('bad_ts', 'ts должен быть unix timestamp > 0', 400);

$tsInt = (int)$ts;

// db path
$root = isset($_SERVER['DOCUMENT_ROOT']) ? $_SERVER['DOCUMENT_ROOT'] : '';
$dbPath = rtrim($root, '/') . '/data/log_base.txt';

if (!file_exists($dbPath)) respond_err('db_not_found', 'Файл базы не найден', 500, ',"path":"' . jesc($dbPath) . '"');
if (!is_readable($dbPath)) respond_err('db_not_readable', 'База недоступна для чтения', 500);
if (!is_writable($dbPath)) respond_err('db_not_writable', 'База недоступна для записи', 500);

// lock + read
$fp = fopen($dbPath, 'c+');
if (!$fp) respond_err('cannot_open_db', 'Не удалось открыть базу', 500);
if (!flock($fp, LOCK_EX)) { fclose($fp); respond_err('cannot_lock_db', 'Не удалось заблокировать базу', 500); }

rewind($fp);
$content = stream_get_contents($fp);
if ($content === false) $content = '';
$lines = preg_split("/\r\n|\n|\r/", $content);

$found = false;
$lineIndex = -1;
$oldTs = '';

for ($i = 0; $i < count($lines); $i++) {
    $raw = $lines[$i];

    // предварительная чистка: пробелы/пустые/||||||
    $norm = normalize_record_line($raw);
    if ($norm === '') {
        $lines[$i] = ''; // пометим мусор для удаления при записи
        continue;
    }

    // Для поиска используем нормализованную версию (важно: user — 1-е поле)
    $parts = explode('|', $norm);
    while (count($parts) > 0 && $parts[count($parts)-1] === '') array_pop($parts);
    while (count($parts) < 7) $parts[] = '';

    $u0 = isset($parts[0]) ? $parts[0] : '';
    $u0 = trim(str_replace("\r", "", bom_strip($u0)));

    if ($u0 === $user) {
        $found = true;
        $lineIndex = $i;

        $oldTs = isset($parts[5]) ? $parts[5] : '';
        $parts[5] = (string)$tsInt;

        // строго 7 полей + закрываем |
        $lines[$i] = implode('|', array_slice($parts, 0, 7)) . '|';
        break;
    } else {
        // сохраняем нормализованную запись (в т.ч. убирает лишние поля)
        $lines[$i] = $norm;
    }
}

if (!$found) {
    flock($fp, LOCK_UN);
    fclose($fp);
    respond_err('user_not_found', 'Пользователь не найден', 404, ',"user":"' . jesc($user) . '"');
}

// Финальная чистка и сборка
$out = array();
for ($k = 0; $k < count($lines); $k++) {
    $norm = normalize_record_line($lines[$k]);
    if ($norm === '') continue;
    $out[] = $norm;
}

$newContent = implode("\n", $out) . "\n";

// write
ftruncate($fp, 0);
rewind($fp);
$w = fwrite($fp, $newContent);
fflush($fp);

flock($fp, LOCK_UN);
fclose($fp);

if ($w === false) respond_err('cannot_write_db', 'Не удалось записать изменения в базу', 500);

respond_ok(
    ',"user":"' . jesc($user) . '",' .
    '"line":' . (int)$lineIndex . ',' .
    '"old_last_login":"' . jesc($oldTs) . '",' .
    '"new_last_login":"' . jesc((string)$tsInt) . '"',
    200
);
