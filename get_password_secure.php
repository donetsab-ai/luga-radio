<?php
@error_reporting(0);
@ini_set('display_errors', '0');
if (!ob_get_level()) { @ob_start(); }

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

function log_line($s) {
    $logDir = pw_data_dir();
    if (!is_dir($logDir)) { @mkdir($logDir, 0755, true); }
    $logFile = $logDir . '/mail_debug.log';
    $ts = date('Y-m-d H:i:s');
    @file_put_contents($logFile, "[$ts] $s\n", FILE_APPEND);
}

function respond($ok, $mailSent = null, $error = null, $debug = null) {
    while (ob_get_level() > 0) { @ob_end_clean(); }
    $resp = array('ok' => (bool)$ok);
    $resp['ver'] = 'gmail_smtp_pipe_v1';
    if ($mailSent !== null) $resp['mail_sent'] = (bool)$mailSent;
    if ($error !== null && $error !== '') $resp['error'] = $error;
    if ($debug !== null) $resp['debug'] = $debug;
    echo json_encode($resp);
    exit;
}

// -------------------- CONFIG --------------------
$EXPECTED_KEY = 'QaZwSxEdC1209';

// The data directory lives at the document root; these scripts may sit in a sub-folder.
// If several candidates exist, the biggest users file wins (a stale copy may be left over).
function pw_data_dir() {
    $dirs = array();
    if (!empty($_SERVER['DOCUMENT_ROOT'])) {
        $dirs[] = rtrim($_SERVER['DOCUMENT_ROOT'], '/\\') . '/data';
    }
    $dirs[] = __DIR__ . '/data';
    $dirs[] = dirname(__DIR__) . '/data';
    $best = '';
    $bestSize = -1;
    foreach ($dirs as $dir) {
        $file = $dir . '/log_base.txt';
        if (!is_file($file)) {
            continue;
        }
        $size = @filesize($file);
        if ($size !== false && $size > $bestSize) {
            $bestSize = $size;
            $best = $dir;
        }
    }
    if ($best !== '') {
        return $best;
    }
    foreach ($dirs as $dir) {
        if (is_dir($dir)) {
            return $dir;
        }
    }
    return __DIR__ . '/data';
}

$BASE_FILE = pw_data_dir() . '/log_base.txt';

// SMTP Gmail
$SMTP_HOST = 'smtp.gmail.com';
$SMTP_PORT = 587; // STARTTLS
$SMTP_USER = 'lugaradiocyprus@gmail.com';
$SMTP_PASS = 'yuql rrku susf qtet';

// От кого отправляем
$MAIL_FROM = 'lugaradiocyprus@gmail.com';
$MAIL_FROM_NAME = 'LRadio';

// -------------------- SMTP --------------------
function smtp_read($fp) {
    $data = '';
    while (!feof($fp)) {
        $line = fgets($fp, 515);
        if ($line === false) break;
        $data .= $line;
        if (preg_match('/^\d{3}\s/', $line)) break;
    }
    return $data;
}
function smtp_cmd($fp, $cmd, $expectCode = null) {
    if ($cmd !== null) fwrite($fp, $cmd . "\r\n");
    $resp = smtp_read($fp);
    if ($expectCode !== null) {
        if (!preg_match('/^' . preg_quote((string)$expectCode, '/') . '/m', $resp)) {
            return array(false, $resp);
        }
    }
    return array(true, $resp);
}
function smtp_connect($host, $port) {
    $timeout = 20;
    $errno = 0; $errstr = '';

    $useImplicitSSL = ((int)$port === 465);
    $transport = $useImplicitSSL ? 'ssl://' : '';

    $fp = @fsockopen($transport . $host, (int)$port, $errno, $errstr, $timeout);
    if (!$fp) return array(false, null, "connect_failed:$errno:$errstr");

    stream_set_timeout($fp, $timeout);
    $banner = smtp_read($fp);
    if (!preg_match('/^220/m', $banner)) {
        fclose($fp);
        return array(false, null, "bad_banner");
    }
    return array(true, $fp, null);
}

function smtp_send_mail($host, $port, $user, $pass, $fromEmail, $fromName, $toEmail, $subject, $body, &$debugOut) {
    $debugOut = array();

    list($ok, $fp, $err) = smtp_connect($host, $port);
    if (!$ok) { $debugOut[] = "connect_err=$err"; return false; }

    list($okEhlo, $respEhlo) = smtp_cmd($fp, "EHLO lradio.in", 250);
    $debugOut[] = "EHLO=" . trim($respEhlo);
    if (!$okEhlo) { smtp_cmd($fp, "QUIT", 221); fclose($fp); return false; }

    if ((int)$port === 587) {
        list($okTls, $respTls) = smtp_cmd($fp, "STARTTLS", 220);
        $debugOut[] = "STARTTLS=" . trim($respTls);
        if (!$okTls) { smtp_cmd($fp, "QUIT", 221); fclose($fp); return false; }

        $cryptoOk = @stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
        $debugOut[] = "TLS=" . ($cryptoOk ? "on" : "fail");
        if (!$cryptoOk) { smtp_cmd($fp, "QUIT", 221); fclose($fp); return false; }

        list($okEhlo2, $respEhlo2) = smtp_cmd($fp, "EHLO lradio.in", 250);
        $debugOut[] = "EHLO2=" . trim($respEhlo2);
        if (!$okEhlo2) { smtp_cmd($fp, "QUIT", 221); fclose($fp); return false; }
    }

    list($okA, $respA) = smtp_cmd($fp, "AUTH LOGIN", 334);
    $debugOut[] = "AUTH=" . trim($respA);
    if (!$okA) { smtp_cmd($fp, "QUIT", 221); fclose($fp); return false; }

    list($okU, $respU) = smtp_cmd($fp, base64_encode($user), 334);
    $debugOut[] = "AUTH_USER=" . trim($respU);
    if (!$okU) { smtp_cmd($fp, "QUIT", 221); fclose($fp); return false; }

    list($okP, $respP) = smtp_cmd($fp, base64_encode($pass), 235);
    $debugOut[] = "AUTH_PASS=" . trim($respP);
    if (!$okP) { smtp_cmd($fp, "QUIT", 221); fclose($fp); return false; }

    list($okMF, $respMF) = smtp_cmd($fp, "MAIL FROM:<$fromEmail>", 250);
    $debugOut[] = "MAIL_FROM=" . trim($respMF);
    if (!$okMF) { smtp_cmd($fp, "QUIT", 221); fclose($fp); return false; }

    list($okRT, $respRT) = smtp_cmd($fp, "RCPT TO:<$toEmail>", 250);
    $debugOut[] = "RCPT_TO=" . trim($respRT);
    if (!$okRT) { smtp_cmd($fp, "QUIT", 221); fclose($fp); return false; }

    list($okDT, $respDT) = smtp_cmd($fp, "DATA", 354);
    $debugOut[] = "DATA=" . trim($respDT);
    if (!$okDT) { smtp_cmd($fp, "QUIT", 221); fclose($fp); return false; }

    $headers = array(
        "From: " . ($fromName ? ("\"" . addslashes($fromName) . "\" ") : "") . "<$fromEmail>",
        "To: <$toEmail>",
        "Subject: " . $subject,
        "MIME-Version: 1.0",
        "Content-Type: text/plain; charset=UTF-8",
        "Content-Transfer-Encoding: 8bit"
    );
    $data = implode("\r\n", $headers) . "\r\n\r\n" . $body . "\r\n";
    fwrite($fp, $data . ".\r\n");

    $respEnd = smtp_read($fp);
    $debugOut[] = "DATA_END=" . trim($respEnd);
    if (!preg_match('/^250/m', $respEnd)) {
        smtp_cmd($fp, "QUIT", 221); fclose($fp);
        return false;
    }

    smtp_cmd($fp, "QUIT", 221);
    fclose($fp);
    return true;
}

// -------------------- REQUEST --------------------
$key   = isset($_POST['key']) ? trim($_POST['key']) : '';
$query = isset($_POST['query']) ? trim($_POST['query']) : '';
$debugFlag = (isset($_POST['debug']) && trim($_POST['debug']) === '1');

if ($key !== $EXPECTED_KEY) respond(false, null, 'bad_key');
if ($query === '') respond(false, null, 'empty_query');
if (!file_exists($BASE_FILE)) respond(false, null, 'base_not_found');

$lines = @file($BASE_FILE, FILE_IGNORE_NEW_LINES);
if (!$lines) respond(false, null, 'base_read_error');

$qLower = function_exists('mb_strtolower') ? mb_strtolower($query, 'UTF-8') : strtolower($query);

$foundUser = null; $foundEmail = null; $foundPass = null;
$checked = 0;

foreach ($lines as $line) {
    $line = trim($line);
    if ($line === '') continue;

    // user|pass|type|email|reg_ts|last_ts|country|
    $parts = explode('|', $line);
    if (count($parts) < 4) continue;

    $u = trim($parts[0]);
    $p = (string)$parts[1];
    $e = trim($parts[3]);

    if ($u === '' || $e === '') continue;

    $checked++;

    $uLower = function_exists('mb_strtolower') ? mb_strtolower($u, 'UTF-8') : strtolower($u);
    $eLower = function_exists('mb_strtolower') ? mb_strtolower($e, 'UTF-8') : strtolower($e);

    if ($qLower === $uLower || $qLower === $eLower) {
        $foundUser = $u; $foundEmail = $e; $foundPass = $p;
        break;
    }
}

if ($foundEmail === null || $foundPass === null) {
    if ($debugFlag) respond(true, false, 'not_found', array('query' => $query, 'checked' => $checked,
        'lines' => count($lines), 'file' => $BASE_FILE));
    respond(true, false, null);
}

$to = $foundEmail;
$subject = 'LRadio password reminder';
$body = "Hello " . $foundUser . ",\n\nYour password is: " . $foundPass . "\n\nRegards,\nLRadio";

require_once __DIR__ . '/inc/mailer.php';
$mailOk = false;
$mailDbg = array();
$missingKeys = array();
$mailerConfig = mailer_config($missingKeys);
if (!$mailerConfig) {
    $mailDbg[] = 'config_missing=' . implode(',', $missingKeys);
} else {
    $mailFailure = '';
    $mailToken = mailer_access_token($mailerConfig, $mailFailure);
    if ($mailToken === false) {
        $mailDbg[] = 'token=' . $mailFailure;
    } else {
        $mailOk = mailer_send($mailToken, $mailerConfig, $to, $subject,
            mailer_template(mailer_simple_html($body), $subject), $mailFailure);
        if (!$mailOk) {
            $mailDbg[] = 'send=' . $mailFailure;
        }
    }
}

log_line("password user=" . $foundUser . " email=" . $foundEmail . " ok=" . ($mailOk ? "1" : "0") .
    " " . implode(" | ", $mailDbg));

if ($mailOk) {
    respond(true, true, null, $debugFlag ? array('user' => $foundUser, 'email' => $foundEmail) : null);
} else {
    $errorCode = 'send_failed';
    if (!$mailerConfig) {
        $errorCode = 'gmail_oauth_incomplete';
    } elseif (strpos(implode(' ', $mailDbg), 'token=') === 0 || strpos(implode(' ', $mailDbg), 'token=') !== false) {
        $errorCode = 'token_failed';
    }
    if ($debugFlag) respond(true, false, $errorCode, array('send' => $mailDbg, 'user' => $foundUser, 'email' => $foundEmail));
    respond(true, false, $errorCode);
}
