<?php
// api/upload_avatar.php  (PHP 5.2+)
// Загружает / обновляет аватар пользователя (JPG 140x140)

ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json; charset=UTF-8');

function set_status($code) {
    $codes = array(
        200 => 'OK',
        400 => 'Bad Request',
        404 => 'Not Found',
        415 => 'Unsupported Media Type',
        500 => 'Internal Server Error'
    );
    $text = isset($codes[$code]) ? $codes[$code] : 'OK';
    header("HTTP/1.1 $code $text");
}

function respond($ok, $data = array(), $code = 200) {
    set_status($code);
    echo json_encode(array_merge(array('ok' => $ok), $data), JSON_UNESCAPED_UNICODE);
    exit;
}

// Только POST
if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(false, array('error' => 'method_not_allowed', 'need' => 'POST'), 400);
}

// ===== USER =====
$user = isset($_POST['user']) ? trim($_POST['user']) : '';
if ($user === '') {
    respond(false, array('error' => 'missing_user'), 400);
}
if (!preg_match('/^[A-Za-z0-9._\\-@]+$/', $user)) {
    respond(false, array('error' => 'bad_user_format'), 400);
}

// ===== FILE =====
if (!isset($_FILES['avatar'])) {
    respond(false, array('error' => 'missing_file', 'need' => 'avatar'), 400);
}

$f = $_FILES['avatar'];

if (!isset($f['error']) || $f['error'] !== UPLOAD_ERR_OK) {
    respond(false, array(
        'error' => 'upload_error',
        'code' => isset($f['error']) ? $f['error'] : -1
    ), 400);
}

if (!isset($f['tmp_name']) || $f['tmp_name'] === '') {
    respond(false, array('error' => 'no_tmp_file'), 500);
}

// ===== VALIDATION =====
$info = @getimagesize($f['tmp_name']);
if ($info === false) {
    respond(false, array('error' => 'not_an_image'), 415);
}

if ($info['mime'] !== 'image/jpeg') {
    respond(false, array('error' => 'only_jpeg_allowed'), 415);
}

$w = (int)$info[0];
$h = (int)$info[1];
if ($w !== 140 || $h !== 140) {
    respond(false, array(
        'error' => 'bad_dimensions',
        'need' => '140x140',
        'got'  => $w . 'x' . $h
    ), 400);
}

// ===== PATH =====
$docroot = isset($_SERVER['DOCUMENT_ROOT']) ? rtrim($_SERVER['DOCUMENT_ROOT'], '/') : '';
if ($docroot === '') {
    respond(false, array('error' => 'no_document_root'), 500);
}

$uploadDir = $docroot . '/img/users/';
if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0755, true);
}
if (!is_dir($uploadDir)) {
    respond(false, array('error' => 'upload_dir_missing'), 500);
}
if (!is_writable($uploadDir)) {
    respond(false, array('error' => 'upload_dir_not_writable'), 500);
}

$targetFs  = $uploadDir . $user . '.jpg';
$targetUrl = '/img/users/' . $user . '.jpg';

// ===== REPLACE LOGIC =====
$replaced = file_exists($targetFs);

// Если файл есть — удаляем явно (чтобы не было проблем с правами)
if ($replaced) {
    @unlink($targetFs);
}

// Сохраняем новый
if (!move_uploaded_file($f['tmp_name'], $targetFs)) {
    respond(false, array(
        'error' => 'cannot_save_file',
        'path'  => $targetFs
    ), 500);
}

@chmod($targetFs, 0644);

// Контроль
if (!file_exists($targetFs)) {
    respond(false, array(
        'error' => 'file_not_found_after_save',
        'path' => $targetFs
    ), 500);
}

// ===== OK =====
respond(true, array(
    'user'     => $user,
    'url'      => $targetUrl,
    'replaced' => $replaced,
    'size'     => (int)filesize($targetFs),
    'w'        => $w,
    'h'        => $h
), 200);
