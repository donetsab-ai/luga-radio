<?php
// api/upload_avatar.php  (PHP 5.2+ compatible)

ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json; charset=UTF-8');

function set_status($code) {
    $codes = array(
        200 => 'OK',
        400 => 'Bad Request',
        401 => 'Unauthorized',
        404 => 'Not Found',
        409 => 'Conflict',
        415 => 'Unsupported Media Type',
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

// Разрешаем только POST
if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(false, array('error' => 'method_not_allowed', 'need' => 'POST multipart/form-data'), 400);
}

// user
$user = isset($_POST['user']) ? trim($_POST['user']) : '';
if ($user === '') {
    respond(false, array('error' => 'missing_user'), 400);
}
if (!preg_match('/^[A-Za-z0-9._\-@]+$/', $user)) {
    respond(false, array('error' => 'bad_user_format'), 400);
}

// file
if (!isset($_FILES['avatar'])) {
    respond(false, array('error' => 'missing_file', 'need' => 'avatar'), 400);
}

$f = $_FILES['avatar'];

if (!isset($f['error']) || $f['error'] !== UPLOAD_ERR_OK) {
    // 1=слишком большой по php.ini, 3=частично, 4=нет файла и т.д.
    respond(false, array('error' => 'upload_error', 'code' => isset($f['error']) ? $f['error'] : -1), 400);
}

if (!isset($f['tmp_name']) || $f['tmp_name'] === '') {
    respond(false, array('error' => 'no_tmp_file'), 500);
}

// Ограничение размера (можно поменять)
$maxSize = 300 * 1024; // 300 KB
if (isset($f['size']) && (int)$f['size'] > $maxSize) {
    respond(false, array('error' => 'file_too_large', 'max_bytes' => $maxSize), 400);
}

// Проверяем, что это реальный JPG и что 140x140
$info = @getimagesize($f['tmp_name']);
if ($info === false) {
    respond(false, array('error' => 'not_an_image'), 415);
}

$mime = isset($info['mime']) ? $info['mime'] : '';
if ($mime !== 'image/jpeg') {
    respond(false, array('error' => 'only_jpeg_allowed', 'mime' => $mime), 415);
}

$w = (int)$info[0];
$h = (int)$info[1];
if ($w !== 140 || $h !== 140) {
    respond(false, array('error' => 'bad_dimensions', 'need' => '140x140', 'got' => $w . 'x' . $h), 400);
}

// Папка сохранения (на уровень выше /api)
$uploadDir = dirname(__FILE__) . '/../img/users/';
if (!is_dir($uploadDir)) {
    respond(false, array('error' => 'upload_dir_missing'), 500);
}
if (!is_writable($uploadDir)) {
    respond(false, array('error' => 'upload_dir_not_writable'), 500);
}

$targetFs  = $uploadDir . $user . '.jpg';
$targetUrl = '/img/users/' . $user . '.jpg';

// Сохраняем атомарно через tmp + rename (если rename запрещён
