<?php
ini_set('display_errors', 0);
error_reporting(E_ALL);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

function registration_respond($status, $payload)
{
    $messages = array(
        400 => 'Bad Request',
        405 => 'Method Not Allowed',
        409 => 'Conflict',
        415 => 'Unsupported Media Type',
        500 => 'Internal Server Error',
        503 => 'Service Unavailable'
    );
    $message = isset($messages[$status]) ? $messages[$status] : 'OK';
    header('HTTP/1.1 ' . $status . ' ' . $message);
    echo json_encode($payload);
    exit;
}

if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    registration_respond(405, array('error' => 'method_not_allowed'));
}

$contentType = isset($_SERVER['CONTENT_TYPE']) ? strtolower(trim($_SERVER['CONTENT_TYPE'])) : '';
if (!preg_match('/^application\/json(?:\s*;|$)/', $contentType)) {
    registration_respond(415, array('error' => 'json_required'));
}

if (isset($_SERVER['HTTP_ORIGIN'])) {
    if (!isset($_SERVER['HTTP_HOST'])) {
        registration_respond(400, array('error' => 'invalid_origin'));
    }
    $originHost = parse_url($_SERVER['HTTP_ORIGIN'], PHP_URL_HOST);
    $requestHost = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST']));
    if (!$originHost || strtolower($originHost) !== $requestHost) {
        registration_respond(400, array('error' => 'invalid_origin'));
    }
}

$rawBody = file_get_contents('php://input');
$input = json_decode($rawBody, true);
if (!is_array($input)) {
    registration_respond(400, array('error' => 'invalid_request'));
}

$username = isset($input['username']) ? trim((string)$input['username']) : '';
$email = isset($input['email']) ? trim((string)$input['email']) : '';
$password = isset($input['password']) ? (string)$input['password'] : '';

if (!preg_match('/^[A-Za-z0-9_]{3,30}$/', $username)) {
    registration_respond(400, array('error' => 'invalid_username'));
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
    registration_respond(400, array('error' => 'invalid_email'));
}
if (strlen($password) < 8 || strlen($password) > 128 || strpos($password, '|') !== false ||
        strpos($password, "\r") !== false || strpos($password, "\n") !== false) {
    registration_respond(400, array('error' => 'invalid_password'));
}

$documentRoot = isset($_SERVER['DOCUMENT_ROOT']) ? rtrim($_SERVER['DOCUMENT_ROOT'], '/\\') : '';
$usersFile = $documentRoot . '/data/log_base.txt';
if ($documentRoot === '' || !is_file($usersFile) || !is_readable($usersFile) || !is_writable($usersFile)) {
    registration_respond(503, array('error' => 'account_storage_unavailable'));
}

$handle = fopen($usersFile, 'c+');
if (!$handle || !flock($handle, LOCK_EX)) {
    if ($handle) {
        fclose($handle);
    }
    registration_respond(503, array('error' => 'account_storage_unavailable'));
}

$fileStats = fstat($handle);
if (!is_array($fileStats) || !isset($fileStats['size'])) {
    flock($handle, LOCK_UN);
    fclose($handle);
    registration_respond(503, array('error' => 'account_storage_unavailable'));
}
$originalSize = $fileStats['size'];
rewind($handle);
$contents = stream_get_contents($handle);
$lines = preg_split("/\r\n|\n|\r/", (string)$contents);
$emailLower = strtolower($email);

foreach ($lines as $line) {
    if ($line === '') {
        continue;
    }
    $fields = explode('|', $line);
    if (isset($fields[0]) && trim($fields[0]) === $username) {
        flock($handle, LOCK_UN);
        fclose($handle);
        registration_respond(409, array('error' => 'username_taken'));
    }
    if (isset($fields[3]) && strtolower(trim($fields[3])) === $emailLower) {
        flock($handle, LOCK_UN);
        fclose($handle);
        registration_respond(409, array('error' => 'email_taken'));
    }
}

$now = time();
$record = $username . '|' . $password . '|0|' . $email . '|' . $now . '|' . $now . "||\n";
if (fseek($handle, 0, SEEK_END) !== 0) {
    flock($handle, LOCK_UN);
    fclose($handle);
    registration_respond(503, array('error' => 'account_storage_unavailable'));
}
$written = fwrite($handle, $record);
if ($written !== strlen($record)) {
    ftruncate($handle, $originalSize);
}
fflush($handle);
flock($handle, LOCK_UN);
fclose($handle);

if ($written !== strlen($record)) {
    registration_respond(503, array('error' => 'account_storage_unavailable'));
}

registration_respond(201, array('ok' => true, 'username' => $username));
