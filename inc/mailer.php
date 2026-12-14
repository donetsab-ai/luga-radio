<?php
// Gmail API mailer (HTTPS 443) shared by the admin broadcast and the password reminder.
// The host blocks outgoing SMTP, so the OAuth API — the path the contact form uses — is used.
// Credentials: data/gmail_oauth.json, data/refresh_token.txt or the LRADIO_GMAIL_* variables.

function mailer_config(&$missingKeys)
{
    $config = array();
    $documentRoot = isset($_SERVER['DOCUMENT_ROOT']) ? rtrim($_SERVER['DOCUMENT_ROOT'], '/\\') : '';
    $files = array();
    if ($documentRoot !== '') {
        $files[] = $documentRoot . '/data/gmail_oauth.json';
    }
    $files[] = dirname(__FILE__) . '/../data/gmail_oauth.json';
    $files[] = dirname(__FILE__) . '/../OLD/data/gmail_oauth.json';
    foreach ($files as $file) {
        if (!is_readable($file)) {
            continue;
        }
        $saved = json_decode((string)file_get_contents($file), true);
        if (is_array($saved)) {
            foreach ($saved as $key => $value) {
                if ((!isset($config[$key]) || trim((string)$config[$key]) === '') &&
                        is_scalar($value) && trim((string)$value) !== '') {
                    $config[$key] = $value;
                }
            }
        }
    }

    $tokenFiles = array();
    if ($documentRoot !== '') {
        $tokenFiles[] = $documentRoot . '/data/refresh_token.txt';
    }
    $tokenFiles[] = dirname(__FILE__) . '/../data/refresh_token.txt';
    $tokenFiles[] = dirname(__FILE__) . '/../OLD/data/refresh_token.txt';
    foreach ($tokenFiles as $file) {
        if (!is_readable($file)) {
            continue;
        }
        $token = trim((string)file_get_contents($file));
        $decoded = json_decode($token, true);
        if (is_array($decoded) && isset($decoded['refresh_token'])) {
            $token = trim((string)$decoded['refresh_token']);
        }
        if ($token !== '' && strlen($token) <= 4096 && !preg_match('/[\x00-\x20\x7f]/', $token)) {
            $config['refresh_token'] = $token;
            break;
        }
    }

    $env = array(
        'client_id' => 'LRADIO_GMAIL_CLIENT_ID',
        'client_secret' => 'LRADIO_GMAIL_CLIENT_SECRET',
        'refresh_token' => 'LRADIO_GMAIL_REFRESH_TOKEN',
        'from_email' => 'LRADIO_GMAIL_FROM_EMAIL',
        'from_name' => 'LRADIO_GMAIL_FROM_NAME'
    );
    foreach ($env as $key => $name) {
        $value = getenv($name);
        if ($value !== false && trim((string)$value) !== '') {
            $config[$key] = trim((string)$value);
        }
    }

    $config['client_id'] = isset($config['client_id']) ? trim((string)$config['client_id']) : '';
    $config['client_secret'] = isset($config['client_secret']) ? trim((string)$config['client_secret']) : '';
    $config['refresh_token'] = isset($config['refresh_token']) ? trim((string)$config['refresh_token']) : '';
    $config['from_email'] = isset($config['from_email']) ? trim((string)$config['from_email']) : '';
    $config['from_name'] = isset($config['from_name']) ? trim((string)$config['from_name']) : 'LUGA RADIO';

    $missingKeys = array();
    foreach (array('client_id', 'client_secret', 'refresh_token') as $required) {
        if ($config[$required] === '') {
            $missingKeys[] = $required;
        }
    }
    if (!filter_var($config['from_email'], FILTER_VALIDATE_EMAIL)) {
        $missingKeys[] = 'from_email_invalid';
    }
    return $missingKeys ? false : $config;
}

function mailer_post($url, $headers, $body, &$status)
{
    $status = 0;
    if (!function_exists('curl_init')) {
        return false;
    }
    $handle = curl_init($url);
    if ($handle === false) {
        return false;
    }
    curl_setopt_array($handle, array(
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_CONNECTTIMEOUT => 15
    ));
    $response = curl_exec($handle);
    $status = (int)curl_getinfo($handle, CURLINFO_HTTP_CODE);
    $error = curl_error($handle);
    curl_close($handle);
    if ($response === false) {
        error_log('mailer: ' . $error);
        return false;
    }
    return $response;
}

function mailer_access_token($config, &$failure)
{
    $failure = 'oauth';
    $response = mailer_post(
        'https://oauth2.googleapis.com/token',
        array('Content-Type: application/x-www-form-urlencoded'),
        http_build_query(array(
            'client_id' => $config['client_id'],
            'client_secret' => $config['client_secret'],
            'refresh_token' => $config['refresh_token'],
            'grant_type' => 'refresh_token'
        )),
        $status
    );
    if ($response === false) {
        $failure = 'oauth_network';
        return false;
    }
    if ($status < 200 || $status >= 300) {
        $error = json_decode($response, true);
        $code = is_array($error) && isset($error['error']) ? (string)$error['error'] : '';
        $failure = $code !== '' ? 'oauth_' . $code : 'oauth_http_' . $status;
        return false;
    }
    $data = json_decode($response, true);
    if (!is_array($data) || empty($data['access_token'])) {
        $failure = 'oauth_response';
        return false;
    }
    $failure = '';
    return $data['access_token'];
}

function mailer_html_to_text($html)
{
    $text = preg_replace('/<\s*(br|\/p|\/div|\/h[1-6]|\/li)\s*>/i', "\n", $html);
    $text = strip_tags($text);
    $text = html_entity_decode($text, ENT_QUOTES, 'UTF-8');
    $text = preg_replace("/[ \t]+/", ' ', $text);
    $text = preg_replace("/\n{3,}/", "\n\n", $text);
    return trim($text);
}

// Keeps a safe subset of tags and drops event handlers / javascript: links.
function mailer_clean_html($html)
{
    $allowed = '<p><br><b><strong><i><em><u><s><a><img><ul><ol><li><h1><h2><h3><h4>' .
        '<blockquote><span><div><hr><table><tr><td>';
    $html = strip_tags($html, $allowed);
    $html = preg_replace('/\son[a-z]+="[^"]*"/i', '', $html);
    $html = preg_replace("/\son[a-z]+='[^']*'/i", '', $html);
    $html = preg_replace('/href="javascript:[^"]*"/i', 'href="#"', $html);
    return trim($html);
}

// Plain HTML body for short system messages (password reminder).
function mailer_simple_html($text)
{
    return '<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:#f3e7e2;">' .
        nl2br(htmlspecialchars($text, ENT_QUOTES, 'UTF-8')) . '</div>';
}

// Wraps the message body into the branded shell.
function mailer_template($html, $subject)
{
    $title = htmlspecialchars($subject, ENT_QUOTES, 'UTF-8');
    return '<!doctype html><html><head><meta charset="utf-8"><title>' . $title . '</title></head>' .
        '<body style="margin:0;padding:0;background:#140b0b;">' .
        '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#140b0b;padding:24px 12px;">' .
        '<tr><td align="center"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" ' .
        'style="max-width:600px;background:#1f1512;border:1px solid #3a2420;border-radius:14px;overflow:hidden;' .
        'font-family:Arial,Helvetica,sans-serif;">' .
        '<tr><td style="padding:18px 24px;background:#a51a1a;color:#ffffff;">' .
        '<div style="font-size:12px;letter-spacing:.18em;text-transform:uppercase;color:#ffd2b8;">LUGA RADIO</div>' .
        '<div style="font-size:20px;font-weight:700;margin-top:6px;">' . $title . '</div></td></tr>' .
        '<tr><td style="padding:24px;color:#f3e7e2;font-size:15px;line-height:1.65;">' . $html . '</td></tr>' .
        '<tr><td style="padding:16px 24px;border-top:1px solid #35211d;color:#c9b6b0;font-size:12px;">' .
        'You receive this because you have a LUGA RADIO account. &copy; ' . date('Y') . ' LUGA RADIO &middot; Cyprus' .
        '</td></tr></table></td></tr></table></body></html>';
}

// Sends one HTML message as multipart/alternative through the Gmail API.
function mailer_send($accessToken, $config, $to, $subject, $html, &$failure)
{
    $boundary = 'lr' . md5(uniqid('', true));
    $fromDomain = strpos($config['from_email'], '@') !== false
        ? substr($config['from_email'], strpos($config['from_email'], '@') + 1) : 'localhost';
    $headers = array(
        'From: "' . addslashes($config['from_name']) . '" <' . $config['from_email'] . '>',
        'To: <' . $to . '>',
        'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
        'Date: ' . date('r'),
        'Message-ID: <' . md5(uniqid('', true)) . '@' . $fromDomain . '>',
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"'
    );
    $body = '--' . $boundary . "\r\n" .
        'Content-Type: text/plain; charset="UTF-8"' . "\r\n" .
        'Content-Transfer-Encoding: base64' . "\r\n\r\n" .
        chunk_split(base64_encode(mailer_html_to_text($html)), 76, "\r\n") .
        '--' . $boundary . "\r\n" .
        'Content-Type: text/html; charset="UTF-8"' . "\r\n" .
        'Content-Transfer-Encoding: base64' . "\r\n\r\n" .
        chunk_split(base64_encode($html), 76, "\r\n") .
        '--' . $boundary . "--\r\n";

    $raw = implode("\r\n", $headers) . "\r\n\r\n" . $body;
    $raw = str_replace(array('+', '/', '='), array('-', '_', ''), base64_encode($raw));

    $failure = 'send_failed';
    $response = mailer_post(
        'https://gmail.googleapis.com/gmail/v1/users/me/messages/send',
        array('Authorization: Bearer ' . $accessToken, 'Content-Type: application/json'),
        json_encode(array('raw' => $raw)),
        $status
    );
    if ($response === false) {
        $failure = 'send_network';
        return false;
    }
    if ($status < 200 || $status >= 300) {
        $failure = 'send_http_' . $status;
        return false;
    }
    $data = json_decode($response, true);
    if (!is_array($data) || empty($data['id'])) {
        $failure = 'send_response';
        return false;
    }
    $failure = '';
    return true;
}
