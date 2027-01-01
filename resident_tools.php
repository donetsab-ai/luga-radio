<?php
// Resident DJ (access level 2) panel endpoint: bound mixshows, description and logo editing,
// plus comment notifications. Admins (level 1) are allowed too.
ini_set('display_errors', 0);
error_reporting(E_ALL);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

require_once dirname(__FILE__) . '/inc/seo.php';
require_once dirname(__FILE__) . '/inc/resident_dj.php';
require_once dirname(__FILE__) . '/inc/podcast_upload.php';

function rt_respond($status, $payload)
{
    $messages = array(
        400 => 'Bad Request',
        401 => 'Unauthorized',
        403 => 'Forbidden',
        404 => 'Not Found',
        405 => 'Method Not Allowed',
        413 => 'Payload Too Large',
        415 => 'Unsupported Media Type',
        500 => 'Internal Server Error',
        503 => 'Service Unavailable'
    );
    $message = isset($messages[$status]) ? $messages[$status] : 'OK';
    header('HTTP/1.1 ' . $status . ' ' . $message);
    echo json_encode($payload);
    exit;
}

function rt_bearer()
{
    $keys = array('HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION');
    foreach ($keys as $key) {
        if (isset($_SERVER[$key]) && preg_match('/Bearer\s+(.*)$/i', $_SERVER[$key], $match)) {
            return trim($match[1]);
        }
    }
    // Some Apache/CGI setups strip the Authorization header.
    return isset($_SERVER['HTTP_X_AUTH_TOKEN']) ? trim($_SERVER['HTTP_X_AUTH_TOKEN']) : '';
}

function rt_current_user($dir)
{
    $token = rt_bearer();
    $file = $dir . 'playlists/tokens.txt';
    if ($token === '' || !is_file($file) || !is_readable($file)) {
        return '';
    }
    $lines = file($file, FILE_IGNORE_NEW_LINES);
    if (!is_array($lines)) {
        return '';
    }
    foreach ($lines as $line) {
        $fields = explode('|', trim($line));
        if (count($fields) < 3 || trim($fields[0]) !== $token) {
            continue;
        }
        if ((int)trim($fields[2]) < time()) {
            return '';
        }
        return trim($fields[1]);
    }
    return '';
}

function rt_ini_bytes($value)
{
    $value = trim((string)$value);
    if ($value === '') {
        return 0;
    }
    $unit = strtolower(substr($value, -1));
    $number = (float)$value;
    if ($unit === 'g') {
        $number *= 1024 * 1024 * 1024;
    } elseif ($unit === 'm') {
        $number *= 1024 * 1024;
    } elseif ($unit === 'k') {
        $number *= 1024;
    }
    return (int)$number;
}

function rt_upload_limit_bytes()
{
    $limits = array();
    $uploadMax = rt_ini_bytes(ini_get('upload_max_filesize'));
    $postMax = rt_ini_bytes(ini_get('post_max_size'));
    if ($uploadMax > 0) {
        $limits[] = $uploadMax;
    }
    if ($postMax > 0) {
        $limits[] = $postMax;
    }
    return $limits ? min($limits) : 0;
}

$root = rd_document_root();

// Track/episode covers live in <docroot>/img/covers + <docroot>/data/track_covers.txt.
tc_set_document_root($root);

// HTTP status for the error codes returned by rd_save_uploaded_square_jpeg().
function rt_cover_error_status($code)
{
    if ($code === 'upload_failed' || $code === 'invalid_image') {
        return 400;
    }
    if ($code === 'unsupported_image_format') {
        return 415;
    }
    return 503;
}

function rt_mix_shows_for_user($user, $level, $dir)
{
    $shows = array();
    $list = $level === 1 ? rd_all_shows() : rd_user_shows($user, $dir);
    foreach ($list as $binding) {
        $show = rd_find_show($binding['author'], $binding['title']);
        if ($show) {
            $shows[] = $show;
        }
    }
    return $shows;
}

function rt_mix_show($dir, $name, $boundShows)
{
    $show = pu_episode_show($dir, $name);
    if ($show) {
        return $show;
    }
    $title = pu_episode_title($name);
    foreach ($boundShows as $bound) {
        if (lr_episode_matches_show(array('title' => $title), $bound)) {
            return $bound;
        }
    }
    return false;
}

function rt_mix_authorized($dir, $user, $level, $name, $boundShows)
{
    if ($level === 1) {
        return true;
    }
    if (pu_episode_matches_shows($name, $boundShows)) {
        return true;
    }
    $queued = pu_queue_entry_by_name($dir, $name);
    if ($queued !== false && strtolower(trim($queued['username'])) === strtolower(trim($user))) {
        return true;
    }
    return false;
}

// Available mixes for the panel: active episodes from main.txt plus queued (scheduled) uploads.
function rt_list_mixes($root, $dir, $user, $level)
{
    $isAdmin = $level === 1;
    $boundShows = rt_mix_shows_for_user($user, $level, $dir);
    $queue = pu_read_queue($dir);
    $queueByName = array();
    foreach ($queue as $queued) {
        $queueByName[$queued['name']] = $queued;
    }
    $mixes = array();
    $activeNames = array();
    foreach (pu_main_rows($dir) as $row) {
        $name = $row['name'];
        if (!preg_match('/\.mp3$/i', $name) || $row['removed']) {
            continue;
        }
        if (!rt_mix_authorized($dir, $user, $level, $name, $boundShows)) {
            continue;
        }
        $show = rt_mix_show($dir, $name, $boundShows);
        if (!$show) {
            $show = isset($queueByName[$name])
                ? array('author' => $queueByName[$name]['author'], 'title' => $queueByName[$name]['title'])
                : array('author' => '', 'title' => '');
        }
        $title = pu_episode_title($name);
        $parts = pu_split_episode_title($title, $show['author'], $show['title']);
        $activeNames[$name] = true;
        $mixes[] = array(
            'name' => $name,
            'title' => $title,
            'likes' => (int)$row['likes'],
            'date' => (int)$row['date'],
            'status' => 'active',
            'activate_at' => (int)$row['date'],
            'show_author' => $show['author'],
            'show_title' => $show['title'],
            'number' => $parts['number'],
            'extra' => $parts['extra'],
            'cover' => pu_cover_url($root, $name),
            'file_exists' => is_file(pu_podcast_dir($root) . '/' . $name)
        );
    }
    foreach ($queue as $queued) {
        $name = $queued['name'];
        if (isset($activeNames[$name]) || !preg_match('/\.mp3$/i', $name)) {
            continue;
        }
        if (!rt_mix_authorized($dir, $user, $level, $name, $boundShows)) {
            continue;
        }
        $show = rt_mix_show($dir, $name, $boundShows);
        if (!$show) {
            $show = array('author' => $queued['author'], 'title' => $queued['title']);
        }
        $title = pu_episode_title($name);
        $parts = pu_split_episode_title($title, $show['author'], $show['title']);
        $mixes[] = array(
            'name' => $name,
            'title' => $title,
            'likes' => 0,
            'date' => (int)$queued['activate'],
            'status' => 'scheduled',
            'activate_at' => (int)$queued['activate'],
            'activate_local' => pu_format_local_datetime((int)$queued['activate']),
            'show_author' => $show['author'],
            'show_title' => $show['title'],
            'number' => $parts['number'],
            'extra' => $parts['extra'],
            'cover' => pu_cover_url($root, $name),
            'file_exists' => is_file(pu_podcast_dir($root) . '/' . $name)
        );
    }
    usort($mixes, function ($a, $b) {
        if ($a['date'] === $b['date']) {
            return strcasecmp($a['title'], $b['title']);
        }
        return ($a['date'] > $b['date']) ? -1 : 1;
    });
    return $mixes;
}

$dir = rd_data_dir();
$user = rt_current_user($dir);
if ($user === '') {
    rt_respond(401, array('ok' => false, 'error' => 'authentication_required'));
}
$level = rd_user_level($user, $dir);
if ($level !== 1 && $level !== 2) {
    rt_respond(403, array('ok' => false, 'error' => 'resident_required'));
}

$method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET';
$section = isset($_GET['section']) ? trim((string)$_GET['section']) : '';
$uploadAction = isset($_GET['action']) ? trim((string)$_GET['action']) : '';

if ($method === 'GET') {
    if ($section === 'notify') {
        $fresh = rd_user_new_comments($user, $dir);
        rt_respond(200, array('ok' => true, 'new_comments' => $fresh['count'], 'items' => $fresh['items']));
    }
    if ($section === '' || $section === 'shows') {
        $showsOut = array();
        $totalNew = 0;
        foreach (rd_user_shows($user, $dir) as $binding) {
            $show = rd_find_show($binding['author'], $binding['title']);
            if (!$show) {
                continue;
            }
            $stats = rd_show_comment_stats($show, $user, $dir);
            $totalNew += $stats['new'];
            $showsOut[] = array(
                'author' => $show['author'],
                'title' => $show['title'],
                'description' => rd_show_description_raw($show['author'], $show['title'], $dir),
                'episodes' => count(lr_show_episodes($show)),
                'comments' => $stats['comments'],
                'new_comments' => $stats['new']
            );
        }
        rt_respond(200, array(
            'ok' => true,
            'user' => $user,
            'level' => $level,
            'shows' => $showsOut,
            'new_comments' => $totalNew
        ));
    }
    if ($section === 'upload') {
        $isAdmin = $level === 1;
        $showsOut = array();
        foreach (rt_mix_shows_for_user($user, $level, $dir) as $show) {
            $next = pu_next_air_time($dir, $show['author'], $show['title']);
            $showsOut[] = array(
                'author' => $show['author'],
                'title' => $show['title'],
                'next_air' => $next ? $next['local'] : '',
                'next_air_ts' => $next ? (int)$next['ts'] : 0,
                'next_air_label' => $next ? $next['label'] : ''
            );
        }
        pu_cleanup_temp_uploads($dir);
        rt_respond(200, array(
            'ok' => true,
            'is_admin' => $isAdmin,
            'max_mixes' => 5,
            'shows' => $showsOut,
            'mixes' => rt_list_mixes($root, $dir, $user, $level)
        ));
    }
    rt_respond(400, array('ok' => false, 'error' => 'unknown_section'));
}

if ($method !== 'POST') {
    rt_respond(405, array('ok' => false, 'error' => 'method_not_allowed'));
}

// Logo upload (multipart form data): POST resident_tools.php?action=show_logo&author=<author>
if ($uploadAction === 'show_logo') {
    $author = isset($_GET['author']) ? trim((string)$_GET['author']) : '';
    $allowedAuthor = false;
    if ($level === 1) {
        foreach (rd_all_shows() as $show) {
            if (lr_lower($show['author']) === lr_lower($author)) {
                $allowedAuthor = true;
                break;
            }
        }
    } else {
        foreach (rd_user_shows($user, $dir) as $show) {
            if (lr_lower($show['author']) === lr_lower($author)) {
                $allowedAuthor = true;
                break;
            }
        }
    }
    if ($author === '' || strlen($author) > 120 || !$allowedAuthor || preg_match('/[\/\\\\\x00-\x1F]|\.\./', $author)) {
        rt_respond(404, array('ok' => false, 'error' => 'show_not_found'));
    }
    $saved = rd_save_uploaded_square_jpeg(rd_document_root() . '/img/shows', $author, 512);
    if ($saved !== true) {
        $errorStatus = 503;
        if ($saved === 'upload_failed' || $saved === 'invalid_image') {
            $errorStatus = 400;
        } elseif ($saved === 'unsupported_image_format') {
            $errorStatus = 415;
        }
        rt_respond($errorStatus, array('ok' => false, 'error' => $saved));
    }
    $version = time() . '-' . substr(md5(uniqid('', true)), 0, 6);
    @file_put_contents($dir . 'show_logo_version.txt', $version);
    rt_respond(200, array(
        'ok' => true,
        'url' => 'img/shows/' . rawurlencode($author) . '.jpg',
        'version' => $version
    ));
}

// MP3 upload to the temporary folder (multipart form data, field "file"):
// POST resident_tools.php?action=mix_upload_file
if ($uploadAction === 'mix_upload_file') {
    if ($level !== 1 && !rd_user_shows($user, $dir)) {
        rt_respond(403, array('ok' => false, 'error' => 'no_bound_show'));
    }
    if (!isset($_FILES['file'])) {
        // When the body is bigger than post_max_size PHP drops $_FILES/$_POST completely.
        $contentLength = isset($_SERVER['CONTENT_LENGTH']) ? (int)$_SERVER['CONTENT_LENGTH'] : 0;
        $postMax = rt_ini_bytes(ini_get('post_max_size'));
        if ($contentLength > 0 && $postMax > 0 && $contentLength > $postMax) {
            rt_respond(413, array('ok' => false, 'error' => 'file_too_large', 'limit' => $postMax));
        }
        rt_respond(400, array('ok' => false, 'error' => 'upload_failed'));
    }
    $fileError = (int)$_FILES['file']['error'];
    if ($fileError !== UPLOAD_ERR_OK) {
        $uploadErrors = array(
            UPLOAD_ERR_INI_SIZE => 'file_too_large',
            UPLOAD_ERR_FORM_SIZE => 'file_too_large',
            UPLOAD_ERR_PARTIAL => 'upload_failed',
            UPLOAD_ERR_NO_FILE => 'upload_failed'
        );
        $uploadCode = isset($uploadErrors[$fileError]) ? $uploadErrors[$fileError] : 'upload_failed';
        if ($uploadCode === 'file_too_large') {
            rt_respond(413, array('ok' => false, 'error' => $uploadCode, 'limit' => rt_upload_limit_bytes()));
        }
        rt_respond(400, array('ok' => false, 'error' => $uploadCode));
    }
    $tmpPath = $_FILES['file']['tmp_name'];
    $fileSize = (int)$_FILES['file']['size'];
    if (!is_uploaded_file($tmpPath) || $fileSize <= 0) {
        rt_respond(400, array('ok' => false, 'error' => 'upload_failed'));
    }
    if ($fileSize > 524288000) {
        rt_respond(413, array('ok' => false, 'error' => 'file_too_large'));
    }
    $analysis = pu_analyze_mp3($tmpPath);
    if (!$analysis['ok']) {
        $analysisStatus = 415;
        if ($analysis['error'] === 'bitrate_too_low' || $analysis['error'] === 'empty_file') {
            $analysisStatus = 400;
        }
        rt_respond($analysisStatus, array(
            'ok' => false,
            'error' => $analysis['error'],
            'bitrate' => (int)$analysis['bitrate']
        ));
    }
    $uploadsDir = pu_uploads_dir($dir);
    if (!is_dir($uploadsDir) && !@mkdir($uploadsDir, 0755, true)) {
        rt_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
    }
    if (!is_writable($uploadsDir)) {
        rt_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
    }
    $token = md5(uniqid('', true) . mt_rand());
    $destination = pu_upload_path($dir, $token);
    if (!@move_uploaded_file($tmpPath, $destination)) {
        rt_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
    }
    $originalName = isset($_FILES['file']['name']) ? pu_clean_part((string)$_FILES['file']['name'], 200) : '';
    pu_upload_write_meta($dir, $token, array(
        'original' => $originalName,
        'bitrate' => (int)$analysis['bitrate'],
        'duration' => (int)$analysis['duration'],
        'size' => $fileSize,
        'user' => $user,
        'time' => time()
    ));
    rt_respond(200, array(
        'ok' => true,
        'token' => $token,
        'bitrate' => (int)$analysis['bitrate'],
        'duration' => (int)$analysis['duration'],
        'size' => $fileSize,
        'filename' => $originalName
    ));
}

// Chunked MP3 upload: the browser sends the file in ~1 MB parts so PHP upload limits
// (upload_max_filesize / post_max_size) never block large mixes.
// POST resident_tools.php?action=mix_upload_chunk&token=<32hex>&index=<n>&chunks=<total>&filename=<name>
// multipart field "chunk". The last chunk returns the same payload as mix_upload_file.
if ($uploadAction === 'mix_upload_chunk') {
    if ($level !== 1 && !rd_user_shows($user, $dir)) {
        rt_respond(403, array('ok' => false, 'error' => 'no_bound_show'));
    }
    $token = isset($_GET['token']) ? trim((string)$_GET['token']) : '';
    if (!pu_valid_token($token)) {
        rt_respond(400, array('ok' => false, 'error' => 'invalid_request'));
    }
    $chunkIndex = isset($_GET['index']) ? (int)$_GET['index'] : -1;
    $chunkCount = isset($_GET['chunks']) ? (int)$_GET['chunks'] : 0;
    if ($chunkIndex < 0 || $chunkCount < 1 || $chunkIndex >= $chunkCount || $chunkCount > 5000) {
        rt_respond(400, array('ok' => false, 'error' => 'invalid_request'));
    }
    if (!isset($_FILES['chunk']) || (int)$_FILES['chunk']['error'] !== UPLOAD_ERR_OK ||
            !is_uploaded_file($_FILES['chunk']['tmp_name'])) {
        $chunkError = isset($_FILES['chunk']['error']) ? (int)$_FILES['chunk']['error'] : -1;
        if ($chunkError === UPLOAD_ERR_INI_SIZE || $chunkError === UPLOAD_ERR_FORM_SIZE) {
            rt_respond(413, array('ok' => false, 'error' => 'file_too_large', 'limit' => rt_upload_limit_bytes()));
        }
        rt_respond(400, array('ok' => false, 'error' => 'upload_failed'));
    }
    if ((int)$_FILES['chunk']['size'] > 8388608) {
        rt_respond(413, array('ok' => false, 'error' => 'file_too_large'));
    }
    $uploadsDir = pu_uploads_dir($dir);
    if (!is_dir($uploadsDir) && !@mkdir($uploadsDir, 0755, true)) {
        rt_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
    }
    if (!is_writable($uploadsDir)) {
        rt_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
    }
    $partPath = pu_upload_part_path($dir, $token);
    $in = @fopen($_FILES['chunk']['tmp_name'], 'rb');
    $out = @fopen($partPath, $chunkIndex === 0 ? 'wb' : 'ab');
    if (!$in || !$out) {
        if ($in) {
            fclose($in);
        }
        if ($out) {
            fclose($out);
        }
        rt_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
    }
    if (!flock($out, LOCK_EX)) {
        fclose($in);
        fclose($out);
        rt_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
    }
    stream_copy_to_stream($in, $out);
    fflush($out);
    flock($out, LOCK_UN);
    fclose($in);
    fclose($out);
    if ($chunkIndex < $chunkCount - 1) {
        rt_respond(200, array('ok' => true, 'token' => $token, 'received' => $chunkIndex + 1, 'chunks' => $chunkCount));
    }
    $finalPath = pu_upload_path($dir, $token);
    if (is_file($finalPath)) {
        @unlink($finalPath);
    }
    if (!@rename($partPath, $finalPath)) {
        if (!@copy($partPath, $finalPath)) {
            @unlink($partPath);
            rt_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
        }
        @unlink($partPath);
    }
    $fileSize = (int)@filesize($finalPath);
    if ($fileSize <= 0) {
        @unlink($finalPath);
        rt_respond(400, array('ok' => false, 'error' => 'empty_file'));
    }
    if ($fileSize > 524288000) {
        @unlink($finalPath);
        rt_respond(413, array('ok' => false, 'error' => 'file_too_large'));
    }
    $analysis = pu_analyze_mp3($finalPath);
    if (!$analysis['ok']) {
        @unlink($finalPath);
        $analysisStatus = 415;
        if ($analysis['error'] === 'bitrate_too_low' || $analysis['error'] === 'empty_file') {
            $analysisStatus = 400;
        }
        rt_respond($analysisStatus, array(
            'ok' => false,
            'error' => $analysis['error'],
            'bitrate' => (int)$analysis['bitrate']
        ));
    }
    $originalName = isset($_GET['filename']) ? pu_clean_part((string)$_GET['filename'], 200) : '';
    pu_upload_write_meta($dir, $token, array(
        'original' => $originalName,
        'bitrate' => (int)$analysis['bitrate'],
        'duration' => (int)$analysis['duration'],
        'size' => $fileSize,
        'user' => $user,
        'time' => time()
    ));
    rt_respond(200, array(
        'ok' => true,
        'token' => $token,
        'bitrate' => (int)$analysis['bitrate'],
        'duration' => (int)$analysis['duration'],
        'size' => $fileSize,
        'filename' => $originalName
    ));
}

// Cover for a mix that is still in the upload form (multipart field "avatar"):
// POST resident_tools.php?action=mix_upload_cover&token=<token>
// Stored under a temporary key, moved to the episode name when the mix is published.
if ($uploadAction === 'mix_upload_cover') {
    if ($level !== 1 && !rd_user_shows($user, $dir)) {
        rt_respond(403, array('ok' => false, 'error' => 'no_bound_show'));
    }
    $token = isset($_GET['token']) ? trim((string)$_GET['token']) : '';
    if (!pu_valid_token($token)) {
        rt_respond(400, array('ok' => false, 'error' => 'invalid_request'));
    }
    $meta = pu_upload_read_meta($dir, $token);
    if (!$meta) {
        rt_respond(404, array('ok' => false, 'error' => 'upload_not_found'));
    }
    if ($level !== 1 && strtolower(trim($meta['user'])) !== strtolower(trim($user))) {
        rt_respond(403, array('ok' => false, 'error' => 'upload_forbidden'));
    }
    $key = pu_upload_cover_key($token);
    $coversDir = tc_directory($root);
    $saved = rd_save_uploaded_square_jpeg($coversDir, md5($key), 600);
    if ($saved !== true) {
        rt_respond(rt_cover_error_status($saved), array('ok' => false, 'error' => $saved));
    }
    if (!tc_index_update($key, true)) {
        rt_respond(503, array('ok' => false, 'error' => 'cover_index_unavailable'));
    }
    $meta['cover_key'] = $key;
    pu_upload_write_meta($dir, $token, $meta);
    $mtime = (int)@filemtime($coversDir . '/' . md5($key) . '.jpg');
    rt_respond(200, array('ok' => true, 'cover' => tc_url($key, $mtime, false), 'cover_key' => $key));
}

// Cover for an already published mix (multipart field "avatar"):
// POST resident_tools.php?action=mix_cover&name=<episode.mp3>
if ($uploadAction === 'mix_cover') {
    $name = isset($_GET['name']) ? trim((string)$_GET['name']) : '';
    if ($name === '' || !preg_match('/\.mp3$/i', $name)) {
        rt_respond(400, array('ok' => false, 'error' => 'invalid_request'));
    }
    $boundShows = rt_mix_shows_for_user($user, $level, $dir);
    if (!rt_mix_authorized($dir, $user, $level, $name, $boundShows)) {
        rt_respond(403, array('ok' => false, 'error' => 'mix_forbidden'));
    }
    $key = pu_cover_key($name);
    if ($key === '') {
        rt_respond(400, array('ok' => false, 'error' => 'invalid_request'));
    }
    $coversDir = tc_directory($root);
    $saved = rd_save_uploaded_square_jpeg($coversDir, md5($key), 600);
    if ($saved !== true) {
        rt_respond(rt_cover_error_status($saved), array('ok' => false, 'error' => $saved));
    }
    if (!tc_index_update($key, true)) {
        rt_respond(503, array('ok' => false, 'error' => 'cover_index_unavailable'));
    }
    $mtime = (int)@filemtime($coversDir . '/' . md5($key) . '.jpg');
    rt_respond(200, array('ok' => true, 'cover' => tc_url($key, $mtime, false)));
}

$raw = file_get_contents('php://input');
$input = json_decode($raw, true);
if (!is_array($input)) {
    rt_respond(400, array('ok' => false, 'error' => 'invalid_request'));
}
$action = isset($input['action']) ? trim((string)$input['action']) : '';

if ($action === 'mark_seen') {
    if (!rd_mark_seen($user, $dir)) {
        rt_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
    }
    rt_respond(200, array('ok' => true));
}

if ($action === 'update_description') {
    $author = isset($input['author']) ? trim((string)$input['author']) : '';
    $title = isset($input['title']) ? trim((string)$input['title']) : '';
    $description = isset($input['description']) ? trim((string)$input['description']) : '';
    $bound = false;
    foreach (rd_user_shows($user, $dir) as $show) {
        if (lr_lower($show['author']) === lr_lower($author) && lr_lower($show['title']) === lr_lower($title)) {
            $bound = true;
            break;
        }
    }
    if (!$bound) {
        rt_respond(403, array('ok' => false, 'error' => 'show_not_bound'));
    }
    if (strlen($description) > 5000 || strpos($description, '|') !== false) {
        rt_respond(400, array('ok' => false, 'error' => 'invalid_description'));
    }
    $stored = str_replace(array("\r", "\n"), '<br>', $description);
    $updated = rd_update_show_description($author, $title, $stored, $dir);
    if ($updated === false) {
        rt_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
    }
    if ($updated < 1) {
        rt_respond(404, array('ok' => false, 'error' => 'show_not_found'));
    }
    rt_respond(200, array('ok' => true, 'description' => str_replace('<br>', "\n", $description)));
}

if ($action === 'mix_apply') {
    $token = isset($input['token']) ? trim((string)$input['token']) : '';
    $meta = pu_upload_read_meta($dir, $token);
    if (!$meta) {
        rt_respond(404, array('ok' => false, 'error' => 'upload_not_found'));
    }
    if ($level !== 1 && strtolower(trim($meta['user'])) !== strtolower(trim($user))) {
        rt_respond(403, array('ok' => false, 'error' => 'upload_forbidden'));
    }
    $author = isset($input['author']) ? trim((string)$input['author']) : '';
    $title = isset($input['title']) ? trim((string)$input['title']) : '';
    $show = rd_find_show($author, $title);
    if (!$show) {
        rt_respond(404, array('ok' => false, 'error' => 'show_not_found'));
    }
    if ($level !== 1) {
        $isBound = false;
        foreach (rd_user_shows($user, $dir) as $binding) {
            if (lr_lower($binding['author']) === lr_lower($show['author']) &&
                    lr_lower($binding['title']) === lr_lower($show['title'])) {
                $isBound = true;
                break;
            }
        }
        if (!$isBound) {
            rt_respond(403, array('ok' => false, 'error' => 'show_not_bound'));
        }
    }
    $number = isset($input['number']) ? pu_clean_part((string)$input['number'], 12) : '';
    if ($number !== '' && !preg_match('/^[0-9]{1,6}$/', $number)) {
        rt_respond(400, array('ok' => false, 'error' => 'invalid_number'));
    }
    $extra = isset($input['extra']) ? pu_clean_part((string)$input['extra'], 140) : '';
    $activate = 0;
    if (isset($input['activate_at']) && (int)$input['activate_at'] > 0) {
        $activate = (int)$input['activate_at'];
    } elseif (isset($input['activate_local'])) {
        $activate = pu_parse_local_datetime($input['activate_local']);
    }
    if ($activate <= 0) {
        rt_respond(400, array('ok' => false, 'error' => 'invalid_time'));
    }
    $newName = pu_build_episode_name($show['author'], $show['title'], $number, $extra);
    if (pu_name_taken($root, $dir, $newName)) {
        rt_respond(409, array('ok' => false, 'error' => 'episode_exists'));
    }
    $podcastDir = pu_podcast_dir($root);
    if (!is_dir($podcastDir) || !is_writable($podcastDir)) {
        rt_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
    }
    $source = pu_upload_path($dir, $token);
    $target = $podcastDir . '/' . $newName;
    $moved = @rename($source, $target);
    if (!$moved) {
        $moved = @copy($source, $target) && @unlink($source);
    }
    if (!$moved) {
        rt_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
    }
    // The cover chosen in the form becomes the cover of the new mix (key = episode name).
    if (isset($meta['cover_key']) && $meta['cover_key'] !== '') {
        pu_rekey_cover($root, $meta['cover_key'], pu_cover_key($newName));
    }
    // ID3v2 + ID3v1: Title = show + number + extra, Artist = author, Year = current year,
    // Publisher = Lugaradio, URL = www.lradio.in.
    @set_time_limit(120);
    // Cover for the ID3 APIC frame: the mix's own cover wins, otherwise the mixshow logo.
    $showImage = false;
    if (isset($meta['cover_key']) && $meta['cover_key'] !== '') {
        $showImage = pu_cover_image_data($root, pu_cover_key($newName));
    }
    if (!$showImage) {
        $showImage = pu_show_logo_image($root, $show['author']);
    }
    $tagged = pu_write_episode_tags($target, $show['title'], $show['author'], $number, $extra,
        $showImage ? $showImage['data'] : '', $showImage ? $showImage['mime'] : 'image/jpeg');
    pu_queue_add($dir, array(
        'activate' => $activate,
        'name' => $newName,
        'username' => $user,
        'author' => $show['author'],
        'title' => $show['title'],
        'created' => time()
    ));
    if (pu_queue_entry_by_name($dir, $newName) === false) {
        @rename($target, $source);
        rt_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
    }
    pu_upload_delete($dir, $token);
    // At most 5 mixes per show (for both residents and admins): the oldest ones are removed.
    $removedMixes = pu_prune_show_mixes($root, $dir, $show['author'], $show['title'], 5, $newName);
    pu_process_queue($root, $dir);
    $stillQueued = pu_queue_entry_by_name($dir, $newName) !== false;
    rt_respond(200, array(
        'ok' => true,
        'name' => $newName,
        'title' => pu_episode_title($newName),
        'activate_at' => $activate,
        'queued' => $stillQueued,
        'removed' => $removedMixes,
        'tagged' => $tagged
    ));
}

if ($action === 'mix_edit') {
    $name = isset($input['name']) ? trim((string)$input['name']) : '';
    if ($name === '' || !preg_match('/\.mp3$/i', $name)) {
        rt_respond(400, array('ok' => false, 'error' => 'invalid_request'));
    }
    $boundShows = rt_mix_shows_for_user($user, $level, $dir);
    if (!rt_mix_authorized($dir, $user, $level, $name, $boundShows)) {
        rt_respond(403, array('ok' => false, 'error' => 'mix_forbidden'));
    }
    $show = rt_mix_show($dir, $name, $boundShows);
    if (!$show || trim($show['author']) === '' || trim($show['title']) === '') {
        rt_respond(400, array('ok' => false, 'error' => 'show_unknown'));
    }
    $number = isset($input['number']) ? pu_clean_part((string)$input['number'], 12) : '';
    if ($number !== '' && !preg_match('/^[0-9]{1,6}$/', $number)) {
        rt_respond(400, array('ok' => false, 'error' => 'invalid_number'));
    }
    $extra = isset($input['extra']) ? pu_clean_part((string)$input['extra'], 140) : '';
    $newName = pu_build_episode_name($show['author'], $show['title'], $number, $extra);
    if ($newName !== $name) {
        $renamed = pu_rename_episode($root, $dir, $name, $newName);
        if ($renamed === 'exists') {
            rt_respond(409, array('ok' => false, 'error' => 'episode_exists'));
        }
        if (!$renamed) {
            rt_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
        }
    }
    // Refresh the ID3 tags after the number/extra title changed (Title depends on them).
    $episodeFile = pu_podcast_dir($root) . '/' . $newName;
    if (is_file($episodeFile)) {
        @set_time_limit(120);
        // Cover for ID3: the mix's own cover if it has one, otherwise the mixshow logo.
        $showImage = pu_cover_image_data($root, pu_cover_key($newName));
        if (!$showImage) {
            $showImage = pu_show_logo_image($root, $show['author']);
        }
        pu_write_episode_tags($episodeFile, $show['title'], $show['author'], $number, $extra,
            $showImage ? $showImage['data'] : '', $showImage ? $showImage['mime'] : 'image/jpeg');
    }
    // A mix that is still waiting in the queue (not published yet) can be rescheduled.
    $activateTs = 0;
    if (isset($input['activate_at']) && (int)$input['activate_at'] > 0) {
        $activateTs = (int)$input['activate_at'];
    } elseif (isset($input['activate_local']) && trim((string)$input['activate_local']) !== '') {
        $activateTs = pu_parse_local_datetime($input['activate_local']);
        if ($activateTs <= 0) {
            rt_respond(400, array('ok' => false, 'error' => 'invalid_time'));
        }
    }
    $queuedEntry = pu_queue_entry_by_name($dir, $newName);
    $isQueued = $queuedEntry !== false;
    if ($activateTs > 0) {
        if (!$isQueued) {
            rt_respond(409, array('ok' => false, 'error' => 'not_scheduled'));
        }
        $scheduled = pu_queue_set_activate($dir, $newName, $activateTs);
        if ($scheduled === 'not_found') {
            rt_respond(409, array('ok' => false, 'error' => 'not_scheduled'));
        }
        if (!$scheduled) {
            rt_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
        }
        // If the new time has already come, publish right away (same as listeners_sampler would do).
        pu_process_queue($root, $dir);
        $queuedEntry = pu_queue_entry_by_name($dir, $newName);
        $isQueued = $queuedEntry !== false;
    }
    $activateAt = 0;
    if ($isQueued && is_array($queuedEntry)) {
        $activateAt = (int)$queuedEntry['activate'];
    } elseif (isset($input['activate_at']) && (int)$input['activate_at'] > 0) {
        $activateAt = (int)$input['activate_at'];
    } elseif ($activateTs > 0) {
        $activateAt = $activateTs;
    }
    rt_respond(200, array(
        'ok' => true,
        'name' => $newName,
        'title' => pu_episode_title($newName),
        'number' => $number,
        'extra' => $extra,
        'queued' => $isQueued,
        'activate_at' => $activateAt,
        'activate_local' => pu_format_local_datetime($activateAt)
    ));
}

if ($action === 'mix_delete') {
    $name = isset($input['name']) ? trim((string)$input['name']) : '';
    if ($name === '' || !preg_match('/\.mp3$/i', $name)) {
        rt_respond(400, array('ok' => false, 'error' => 'invalid_request'));
    }
    $boundShows = rt_mix_shows_for_user($user, $level, $dir);
    if (!rt_mix_authorized($dir, $user, $level, $name, $boundShows)) {
        rt_respond(403, array('ok' => false, 'error' => 'mix_forbidden'));
    }
    if (!pu_delete_episode($root, $dir, $name)) {
        rt_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
    }
    rt_respond(200, array('ok' => true));
}

// Deletes a temporary (not yet published) uploaded file, including incomplete .part data.
if ($action === 'mix_cancel_upload') {
    $token = isset($input['token']) ? trim((string)$input['token']) : '';
    if (!pu_valid_token($token)) {
        rt_respond(400, array('ok' => false, 'error' => 'invalid_request'));
    }
    $meta = pu_upload_read_meta($dir, $token);
    if ($meta && $level !== 1 && strtolower(trim($meta['user'])) !== strtolower(trim($user))) {
        rt_respond(403, array('ok' => false, 'error' => 'upload_forbidden'));
    }
    pu_upload_delete($dir, $token);
    $partPath = pu_upload_part_path($dir, $token);
    if (is_file($partPath)) {
        @unlink($partPath);
    }
    // The temporary cover of this upload goes away with it.
    if ($meta && isset($meta['cover_key']) && strpos($meta['cover_key'], 'mixupload:') === 0) {
        pu_delete_cover_key($root, $meta['cover_key']);
    }
    rt_respond(200, array('ok' => true));
}

// Removes the cover of a mix: a published mix ("name") or a mix still in the upload form ("token").
if ($action === 'mix_cover_delete') {
    $token = isset($input['token']) ? trim((string)$input['token']) : '';
    if ($token !== '') {
        if (!pu_valid_token($token)) {
            rt_respond(400, array('ok' => false, 'error' => 'invalid_request'));
        }
        $meta = pu_upload_read_meta($dir, $token);
        if (!$meta) {
            rt_respond(404, array('ok' => false, 'error' => 'upload_not_found'));
        }
        if ($level !== 1 && strtolower(trim($meta['user'])) !== strtolower(trim($user))) {
            rt_respond(403, array('ok' => false, 'error' => 'upload_forbidden'));
        }
        $key = isset($meta['cover_key']) && $meta['cover_key'] !== '' ? $meta['cover_key'] : pu_upload_cover_key($token);
        pu_delete_cover_key($root, $key);
        $meta['cover_key'] = '';
        pu_upload_write_meta($dir, $token, $meta);
        rt_respond(200, array('ok' => true));
    }
    $name = isset($input['name']) ? trim((string)$input['name']) : '';
    if ($name === '' || !preg_match('/\.mp3$/i', $name)) {
        rt_respond(400, array('ok' => false, 'error' => 'invalid_request'));
    }
    $boundShows = rt_mix_shows_for_user($user, $level, $dir);
    if (!rt_mix_authorized($dir, $user, $level, $name, $boundShows)) {
        rt_respond(403, array('ok' => false, 'error' => 'mix_forbidden'));
    }
    pu_delete_episode_cover($root, $name);
    rt_respond(200, array('ok' => true));
}

rt_respond(400, array('ok' => false, 'error' => 'unknown_action'));

