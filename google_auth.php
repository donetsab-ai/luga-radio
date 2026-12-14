<?php
ini_set('display_errors', 0);
error_reporting(E_ALL);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

function google_auth_respond($status, $payload)
{
    $messages = array(
        400 => 'Bad Request',
        401 => 'Unauthorized',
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

function google_auth_secure_random($length)
{
    if (function_exists('random_bytes')) {
        try {
            return random_bytes($length);
        } catch (Exception $error) {
            return false;
        }
    }
    if (function_exists('openssl_random_pseudo_bytes')) {
        $strong = false;
        $bytes = openssl_random_pseudo_bytes($length, $strong);
        if ($bytes !== false && $strong) {
            return $bytes;
        }
    }
    return false;
}

function google_auth_safe_equals($known, $given)
{
    if (strlen($known) !== strlen($given)) {
        return false;
    }
    $difference = 0;
    for ($i = 0; $i < strlen($known); $i++) {
        $difference |= ord($known[$i]) ^ ord($given[$i]);
    }
    return $difference === 0;
}

function google_auth_next_suffix($suffix)
{
    $index = strlen($suffix) - 1;
    while ($index >= 0 && $suffix[$index] === 'z') {
        $suffix[$index] = 'a';
        $index--;
    }
    if ($index < 0) {
        return 'a' . $suffix;
    }
    $suffix[$index] = chr(ord($suffix[$index]) + 1);
    return $suffix;
}

if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    google_auth_respond(405, array('error' => 'method_not_allowed'));
}

$contentType = isset($_SERVER['CONTENT_TYPE']) ? strtolower(trim($_SERVER['CONTENT_TYPE'])) : '';
if (!preg_match('/^application\/json(?:\s*;|$)/', $contentType)) {
    google_auth_respond(415, array('error' => 'json_required'));
}

if (isset($_SERVER['HTTP_ORIGIN'])) {
    if (!isset($_SERVER['HTTP_HOST'])) {
        google_auth_respond(400, array('error' => 'invalid_origin'));
    }
    $originHost = parse_url($_SERVER['HTTP_ORIGIN'], PHP_URL_HOST);
    $requestHost = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST']));
    if (!$originHost || strtolower($originHost) !== $requestHost) {
        google_auth_respond(400, array('error' => 'invalid_origin'));
    }
}

$clientId = getenv('GOOGLE_CLIENT_ID');
if (!is_string($clientId) || trim($clientId) === '') {
    $clientId = getenv('LRADIO_GMAIL_CLIENT_ID');
}
if (!is_string($clientId) || trim($clientId) === '') {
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
        $configContents = file_get_contents($configFile);
        $savedConfig = $configContents === false ? null : json_decode($configContents, true);
        if (is_array($savedConfig) && isset($savedConfig['client_id']) &&
                is_string($savedConfig['client_id']) && trim($savedConfig['client_id']) !== '') {
            $clientId = trim($savedConfig['client_id']);
            break;
        }
    }
}
if (!is_string($clientId) || trim($clientId) === '') {
    google_auth_respond(503, array('error' => 'google_sign_in_not_configured'));
}
$clientId = trim($clientId);

$input = json_decode(file_get_contents('php://input'), true);
$credential = is_array($input) && isset($input['credential']) ?
    trim((string)$input['credential']) : '';
$nonce = is_array($input) && isset($input['nonce']) ? (string)$input['nonce'] : '';
if ($credential === '' || strlen($credential) > 12000 ||
        !preg_match('/^[a-f0-9]{64}$/', $nonce)) {
    google_auth_respond(400, array('error' => 'invalid_request'));
}
if (!function_exists('curl_init')) {
    google_auth_respond(503, array('error' => 'google_verification_unavailable'));
}

$verificationUrl = 'https://oauth2.googleapis.com/tokeninfo?id_token=' . rawurlencode($credential);
$curl = curl_init($verificationUrl);
if (!$curl) {
    google_auth_respond(503, array('error' => 'google_verification_unavailable'));
}
curl_setopt_array($curl, array(
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 4,
    CURLOPT_TIMEOUT => 8,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_SSL_VERIFYHOST => 2
));
$verificationBody = curl_exec($curl);
$verificationStatus = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
$verificationError = curl_errno($curl);
curl_close($curl);

if ($verificationBody === false || $verificationError !== 0) {
    google_auth_respond(503, array('error' => 'google_verification_unavailable'));
}
$claims = json_decode($verificationBody, true);
if ($verificationStatus !== 200 || !is_array($claims) ||
        !isset($claims['aud'], $claims['iss'], $claims['exp'], $claims['sub'],
            $claims['email'], $claims['email_verified'], $claims['nonce']) ||
        $claims['aud'] !== $clientId ||
        (isset($claims['azp']) && $claims['azp'] !== $clientId) ||
        !is_string($claims['nonce']) || !google_auth_safe_equals($nonce, $claims['nonce']) ||
        !in_array($claims['iss'], array('accounts.google.com', 'https://accounts.google.com'), true) ||
        !is_numeric($claims['exp']) || (int)$claims['exp'] <= time() ||
        !is_string($claims['sub']) || $claims['sub'] === '' || strlen($claims['sub']) > 255 ||
        !is_string($claims['email']) || !filter_var($claims['email'], FILTER_VALIDATE_EMAIL) ||
        strlen($claims['email']) > 254 ||
        !in_array($claims['email_verified'], array(true, 'true', 1, '1'), true)) {
    google_auth_respond(401, array('error' => 'invalid_google_credential'));
}

$documentRoot = isset($_SERVER['DOCUMENT_ROOT']) ? rtrim($_SERVER['DOCUMENT_ROOT'], '/\\') : '';
$dataDirectory = $documentRoot . '/data';
$usersFile = $dataDirectory . '/log_base.txt';
$tokensDirectory = $dataDirectory . '/playlists';
$tokensFile = $tokensDirectory . '/tokens.txt';
if ($documentRoot === '' || !is_file($usersFile) || !is_readable($usersFile) ||
        !is_writable($usersFile)) {
    google_auth_respond(503, array('error' => 'account_storage_unavailable'));
}
if (!is_dir($tokensDirectory) && !@mkdir($tokensDirectory, 0755, true) && !is_dir($tokensDirectory)) {
    google_auth_respond(503, array('error' => 'account_storage_unavailable'));
}

$randomToken = google_auth_secure_random(40);
$randomPassword = google_auth_secure_random(32);
if ($randomToken === false || $randomPassword === false) {
    google_auth_respond(503, array('error' => 'secure_random_unavailable'));
}
$token = bin2hex($randomToken);
$generatedPassword = bin2hex($randomPassword);

$userHandle = fopen($usersFile, 'c+');
if (!$userHandle || !flock($userHandle, LOCK_EX)) {
    if ($userHandle) {
        fclose($userHandle);
    }
    google_auth_respond(503, array('error' => 'account_storage_unavailable'));
}
$tokenHandle = fopen($tokensFile, 'c+');
if (!$tokenHandle || !flock($tokenHandle, LOCK_EX)) {
    if ($tokenHandle) {
        fclose($tokenHandle);
    }
    flock($userHandle, LOCK_UN);
    fclose($userHandle);
    google_auth_respond(503, array('error' => 'account_storage_unavailable'));
}

$userStats = fstat($userHandle);
$tokenStats = fstat($tokenHandle);
if (!is_array($userStats) || !isset($userStats['size']) ||
        !is_array($tokenStats) || !isset($tokenStats['size'])) {
    flock($tokenHandle, LOCK_UN);
    fclose($tokenHandle);
    flock($userHandle, LOCK_UN);
    fclose($userHandle);
    google_auth_respond(503, array('error' => 'account_storage_unavailable'));
}

$originalUsersSize = $userStats['size'];
$originalTokensSize = $tokenStats['size'];
rewind($userHandle);
$userContents = stream_get_contents($userHandle);
if ($userContents === false) {
    flock($tokenHandle, LOCK_UN);
    fclose($tokenHandle);
    flock($userHandle, LOCK_UN);
    fclose($userHandle);
    google_auth_respond(503, array('error' => 'account_storage_unavailable'));
}

$username = '';
$level = 0;
$emailLower = strtolower($claims['email']);
$lines = preg_split("/\r\n|\n|\r/", $userContents);
$usernameTaken = array();
$emailMatches = 0;
foreach ($lines as $line) {
    if ($line === '') {
        continue;
    }
    $fields = explode('|', $line);
    if (isset($fields[0])) {
        $usernameTaken[strtolower(trim($fields[0]))] = true;
    }
    if (isset($fields[3]) && strtolower(trim($fields[3])) === $emailLower) {
        $emailMatches++;
        if ($emailMatches === 1 && isset($fields[0]) &&
                preg_match('/^[A-Za-z0-9._@-]{1,80}$/', trim($fields[0]))) {
            $username = trim($fields[0]);
            $level = isset($fields[2]) ? (int)trim($fields[2]) : 0;
        }
    }
}

if ($emailMatches > 1 || ($emailMatches === 1 && $username === '')) {
    flock($tokenHandle, LOCK_UN);
    fclose($tokenHandle);
    flock($userHandle, LOCK_UN);
    fclose($userHandle);
    google_auth_respond(409, array('error' => 'account_email_conflict'));
}

$createdAccount = false;
if ($username === '') {
    $emailParts = explode('@', $claims['email']);
    $localPart = strtolower($emailParts[0]);
    $base = preg_replace('/[^a-z0-9_]/', '_', $localPart);
    $base = trim(preg_replace('/_+/', '_', $base), '_');
    if (strlen($base) < 3) {
        $base = 'user';
    }
    $base = substr($base, 0, 30);
    $username = $base;
    if (isset($usernameTaken[strtolower($username)])) {
        $suffix = 'a';
        do {
            if (strlen($suffix) > 26) {
                flock($tokenHandle, LOCK_UN);
                fclose($tokenHandle);
                flock($userHandle, LOCK_UN);
                fclose($userHandle);
                google_auth_respond(409, array('error' => 'username_unavailable'));
            }
            $username = rtrim(substr($base, 0, 29 - strlen($suffix)), '_') . '_' . $suffix;
            if (!isset($usernameTaken[strtolower($username)])) {
                break;
            }
            $suffix = google_auth_next_suffix($suffix);
        } while (true);
    }

    $now = time();
    $record = $username . '|' . $generatedPassword . '|0|' . $claims['email'] . '|' .
        $now . '|' . $now . "||\n";
    if (fseek($userHandle, 0, SEEK_END) !== 0 || fwrite($userHandle, $record) !== strlen($record)) {
        ftruncate($userHandle, $originalUsersSize);
        fflush($userHandle);
        flock($tokenHandle, LOCK_UN);
        fclose($tokenHandle);
        flock($userHandle, LOCK_UN);
        fclose($userHandle);
        google_auth_respond(503, array('error' => 'account_storage_unavailable'));
    }
    $createdAccount = true;
}

$expiresAt = time() + 30 * 24 * 3600;
$tokenRecord = $token . '|' . $username . '|' . $expiresAt . "\n";
if (fseek($tokenHandle, 0, SEEK_END) !== 0 ||
        fwrite($tokenHandle, $tokenRecord) !== strlen($tokenRecord)) {
    ftruncate($tokenHandle, $originalTokensSize);
    fflush($tokenHandle);
    if ($createdAccount) {
        ftruncate($userHandle, $originalUsersSize);
        fflush($userHandle);
    }
    flock($tokenHandle, LOCK_UN);
    fclose($tokenHandle);
    flock($userHandle, LOCK_UN);
    fclose($userHandle);
    google_auth_respond(503, array('error' => 'account_storage_unavailable'));
}
fflush($tokenHandle);
fflush($userHandle);
flock($tokenHandle, LOCK_UN);
fclose($tokenHandle);
flock($userHandle, LOCK_UN);
fclose($userHandle);

google_auth_respond(200, array(
    'ok' => true,
    'token' => $token,
    'username' => $username,
    'level' => $level,
    'expires_at' => $expiresAt,
    'created' => $createdAccount
));
