<?php
ini_set('display_errors', 0);
error_reporting(E_ALL);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

function contact_respond($status, $ok, $message, $code = null, $details = null)
{
    $reasons = array(
        400 => 'Bad Request',
        405 => 'Method Not Allowed',
        429 => 'Too Many Requests',
        500 => 'Internal Server Error',
        503 => 'Service Unavailable'
    );
    if (function_exists('http_response_code')) {
        http_response_code($status);
    } else {
        $reason = isset($reasons[$status]) ? $reasons[$status] : 'Error';
        header('HTTP/1.1 ' . (int)$status . ' ' . $reason);
    }
    $response = array('ok' => $ok, 'message' => $message);
    if ($code !== null) {
        $response['code'] = $code;
    }
    if ($details !== null) {
        $response['details'] = $details;
    }
    echo json_encode($response);
    exit;
}

function contact_gmail_config(&$missingKeys)
{
    $config = array();
    $configFiles = array();
    $documentRoot = isset($_SERVER['DOCUMENT_ROOT']) ? rtrim($_SERVER['DOCUMENT_ROOT'], '/\\') : '';
    if ($documentRoot !== '') {
        $configFiles[] = $documentRoot . '/data/gmail_oauth.json';
    }
    $configFiles[] = __DIR__ . '/data/gmail_oauth.json';
    $configFiles[] = __DIR__ . '/OLD/data/gmail_oauth.json';
    foreach ($configFiles as $configFile) {
        if (!is_readable($configFile)) {
            continue;
        }
        $contents = file_get_contents($configFile);
        $savedConfig = $contents === false ? null : json_decode($contents, true);
        if (is_array($savedConfig)) {
            foreach ($savedConfig as $key => $value) {
                if ((!isset($config[$key]) || trim((string)$config[$key]) === '') &&
                        is_scalar($value) && trim((string)$value) !== '') {
                    $config[$key] = $value;
                }
            }
        }
    }

    $refreshTokenFiles = array();
    if ($documentRoot !== '') {
        $refreshTokenFiles[] = $documentRoot . '/data/refresh_token.txt';
    }
    $refreshTokenFiles[] = __DIR__ . '/data/refresh_token.txt';
    $refreshTokenFiles[] = __DIR__ . '/OLD/data/refresh_token.txt';
    foreach ($refreshTokenFiles as $refreshTokenFile) {
        if (!is_readable($refreshTokenFile)) {
            continue;
        }
        $refreshToken = file_get_contents($refreshTokenFile);
        if ($refreshToken !== false) {
            $refreshToken = trim($refreshToken);
            $tokenResponse = json_decode($refreshToken, true);
            if (is_array($tokenResponse) && isset($tokenResponse['refresh_token']) &&
                    is_string($tokenResponse['refresh_token'])) {
                $refreshToken = trim($tokenResponse['refresh_token']);
            }
            if ($refreshToken !== '' && strlen($refreshToken) <= 4096 &&
                    !preg_match('/[\x00-\x20\x7f]/', $refreshToken)) {
                $config['refresh_token'] = $refreshToken;
                break;
            }
        }
    }

    $environmentKeys = array(
        'client_id' => 'LRADIO_GMAIL_CLIENT_ID',
        'client_secret' => 'LRADIO_GMAIL_CLIENT_SECRET',
        'refresh_token' => 'LRADIO_GMAIL_REFRESH_TOKEN',
        'from_email' => 'LRADIO_GMAIL_FROM_EMAIL',
        'from_name' => 'LRADIO_GMAIL_FROM_NAME'
    );
    foreach ($environmentKeys as $key => $environmentKey) {
        $value = getenv($environmentKey);
        if ((!isset($config[$key]) || trim((string)$config[$key]) === '') &&
                $value !== false && $value !== '') {
            $config[$key] = $value;
        }
    }

    $config['client_id'] = isset($config['client_id']) ? trim((string)$config['client_id']) : '';
    $config['client_secret'] = isset($config['client_secret']) ? trim((string)$config['client_secret']) : '';
    $config['refresh_token'] = isset($config['refresh_token']) ? trim((string)$config['refresh_token']) : '';
    $config['from_email'] = isset($config['from_email']) ? trim((string)$config['from_email']) : '';
    $config['from_name'] = isset($config['from_name']) ? trim((string)$config['from_name']) : 'LRadio';

    $missingKeys = array();
    foreach (array('client_id', 'client_secret', 'refresh_token') as $requiredKey) {
        if ($config[$requiredKey] === '') {
            $missingKeys[] = $requiredKey;
        }
    }
    if (!filter_var($config['from_email'], FILTER_VALIDATE_EMAIL)) {
        $missingKeys[] = $config['from_email'] === '' ? 'from_email' : 'from_email_invalid';
    }
    if (preg_match('/[\r\n]/', $config['from_name'])) {
        $missingKeys[] = 'from_name_invalid';
    }
    if ($missingKeys) {
        return false;
    }

    return $config;
}

function contact_gmail_post($url, $headers, $body, &$httpStatus)
{
    if (!function_exists('curl_init')) {
        $httpStatus = 0;
        return false;
    }
    $handle = curl_init($url);
    if ($handle === false) {
        $httpStatus = 0;
        return false;
    }

    curl_setopt_array($handle, array(
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2
    ));
    $response = curl_exec($handle);
    $httpStatus = (int)curl_getinfo($handle, CURLINFO_HTTP_CODE);
    $ok = $response !== false;
    if (!$ok) {
        error_log('contact.php: Gmail API request failed: ' . curl_errno($handle));
    }

    return $ok ? $response : false;
}

function contact_gmail_access_token($config, &$failure)
{
    $failure = 'oauth';
    $response = contact_gmail_post(
        'https://oauth2.googleapis.com/token',
        array('Content-Type: application/x-www-form-urlencoded'),
        http_build_query(array(
            'client_id' => $config['client_id'],
            'client_secret' => $config['client_secret'],
            'refresh_token' => $config['refresh_token'],
            'grant_type' => 'refresh_token'
        )),
        $httpStatus
    );
    if ($response === false || $httpStatus < 200 || $httpStatus >= 300) {
        $errorData = is_string($response) ? json_decode($response, true) : null;
        $oauthError = is_array($errorData) && isset($errorData['error']) ?
            (string)$errorData['error'] : '';
        $safeErrors = array(
            'invalid_grant',
            'invalid_client',
            'unauthorized_client',
            'unsupported_grant_type',
            'invalid_request',
            'temporarily_unavailable',
            'access_denied'
        );
        $failure = in_array($oauthError, $safeErrors, true) ?
            'oauth_' . $oauthError : 'oauth_http_' . $httpStatus;
        return false;
    }
    $data = json_decode($response, true);
    if (!is_array($data) || empty($data['access_token'])) {
        $failure = 'oauth_response';
        return false;
    }
    return $data['access_token'];
}

function contact_gmail_send($accessToken, $config, $recipient, $replyTo, $subject, $body, &$failure)
{
    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $headers = array(
        'From: "' . addcslashes($config['from_name'], '\\"') . '" <' . $config['from_email'] . '>',
        'To: <' . $recipient . '>',
        'Reply-To: ' . $replyTo,
        'Subject: ' . $encodedSubject,
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: quoted-printable'
    );
    $rawMessage = implode("\r\n", $headers) . "\r\n\r\n" . quoted_printable_encode($body) . "\r\n";
    $rawMessage = str_replace(array('+', '/', '='), array('-', '_', ''), base64_encode($rawMessage));
    $failure = 'gmail_send';
    $response = contact_gmail_post(
        'https://gmail.googleapis.com/gmail/v1/users/me/messages/send',
        array(
            'Authorization: Bearer ' . $accessToken,
            'Content-Type: application/json'
        ),
        json_encode(array('raw' => $rawMessage)),
        $httpStatus
    );
    if ($response === false || $httpStatus < 200 || $httpStatus >= 300) {
        $failure = 'gmail_http_' . $httpStatus;
        return false;
    }
    $data = json_decode($response, true);
    if (!is_array($data) || empty($data['id'])) {
        $failure = 'gmail_response';
        return false;
    }
    $failure = '';
    return true;
}

if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    contact_respond(405, false, 'Only POST requests are accepted.');
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    contact_respond(400, false, 'Invalid request.');
}

if (isset($input['website']) && trim((string)$input['website']) !== '') {
    contact_respond(200, true, 'Your message has been sent.');
}

$name = isset($input['name']) ? trim((string)$input['name']) : '';
$email = isset($input['email']) ? trim((string)$input['email']) : '';
$subject = isset($input['subject']) ? trim((string)$input['subject']) : '';
$message = isset($input['message']) ? trim((string)$input['message']) : '';
if ($name === '' || $email === '' || $subject === '' || $message === '') {
    contact_respond(400, false, 'Please fill in your name, email, subject and message.');
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254 ||
        strlen($name) > 100 || strlen($subject) > 150 || strlen($message) > 5000 ||
        preg_match('/[\r\n]/', $name) || preg_match('/[\r\n]/', $subject)) {
    contact_respond(400, false, 'One or more fields are too long or invalid.');
}

$documentRoot = isset($_SERVER['DOCUMENT_ROOT']) ? rtrim($_SERVER['DOCUMENT_ROOT'], '/\\') : '';
$rateFile = $documentRoot !== '' ? $documentRoot . '/data/contact_rate.txt' : '';
$rateKey = function_exists('hash') ? hash('sha256', isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : 'unknown') : md5(isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : 'unknown');
$rateHandle = $rateFile !== '' ? @fopen($rateFile, 'c+') : false;
if (!$rateHandle || !flock($rateHandle, LOCK_EX)) {
    if ($rateHandle) {
        fclose($rateHandle);
    }
    contact_respond(503, false, 'The contact form is temporarily unavailable.');
}

$rateContent = stream_get_contents($rateHandle);
$rateLines = preg_split("/\r\n|\n|\r/", (string)$rateContent);
$now = time();
$recent = array();
$blocked = false;
foreach ($rateLines as $line) {
    $fields = explode('|', $line, 2);
    if (count($fields) < 2) {
        continue;
    }
    $savedTime = (int)$fields[1];
    if ($savedTime > $now - 86400) {
        $recent[] = $line;
    }
    if ($fields[0] === $rateKey && $savedTime > $now - 60) {
        $blocked = true;
    }
}
if ($blocked) {
    flock($rateHandle, LOCK_UN);
    fclose($rateHandle);
    contact_respond(429, false, 'Please wait a minute before sending another message.');
}

$recent[] = $rateKey . '|' . $now;
ftruncate($rateHandle, 0);
rewind($rateHandle);
fwrite($rateHandle, implode("\n", $recent) . "\n");
flock($rateHandle, LOCK_UN);
fclose($rateHandle);

$mailSubject = $subject;
$mailBody = "New message from the LUGA RADIO About page\n\n" .
    'Name: ' . $name . "\n" .
    'Email: ' . $email . "\n" .
    'Subject: ' . $subject . "\n\n" .
    $message . "\n";
$missingConfigKeys = array();
$gmailConfig = contact_gmail_config($missingConfigKeys);
if (!$gmailConfig) {
    error_log('contact.php: Gmail OAuth configuration is missing or invalid (' . implode(', ', $missingConfigKeys) . ').');
    contact_respond(
        503,
        false,
        'Email delivery is not configured. Please try again later.',
        'email_not_configured',
        array('missing' => $missingConfigKeys)
    );
}
$failure = '';
$accessToken = contact_gmail_access_token($gmailConfig, $failure);
if ($accessToken === false) {
    error_log('contact.php: Gmail OAuth failed at ' . $failure . '.');
    contact_respond(503, false, 'The email could not be sent right now. Please try again later.', $failure);
}
if (!contact_gmail_send($accessToken, $gmailConfig, 'lugaradiocyprus@gmail.com', $email, $mailSubject, $mailBody, $failure)) {
    error_log('contact.php: Gmail send failed at ' . $failure . '.');
    contact_respond(503, false, 'The email could not be sent right now. Please try again later.', $failure);
}

contact_respond(200, true, 'Your message has been sent.');