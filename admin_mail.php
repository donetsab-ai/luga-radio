<?php
// Admin e-mail endpoint: recipient list, image upload and batched sending.
// Deliberately small and separate from admin_tools.php so a stale admin_tools copy cannot
// break sending. Requires an admin bearer token.
ini_set('display_errors', 0);
error_reporting(E_ALL);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

function admin_mail_respond($status, $payload)
{
    $messages = array(400 => 'Bad Request', 401 => 'Unauthorized', 403 => 'Forbidden',
        405 => 'Method Not Allowed', 413 => 'Payload Too Large', 415 => 'Unsupported Media Type',
        500 => 'Internal Server Error', 503 => 'Service Unavailable');
    $message = isset($messages[$status]) ? $messages[$status] : 'OK';
    header('HTTP/1.1 ' . $status . ' ' . $message);
    echo json_encode($payload);
    exit;
}

function admin_mail_bearer()
{
    $authorization = '';
    if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
        $authorization = trim($_SERVER['HTTP_AUTHORIZATION']);
    } elseif (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        $authorization = trim($_SERVER['REDIRECT_HTTP_AUTHORIZATION']);
    } elseif (function_exists('getallheaders')) {
        $headers = getallheaders();
        if (isset($headers['Authorization'])) {
            $authorization = trim($headers['Authorization']);
        }
    }
    if (preg_match('/^Bearer\s+([A-Za-z0-9]+)$/i', $authorization, $match)) {
        return $match[1];
    }
    return '';
}

function admin_mail_fields($line)
{
    $fields = explode('|', trim($line));
    while (count($fields) < 7) {
        $fields[] = '';
    }
    $fields[0] = preg_replace('/^\xEF\xBB\xBF/', '', trim($fields[0]));
    return $fields;
}

$documentRoot = isset($_SERVER['DOCUMENT_ROOT']) ? rtrim($_SERVER['DOCUMENT_ROOT'], '/\\') : '';
if ($documentRoot === '') {
    admin_mail_respond(503, array('ok' => false, 'error' => 'document_root_unavailable'));
}
$dataDirectory = $documentRoot . '/data';
$tokensFile = $dataDirectory . '/playlists/tokens.txt';
$usersFile = $dataDirectory . '/log_base.txt';

$token = admin_mail_bearer();
if ($token === '') {
    admin_mail_respond(401, array('ok' => false, 'error' => 'authentication_required'));
}
if (!is_readable($tokensFile) || !is_readable($usersFile)) {
    admin_mail_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
}

$username = '';
foreach (file($tokensFile, FILE_IGNORE_NEW_LINES) as $line) {
    $fields = explode('|', trim($line));
    if (count($fields) >= 3 && trim($fields[0]) === $token) {
        if ((int)trim($fields[2]) < time()) {
            admin_mail_respond(401, array('ok' => false, 'error' => 'token_expired'));
        }
        $username = trim($fields[1]);
        break;
    }
}
if ($username === '') {
    admin_mail_respond(401, array('ok' => false, 'error' => 'invalid_token'));
}

$adminEmail = '';
$isAdmin = false;
$recipients = array();
foreach (file($usersFile, FILE_IGNORE_NEW_LINES) as $line) {
    if (trim($line) === '') {
        continue;
    }
    $fields = admin_mail_fields($line);
    $email = trim($fields[3]);
    if ($fields[0] === $username && (int)$fields[2] === 1) {
        $isAdmin = true;
        $adminEmail = $email;
    }
    if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $recipients[] = array('username' => $fields[0], 'email' => $email);
    }
}
if (!$isAdmin) {
    admin_mail_respond(403, array('ok' => false, 'error' => 'admin_required'));
}

require_once dirname(__FILE__) . '/inc/mailer.php';
$action = isset($_GET['action']) ? trim((string)$_GET['action']) : '';
$method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '';

if ($method === 'GET' && $action === 'list') {
    $missing = array();
    $configured = mailer_config($missing) !== false;
    admin_mail_respond(200, array('ok' => true, 'users' => $recipients,
        'configured' => $configured, 'missing' => $missing));
}

if ($method !== 'POST') {
    admin_mail_respond(405, array('ok' => false, 'error' => 'method_not_allowed'));
}
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    admin_mail_respond(400, array('ok' => false, 'error' => 'invalid_request'));
}
// The action normally arrives in the query string; a body field overrides it when present.
if (isset($input['action']) && trim((string)$input['action']) !== '') {
    $action = trim((string)$input['action']);
}

if ($action === 'image') {
    $encoded = isset($input['image']) && is_string($input['image']) ? $input['image'] : '';
    if (!preg_match('/^data:image\/(png|jpeg|jpg|gif|webp);base64,/i', $encoded, $match)) {
        admin_mail_respond(415, array('ok' => false, 'error' => 'invalid_image'));
    }
    $binary = base64_decode(substr($encoded, strlen($match[0])), true);
    if ($binary === false || strlen($binary) < 64 || strlen($binary) > 3000000) {
        admin_mail_respond(413, array('ok' => false, 'error' => 'invalid_image'));
    }
    $extension = strtolower($match[1]) === 'jpeg' ? 'jpg' : strtolower($match[1]);
    $directory = $dataDirectory . '/mail_images';
    if (!is_dir($directory) && !@mkdir($directory, 0755, true)) {
        admin_mail_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
    }
    $fileName = md5($binary . uniqid('', true)) . '.' . $extension;
    if (@file_put_contents($directory . '/' . $fileName, $binary) === false) {
        admin_mail_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
    }
    $https = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') ||
        (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower(trim($_SERVER['HTTP_X_FORWARDED_PROTO'])) === 'https') ||
        (isset($_SERVER['HTTP_X_FORWARDED_SSL']) && strtolower(trim($_SERVER['HTTP_X_FORWARDED_SSL'])) === 'on');
    $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';
    // $dataDirectory is DOCUMENT_ROOT/data, so it is served from /data regardless of the script folder.
    admin_mail_respond(200, array('ok' => true,
        'url' => ($https ? 'https://' : 'http://') . $host . '/data/mail_images/' . $fileName));
}

// One test copy to the signed-in admin.
if ($action === 'test') {
    if ($adminEmail === '' || !filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
        admin_mail_respond(400, array('ok' => false, 'error' => 'admin_email_missing'));
    }
    $missing = array();
    $config = mailer_config($missing);
    if (!$config) {
        admin_mail_respond(503, array('ok' => false, 'error' => 'email_not_configured', 'missing' => $missing));
    }
    $failure = '';
    $accessToken = mailer_access_token($config, $failure);
    if ($accessToken === false) {
        admin_mail_respond(503, array('ok' => false, 'error' => 'email_delivery_failed', 'reason' => $failure));
    }
    $subject = isset($input['subject']) && trim((string)$input['subject']) !== ''
        ? trim((string)$input['subject']) : 'LUGA RADIO test';
    $html = isset($input['html']) && trim(strip_tags((string)$input['html'])) !== ''
        ? (string)$input['html'] : '<p>Test message from the LUGA RADIO admin panel.</p>';
    $body = mailer_template(mailer_clean_html($html), $subject);
    if (!mailer_send($accessToken, $config, $adminEmail, '[TEST] ' . $subject, $body, $failure)) {
        @file_put_contents($dataDirectory . '/mail_debug.log',
            date('Y-m-d H:i:s') . ' test ' . $adminEmail . ' ' . $failure . "\n", FILE_APPEND);
        admin_mail_respond(503, array('ok' => false, 'error' => 'email_delivery_failed', 'reason' => $failure));
    }
    admin_mail_respond(200, array('ok' => true, 'email' => $adminEmail));
}

// Batched sending: 8 addresses per request.
if ($action === 'send') {
    $subject = isset($input['subject']) ? trim((string)$input['subject']) : '';
    $html = isset($input['html']) ? (string)$input['html'] : '';
    $sendAll = !empty($input['all']);
    $offset = isset($input['offset']) ? max(0, (int)$input['offset']) : 0;
    if ($subject === '' || trim(strip_tags($html)) === '') {
        admin_mail_respond(400, array('ok' => false, 'error' => 'empty_message'));
    }
    if (strlen($subject) > 180) {
        admin_mail_respond(400, array('ok' => false, 'error' => 'subject_too_long'));
    }
    if (strlen($html) > 400000) {
        admin_mail_respond(413, array('ok' => false, 'error' => 'message_too_large'));
    }
    $wanted = array();
    if (!$sendAll && isset($input['recipients']) && is_array($input['recipients'])) {
        foreach ($input['recipients'] as $name) {
            $wanted[strtolower(trim((string)$name))] = true;
        }
    }
    $list = array();
    foreach ($recipients as $row) {
        if ($sendAll || isset($wanted[strtolower($row['username'])])) {
            $list[] = $row['email'];
        }
    }
    $total = count($list);
    if ($total === 0) {
        admin_mail_respond(400, array('ok' => false, 'error' => 'no_recipients'));
    }
    $slice = array_slice($list, $offset, 8);
    $missing = array();
    $config = mailer_config($missing);
    if (!$config) {
        admin_mail_respond(503, array('ok' => false, 'error' => 'email_not_configured', 'missing' => $missing));
    }
    $failure = '';
    $accessToken = mailer_access_token($config, $failure);
    if ($accessToken === false) {
        admin_mail_respond(503, array('ok' => false, 'error' => 'email_delivery_failed', 'reason' => $failure));
    }
    set_time_limit(60);
    $body = mailer_template(mailer_clean_html($html), $subject);
    $sent = 0;
    $failed = array();
    $sentTo = array();
    foreach ($slice as $email) {
        if (mailer_send($accessToken, $config, $email, $subject, $body, $failure)) {
            $sent++;
            $sentTo[] = $email;
        } else {
            $failed[] = array('email' => $email, 'error' => $failure);
        }
        @file_put_contents($dataDirectory . '/mail_debug.log',
            date('Y-m-d H:i:s') . ' ' . $email . ' ' . ($failure === '' ? 'ok' : $failure) . "\n", FILE_APPEND);
    }
    $next = $offset + count($slice);
    admin_mail_respond(200, array('ok' => true, 'sent' => $sent, 'sent_to' => $sentTo,
        'failed' => $failed, 'total' => $total, 'offset' => $next, 'done' => $next >= $total));
}

admin_mail_respond(400, array('ok' => false, 'error' => 'unknown_action'));
