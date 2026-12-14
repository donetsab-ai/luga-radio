<?php
// Guest DJ submission library: JSON storage, validation, tokens, image handling. PHP 5.3 compatible.

function gdj_site_root()
{
    $root = dirname(dirname(__FILE__));
    if (!empty($_SERVER['DOCUMENT_ROOT'])) {
        $doc = rtrim($_SERVER['DOCUMENT_ROOT'], '/\\');
        if ($doc !== '' && is_dir($doc . '/data')) {
            return $doc;
        }
    }
    return $root;
}

function gdj_deny_files($dir)
{
    if (!is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "Order allow,deny\nDeny from all\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n");
    }
    if (!is_file($dir . '/index.html')) {
        @file_put_contents($dir . '/index.html', '');
    }
}

// $sub: '', 'submissions', 'djs', 'mixes', 'uploads'. Always private.
function gdj_dir($sub)
{
    $base = gdj_site_root() . '/data/guest_dj';
    if (!is_dir($base)) {
        @mkdir($base, 0755, true);
    }
    gdj_deny_files($base);
    if ($sub === '') {
        return $base;
    }
    $dir = $base . '/' . $sub;
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    gdj_deny_files($dir);
    return $dir;
}

function gdj_public_dir()
{
    $dir = gdj_site_root() . '/assets/guest_dj';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    if (!is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "Options -ExecCGI -Indexes\nRemoveHandler .php .phtml .php3 .php4 .php5 .cgi .pl\nRemoveType .php .phtml\n<FilesMatch \"\\.(php|phtml|php[0-9]|cgi|pl|py|sh)$\">\nOrder allow,deny\nDeny from all\n</FilesMatch>\n");
    }
    return $dir;
}

function gdj_read_json($path)
{
    if (!is_file($path)) {
        return null;
    }
    $raw = @file_get_contents($path);
    if ($raw === false) {
        return null;
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : null;
}

function gdj_write_json($path, $data)
{
    $tmp = $path . '.tmp' . substr(md5(uniqid(mt_rand(), true)), 0, 8);
    $json = json_encode($data);
    if ($json === false || @file_put_contents($tmp, $json, LOCK_EX) === false) {
        @unlink($tmp);
        return false;
    }
    if (!@rename($tmp, $path)) {
        @unlink($path);
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            return false;
        }
    }
    return true;
}

function gdj_genres()
{
    return array('Trance', 'Progressive Trance', 'Progressive House', 'Melodic Techno', 'Electronic Music');
}

function gdj_statuses()
{
    return array('pending' => 'Pending', 'review' => 'Under Review', 'approved' => 'Approved', 'rejected' => 'Rejected', 'published' => 'Published');
}

function gdj_social_keys()
{
    return array('instagram' => 'Instagram', 'facebook' => 'Facebook', 'soundcloud' => 'SoundCloud', 'mixcloud' => 'Mixcloud', 'youtube' => 'YouTube', 'other' => 'Other');
}

function gdj_len($s)
{
    return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s);
}

function gdj_cut($s, $max)
{
    return function_exists('mb_substr') ? mb_substr($s, 0, $max, 'UTF-8') : substr($s, 0, $max);
}

function gdj_clean_text($value, $max, $multiline)
{
    $s = is_string($value) ? $value : '';
    $s = str_replace("\r\n", "\n", $s);
    $s = str_replace("\r", "\n", $s);
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $s);
    if (!$multiline) {
        $s = preg_replace('/\s+/', ' ', $s);
    }
    $s = trim($s);
    return gdj_cut($s, $max);
}

function gdj_slug($text)
{
    $s = strtolower(trim($text));
    if (function_exists('iconv')) {
        $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
        if ($t !== false && $t !== '') {
            $s = strtolower($t);
        }
    }
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    $s = trim($s, '-');
    if ($s === '') {
        $s = 'dj';
    }
    return substr($s, 0, 60);
}

function gdj_is_slug($slug)
{
    return is_string($slug) && preg_match('/^[a-z0-9][a-z0-9-]{0,79}$/', $slug) === 1;
}

function gdj_random_hex($len)
{
    $out = '';
    if (function_exists('openssl_random_pseudo_bytes')) {
        $b = @openssl_random_pseudo_bytes((int)ceil($len / 2));
        if ($b !== false && $b !== '') {
            $out = bin2hex($b);
        }
    }
    while (strlen($out) < $len) {
        $out .= md5(uniqid(mt_rand(), true));
    }
    return substr($out, 0, $len);
}

function gdj_new_id()
{
    return 'gs' . gmdate('ymd') . gdj_random_hex(8);
}

function gdj_is_id($id)
{
    return is_string($id) && preg_match('/^gs[0-9]{6}[a-f0-9]{8}$/', $id) === 1;
}

function gdj_secret()
{
    $file = gdj_dir('') . '/secret.key';
    $secret = is_file($file) ? trim((string)@file_get_contents($file)) : '';
    if (strlen($secret) < 32) {
        $secret = gdj_random_hex(64);
        @file_put_contents($file, $secret, LOCK_EX);
    }
    return $secret;
}

function gdj_hash($value)
{
    return hash_hmac('sha256', (string)$value, gdj_secret());
}

function gdj_client_ip()
{
    return isset($_SERVER['REMOTE_ADDR']) ? (string)$_SERVER['REMOTE_ADDR'] : '';
}

// Stateless CSRF token: nonce.time.hmac. A minimum age slows down simple bots.
function gdj_make_token()
{
    $nonce = gdj_random_hex(16);
    $time = time();
    $sig = hash_hmac('sha256', $nonce . '.' . $time . '.' . gdj_client_ip(), gdj_secret());
    return $nonce . '.' . $time . '.' . $sig;
}

function gdj_check_token($token)
{
    $parts = explode('.', (string)$token);
    if (count($parts) !== 3 || !preg_match('/^[a-f0-9]{16}$/', $parts[0]) || !ctype_digit($parts[1])) {
        return 'invalid';
    }
    $expected = hash_hmac('sha256', $parts[0] . '.' . $parts[1] . '.' . gdj_client_ip(), gdj_secret());
    $diff = strlen($expected) ^ strlen($parts[2]);
    for ($i = 0; $i < strlen($expected) && $i < strlen($parts[2]); $i++) {
        $diff |= ord($expected[$i]) ^ ord($parts[2][$i]);
    }
    if ($diff !== 0) {
        return 'invalid';
    }
    $age = time() - (int)$parts[1];
    if ($age < 4) {
        return 'too_fast';
    }
    if ($age > 7200) {
        return 'expired';
    }
    return 'ok';
}

// Rate limit by hashed IP: 3 per hour, 10 per day.
function gdj_rate_file()
{
    return gdj_dir('') . '/rate.json';
}

function gdj_rate_allowed()
{
    $data = gdj_read_json(gdj_rate_file());
    $key = gdj_hash(gdj_client_ip());
    $now = time();
    $hour = 0;
    $day = 0;
    if ($data && isset($data[$key]) && is_array($data[$key])) {
        foreach ($data[$key] as $t) {
            if ($now - (int)$t < 3600) {
                $hour++;
            }
            if ($now - (int)$t < 86400) {
                $day++;
            }
        }
    }
    return $hour < 3 && $day < 10;
}

function gdj_rate_record()
{
    $data = gdj_read_json(gdj_rate_file());
    if (!$data) {
        $data = array();
    }
    $now = time();
    $clean = array();
    foreach ($data as $k => $times) {
        if (!is_array($times)) {
            continue;
        }
        $keep = array();
        foreach ($times as $t) {
            if ($now - (int)$t < 86400) {
                $keep[] = (int)$t;
            }
        }
        if ($keep) {
            $clean[$k] = $keep;
        }
    }
    $key = gdj_hash(gdj_client_ip());
    if (!isset($clean[$key])) {
        $clean[$key] = array();
    }
    $clean[$key][] = $now;
    gdj_write_json(gdj_rate_file(), $clean);
}

function gdj_valid_url($url, $httpsOnly)
{
    if (!is_string($url) || $url === '' || strlen($url) > 500 || preg_match('/[\s<>"\'\\\\]/', $url)) {
        return false;
    }
    $parts = @parse_url($url);
    if (!$parts || empty($parts['scheme']) || empty($parts['host'])) {
        return false;
    }
    $scheme = strtolower($parts['scheme']);
    if ($scheme !== 'https' && ($httpsOnly || $scheme !== 'http')) {
        return false;
    }
    if (isset($parts['user']) || isset($parts['pass'])) {
        return false;
    }
    $host = strtolower($parts['host']);
    if ($host === 'localhost' || substr($host, -6) === '.local' || substr($host, -9) === '.internal' || strpos($host, '.') === false) {
        return false;
    }
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        if (!filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
    }
    return true;
}

function gdj_url_host($url)
{
    $parts = @parse_url($url);
    $host = $parts && isset($parts['host']) ? strtolower($parts['host']) : '';
    return preg_replace('/^www\./', '', $host);
}

function gdj_valid_email($email)
{
    return is_string($email) && strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

// Re-encodes the image with GD so only pixel data is kept (no metadata or embedded payloads).
function gdj_store_image($tmpFile, $size, $targetPath, &$error)
{
    if ($size > 3145728) {
        $error = 'Image is larger than 3 MB.';
        return false;
    }
    $info = @getimagesize($tmpFile);
    if (!$info || ($info[2] !== IMAGETYPE_JPEG && $info[2] !== IMAGETYPE_PNG)) {
        $error = 'Image must be a JPG or PNG file.';
        return false;
    }
    if ($info[0] < 200 || $info[1] < 200 || $info[0] * $info[1] > 16000000) {
        $error = 'Image must be at least 200x200 px and up to 16 megapixels.';
        return false;
    }
    if (!function_exists('imagecreatetruecolor') || !function_exists('imagejpeg') || !function_exists('imagecreatefromjpeg') || !function_exists('imagecreatefrompng')) {
        $error = 'Image processing is not available on the server.';
        return false;
    }
    $source = $info[2] === IMAGETYPE_JPEG ? @imagecreatefromjpeg($tmpFile) : @imagecreatefrompng($tmpFile);
    if (!$source) {
        $error = 'Image could not be read.';
        return false;
    }
    $scale = min(1, 1200 / max($info[0], $info[1]));
    $w = max(1, (int)round($info[0] * $scale));
    $h = max(1, (int)round($info[1] * $scale));
    $out = imagecreatetruecolor($w, $h);
    imagefill($out, 0, 0, imagecolorallocate($out, 20, 20, 20));
    imagecopyresampled($out, $source, 0, 0, 0, 0, $w, $h, $info[0], $info[1]);
    $ok = imagejpeg($out, $targetPath, 85);
    imagedestroy($source);
    imagedestroy($out);
    if (!$ok) {
        $error = 'Image could not be saved.';
        return false;
    }
    @chmod($targetPath, 0644);
    return true;
}

// Validates the public form. Returns array(errors, cleaned).
function gdj_validate_submission($post)
{
    $errors = array();
    $f = array();
    $f['name'] = gdj_clean_text(isset($post['name']) ? $post['name'] : '', 80, false);
    $f['email'] = strtolower(gdj_clean_text(isset($post['email']) ? $post['email'] : '', 254, false));
    $f['country'] = gdj_clean_text(isset($post['country']) ? $post['country'] : '', 60, false);
    $f['title'] = gdj_clean_text(isset($post['title']) ? $post['title'] : '', 120, false);
    $f['genre'] = gdj_clean_text(isset($post['genre']) ? $post['genre'] : '', 40, false);
    $f['duration'] = gdj_clean_text(isset($post['duration']) ? $post['duration'] : '', 10, false);
    $f['description'] = gdj_clean_text(isset($post['description']) ? $post['description'] : '', 1500, true);
    $f['tracklist'] = gdj_clean_text(isset($post['tracklist']) ? $post['tracklist'] : '', 5000, true);
    $f['mix_url'] = gdj_clean_text(isset($post['mix_url']) ? $post['mix_url'] : '', 500, false);

    if ($f['name'] === '') {
        $errors['name'] = 'Enter your DJ / artist name.';
    }
    if (!gdj_valid_email($f['email'])) {
        $errors['email'] = 'Enter a valid email address.';
    }
    if ($f['title'] === '') {
        $errors['title'] = 'Enter the mix title.';
    }
    if (!in_array($f['genre'], gdj_genres(), true)) {
        $errors['genre'] = 'Choose a music genre.';
    }
    if ($f['duration'] !== '' && (!ctype_digit($f['duration']) || (int)$f['duration'] < 1 || (int)$f['duration'] > 600)) {
        $errors['duration'] = 'Enter the duration in minutes (1-600).';
    }
    if ($f['mix_url'] === '' || !gdj_valid_url($f['mix_url'], false)) {
        $errors['mix_url'] = 'Enter a valid link (http or https) to your mix.';
    }
    if (substr_count($f['tracklist'], "\n") > 300) {
        $errors['tracklist'] = 'Tracklist is too long (300 lines maximum).';
    }
    $socials = array();
    $keys = gdj_social_keys();
    foreach ($keys as $key => $label) {
        $value = gdj_clean_text(isset($post['social_' . $key]) ? $post['social_' . $key] : '', 300, false);
        if ($value === '') {
            continue;
        }
        if (!gdj_valid_url($value, false)) {
            $errors['social_' . $key] = $label . ' link must be a valid http(s) URL.';
        } else {
            $socials[$key] = $value;
        }
    }
    $f['socials'] = $socials;
    if (empty($post['consent_rules'])) {
        $errors['consent_rules'] = 'Please accept the submission rules and data processing.';
    }
    if (empty($post['consent_rights'])) {
        $errors['consent_rights'] = 'Please confirm that you hold the rights to the mix, tracklist and images.';
    }
    return array($errors, $f);
}

function gdj_submission_path($id)
{
    return gdj_dir('submissions') . '/' . $id . '.json';
}

function gdj_get_submission($id)
{
    if (!gdj_is_id($id)) {
        return null;
    }
    return gdj_read_json(gdj_submission_path($id));
}

function gdj_save_submission($sub)
{
    $sub['updated'] = time();
    return gdj_write_json(gdj_submission_path($sub['id']), $sub);
}

function gdj_all_submissions()
{
    $list = array();
    $files = glob(gdj_dir('submissions') . '/gs*.json');
    if ($files) {
        foreach ($files as $file) {
            $sub = gdj_read_json($file);
            if ($sub && isset($sub['id'])) {
                $list[] = $sub;
            }
        }
    }
    usort($list, 'gdj_sort_created_desc');
    return $list;
}

function gdj_sort_created_desc($a, $b)
{
    $x = isset($a['created']) ? (int)$a['created'] : 0;
    $y = isset($b['created']) ? (int)$b['created'] : 0;
    return $y - $x;
}

function gdj_find_duplicate($email, $mixUrl)
{
    foreach (gdj_all_submissions() as $sub) {
        if (isset($sub['email'], $sub['mix_url']) && $sub['email'] === $email && $sub['mix_url'] === $mixUrl) {
            return true;
        }
    }
    return false;
}

function gdj_dj_path($slug)
{
    return gdj_dir('djs') . '/' . $slug . '.json';
}

function gdj_mix_path($slug)
{
    return gdj_dir('mixes') . '/' . $slug . '.json';
}

// ---- Public readers (never expose email, notes or private data) ----

function gdj_public_image_url($file)
{
    if (!is_string($file) || !preg_match('/^[a-z0-9-]+\.jpg$/', $file)) {
        return '';
    }
    return 'assets/guest_dj/' . $file;
}

function gdj_public_dj($slug)
{
    if (!gdj_is_slug($slug)) {
        return null;
    }
    $dj = gdj_read_json(gdj_dj_path($slug));
    if (!$dj || empty($dj['public'])) {
        return null;
    }
    return gdj_public_dj_view($dj);
}

function gdj_public_dj_view($dj)
{
    $socials = array();
    if (!empty($dj['socials']) && is_array($dj['socials'])) {
        foreach ($dj['socials'] as $k => $url) {
            if (gdj_valid_url($url, false)) {
                $socials[$k] = $url;
            }
        }
    }
    return array(
        'slug' => $dj['slug'],
        'name' => isset($dj['name']) ? $dj['name'] : '',
        'country' => isset($dj['country']) ? $dj['country'] : '',
        'bio' => isset($dj['bio']) ? $dj['bio'] : '',
        'genres' => isset($dj['genres']) && is_array($dj['genres']) ? $dj['genres'] : array(),
        'image' => isset($dj['image']) ? gdj_public_image_url($dj['image']) : '',
        'socials' => $socials
    );
}

function gdj_public_mix($slug)
{
    if (!gdj_is_slug($slug)) {
        return null;
    }
    $mix = gdj_read_json(gdj_mix_path($slug));
    if (!$mix || empty($mix['published'])) {
        return null;
    }
    $dj = gdj_public_dj($mix['dj_slug']);
    if (!$dj) {
        return null;
    }
    $audio = '';
    if (!empty($mix['audio_confirmed']) && !empty($mix['broadcast_confirmed']) && !empty($mix['audio_url']) && gdj_valid_url($mix['audio_url'], true)) {
        $audio = $mix['audio_url'];
    }
    return array(
        'slug' => $mix['slug'],
        'title' => $mix['title'],
        'dj_slug' => $mix['dj_slug'],
        'dj_name' => $dj['name'],
        'image' => !empty($mix['image']) ? gdj_public_image_url($mix['image']) : $dj['image'],
        'genre' => isset($mix['genre']) ? $mix['genre'] : '',
        'duration' => isset($mix['duration']) ? (int)$mix['duration'] : 0,
        'description' => isset($mix['description']) ? $mix['description'] : '',
        'tracklist' => isset($mix['tracklist']) ? $mix['tracklist'] : '',
        'audio_url' => $audio,
        'external_url' => !empty($mix['external_url']) && gdj_valid_url($mix['external_url'], false) ? $mix['external_url'] : '',
        'published_at' => isset($mix['published_at']) ? (int)$mix['published_at'] : 0
    );
}

function gdj_public_djs()
{
    $list = array();
    $files = glob(gdj_dir('djs') . '/*.json');
    if ($files) {
        foreach ($files as $file) {
            $dj = gdj_read_json($file);
            if ($dj && !empty($dj['public']) && !empty($dj['slug'])) {
                $list[] = gdj_public_dj_view($dj);
            }
        }
    }
    return $list;
}

function gdj_public_mixes($djSlug)
{
    $list = array();
    $files = glob(gdj_dir('mixes') . '/*.json');
    if ($files) {
        foreach ($files as $file) {
            $mix = gdj_read_json($file);
            if (!$mix || empty($mix['published']) || ($djSlug !== '' && $mix['dj_slug'] !== $djSlug)) {
                continue;
            }
            $view = gdj_public_mix($mix['slug']);
            if ($view) {
                $list[] = $view;
            }
        }
    }
    usort($list, 'gdj_sort_published_desc');
    return $list;
}

function gdj_sort_published_desc($a, $b)
{
    return $b['published_at'] - $a['published_at'];
}

function gdj_dj_url($slug)
{
    return 'index.php?page=dj&name=' . rawurlencode($slug);
}

function gdj_mix_url($slug)
{
    return 'index.php?page=gmix&mix=' . rawurlencode($slug);
}

// ---- Email templates (sending is off by default; see config.json) ----

function gdj_config()
{
    $cfg = gdj_read_json(gdj_dir('') . '/config.json');
    if (!$cfg) {
        $cfg = array();
    }
    $defaults = array('notify_admin' => true, 'notify_dj' => false, 'admin_email' => 'lugaradiocyprus@gmail.com');
    return array_merge($defaults, $cfg);
}

function gdj_gmail_config()
{
    $config = array();
    $root = gdj_site_root();
    $file = $root . '/data/gmail_oauth.json';
    if (is_readable($file)) {
        $saved = json_decode((string)@file_get_contents($file), true);
        if (is_array($saved)) {
            foreach ($saved as $k => $v) {
                if (is_scalar($v)) {
                    $config[$k] = trim((string)$v);
                }
            }
        }
    }
    $tokenFile = $root . '/data/refresh_token.txt';
    if (is_readable($tokenFile)) {
        $token = trim((string)@file_get_contents($tokenFile));
        $decoded = json_decode($token, true);
        if (is_array($decoded) && isset($decoded['refresh_token'])) {
            $token = trim((string)$decoded['refresh_token']);
        }
        if ($token !== '' && strlen($token) <= 4096 && !preg_match('/[\x00-\x20\x7f]/', $token)) {
            $config['refresh_token'] = $token;
        }
    }
    $env = array('client_id' => 'LRADIO_GMAIL_CLIENT_ID', 'client_secret' => 'LRADIO_GMAIL_CLIENT_SECRET',
        'refresh_token' => 'LRADIO_GMAIL_REFRESH_TOKEN', 'from_email' => 'LRADIO_GMAIL_FROM_EMAIL', 'from_name' => 'LRADIO_GMAIL_FROM_NAME');
    foreach ($env as $key => $name) {
        $value = getenv($name);
        if ((!isset($config[$key]) || $config[$key] === '') && $value !== false && $value !== '') {
            $config[$key] = $value;
        }
    }
    foreach (array('client_id', 'client_secret', 'refresh_token', 'from_email') as $key) {
        if (empty($config[$key])) {
            return false;
        }
    }
    if (!filter_var($config['from_email'], FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $config['from_name'] = isset($config['from_name']) && !preg_match('/[\r\n]/', $config['from_name']) ? $config['from_name'] : 'LRadio';
    return $config;
}

function gdj_gmail_post($url, $headers, $body)
{
    if (!function_exists('curl_init')) {
        return false;
    }
    $handle = curl_init($url);
    curl_setopt_array($handle, array(CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers, CURLOPT_TIMEOUT => 12, CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2));
    $response = curl_exec($handle);
    $status = (int)curl_getinfo($handle, CURLINFO_HTTP_CODE);
    curl_close($handle);
    return ($response !== false && $status >= 200 && $status < 300) ? $response : false;
}

// Sends a plain text email through the same Gmail OAuth account used by contact.php. Returns false on any problem.
function gdj_send_mail($to, $subject, $body)
{
    $config = gdj_gmail_config();
    if (!$config || !gdj_valid_email($to) || preg_match('/[\r\n]/', $subject)) {
        return false;
    }
    $response = gdj_gmail_post('https://oauth2.googleapis.com/token', array('Content-Type: application/x-www-form-urlencoded'),
        http_build_query(array('client_id' => $config['client_id'], 'client_secret' => $config['client_secret'],
            'refresh_token' => $config['refresh_token'], 'grant_type' => 'refresh_token')));
    $data = $response ? json_decode($response, true) : null;
    if (!is_array($data) || empty($data['access_token'])) {
        error_log('guest_dj: Gmail OAuth failed');
        return false;
    }
    $headers = array(
        'From: "' . addcslashes($config['from_name'], '\\"') . '" <' . $config['from_email'] . '>',
        'To: <' . $to . '>',
        'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: quoted-printable'
    );
    $raw = implode("\r\n", $headers) . "\r\n\r\n" . quoted_printable_encode($body) . "\r\n";
    $raw = str_replace(array('+', '/', '='), array('-', '_', ''), base64_encode($raw));
    $sent = gdj_gmail_post('https://gmail.googleapis.com/gmail/v1/users/me/messages/send',
        array('Authorization: Bearer ' . $data['access_token'], 'Content-Type: application/json'), json_encode(array('raw' => $raw)));
    if (!$sent) {
        error_log('guest_dj: Gmail send failed');
    }
    return $sent !== false;
}

function gdj_notify_admin_new($sub)
{
    $cfg = gdj_config();
    if (empty($cfg['notify_admin'])) {
        return false;
    }
    $body = "New Guest DJ submission\n\n" .
        'DJ: ' . $sub['name'] . "\n" .
        'Mix: ' . $sub['title'] . "\n" .
        'Genre: ' . $sub['genre'] . "\n" .
        'Country: ' . $sub['country'] . "\n" .
        'Mix URL: ' . $sub['mix_url'] . "\n" .
        'Reference: ' . $sub['id'] . "\n\n" .
        "Review it in the site admin menu: Guest DJs.\n";
    return gdj_send_mail($cfg['admin_email'], 'New Guest DJ submission: ' . $sub['name'] . ' - ' . $sub['title'], $body);
}

function gdj_mail_template($kind, $sub)
{
    $name = isset($sub['name']) ? $sub['name'] : 'DJ';
    $title = isset($sub['title']) ? $sub['title'] : '';
    if ($kind === 'approved') {
        return array('subject' => 'Your mix was approved - LUGA RADIO',
            'body' => "Hello " . $name . ",\n\nThank you for submitting \"" . $title . "\" to LUGA RADIO. We would like to feature it. Before publication we will confirm the audio source and broadcast permission with you.\n\nBest regards,\nLUGA RADIO");
    }
    if ($kind === 'rejected') {
        return array('subject' => 'Your mix submission - LUGA RADIO',
            'body' => "Hello " . $name . ",\n\nThank you for submitting \"" . $title . "\". Unfortunately it does not fit our programme right now. You are welcome to send other mixes in the future.\n\nBest regards,\nLUGA RADIO");
    }
    return array('subject' => 'We received your mix - LUGA RADIO',
        'body' => "Hello " . $name . ",\n\nWe received \"" . $title . "\". All submissions are moderated and we will contact you after review.\n\nLUGA RADIO");
}
