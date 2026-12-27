<?php
ini_set('display_errors', 0);
error_reporting(E_ALL);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

require_once dirname(__FILE__) . '/inc/seo.php';
require_once dirname(__FILE__) . '/inc/resident_dj.php';

function admin_tools_respond($status, $payload)
{
    $messages = array(
        400 => 'Bad Request',
        401 => 'Unauthorized',
        403 => 'Forbidden',
        404 => 'Not Found',
        405 => 'Method Not Allowed',
        409 => 'Conflict',
        413 => 'Payload Too Large',
        500 => 'Internal Server Error',
        503 => 'Service Unavailable'
    );
    $message = isset($messages[$status]) ? $messages[$status] : 'OK';
    header('HTTP/1.1 ' . $status . ' ' . $message);
    echo json_encode($payload);
    exit;
}

function admin_tools_bearer()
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
        } elseif (isset($headers['authorization'])) {
            $authorization = trim($headers['authorization']);
        }
    }
    if (preg_match('/^Bearer\s+([A-Za-z0-9]+)$/i', $authorization, $matches)) {
        return $matches[1];
    }
    return '';
}

function admin_tools_user_fields($line)
{
    $fields = explode('|', trim($line));
    if (count($fields) > 7 && $fields[count($fields) - 1] === '') {
        array_pop($fields);
    }
    if (count($fields) > 7) {
        $fields = array_slice($fields, 0, 7);
    }
    while (count($fields) < 7) {
        $fields[] = '';
    }
    $fields[0] = preg_replace('/^\xEF\xBB\xBF/', '', trim($fields[0]));
    return $fields;
}

function admin_tools_require_admin($documentRoot)
{
    $token = admin_tools_bearer();
    $tokensFile = $documentRoot . '/data/playlists/tokens.txt';
    $usersFile = $documentRoot . '/data/log_base.txt';
    if ($token === '') {
        admin_tools_respond(401, array('ok' => false, 'error' => 'authentication_required'));
    }
    if (!is_readable($tokensFile) || !is_readable($usersFile)) {
        admin_tools_respond(503, array('ok' => false, 'error' => 'account_storage_unavailable'));
    }
    $username = '';
    $tokens = file($tokensFile, FILE_IGNORE_NEW_LINES);
    if (is_array($tokens)) {
        foreach ($tokens as $line) {
            $fields = explode('|', trim($line));
            if (count($fields) < 3 || trim($fields[0]) !== $token) {
                continue;
            }
            if ((int)trim($fields[2]) < time()) {
                admin_tools_respond(401, array('ok' => false, 'error' => 'token_expired'));
            }
            $username = trim($fields[1]);
            break;
        }
    }
    if ($username === '') {
        admin_tools_respond(401, array('ok' => false, 'error' => 'invalid_token'));
    }

    $users = file($usersFile, FILE_IGNORE_NEW_LINES);
    if (is_array($users)) {
        foreach ($users as $line) {
            $fields = admin_tools_user_fields($line);
            if ($fields[0] === $username && (int)$fields[2] === 1) {
                return array('username' => $username, 'users_file' => $usersFile);
            }
        }
    }
    admin_tools_respond(403, array('ok' => false, 'error' => 'admin_required'));
}

function admin_tools_read_lines($path)
{
    if (!is_file($path) || !is_readable($path)) {
        admin_tools_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES);
    if (!is_array($lines)) {
        admin_tools_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
    }
    return $lines;
}

function admin_tools_write_locked($path, $callback)
{
    if (!is_file($path) || !is_readable($path) || !is_writable($path)) {
        admin_tools_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
    }
    $lockPath = $path . '.admin_lock';
    $lock = fopen($lockPath, 'c');
    if (!$lock || !flock($lock, LOCK_EX)) {
        if ($lock) {
            fclose($lock);
        }
        admin_tools_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
    }
    $content = file_get_contents($path);
    if ($content === false) {
        flock($lock, LOCK_UN);
        fclose($lock);
        admin_tools_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
    }
    $result = call_user_func($callback, $content);
    if (!is_array($result) || !isset($result['content'])) {
        flock($lock, LOCK_UN);
        fclose($lock);
        admin_tools_respond(500, array('ok' => false, 'error' => 'update_failed'));
    }
    $temporary = $path . '.tmp_' . md5(uniqid('', true));
    $written = file_put_contents($temporary, $result['content']);
    $permissions = fileperms($path);
    if ($written === false || $written !== strlen($result['content']) ||
            ($permissions !== false && !@chmod($temporary, $permissions & 0777)) ||
            !@rename($temporary, $path)) {
        if (file_exists($temporary)) {
            @unlink($temporary);
        }
        flock($lock, LOCK_UN);
        fclose($lock);
        admin_tools_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
    }
    flock($lock, LOCK_UN);
    fclose($lock);
    return isset($result['response']) ? $result['response'] : array('ok' => true);
}

function admin_tools_lines_content($lines)
{
    return count($lines) ? implode("\n", $lines) . "\n" : '';
}

function admin_tools_scan_files($folder, $baseFolder, &$files)
{
    if (!is_dir($folder) || is_link($folder)) {
        return;
    }
    $entries = scandir($folder);
    if (!is_array($entries)) {
        return;
    }
    foreach ($entries as $entry) {
        if ($entry === '.' || $entry === '..' || $entry === 'Waves') {
            continue;
        }
        $fullPath = $folder . DIRECTORY_SEPARATOR . $entry;
        if (is_link($fullPath)) {
            continue;
        }
        if (is_dir($fullPath)) {
            admin_tools_scan_files($fullPath, $baseFolder, $files);
        } elseif (is_file($fullPath) && strtolower(pathinfo($entry, PATHINFO_EXTENSION)) === 'mp3') {
            $relative = substr($fullPath, strlen($baseFolder) + 1);
            $files[] = array(
                'name' => basename($fullPath),
                'genre' => basename(dirname($relative))
            );
        }
    }
}

$documentRoot = isset($_SERVER['DOCUMENT_ROOT']) ? rtrim($_SERVER['DOCUMENT_ROOT'], '/\\') : '';
if ($documentRoot === '') {
    admin_tools_respond(503, array('ok' => false, 'error' => 'document_root_unavailable'));
}
$admin = admin_tools_require_admin($documentRoot);
$method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '';
$section = isset($_GET['section']) ? trim((string)$_GET['section']) : '';
$dataDirectory = $documentRoot . '/data';

// Returns the catalogue name (base.txt / top40.txt) matching $name, or '' when unknown.
function admin_tools_find_catalog_track($dataDirectory, $name)
{
    require_once dirname(__FILE__) . '/inc/track_covers.php';
    $needle = tc_key($name);
    if ($needle === '' || strlen($name) > 300) {
        return '';
    }
    foreach (array('base.txt' => 0, 'top40.txt' => 1) as $file => $column) {
        if (!is_readable($dataDirectory . '/' . $file)) {
            continue;
        }
        foreach (file($dataDirectory . '/' . $file, FILE_IGNORE_NEW_LINES) as $line) {
            $fields = explode('|', $line);
            if (isset($fields[$column]) && tc_key(preg_replace('/^\xEF\xBB\xBF/', '', $fields[$column])) === $needle) {
                return trim($fields[$column]);
            }
        }
    }
    return '';
}

if ($method === 'GET' && $section === 'tracks') {
    $tracksFile = $dataDirectory . '/base.txt';
    if (!is_file($tracksFile) || !is_readable($tracksFile)) {
        admin_tools_respond(503, array('ok' => false, 'error' => 'audio_catalog_unavailable'));
    }
    require_once dirname(__FILE__) . '/inc/track_signatures.php';
    $signatureReport = ts_catalog_signature_report($documentRoot, $dataDirectory);
    require_once dirname(__FILE__) . '/inc/track_covers.php';
    $localCovers = tc_list();
    $trackFilter = isset($_GET['filter']) && is_string($_GET['filter']) ? $_GET['filter'] : 'all';
    if (!in_array($trackFilter, array('all', 'active', 'inactive'), true)) {
        $trackFilter = 'all';
    }
    $trackSort = isset($_GET['sort']) && is_string($_GET['sort']) ? $_GET['sort'] : 'name';
    if (!in_array($trackSort, array('name', 'likes', 'added', 'genre', 'status', 'signature'), true)) {
        $trackSort = 'name';
    }
    $trackDir = (isset($_GET['dir']) && $_GET['dir'] === 'desc') ? 'desc' : 'asc';
    $trackQuery = isset($_GET['q']) && is_string($_GET['q']) ? strtolower(trim($_GET['q'])) : '';
    $trackOffset = isset($_GET['offset']) ? max(0, (int)$_GET['offset']) : 0;
    $trackLimit = isset($_GET['limit']) ? (int)$_GET['limit'] : 50;
    $trackLimit = max(10, min($trackLimit, 100));

    $trackRows = array();
    $activeTotal = 0;
    $inactiveTotal = 0;
    foreach (admin_tools_read_lines($tracksFile) as $line) {
        $line = trim(preg_replace('/^\xEF\xBB\xBF/', '', $line));
        if ($line === '') {
            continue;
        }
        $fields = array_pad(explode('|', $line), 5, '');
        $name = trim($fields[0]);
        if ($name === '' || strcasecmp($name, 'Thumbs.db') === 0) {
            continue;
        }
        $isActive = trim($fields[4]) !== 'inactive';
        if ($isActive) {
            $activeTotal++;
        } else {
            $inactiveTotal++;
        }
        if ($trackFilter === 'active' && !$isActive) {
            continue;
        }
        if ($trackFilter === 'inactive' && $isActive) {
            continue;
        }
        $genre = trim($fields[3]);
        if ($trackQuery !== '' && strpos(strtolower($name), $trackQuery) === false &&
                strpos(strtolower($genre), $trackQuery) === false) {
            continue;
        }
        $trackKey = tc_key($name);
        $trackRows[] = array(
            'name' => $name,
            'likes' => (int)$fields[1],
            'added' => (int)$fields[2],
            'genre' => $genre,
            'active' => $isActive,
            'signature' => isset($signatureReport['names'][$name]) ? $signatureReport['names'][$name] : null,
            'cover' => isset($localCovers[$trackKey]) ? tc_url($trackKey, $localCovers[$trackKey], false) : ''
        );
    }
    usort($trackRows, function ($a, $b) use ($trackSort) {
        switch ($trackSort) {
            case 'likes':
                $compare = $a['likes'] - $b['likes'];
                break;
            case 'added':
                $compare = $a['added'] - $b['added'];
                break;
            case 'genre':
                $compare = strcasecmp($a['genre'], $b['genre']);
                break;
            case 'status':
                $compare = ($a['active'] === $b['active']) ? 0 : ($a['active'] ? 1 : -1);
                break;
            case 'signature':
                $aMissing = ($a['signature'] === false);
                $bMissing = ($b['signature'] === false);
                $compare = ($aMissing === $bMissing) ? 0 : ($aMissing ? -1 : 1);
                break;
            default:
                $compare = 0;
        }
        if ($compare === 0) {
            $compare = strcasecmp($a['name'], $b['name']);
        }
        return $compare;
    });
    if ($trackDir === 'desc') {
        $trackRows = array_reverse($trackRows);
    }
    admin_tools_respond(200, array(
        'ok' => true,
        'total' => count($trackRows),
        'active_total' => $activeTotal,
        'inactive_total' => $inactiveTotal,
        'filter' => $trackFilter,
        'sort' => $trackSort,
        'dir' => $trackDir,
        'offset' => $trackOffset,
        'limit' => $trackLimit,
        'tracks' => array_slice($trackRows, $trackOffset, $trackLimit),
        'signatures' => array(
            'total' => $signatureReport['total'],
            'missing_total' => $signatureReport['missing_total'],
            'missing' => $signatureReport['missing']
        )
    ));
}

if ($method === 'GET' && $section === 'track_upload') {
    require_once dirname(__FILE__) . '/inc/track_upload.php';
    admin_tools_respond(200, array(
        'ok' => true,
        'genres' => tu_genres($documentRoot, $dataDirectory),
        'default_genre' => tu_default_genre($documentRoot, $dataDirectory),
        'uploads' => tu_list_uploads($documentRoot, $dataDirectory)
    ));
}

if ($method === 'GET' && $section === 'covers') {
    require_once dirname(__FILE__) . '/inc/track_covers.php';
    $query = isset($_GET['q']) && is_string($_GET['q']) ? tc_key($_GET['q']) : '';
    if ($query === '' || strlen($query) > 200) {
        admin_tools_respond(200, array('ok' => true, 'tracks' => array(), 'local_total' => count(tc_list())));
    }
    $local = tc_list();
    $found = array();
    foreach (array('base.txt' => 0, 'top40.txt' => 1) as $file => $column) {
        if (!is_readable($dataDirectory . '/' . $file)) {
            continue;
        }
        foreach (file($dataDirectory . '/' . $file, FILE_IGNORE_NEW_LINES) as $line) {
            $fields = explode('|', $line);
            if (!isset($fields[$column])) {
                continue;
            }
            $name = trim(preg_replace('/^\xEF\xBB\xBF/', '', $fields[$column]));
            $key = tc_key($name);
            if ($key === '' || isset($found[$key]) || strpos($key, $query) === false) {
                continue;
            }
            $found[$key] = array(
                'name' => $name,
                'cover' => isset($local[$key]) ? tc_url($key, $local[$key], false) : ''
            );
            if (count($found) >= 30) {
                break 2;
            }
        }
    }
    admin_tools_respond(200, array('ok' => true, 'tracks' => array_values($found), 'local_total' => count($local)));
}

if ($method === 'GET' && $section === 'cover_proposals') {
    require_once dirname(__FILE__) . '/inc/track_cover_proposals.php';
    $filter = isset($_GET['filter']) && is_string($_GET['filter']) ? trim($_GET['filter']) : 'pending';
    if ($filter !== 'pending' && $filter !== 'approved' && $filter !== 'rejected' && $filter !== 'all') {
        $filter = 'pending';
    }
    
    $status = $filter === 'all' ? '' : $filter;
    $proposals = tcp_list_proposals($status);
    $result = array();
    
    foreach ($proposals as $proposal) {
        $result[] = tcp_get_proposal_with_url($proposal);
    }
    
    // Sort by newest first
    usort($result, function ($a, $b) {
        return $b['timestamp'] - $a['timestamp'];
    });
    
    admin_tools_respond(200, array('ok' => true, 'proposals' => $result));
}

if ($method === 'GET' && $section === 'cover_proposals_count') {
    require_once dirname(__FILE__) . '/inc/track_cover_proposals.php';
    $pendingProposals = tcp_list_proposals(TCP_STATUS_PENDING);
    admin_tools_respond(200, array('ok' => true, 'pending_count' => count($pendingProposals)));
}

if ($method === 'GET' && $section === 'cover_finder') {
    require_once dirname(__FILE__) . '/inc/cover_auto_finder.php';
    $action = isset($_GET['action']) && is_string($_GET['action']) ? $_GET['action'] : '';
    
    if ($action === 'stats') {
        $finder = new CoverAutoFinder($documentRoot);
        $stats = $finder->getStats($dataDirectory);
        admin_tools_respond(200, array('ok' => true, 'stats' => $stats));
    } elseif ($action === 'find') {
        $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 10;
        $limit = max(1, min($limit, 50));

        // Cursor: key of the last track handled by the previous batch. A cursor keeps the
        // paging stable while freshly found covers leave the "missing" list.
        $after = isset($_GET['after']) && is_string($_GET['after']) ? trim($_GET['after']) : '';
        if (strlen($after) > 300) {
            $after = substr($after, 0, 300);
        }

        // Write debug marker to verify this code path is being executed
        @file_put_contents($documentRoot . '/data/cover_finder_debug_marker.txt',
            date('Y-m-d H:i:s') . " - Called with limit=$limit, after=" . ($after === '' ? '-' : $after) . "\n", FILE_APPEND);

        $finder = new CoverAutoFinder($documentRoot);

        // This runs in background - set longer timeout
        set_time_limit(300);

        $result = $finder->findMissingCovers($dataDirectory, $limit, $after);
        admin_tools_respond(200, array('ok' => true, 'result' => $result));
    } elseif ($action === 'missing') {
        // Active catalogue tracks without a stored cover (for the manual per-track list).
        $finder = new CoverAutoFinder($documentRoot);
        $missingTracks = $finder->missingCovers($dataDirectory);
        admin_tools_respond(200, array(
            'ok' => true,
            'tracks' => $missingTracks,
            'total' => count($missingTracks),
            'covers_total' => count(tc_list())
        ));
    } elseif ($action === 'find_one') {
        // Cover search for one track requested from the missing-covers list.
        $singleTrack = isset($_GET['track']) && is_string($_GET['track']) ? trim($_GET['track']) : '';
        if ($singleTrack === '' || strlen($singleTrack) > 300) {
            admin_tools_respond(400, array('ok' => false, 'error' => 'invalid_request'));
        }
        $finder = new CoverAutoFinder($documentRoot);
        set_time_limit(120);
        $singleFound = $finder->findOne($dataDirectory, $singleTrack);
        admin_tools_respond(200, array('ok' => true, 'found' => $singleFound ? true : false, 'track' => $singleTrack));
    } elseif ($action === 'inactive_covers') {
        // Covers of tracks that are still in base.txt but marked inactive.
        $inactiveCovers = tc_inactive_cover_list($dataDirectory);
        admin_tools_respond(200, array(
            'ok' => true,
            'covers' => $inactiveCovers,
            'total' => count($inactiveCovers),
            'covers_total' => count(tc_list())
        ));
    } elseif ($action === 'orphan_covers') {
        // Covers on the server whose track is no longer listed in base.txt/top40.txt.
        $orphans = tc_orphan_covers($dataDirectory);
        admin_tools_respond(200, array(
            'ok' => true,
            'orphans' => $orphans,
            'total' => count($orphans),
            'covers_total' => count(tc_list())
        ));
    } elseif ($action === 'orphan_waves') {
        // Signature PNGs in the Waves folders whose track is no longer in the catalogues.
        require_once dirname(__FILE__) . '/inc/track_signatures.php';
        $scan = ts_orphans($documentRoot, $dataDirectory);
        admin_tools_respond(200, array(
            'ok' => true,
            'orphans' => $scan['orphans'],
            'total' => $scan['total'],
            'folders' => $scan['folders']
        ));
    } else {
        admin_tools_respond(400, array('ok' => false, 'error' => 'unknown_action'));
    }
}

if ($method === 'GET') {
    if ($section === 'users') {
        $records = array();
        // Resident DJ mixshow bindings: username => [{author, title}, ...]
        $bindings = array();
        foreach (rd_bindings($dataDirectory . '/') as $binding) {
            $bindingUser = strtolower($binding['username']);
            if (!isset($bindings[$bindingUser])) {
                $bindings[$bindingUser] = array();
            }
            $bindings[$bindingUser][] = array('author' => $binding['author'], 'title' => $binding['title']);
        }
        foreach (admin_tools_read_lines($dataDirectory . '/log_base.txt') as $line) {
            if (trim($line) === '') {
                continue;
            }
            $fields = admin_tools_user_fields($line);
            $userKey = strtolower($fields[0]);
            $records[] = array(
                'username' => $fields[0],
                'level' => (int)$fields[2],
                'email' => trim($fields[3]),
                'registered' => (int)$fields[4],
                'last_login' => (int)$fields[5],
                'country' => trim($fields[6]),
                'shows' => isset($bindings[$userKey]) ? $bindings[$userKey] : array()
            );
        }
        admin_tools_respond(200, array('ok' => true, 'users' => $records, 'shows' => rd_all_shows()));
    }
    if ($section === 'mailer') {
        require_once dirname(__FILE__) . '/inc/mailer.php';
        $records = array();
        foreach (admin_tools_read_lines($dataDirectory . '/log_base.txt') as $line) {
            if (trim($line) === '') {
                continue;
            }
            $fields = admin_tools_user_fields($line);
            $email = trim($fields[3]);
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            $records[] = array(
                'username' => $fields[0],
                'email' => $email,
                'level' => (int)$fields[2],
                'registered' => (int)$fields[4]
            );
        }
        $missing = array();
        $configured = mailer_config($missing) !== false;
        admin_tools_respond(200, array(
            'ok' => true,
            'users' => $records,
            'configured' => $configured,
            'missing' => $missing
        ));
    }
    if ($section === 'schedule') {
        $records = array();
        foreach (admin_tools_read_lines($dataDirectory . '/air_base.txt') as $index => $line) {
            if (trim($line) === '') {
                continue;
            }
            $fields = explode('|', $line);
            while (count($fields) < 9) {
                $fields[] = '';
            }
            $records[] = array(
                'index' => (int)$index,
                'day' => (int)$fields[0],
                'time' => trim($fields[1]),
                'title' => trim($fields[2]),
                'author' => trim($fields[3]),
                'weeks' => array((int)$fields[4], (int)$fields[5], (int)$fields[6], (int)$fields[7]),
                'description' => str_replace('<br>', "\n", trim($fields[8]))
            );
        }
        admin_tools_respond(200, array('ok' => true, 'shows' => $records));
    }
    if ($section === 'chat') {
        $records = array();
        foreach (admin_tools_read_lines($dataDirectory . '/mesage.db') as $index => $line) {
            if (trim($line) === '') {
                continue;
            }
            $fields = explode('^', $line, 3);
            $records[] = array(
                'index' => (int)$index,
                'username' => isset($fields[0]) ? $fields[0] : '',
                'time' => isset($fields[1]) ? $fields[1] : '',
                'message' => isset($fields[2]) ? trim($fields[2]) : ''
            );
        }
        admin_tools_respond(200, array('ok' => true, 'messages' => $records));
    }
    if ($section === 'notify') {
        require_once dirname(__FILE__) . '/inc/guest_dj_admin.php';
        $pendingIds = array();
        foreach (gdj_all_submissions() as $sub) {
            $st = isset($sub['status']) ? $sub['status'] : 'pending';
            if ($st === 'pending') {
                $pendingIds[] = $sub['id'];
            }
        }
        $chatLines = array();
        foreach (admin_tools_read_lines($dataDirectory . '/mesage.db') as $line) {
            if (trim($line) !== '') {
                $chatLines[] = trim($line);
            }
        }
        $chatTail = array();
        foreach (array_slice($chatLines, -100) as $line) {
            $fields = explode('^', $line, 3);
            $chatTail[] = array('sig' => md5($line), 'username' => $fields[0]);
        }
        admin_tools_respond(200, array('ok' => true, 'guest_ids' => array_slice($pendingIds, 0, 500), 'chat_tail' => $chatTail));
    }
    if ($section === 'ip') {
        $logs = array(
            '192' => getenv('LRADIO_STREAM_LOG_192'),
            '128' => getenv('LRADIO_STREAM_LOG_128')
        );
        if (!$logs['192'] || !$logs['128'] || !is_readable($logs['192']) || !is_readable($logs['128']) ||
                !is_file($logs['192']) || !is_file($logs['128']) ||
                filesize($logs['192']) > 5242880 || filesize($logs['128']) > 5242880) {
            admin_tools_respond(503, array('ok' => false, 'error' => 'ip_logs_unavailable'));
        }
        $streams = array();
        foreach ($logs as $name => $path) {
            $content = file_get_contents($path);
            if ($content === false) {
                admin_tools_respond(503, array('ok' => false, 'error' => 'ip_logs_unavailable'));
            }
            $counts = array();
            if (preg_match_all('/(?<![0-9])(?:[0-9]{1,3}\.){3}[0-9]{1,3}(?![0-9])/', $content, $matches)) {
                foreach ($matches[0] as $ip) {
                    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                        if (!isset($counts[$ip])) {
                            $counts[$ip] = 0;
                        }
                        $counts[$ip]++;
                    }
                }
            }
            arsort($counts, SORT_NUMERIC);
            $entries = array();
            foreach ($counts as $ip => $connections) {
                $entries[] = array('ip' => $ip, 'connections' => $connections);
                if (count($entries) >= 500) {
                    break;
                }
            }
            $streams[] = array('name' => $name . ' kbps', 'entries' => $entries);
        }
        admin_tools_respond(200, array('ok' => true, 'streams' => $streams));
    }
    if (strpos($section, 'guest_') === 0) {
        require_once dirname(__FILE__) . '/inc/guest_dj_admin.php';
        $guestResult = gdj_admin_get($section);
        if ($guestResult) {
            admin_tools_respond($guestResult[0], $guestResult[1]);
        }
    }
    if ($section === 'geo') {
        require_once dirname(__FILE__) . '/inc/geo.php';
        $geoSnap = geo_snapshot($dataDirectory . '/');
        $geoPasswordFile = $dataDirectory . '/shoutcast_admin.txt';
        $geoSource = 'default';
        if (getenv('LRADIO_SHOUTCAST_PASSWORD')) {
            $geoSource = 'env';
        } elseif (is_file($geoPasswordFile) && trim((string) @file_get_contents($geoPasswordFile)) !== '') {
            $geoSource = 'file';
        }
        $geoLastRun = null;
        $geoStatusFile = $dataDirectory . '/geo_status.txt';
        if (is_file($geoStatusFile)) {
            $geoParts = explode('|', trim((string) @file_get_contents($geoStatusFile)), 3);
            $geoLastRun = array(
                'time' => (int) $geoParts[0],
                'ok' => isset($geoParts[1]) && $geoParts[1] === '1',
                'detail' => isset($geoParts[2]) ? $geoParts[2] : ''
            );
        }
        admin_tools_respond(200, array(
            'ok' => true,
            'data' => $geoSnap,
            'cache_rows' => count(geo_read_lines($dataDirectory . '/geo_cache.txt')),
            'pending_rows' => count(geo_read_lines($dataDirectory . '/geo_pending.txt')),
            'password_source' => $geoSource,
            'last_run' => $geoLastRun
        ));
    }
    if ($section === 'live') {
        $liveMode = 'admins';
        $liveModeFile = $dataDirectory . '/live_counter.txt';
        if (is_file($liveModeFile)) {
            $liveStored = trim((string) @file_get_contents($liveModeFile));
            if (in_array($liveStored, array('off', 'admins', 'all'), true)) {
                $liveMode = $liveStored;
            }
        }
        admin_tools_respond(200, array('ok' => true, 'mode' => $liveMode));
    }
    if ($section === 'track_battles') {
        require_once dirname(__FILE__) . '/inc/track_battles.php';
        require_once dirname(__FILE__) . '/inc/track_nominations.php';
        $battleResult = tb_admin_get($section);
        $nominations = tn_admin_list();
        if ($nominations === false) {
            admin_tools_respond(503, array('ok' => false, 'error' => 'nomination_storage_unavailable'));
        }
        $battleResult[1]['nominations'] = $nominations;
        admin_tools_respond($battleResult[0], $battleResult[1]);
    }
    admin_tools_respond(400, array('ok' => false, 'error' => 'unknown_section'));
}

if ($method !== 'POST') {
    admin_tools_respond(405, array('ok' => false, 'error' => 'method_not_allowed'));
}

function admin_tools_save_square_jpeg($targetDirectory, $name, $size = 512, $coverKey = null, $extraResponse = null)
{
    if (!isset($_FILES['avatar']) || $_FILES['avatar']['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($_FILES['avatar']['tmp_name'])) {
        admin_tools_respond(400, array('ok' => false, 'error' => 'upload_failed'));
    }
    if (!is_dir($targetDirectory)) {
        @mkdir($targetDirectory, 0755, true);
    }
    $tmpFile = $_FILES['avatar']['tmp_name'];
    $info = (int)$_FILES['avatar']['size'] <= 10485760 ? @getimagesize($tmpFile) : false;
    if (!$info || $info[0] < 1 || $info[1] < 1 || $info[0] > 10000 || $info[1] > 10000 || $info[0] * $info[1] > 40000000) {
        admin_tools_respond(415, array('ok' => false, 'error' => 'invalid_image'));
    }
    $creators = array('image/jpeg' => 'imagecreatefromjpeg', 'image/png' => 'imagecreatefrompng', 'image/gif' => 'imagecreatefromgif');
    if (!function_exists('imagecreatetruecolor') || !function_exists('imagejpeg')) {
        admin_tools_respond(503, array('ok' => false, 'error' => 'image_processing_unavailable'));
    }
    if (!isset($creators[$info['mime']]) || !function_exists($creators[$info['mime']])) {
        admin_tools_respond(415, array('ok' => false, 'error' => 'unsupported_image_format'));
    }
    $source = @call_user_func($creators[$info['mime']], $tmpFile);
    if (!$source || !is_dir($targetDirectory) || !is_writable($targetDirectory)) {
        admin_tools_respond(503, array('ok' => false, 'error' => 'avatar_storage_unavailable'));
    }
    $side = min($info[0], $info[1]);
    $output = imagecreatetruecolor($size, $size);
    imagefill($output, 0, 0, imagecolorallocate($output, 255, 255, 255));
    imagecopyresampled($output, $source, 0, 0, (int)(($info[0] - $side) / 2), (int)(($info[1] - $side) / 2), $size, $size, $side, $side);
    $target = $targetDirectory . '/' . $name . '.jpg';
    $temporary = $target . '.tmp_' . md5(uniqid('', true));
    $saved = imagejpeg($output, $temporary, 82);
    imagedestroy($source);
    imagedestroy($output);
    if (!$saved || !@rename($temporary, $target)) {
        @unlink($temporary);
        admin_tools_respond(503, array('ok' => false, 'error' => 'avatar_save_failed'));
    }
    if ($coverKey !== null && !tc_index_update($coverKey, true)) {
        @unlink($target);
        admin_tools_respond(503, array('ok' => false, 'error' => 'cover_index_unavailable'));
    }
    $payload = array('ok' => true);
    if (is_callable($extraResponse)) {
        $extra = call_user_func($extraResponse, $target);
        if (is_array($extra)) {
            $payload = array_merge($payload, $extra);
        }
    } elseif (is_array($extraResponse)) {
        $payload = array_merge($payload, $extraResponse);
    }
    admin_tools_respond(200, $payload);
}

$uploadAction = isset($_GET['action']) ? $_GET['action'] : '';

// Track base upload: the browser sends every MP3 in ~1 MB parts so PHP upload limits
// (upload_max_filesize / post_max_size) do not block large files.
// POST admin_tools.php?action=track_upload_chunk&token=<32hex>&index=<n>&chunks=<total>&filename=<name>
if ($uploadAction === 'track_upload_chunk') {
    require_once dirname(__FILE__) . '/inc/track_upload.php';
    $tuToken = isset($_GET['token']) ? trim((string)$_GET['token']) : '';
    if (!tu_valid_token($tuToken)) {
        admin_tools_respond(400, array('ok' => false, 'error' => 'invalid_request'));
    }
    $tuIndex = isset($_GET['index']) ? (int)$_GET['index'] : -1;
    $tuChunks = isset($_GET['chunks']) ? (int)$_GET['chunks'] : 0;
    if ($tuIndex < 0 || $tuChunks < 1 || $tuIndex >= $tuChunks || $tuChunks > 5000) {
        admin_tools_respond(400, array('ok' => false, 'error' => 'invalid_request'));
    }
    if (!isset($_FILES['chunk']) || (int)$_FILES['chunk']['error'] !== UPLOAD_ERR_OK ||
            !is_uploaded_file($_FILES['chunk']['tmp_name'])) {
        $tuChunkError = isset($_FILES['chunk']['error']) ? (int)$_FILES['chunk']['error'] : -1;
        if ($tuChunkError === UPLOAD_ERR_INI_SIZE || $tuChunkError === UPLOAD_ERR_FORM_SIZE) {
            admin_tools_respond(413, array('ok' => false, 'error' => 'file_too_large'));
        }
        admin_tools_respond(400, array('ok' => false, 'error' => 'upload_failed'));
    }
    if ((int)$_FILES['chunk']['size'] > 8388608) {
        admin_tools_respond(413, array('ok' => false, 'error' => 'file_too_large'));
    }
    $tuDir = tu_uploads_dir($dataDirectory);
    if (!is_dir($tuDir) && !@mkdir($tuDir, 0755, true)) {
        admin_tools_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
    }
    if (!is_writable($tuDir)) {
        admin_tools_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
    }
    $tuPart = tu_part_path($dataDirectory, $tuToken);
    $tuIn = @fopen($_FILES['chunk']['tmp_name'], 'rb');
    $tuOut = @fopen($tuPart, $tuIndex === 0 ? 'wb' : 'ab');
    if (!$tuIn || !$tuOut || !flock($tuOut, LOCK_EX)) {
        if ($tuIn) {
            fclose($tuIn);
        }
        if ($tuOut) {
            fclose($tuOut);
        }
        admin_tools_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
    }
    stream_copy_to_stream($tuIn, $tuOut);
    fflush($tuOut);
    flock($tuOut, LOCK_UN);
    fclose($tuIn);
    fclose($tuOut);
    if ($tuIndex < $tuChunks - 1) {
        admin_tools_respond(200, array('ok' => true, 'token' => $tuToken, 'received' => $tuIndex + 1, 'chunks' => $tuChunks));
    }
    $tuFinal = tu_upload_path($dataDirectory, $tuToken);
    if (is_file($tuFinal)) {
        @unlink($tuFinal);
    }
    if (!@rename($tuPart, $tuFinal)) {
        $tuCopied = @copy($tuPart, $tuFinal);
        @unlink($tuPart);
        if (!$tuCopied) {
            admin_tools_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
        }
    }
    $tuSize = (int)@filesize($tuFinal);
    if ($tuSize <= 0) {
        @unlink($tuFinal);
        admin_tools_respond(400, array('ok' => false, 'error' => 'empty_file'));
    }
    if ($tuSize > 524288000) {
        @unlink($tuFinal);
        admin_tools_respond(413, array('ok' => false, 'error' => 'file_too_large'));
    }
    $tuAnalysis = pu_analyze_mp3($tuFinal);
    if (!$tuAnalysis['ok']) {
        @unlink($tuFinal);
        $tuStatus = 415;
        if ($tuAnalysis['error'] === 'bitrate_too_low' || $tuAnalysis['error'] === 'empty_file') {
            $tuStatus = 400;
        }
        admin_tools_respond($tuStatus, array(
            'ok' => false,
            'error' => $tuAnalysis['error'],
            'bitrate' => (int)$tuAnalysis['bitrate']
        ));
    }
    $tuOriginal = isset($_GET['filename']) ? tu_clean_text((string)$_GET['filename'], 200) : '';
    $tuFields = tu_detect_fields($tuOriginal, tu_read_id3_texts($tuFinal));
    $tuMeta = array(
        'original' => $tuOriginal,
        'bitrate' => (int)$tuAnalysis['bitrate'],
        'duration' => (int)$tuAnalysis['duration'],
        'size' => $tuSize,
        'artist' => $tuFields['artist'],
        'title' => $tuFields['title'],
        'genre' => tu_default_genre($documentRoot, $dataDirectory),
        'name' => tu_build_name($tuFields['artist'], $tuFields['title']),
        'user' => $admin['username'],
        'time' => time()
    );
    if (!tu_write_meta($dataDirectory, $tuToken, $tuMeta)) {
        @unlink($tuFinal);
        admin_tools_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
    }
    admin_tools_respond(200, array(
        'ok' => true,
        'token' => $tuToken,
        'bitrate' => (int)$tuAnalysis['bitrate'],
        'duration' => (int)$tuAnalysis['duration'],
        'size' => $tuSize,
        'filename' => $tuOriginal,
        'upload' => tu_upload_entry($documentRoot, $dataDirectory, $tuToken, $tuMeta)
    ));
}

// Cover for a pending (not yet confirmed) track upload (multipart field "avatar").
if ($uploadAction === 'track_upload_cover') {
    require_once dirname(__FILE__) . '/inc/track_upload.php';
    $tuToken = isset($_GET['token']) ? trim((string)$_GET['token']) : '';
    if (!tu_valid_token($tuToken)) {
        admin_tools_respond(400, array('ok' => false, 'error' => 'invalid_request'));
    }
    $tuFields = array();
    foreach (array('artist', 'title', 'genre') as $tuField) {
        if (isset($_GET[$tuField]) && is_string($_GET[$tuField])) {
            $tuFields[$tuField] = $_GET[$tuField];
        }
    }
    if ($tuFields && tu_update_fields($documentRoot, $dataDirectory, $tuToken, $tuFields) === false) {
        admin_tools_respond(404, array('ok' => false, 'error' => 'upload_not_found'));
    }
    if (!isset($_FILES['avatar']) || (int)$_FILES['avatar']['error'] !== UPLOAD_ERR_OK ||
            !is_uploaded_file($_FILES['avatar']['tmp_name'])) {
        admin_tools_respond(400, array('ok' => false, 'error' => 'upload_failed'));
    }
    $tuSaved = tu_save_cover_image($documentRoot, $dataDirectory, $tuToken,
        $_FILES['avatar']['tmp_name'], (int)$_FILES['avatar']['size']);
    if ($tuSaved !== true) {
        $tuStatus = 503;
        if ($tuSaved === 'upload_not_found') {
            $tuStatus = 404;
        } elseif ($tuSaved === 'invalid_image' || $tuSaved === 'invalid_name') {
            $tuStatus = 400;
        } elseif ($tuSaved === 'unsupported_image_format') {
            $tuStatus = 415;
        }
        admin_tools_respond($tuStatus, array('ok' => false, 'error' => $tuSaved));
    }
    $tuMeta = tu_read_meta($dataDirectory, $tuToken);
    $tuEntry = tu_upload_entry($documentRoot, $dataDirectory, $tuToken, $tuMeta ? $tuMeta : array());
    admin_tools_respond(200, array('ok' => true, 'cover' => $tuEntry['cover'], 'upload' => $tuEntry));
}

if ($uploadAction === 'track_cover') {
    require_once dirname(__FILE__) . '/inc/track_covers.php';
    $coverTrack = isset($_GET['track']) && is_string($_GET['track']) ? $_GET['track'] : '';
    $coverEntry = admin_tools_find_catalog_track($dataDirectory, $coverTrack);
    if ($coverEntry === '') {
        admin_tools_respond(404, array('ok' => false, 'error' => 'track_not_found'));
    }
    $coverDirectory = tc_directory();
    if (!is_dir($coverDirectory) && !@mkdir($coverDirectory, 0755, true)) {
        admin_tools_respond(503, array('ok' => false, 'error' => 'cover_storage_unavailable'));
    }
    $coverKey = tc_key($coverEntry);
    admin_tools_save_square_jpeg($coverDirectory, md5($coverKey), 600, $coverKey,
        function ($target) use ($coverKey) {
            $mtime = is_file($target) ? (int)filemtime($target) : time();
            return array('cover' => tc_url($coverKey, $mtime, false));
        });
}
if ($uploadAction === 'user_avatar') {
    $avatarUser = isset($_GET['username']) ? trim((string)$_GET['username']) : '';
    $known = false;
    foreach (admin_tools_read_lines($dataDirectory . '/log_base.txt') as $line) {
        $userFields = admin_tools_user_fields($line);
        if ($userFields[0] === $avatarUser) {
            $known = true;
            break;
        }
    }
    if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $avatarUser) || !$known) {
        admin_tools_respond(404, array('ok' => false, 'error' => 'user_not_found'));
    }
    admin_tools_save_square_jpeg($documentRoot . '/img/users', $avatarUser);
}
if ($uploadAction === 'show_logo') {
    // Logos are keyed by the show author, as the public pages expect img/shows/<author>.jpg
    $showAuthor = isset($_GET['author']) ? trim((string)$_GET['author']) : '';
    $knownShow = false;
    foreach (admin_tools_read_lines($dataDirectory . '/air_base.txt') as $line) {
        $showFields = explode('|', $line);
        if (isset($showFields[3]) && trim($showFields[3]) === $showAuthor) {
            $knownShow = true;
            break;
        }
    }
    if ($showAuthor === '' || strlen($showAuthor) > 120 || !$knownShow || preg_match('/[\/\\\\\x00-\x1F]|\.\./', $showAuthor)) {
        admin_tools_respond(404, array('ok' => false, 'error' => 'show_not_found'));
    }
    // The version token busts browser caches for every show logo (public pages read it too),
    // so a freshly replaced logo shows up right away instead of the old cached JPEG.
    admin_tools_save_square_jpeg($documentRoot . '/img/shows', $showAuthor, 512, null,
        function ($target) use ($dataDirectory, $showAuthor) {
            $version = time() . '-' . substr(md5(uniqid('', true)), 0, 6);
            @file_put_contents($dataDirectory . '/show_logo_version.txt', $version);
            return array(
                'url' => 'img/shows/' . rawurlencode($showAuthor) . '.jpg',
                'version' => $version
            );
        });
}
$rawInput = file_get_contents('php://input');
$input = json_decode($rawInput, true);
if (!is_array($input)) {
    admin_tools_respond(400, array('ok' => false, 'error' => 'invalid_request'));
}
$action = isset($input['action']) ? trim((string)$input['action']) : '';

// Stores one pasted/uploaded image for a newsletter and returns its public URL.
if ($action === 'mailer_image') {
    $encoded = isset($input['image']) && is_string($input['image']) ? $input['image'] : '';
    if (!preg_match('/^data:image\/(png|jpeg|jpg|gif|webp);base64,/i', $encoded, $match)) {
        admin_tools_respond(415, array('ok' => false, 'error' => 'invalid_image'));
    }
    $binary = base64_decode(substr($encoded, strlen($match[0])), true);
    if ($binary === false || strlen($binary) < 64 || strlen($binary) > 3000000) {
        admin_tools_respond(413, array('ok' => false, 'error' => 'invalid_image'));
    }
    $extension = strtolower($match[1]) === 'jpeg' ? 'jpg' : strtolower($match[1]);
    $directory = $dataDirectory . '/mail_images';
    if (!is_dir($directory) && !@mkdir($directory, 0755, true)) {
        admin_tools_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
    }
    $fileName = md5($binary . uniqid('', true)) . '.' . $extension;
    if (@file_put_contents($directory . '/' . $fileName, $binary) === false) {
        admin_tools_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
    }
    $https = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') ||
        (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower(trim($_SERVER['HTTP_X_FORWARDED_PROTO'])) === 'https') ||
        (isset($_SERVER['HTTP_X_FORWARDED_SSL']) && strtolower(trim($_SERVER['HTTP_X_FORWARDED_SSL'])) === 'on');
    $scheme = $https ? 'https://' : 'http://';
    $host = isset($_SERVER['HTTP_X_FORWARDED_HOST']) && $_SERVER['HTTP_X_FORWARDED_HOST'] !== ''
        ? trim($_SERVER['HTTP_X_FORWARDED_HOST'])
        : (isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost');
    $base = $scheme . $host . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
    admin_tools_respond(200, array('ok' => true, 'url' => $base . '/data/mail_images/' . $fileName));
}

// Sends one test copy to the signed-in admin, so delivery problems are visible instantly.
if ($action === 'mailer_test') {
    require_once dirname(__FILE__) . '/inc/mailer.php';
    $subject = isset($input['subject']) ? trim((string)$input['subject']) : '';
    $html = isset($input['html']) ? (string)$input['html'] : '';
    $self = '';
    foreach (admin_tools_read_lines($dataDirectory . '/log_base.txt') as $line) {
        $fields = admin_tools_user_fields($line);
        if ($fields[0] === $admin['username']) {
            $self = trim($fields[3]);
            break;
        }
    }
    if ($self === '' || !filter_var($self, FILTER_VALIDATE_EMAIL)) {
        admin_tools_respond(400, array('ok' => false, 'error' => 'admin_email_missing'));
    }
    $missingKeys = array();
    $config = mailer_config($missingKeys);
    if (!$config) {
        admin_tools_respond(503, array('ok' => false, 'error' => 'email_not_configured', 'missing' => $missingKeys));
    }
    $failure = '';
    $accessToken = mailer_access_token($config, $failure);
    if ($accessToken === false) {
        admin_tools_respond(503, array('ok' => false, 'error' => 'email_delivery_failed', 'reason' => $failure));
    }
    if ($subject === '') {
        $subject = 'LUGA RADIO test';
    }
    if (trim(strip_tags($html)) === '') {
        $html = '<p>Test message from the LUGA RADIO admin panel.</p>';
    }
    $ok = mailer_send($accessToken, $config, $self, '[TEST] ' . $subject,
        mailer_template(mailer_clean_html($html), $subject), $failure);
    if (!$ok) {
        @file_put_contents($dataDirectory . '/mail_debug.log',
            date('Y-m-d H:i:s') . ' test ' . $self . ' ' . $failure . "\n", FILE_APPEND);
        admin_tools_respond(503, array('ok' => false, 'error' => 'email_delivery_failed', 'reason' => $failure));
    }
    admin_tools_respond(200, array('ok' => true, 'email' => $self));
}

// Sends the newsletter in small batches so long lists do not hit the PHP time limit.
if ($action === 'mailer_send') {
    require_once dirname(__FILE__) . '/inc/mailer.php';
    $subject = isset($input['subject']) ? trim((string)$input['subject']) : '';
    $html = isset($input['html']) ? (string)$input['html'] : '';
    $sendAll = !empty($input['all']);
    $offset = isset($input['offset']) ? max(0, (int)$input['offset']) : 0;
    $batchSize = 8;
    if ($subject === '' || trim(strip_tags($html)) === '') {
        admin_tools_respond(400, array('ok' => false, 'error' => 'empty_message'));
    }
    if (strlen($subject) > 180) {
        admin_tools_respond(400, array('ok' => false, 'error' => 'subject_too_long'));
    }
    if (strlen($html) > 400000) {
        admin_tools_respond(413, array('ok' => false, 'error' => 'message_too_large'));
    }
    $wanted = array();
    if (!$sendAll && isset($input['recipients']) && is_array($input['recipients'])) {
        foreach ($input['recipients'] as $name) {
            $wanted[strtolower(trim((string)$name))] = true;
        }
    }
    $recipients = array();
    foreach (admin_tools_read_lines($dataDirectory . '/log_base.txt') as $line) {
        if (trim($line) === '') {
            continue;
        }
        $fields = admin_tools_user_fields($line);
        $email = trim($fields[3]);
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            continue;
        }
        if (!$sendAll && !isset($wanted[strtolower($fields[0])])) {
            continue;
        }
        $recipients[] = $email;
    }
    $total = count($recipients);
    if ($total === 0) {
        admin_tools_respond(400, array('ok' => false, 'error' => 'no_recipients'));
    }
    $slice = array_slice($recipients, $offset, $batchSize);
    if (!$slice) {
        admin_tools_respond(200, array('ok' => true, 'sent' => 0, 'failed' => array(),
            'total' => $total, 'offset' => $offset, 'done' => true));
    }
    $missingKeys = array();
    $config = mailer_config($missingKeys);
    if (!$config) {
        admin_tools_respond(503, array('ok' => false, 'error' => 'email_not_configured', 'missing' => $missingKeys));
    }
    $failure = '';
    $accessToken = mailer_access_token($config, $failure);
    if ($accessToken === false) {
        admin_tools_respond(503, array('ok' => false, 'error' => 'email_delivery_failed', 'reason' => $failure));
    }
    set_time_limit(60);
    $body = mailer_template(mailer_clean_html($html), $subject);
    $sent = 0;
    $failed = array();
    foreach ($slice as $email) {
        if (mailer_send($accessToken, $config, $email, $subject, $body, $failure)) {
            $sent++;
        } else {
            $failed[] = array('email' => $email, 'error' => $failure);
            @file_put_contents($dataDirectory . '/mail_debug.log',
                date('Y-m-d H:i:s') . ' ' . $email . ' ' . $failure . "\n", FILE_APPEND);
        }
    }
    $nextOffset = $offset + count($slice);
    admin_tools_respond(200, array('ok' => true, 'sent' => $sent, 'failed' => $failed,
        'total' => $total, 'offset' => $nextOffset, 'done' => $nextOffset >= $total));
}

if ($action === 'track_cover_delete') {
    require_once dirname(__FILE__) . '/inc/track_covers.php';
    $coverEntry = admin_tools_find_catalog_track($dataDirectory, isset($input['track']) && is_string($input['track']) ? $input['track'] : '');
    if ($coverEntry === '') {
        admin_tools_respond(404, array('ok' => false, 'error' => 'track_not_found'));
    }
    $coverKey = tc_key($coverEntry);
    $coverFile = tc_directory() . '/' . tc_file_name($coverKey);
    if (is_file($coverFile) && !@unlink($coverFile)) {
        admin_tools_respond(503, array('ok' => false, 'error' => 'cover_storage_unavailable'));
    }
    if (!tc_index_update($coverKey, false)) {
        admin_tools_respond(503, array('ok' => false, 'error' => 'cover_index_unavailable'));
    }
    admin_tools_respond(200, array('ok' => true));
}

if ($action === 'orphan_cover_delete') {
    require_once dirname(__FILE__) . '/inc/track_covers.php';
    $orphanFiles = isset($input['files']) && is_array($input['files']) ? $input['files'] : array();
    if (!$orphanFiles && isset($input['file']) && is_string($input['file'])) {
        $orphanFiles = array($input['file']);
    }
    if (!$orphanFiles) {
        admin_tools_respond(400, array('ok' => false, 'error' => 'invalid_request'));
    }
    $orphanDeleted = 0;
    $orphanFailed = array();
    foreach ($orphanFiles as $orphanFile) {
        if (!is_string($orphanFile) || !preg_match('/^([a-f0-9]{32})\.jpg$/', $orphanFile, $orphanMatch)) {
            admin_tools_respond(400, array('ok' => false, 'error' => 'invalid_request'));
        }
        if (tc_delete_hash($orphanMatch[1])) {
            $orphanDeleted++;
        } else {
            $orphanFailed[] = $orphanFile;
        }
    }
    admin_tools_respond(200, array('ok' => true, 'deleted' => $orphanDeleted, 'failed' => $orphanFailed));
}

if ($action === 'orphan_wave_delete') {
    require_once dirname(__FILE__) . '/inc/track_signatures.php';
    $waveFiles = isset($input['files']) && is_array($input['files']) ? $input['files'] : array();
    if (!$waveFiles && isset($input['file']) && is_string($input['file'])) {
        $waveFiles = array($input['file']);
    }
    if (!$waveFiles) {
        admin_tools_respond(400, array('ok' => false, 'error' => 'invalid_request'));
    }
    if (count($waveFiles) > 2000) {
        $waveFiles = array_slice($waveFiles, 0, 2000);
    }
    $waveDeleted = 0;
    $waveFailed = array();
    foreach ($waveFiles as $waveFile) {
        $waveResult = ts_delete($documentRoot, $waveFile);
        if ($waveResult === true) {
            $waveDeleted++;
        } else {
            $waveFailed[] = array('file' => is_string($waveFile) ? $waveFile : '', 'error' => $waveResult);
        }
    }
    admin_tools_respond(200, array('ok' => true, 'deleted' => $waveDeleted, 'failed' => $waveFailed));
}

if (strpos($action, 'battle_') === 0) {
    require_once dirname(__FILE__) . '/inc/track_battles.php';
    $nominationId = isset($input['nomination_id']) ? (string)$input['nomination_id'] : '';
    if ($action === 'battle_save' && $nominationId !== '') {
        require_once dirname(__FILE__) . '/inc/track_nominations.php';
        $nominations = tn_admin_list();
        $nominationFound = false;
        if (is_array($nominations)) {
            $trackASource = isset($input['track_a']['source']) ? (string)$input['track_a']['source'] : '';
            $trackBSource = isset($input['track_b']['source']) ? (string)$input['track_b']['source'] : '';
            foreach ($nominations as $nomination) {
                if ($nomination['id'] === $nominationId &&
                        ($nomination['source'] === $trackASource || $nomination['source'] === $trackBSource)) {
                    $nominationFound = true;
                    break;
                }
            }
        }
        if (!$nominationFound) {
            admin_tools_respond(400, array('ok' => false, 'error' => 'invalid_nomination'));
        }
    }
    $battleResult = tb_admin_action($input);
    if (empty($battleResult['ok'])) {
        $error = isset($battleResult['error']) ? $battleResult['error'] : 'battle_update_failed';
        $status = $error === 'battle_not_found' ? 404 :
            (($error === 'schedule_overlap' || $error === 'battle_locked' || $error === 'manual_battle_exists') ? 409 : 400);
        admin_tools_respond($status, $battleResult);
    }
    $usedNominationId = '';
    if ($action === 'battle_save' && isset($input['status']) && $input['status'] === 'scheduled') {
        $usedNominationId = $nominationId;
    } elseif ($action === 'battle_activate') {
        $store = tb_read_store();
        $foundBattle = $store !== false ? tb_find_battle($store, isset($input['id']) ? $input['id'] : '') : false;
        if ($foundBattle !== false && isset($foundBattle[1]['nomination_id'])) {
            $usedNominationId = $foundBattle[1]['nomination_id'];
        }
    }
    if ($usedNominationId !== '') {
        require_once dirname(__FILE__) . '/inc/track_nominations.php';
        $nominationUpdate = tn_mark_used($usedNominationId, isset($battleResult['battle_id']) ?
            $battleResult['battle_id'] : (isset($input['id']) ? $input['id'] : ''));
        if (empty($nominationUpdate['ok'])) {
            error_log('Track Battle saved but related nomination status could not be updated.');
            $battleResult['nomination_updated'] = false;
        } else {
            $battleResult['nomination_updated'] = true;
        }
    }
    admin_tools_respond(200, $battleResult);
}
if (strpos($action, 'nomination_') === 0) {
    require_once dirname(__FILE__) . '/inc/track_nominations.php';
    $nominationResult = tn_admin_action($input);
    if (empty($nominationResult['ok'])) {
        $error = isset($nominationResult['error']) ? $nominationResult['error'] : 'nomination_update_failed';
        $status = $error === 'nomination_not_found' ? 404 :
            ($error === 'storage_unavailable' || $error === 'storage_corrupt' ? 503 : 400);
        admin_tools_respond($status, $nominationResult);
    }
    admin_tools_respond(200, $nominationResult);
}

if ($action === 'live_mode') {
    $liveMode = isset($input['mode']) ? (string) $input['mode'] : '';
    if (!in_array($liveMode, array('off', 'admins', 'all'), true)) {
        admin_tools_respond(400, array('ok' => false, 'error' => 'invalid_request'));
    }
    if (@file_put_contents($dataDirectory . '/live_counter.txt', $liveMode . "\n", LOCK_EX) === false) {
        admin_tools_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
    }
    admin_tools_respond(200, array('ok' => true, 'mode' => $liveMode));
}

if ($action === 'geo_password') {
    require_once dirname(__FILE__) . '/inc/geo.php';
    $geoPassword = isset($input['password']) ? trim((string) $input['password']) : '';
    $geoPassword = preg_replace('/[\r\n]+/', '', $geoPassword);
    if (strlen($geoPassword) > 64) {
        admin_tools_respond(400, array('ok' => false, 'error' => 'invalid_password'));
    }
    $geoPasswordFile = $dataDirectory . '/shoutcast_admin.txt';
    if ($geoPassword === '') {
        if (is_file($geoPasswordFile)) {
            @unlink($geoPasswordFile);
        }
        admin_tools_respond(200, array('ok' => true));
    }
    if (@file_put_contents($geoPasswordFile, $geoPassword . "\n", LOCK_EX) === false) {
        admin_tools_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
    }
    admin_tools_respond(200, array('ok' => true));
}

if ($action === 'geo_purge') {
    require_once dirname(__FILE__) . '/inc/geo.php';
    foreach (array('geo_current.txt', 'geo_hours.txt', 'geo_pending.txt', 'geo_cache.txt') as $geoName) {
        $geoPath = $dataDirectory . '/' . $geoName;
        if (is_file($geoPath)) {
            @unlink($geoPath);
        }
    }
    admin_tools_respond(200, array('ok' => true));
}

if ($action === 'update_user') {
    $username = isset($input['username']) ? trim((string)$input['username']) : '';
    $email = isset($input['email']) ? trim((string)$input['email']) : '';
    $level = isset($input['level']) ? (int)$input['level'] : -1;
    $newPassword = isset($input['new_password']) ? (string)$input['new_password'] : '';
    $country = isset($input['country']) ? strtoupper(trim((string)$input['country'])) : null;
    $showsInput = null;
    if (isset($input['shows']) && is_array($input['shows'])) {
        $showsInput = array();
        foreach ($input['shows'] as $showItem) {
            if (!is_array($showItem)) {
                continue;
            }
            $showAuthor = isset($showItem['author']) ? trim((string)$showItem['author']) : '';
            $showTitle = isset($showItem['title']) ? trim((string)$showItem['title']) : '';
            if ($showAuthor === '' || $showTitle === '') {
                continue;
            }
            $showsInput[] = array('author' => $showAuthor, 'title' => $showTitle);
        }
    }
    if ($country !== null && $country !== '' && !preg_match('/^[A-Z]{2}$/', $country)) {
        admin_tools_respond(400, array('ok' => false, 'error' => 'invalid_user'));
    }
    if ($username === '' || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) || strlen($email) > 254 ||
            strpos($email, '|') !== false || strpos($email, "\r") !== false || strpos($email, "\n") !== false ||
            ($newPassword !== '' && (strlen($newPassword) < 8 || strlen($newPassword) > 128 ||
                strpos($newPassword, '|') !== false || strpos($newPassword, "\r") !== false || strpos($newPassword, "\n") !== false)) ||
            !in_array($level, array(0, 1, 2), true)) {
        admin_tools_respond(400, array('ok' => false, 'error' => 'invalid_user'));
    }
    if ($username === $admin['username'] && $level !== 1) {
        admin_tools_respond(400, array('ok' => false, 'error' => 'cannot_change_own_admin_role'));
    }
    $result = admin_tools_write_locked($dataDirectory . '/log_base.txt', function ($content) use ($username, $email, $level, $newPassword, $country) {
        $lines = preg_split("/\r\n|\n|\r/", $content);
        $updated = array();
        $found = false;
        foreach ($lines as $line) {
            if ($line === '') {
                continue;
            }
            $fields = admin_tools_user_fields($line);
            if ($fields[0] === $username) {
                if ($found) {
                    admin_tools_respond(503, array('ok' => false, 'error' => 'duplicate_user_record'));
                }
                $found = true;
                $fields[2] = (string)$level;
                $fields[3] = $email;
                if ($country !== null) {
                    $fields[6] = $country;
                }
                if ($newPassword !== '') {
                    $fields[1] = $newPassword;
                }
                $updated[] = implode('|', $fields) . '|';
                continue;
            }
            if ($email !== '' && strtolower(trim($fields[3])) === strtolower($email)) {
                admin_tools_respond(409, array('ok' => false, 'error' => 'email_taken'));
            }
            $updated[] = $line;
        }
        if (!$found) {
            admin_tools_respond(404, array('ok' => false, 'error' => 'user_not_found'));
        }
        return array('content' => admin_tools_lines_content($updated), 'response' => array('ok' => true));
    });
    // Resident DJ mixshow bindings: kept only for level 2 accounts, so demoting clears them.
    $savedShows = array();
    if ($level === 2) {
        if ($showsInput !== null) {
            rd_set_user_shows($username, $showsInput, $dataDirectory . '/');
        }
        $savedShows = rd_user_shows($username, $dataDirectory . '/');
    } else {
        rd_set_user_shows($username, array(), $dataDirectory . '/');
    }
    admin_tools_respond(200, array('ok' => true, 'shows' => $savedShows));
}

if ($action === 'delete_user') {
    $username = isset($input['username']) ? trim((string)$input['username']) : '';
    if ($username === '' || $username === $admin['username']) {
        admin_tools_respond(400, array('ok' => false, 'error' => 'invalid_user'));
    }
    if (!is_readable($admin['users_file']) || !is_writable($admin['users_file'])) {
        admin_tools_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
    }
    $targetExists = false;
    $targetIsAdmin = false;
    $adminCount = 0;
    foreach (admin_tools_read_lines($admin['users_file']) as $line) {
        $fields = admin_tools_user_fields($line);
        if ((int)$fields[2] === 1) {
            $adminCount++;
        }
        if ($fields[0] === $username) {
            if ($targetExists) {
                admin_tools_respond(503, array('ok' => false, 'error' => 'duplicate_user_record'));
            }
            $targetExists = true;
            $targetIsAdmin = ((int)$fields[2] === 1);
        }
    }
    if (!$targetExists) {
        admin_tools_respond(404, array('ok' => false, 'error' => 'user_not_found'));
    }
    if ($targetIsAdmin && $adminCount <= 1) {
        admin_tools_respond(400, array('ok' => false, 'error' => 'cannot_delete_last_admin'));
    }
    $playlistIndexFile = $dataDirectory . '/playlists/index.txt';
    $playlistItemsFile = $dataDirectory . '/playlists/items.txt';
    $playlistIds = array();
    if (is_file($playlistIndexFile)) {
        if (!is_readable($playlistIndexFile) || !is_writable($playlistIndexFile)) {
            admin_tools_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
        }
        foreach (admin_tools_read_lines($playlistIndexFile) as $line) {
            $fields = explode('|', $line);
            if (count($fields) >= 2 && trim($fields[1]) === $username) {
                $playlistIds[trim($fields[0])] = true;
            }
        }
    }
    if ($playlistIds && is_file($playlistItemsFile)) {
        if (!is_readable($playlistItemsFile) || !is_writable($playlistItemsFile)) {
            admin_tools_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
        }
        admin_tools_write_locked($playlistItemsFile, function ($content) use ($playlistIds) {
            $updated = array();
            foreach (preg_split("/\r\n|\n|\r/", $content) as $line) {
                $fields = explode('|', $line);
                if (isset($fields[0]) && isset($playlistIds[trim($fields[0])])) {
                    continue;
                }
                if ($line !== '') {
                    $updated[] = $line;
                }
            }
            return array('content' => admin_tools_lines_content($updated), 'response' => array('ok' => true));
        });
    }
    if (is_file($playlistIndexFile)) {
        admin_tools_write_locked($playlistIndexFile, function ($content) use ($username) {
            $updated = array();
            foreach (preg_split("/\r\n|\n|\r/", $content) as $line) {
                $fields = explode('|', $line);
                if (count($fields) >= 2 && trim($fields[1]) === $username) {
                    continue;
                }
                if ($line !== '') {
                    $updated[] = $line;
                }
            }
            return array('content' => admin_tools_lines_content($updated), 'response' => array('ok' => true));
        });
    }
    admin_tools_write_locked($dataDirectory . '/log_base.txt', function ($content) use ($username) {
        $lines = preg_split("/\r\n|\n|\r/", $content);
        $updated = array();
        $found = false;
        $adminCount = 0;
        foreach ($lines as $line) {
            if ($line === '') {
                continue;
            }
            $fields = admin_tools_user_fields($line);
            if ((int)$fields[2] === 1) {
                $adminCount++;
            }
        }
        foreach ($lines as $line) {
            if ($line === '') {
                continue;
            }
            $fields = admin_tools_user_fields($line);
            if ((int)$fields[2] === 1) {
                $adminCount++;
            }
            if ($fields[0] === $username) {
                if ($found) {
                    admin_tools_respond(503, array('ok' => false, 'error' => 'duplicate_user_record'));
                }
                $found = true;
                if ((int)$fields[2] === 1 && $adminCount <= 1) {
                    admin_tools_respond(400, array('ok' => false, 'error' => 'cannot_delete_last_admin'));
                }
                continue;
            }
            $updated[] = $line;
        }
        if (!$found) {
            admin_tools_respond(404, array('ok' => false, 'error' => 'user_not_found'));
        }
        return array('content' => admin_tools_lines_content($updated), 'response' => array('ok' => true));
    });
    $tokensFile = $dataDirectory . '/playlists/tokens.txt';
    if (is_file($tokensFile) && is_readable($tokensFile) && is_writable($tokensFile)) {
        admin_tools_write_locked($tokensFile, function ($content) use ($username) {
            $updated = array();
            foreach (preg_split("/\r\n|\n|\r/", $content) as $line) {
                $fields = explode('|', trim($line));
                if (count($fields) >= 2 && trim($fields[1]) === $username) {
                    continue;
                }
                if ($line !== '') {
                    $updated[] = $line;
                }
            }
            return array('content' => admin_tools_lines_content($updated), 'response' => array('ok' => true));
        });
    }
    // Drop Resident DJ mixshow bindings of the removed account.
    rd_set_user_shows($username, array(), $dataDirectory . '/');
    admin_tools_respond(200, array('ok' => true));
}

if ($action === 'update_schedule' || $action === 'add_schedule' || $action === 'delete_schedule') {
    $day = isset($input['day']) ? (int)$input['day'] : 0;
    $index = isset($input['index']) ? (int)$input['index'] : -1;
    $fields = array();
    if ($action !== 'delete_schedule') {
        $time = isset($input['time']) ? trim((string)$input['time']) : '';
        $title = isset($input['title']) ? trim((string)$input['title']) : '';
        $author = isset($input['author']) ? trim((string)$input['author']) : '';
        $description = isset($input['description']) ? trim((string)$input['description']) : '';
        $weeks = isset($input['weeks']) && is_array($input['weeks']) ? $input['weeks'] : array();
        if ($day < 1 || $day > 7 || !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/', $time) ||
                strlen($title) > 200 || strlen($author) > 120 || strlen($description) > 5000 ||
                strpos($title, '|') !== false || strpos($author, '|') !== false || strpos($description, '|') !== false) {
            admin_tools_respond(400, array('ok' => false, 'error' => 'invalid_schedule_entry'));
        }
        $weekFields = array();
        for ($weekIndex = 0; $weekIndex < 4; $weekIndex++) {
            $weekFields[] = isset($weeks[$weekIndex]) && (int)$weeks[$weekIndex] === 1 ? '1' : '0';
        }
        $description = str_replace(array("\r", "\n"), '<br>', $description);
        $fields = array($day, $time, $title, $author, $weekFields[0], $weekFields[1], $weekFields[2], $weekFields[3], $description);
    }
    $path = $dataDirectory . '/air_base.txt';
    $result = admin_tools_write_locked($path, function ($content) use ($action, $index, $fields) {
        $lines = preg_split("/\r\n|\n|\r/", $content);
        $updated = array();
        $found = false;
        foreach ($lines as $lineIndex => $line) {
            if ($line === '') {
                continue;
            }
            if ($action !== 'add_schedule' && (int)$lineIndex === $index) {
                $found = true;
                if ($action === 'update_schedule') {
                    $updated[] = implode('|', $fields) . '|';
                }
                continue;
            }
            $updated[] = $line;
        }
        if ($action !== 'add_schedule' && !$found) {
            admin_tools_respond(404, array('ok' => false, 'error' => 'schedule_entry_not_found'));
        }
        if ($action === 'add_schedule') {
            $updated[] = implode('|', $fields) . '|';
        }
        usort($updated, function ($left, $right) {
            $a = explode('|', $left);
            $b = explode('|', $right);
            if ((int)$a[0] === (int)$b[0]) {
                $byTime = strcmp(isset($a[1]) ? $a[1] : '', isset($b[1]) ? $b[1] : '');
                return $byTime !== 0 ? $byTime : strcmp(isset($a[2]) ? $a[2] : '', isset($b[2]) ? $b[2] : '');
            }
            return ((int)$a[0] < (int)$b[0]) ? -1 : 1;
        });
        return array('content' => admin_tools_lines_content($updated), 'response' => array('ok' => true));
    });
    admin_tools_respond(200, $result);
}

if ($action === 'update_chat' || $action === 'delete_chat') {
    $index = isset($input['index']) ? (int)$input['index'] : -1;
    $message = isset($input['message']) ? trim((string)$input['message']) : '';
    if ($index < 0 || ($action === 'update_chat' && (strlen($message) > 300 || strpos($message, "\n") !== false || strpos($message, "\r") !== false))) {
        admin_tools_respond(400, array('ok' => false, 'error' => 'invalid_chat_message'));
    }
    $result = admin_tools_write_locked($dataDirectory . '/mesage.db', function ($content) use ($action, $index, $message) {
        $lines = preg_split("/\r\n|\n|\r/", $content);
        $updated = array();
        $found = false;
        foreach ($lines as $lineIndex => $line) {
            if ($line === '') {
                continue;
            }
            if ((int)$lineIndex === $index) {
                $found = true;
                if ($action === 'update_chat') {
                    $fields = explode('^', $line, 3);
                    $updated[] = (isset($fields[0]) ? $fields[0] : '') . '^' .
                        (isset($fields[1]) ? $fields[1] : '') . '^' . $message;
                }
                continue;
            }
            $updated[] = $line;
        }
        if (!$found) {
            admin_tools_respond(404, array('ok' => false, 'error' => 'chat_message_not_found'));
        }
        return array('content' => admin_tools_lines_content($updated), 'response' => array('ok' => true));
    });
    admin_tools_respond(200, $result);
}

if ($action === 'scan_tracks' || $action === 'scan_podcasts') {
    $isPodcast = $action === 'scan_podcasts';
    $sourceDirectory = $documentRoot . ($isPodcast ? '/mp3_lradio/main/podcast' : '/mp3_lradio/main/base');
    $dataFile = $dataDirectory . ($isPodcast ? '/main.txt' : '/base.txt');
    if (!is_dir($sourceDirectory) || !is_readable($sourceDirectory)) {
        admin_tools_respond(503, array('ok' => false, 'error' => 'audio_source_unavailable'));
    }
    $newRecords = array();
    if ($isPodcast) {
        // Uploaded mixes waiting for their scheduled time stay out of main.txt until listeners_sampler publishes them.
        require_once dirname(__FILE__) . '/inc/podcast_upload.php';
        $pendingPodcasts = array();
        $queueNow = time();
        foreach (pu_read_queue($dataDirectory) as $queuedEpisode) {
            if ((int)$queuedEpisode['activate'] > $queueNow) {
                $pendingPodcasts[$queuedEpisode['name']] = true;
            }
        }
        $entries = scandir($sourceDirectory);
        if (is_array($entries)) {
            foreach ($entries as $entry) {
                $fullPath = $sourceDirectory . DIRECTORY_SEPARATOR . $entry;
                if ($entry !== '.' && $entry !== '..' && !is_link($fullPath) && is_file($fullPath) &&
                        strtolower(pathinfo($entry, PATHINFO_EXTENSION)) === 'mp3' &&
                        !isset($pendingPodcasts[$entry])) {
                    $newRecords[$entry] = $entry . '|0|' . filemtime($fullPath) . '|';
                }
            }
        }
    } else {
        $files = array();
        admin_tools_scan_files($sourceDirectory, $sourceDirectory, $files);
        foreach ($files as $file) {
            $newRecords[$file['name']] = $file['name'] . '|2|' . time() . '|' . $file['genre'] . '|';
        }
    }
    if (!is_file($dataFile) || !is_readable($dataFile) || !is_writable($dataFile)) {
        admin_tools_respond(503, array('ok' => false, 'error' => 'audio_catalog_unavailable'));
    }
    $result = admin_tools_write_locked($dataFile, function ($content) use ($newRecords, $isPodcast) {
        $lines = preg_split("/\r\n|\n|\r/", $content);
        $existing = array();
        $added = array();
        $removed = 0;
        $inactive = array();
        $reactivated = 0;
        foreach ($lines as $line) {
            if ($line === '') {
                continue;
            }
            $fields = explode('|', $line);
            if (isset($fields[0]) && $fields[0] !== '') {
                $existing[$fields[0]] = $line;
            }
        }
        foreach ($newRecords as $name => $record) {
            if (!isset($existing[$name])) {
                $existing[$name] = $record;
                $added[] = $name;
            }
        }
        if ($isPodcast) {
            // Records of deleted files are never dropped (likes are kept); they are only flagged as removed.
            foreach ($existing as $name => $line) {
                $fields = array_pad(explode('|', $line), 5, '');
                $flag = isset($newRecords[$name]) ? '' : 'removed';
                if ($flag === '' && trim($fields[4]) === 'removed') {
                    $reactivated++;
                }
                if ($flag !== '' || $fields[4] !== '') {
                    $fields[4] = $flag;
                    $existing[$name] = implode('|', $flag === '' ? array_slice($fields, 0, 4) : $fields);
                }
                if ($flag !== '') {
                    $removed++;
                }
            }
        } else {
            // Same for the track base: the record stays (likes survive) and gets an "inactive" flag,
            // so rotation, search and the cover finder skip it until the admin reactivates it.
            foreach ($existing as $name => $line) {
                $fields = array_pad(explode('|', $line), 5, '');
                $was = trim($fields[4]);
                if (isset($newRecords[$name])) {
                    if ($was === '') {
                        continue;
                    }
                    $fields[4] = '';
                    $reactivated++;
                } else {
                    if ($was === 'inactive') {
                        continue;
                    }
                    $fields[4] = 'inactive';
                    $inactive[] = $name;
                }
                $existing[$name] = implode('|', array_slice($fields, 0, 5));
            }
        }
        return array(
            'content' => admin_tools_lines_content(array_values($existing)),
            'response' => array(
                'ok' => true,
                'added' => count($added),
                'files' => $added,
                'removed' => $removed,
                'inactive' => $inactive,
                'reactivated' => $reactivated
            )
        );
    });
    admin_tools_respond(200, $result);
}

if ($action === 'track_state') {
    $trackName = isset($input['name']) ? trim((string)$input['name']) : '';
    $trackActive = !empty($input['active']);
    if ($trackName === '' || strlen($trackName) > 300) {
        admin_tools_respond(400, array('ok' => false, 'error' => 'invalid_request'));
    }
    $trackFile = $dataDirectory . '/base.txt';
    if (!is_file($trackFile) || !is_readable($trackFile) || !is_writable($trackFile)) {
        admin_tools_respond(503, array('ok' => false, 'error' => 'audio_catalog_unavailable'));
    }
    $trackFound = false;
    $trackResult = admin_tools_write_locked($trackFile, function ($content) use ($trackName, $trackActive, &$trackFound) {
        $lines = preg_split("/\r\n|\n|\r/", $content);
        $updated = array();
        foreach ($lines as $line) {
            if ($line === '') {
                continue;
            }
            $fields = explode('|', $line);
            $name = isset($fields[0]) ? preg_replace('/^\xEF\xBB\xBF/', '', trim($fields[0])) : '';
            if ($name !== '' && $name === $trackName) {
                $fields = array_pad($fields, 5, '');
                $fields[4] = $trackActive ? '' : 'inactive';
                $line = implode('|', array_slice($fields, 0, 5));
                $trackFound = true;
            }
            $updated[] = $line;
        }
        return array('content' => admin_tools_lines_content($updated), 'response' => array('ok' => true));
    });
    if (!$trackFound) {
        admin_tools_respond(404, array('ok' => false, 'error' => 'track_not_found'));
    }
    admin_tools_respond(200, $trackResult);
}

if (strpos($action, 'gdj_') === 0) {
    require_once dirname(__FILE__) . '/inc/guest_dj_admin.php';
    $guestResult = gdj_admin_post($action, $input, $admin);
    if ($guestResult) {
        admin_tools_respond($guestResult[0], $guestResult[1]);
    }
}

// ---- Track base upload: editing pending tracks, covers and publishing them ----
if (strpos($action, 'track_upload_') === 0) {
    require_once dirname(__FILE__) . '/inc/track_upload.php';
    $tuToken = isset($input['token']) ? trim((string)$input['token']) : '';
    $tuFields = array();
    foreach (array('artist', 'title', 'genre') as $tuField) {
        if (isset($input[$tuField]) && is_string($input[$tuField])) {
            $tuFields[$tuField] = $input[$tuField];
        }
    }

    // Saves the edited artist / title / style of one pending track.
    if ($action === 'track_upload_save') {
        if (!tu_valid_token($tuToken)) {
            admin_tools_respond(400, array('ok' => false, 'error' => 'invalid_request'));
        }
        $tuMeta = tu_update_fields($documentRoot, $dataDirectory, $tuToken, $tuFields);
        if ($tuMeta === false) {
            admin_tools_respond(404, array('ok' => false, 'error' => 'upload_not_found'));
        }
        admin_tools_respond(200, array(
            'ok' => true,
            'upload' => tu_upload_entry($documentRoot, $dataDirectory, $tuToken, $tuMeta)
        ));
    }

    // Searches the internet for a cover of the pending track (iTunes -> Deezer -> Cover Art Archive).
    if ($action === 'track_upload_find_cover') {
        if (!tu_valid_token($tuToken)) {
            admin_tools_respond(400, array('ok' => false, 'error' => 'invalid_request'));
        }
        if ($tuFields && tu_update_fields($documentRoot, $dataDirectory, $tuToken, $tuFields) === false) {
            admin_tools_respond(404, array('ok' => false, 'error' => 'upload_not_found'));
        }
        @set_time_limit(120);
        $tuFound = tu_find_cover($documentRoot, $dataDirectory, $tuToken);
        if ($tuFound === 'upload_not_found') {
            admin_tools_respond(404, array('ok' => false, 'error' => 'upload_not_found'));
        }
        if ($tuFound === 'cover_not_found') {
            admin_tools_respond(404, array('ok' => false, 'error' => 'cover_not_found'));
        }
        if ($tuFound !== true) {
            admin_tools_respond(503, array('ok' => false, 'error' => $tuFound));
        }
        $tuMeta = tu_read_meta($dataDirectory, $tuToken);
        $tuEntry = tu_upload_entry($documentRoot, $dataDirectory, $tuToken, $tuMeta ? $tuMeta : array());
        admin_tools_respond(200, array('ok' => true, 'cover' => $tuEntry['cover'], 'upload' => $tuEntry));
    }

    // Drops the cover of a pending track again.
    if ($action === 'track_upload_remove_cover') {
        if (!tu_valid_token($tuToken)) {
            admin_tools_respond(400, array('ok' => false, 'error' => 'invalid_request'));
        }
        $tuMeta = tu_read_meta($dataDirectory, $tuToken);
        if (!$tuMeta) {
            admin_tools_respond(404, array('ok' => false, 'error' => 'upload_not_found'));
        }
        if (isset($tuMeta['cover_key'])) {
            tu_discard_cover($documentRoot, $dataDirectory, $tuMeta['cover_key']);
            $tuMeta['cover_key'] = '';
            tu_write_meta($dataDirectory, $tuToken, $tuMeta);
        }
        admin_tools_respond(200, array(
            'ok' => true,
            'upload' => tu_upload_entry($documentRoot, $dataDirectory, $tuToken, $tuMeta)
        ));
    }

    // Deletes one uploaded file that was never added to the base.
    if ($action === 'track_upload_delete_file') {
        if (!tu_valid_token($tuToken)) {
            admin_tools_respond(400, array('ok' => false, 'error' => 'invalid_request'));
        }
        $tuMeta = tu_read_meta($dataDirectory, $tuToken);
        if ($tuMeta && isset($tuMeta['cover_key'])) {
            tu_discard_cover($documentRoot, $dataDirectory, $tuMeta['cover_key']);
        }
        tu_delete_upload($dataDirectory, $tuToken);
        admin_tools_respond(200, array('ok' => true));
    }

    // Publishes the selected uploads into mp3_lradio/main/base/<style>/ and data/base.txt.
    if ($action === 'track_upload_confirm') {
        $tuItems = array();
        if (isset($input['items']) && is_array($input['items'])) {
            foreach ($input['items'] as $tuItem) {
                if (is_array($tuItem) && isset($tuItem['token'])) {
                    $tuItems[] = $tuItem;
                }
            }
        } elseif (isset($input['tokens']) && is_array($input['tokens'])) {
            foreach ($input['tokens'] as $tuTokenItem) {
                $tuItems[] = array('token' => $tuTokenItem);
            }
        }
        if (!$tuItems || count($tuItems) > 100) {
            admin_tools_respond(400, array('ok' => false, 'error' => 'invalid_request'));
        }
        $tuAdded = array();
        $tuFailed = array();
        foreach ($tuItems as $tuItem) {
            $tuOneToken = isset($tuItem['token']) ? trim((string)$tuItem['token']) : '';
            if (!tu_valid_token($tuOneToken)) {
                $tuFailed[] = array('ok' => false, 'token' => $tuOneToken, 'error' => 'invalid_request');
                continue;
            }
            $tuItemFields = array();
            foreach (array('artist', 'title', 'genre') as $tuField) {
                if (isset($tuItem[$tuField]) && is_string($tuItem[$tuField])) {
                    $tuItemFields[$tuField] = $tuItem[$tuField];
                }
            }
            if ($tuItemFields && tu_update_fields($documentRoot, $dataDirectory, $tuOneToken, $tuItemFields) === false) {
                $tuFailed[] = array('ok' => false, 'token' => $tuOneToken, 'error' => 'upload_not_found');
                continue;
            }
            $tuPublished = tu_publish_track($documentRoot, $dataDirectory, $tuOneToken);
            if ($tuPublished['ok']) {
                $tuAdded[] = $tuPublished;
            } else {
                $tuFailed[] = $tuPublished;
            }
        }
        if ($tuAdded) {
            $tuBaseFile = $dataDirectory . '/base.txt';
            if (!is_file($tuBaseFile) || !is_readable($tuBaseFile) || !is_writable($tuBaseFile)) {
                admin_tools_respond(503, array('ok' => false, 'error' => 'audio_catalog_unavailable'));
            }
            admin_tools_write_locked($tuBaseFile, function ($content) use ($tuAdded) {
                $lines = preg_split("/\r\n|\n|\r/", $content);
                $existing = array();
                foreach ($lines as $line) {
                    if ($line === '') {
                        continue;
                    }
                    $fields = explode('|', $line);
                    if (isset($fields[0]) && $fields[0] !== '') {
                        $existing[preg_replace('/^\xEF\xBB\xBF/', '', trim($fields[0]))] = $line;
                    }
                }
                foreach ($tuAdded as $entry) {
                    $name = $entry['name'];
                    $likes = 2;
                    if (isset($existing[$name])) {
                        $old = array_pad(explode('|', $existing[$name]), 5, '');
                        if (trim($old[1]) !== '') {
                            $likes = (int)$old[1];
                        }
                    }
                    $existing[$name] = $name . '|' . $likes . '|' . time() . '|' . $entry['genre'] . '|';
                }
                return array(
                    'content' => admin_tools_lines_content(array_values($existing)),
                    'response' => array('ok' => true)
                );
            });
        }
        admin_tools_respond(200, array(
            'ok' => true,
            'added' => $tuAdded,
            'failed' => $tuFailed,
            'uploads' => tu_list_uploads($documentRoot, $dataDirectory)
        ));
    }
}

if (strpos($action, 'proposal_') === 0) {
    require_once dirname(__FILE__) . '/inc/track_cover_proposals.php';
    $proposalId = isset($input['proposal_id']) && is_string($input['proposal_id']) ? trim($input['proposal_id']) : '';
    
    if ($action === 'proposal_approve') {
        if ($proposalId === '') {
            admin_tools_respond(400, array('ok' => false, 'error' => 'invalid_proposal_id'));
        }
        $result = tcp_approve_proposal($proposalId, $admin['username']);
        if (!$result['ok']) {
            $statusCode = $result['error'] === 'proposal_not_found' ? 404 : 503;
            admin_tools_respond($statusCode, $result);
        }
        admin_tools_respond(200, $result);
    }
    
    if ($action === 'proposal_reject') {
        if ($proposalId === '') {
            admin_tools_respond(400, array('ok' => false, 'error' => 'invalid_proposal_id'));
        }
        $result = tcp_reject_proposal($proposalId);
        if (!$result['ok']) {
            $statusCode = $result['error'] === 'proposal_not_found' ? 404 : 503;
            admin_tools_respond($statusCode, $result);
        }
        admin_tools_respond(200, $result);
    }
}

admin_tools_respond(400, array('ok' => false, 'error' => 'unknown_action'));
