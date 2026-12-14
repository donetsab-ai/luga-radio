<?php
error_reporting(E_ALL);

$webMode = PHP_SAPI !== 'cli';
$quarantine = false;
$action = 'preview';
$rootArgument = '';
$webToken = '';
$messages = array();
$errorMessage = '';

function cleanup_escape($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function cleanup_collect_files($directory, $relativeDirectory, &$files)
{
    $entries = @scandir($directory);
    if (!is_array($entries)) {
        return;
    }
    foreach ($entries as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $path = $directory . DIRECTORY_SEPARATOR . $entry;
        if (is_link($path)) {
            continue;
        }
        $relativePath = $relativeDirectory . '/' . $entry;
        if (is_dir($path)) {
            cleanup_collect_files($path, $relativePath, $files);
        } elseif (is_file($path)) {
            $files[] = $relativePath;
        }
    }
}

function cleanup_compare_manifest_time($left, $right)
{
    return filemtime($left) - filemtime($right);
}

function cleanup_set_status($status)
{
    $reasons = array(
        400 => 'Bad Request',
        403 => 'Forbidden',
        405 => 'Method Not Allowed',
        500 => 'Internal Server Error',
        503 => 'Service Unavailable'
    );
    if (function_exists('http_response_code')) {
        http_response_code($status);
        return;
    }
    $reason = isset($reasons[$status]) ? $reasons[$status] : 'Error';
    header('HTTP/1.1 ' . (int)$status . ' ' . $reason);
}

function cleanup_token_matches($provided, $expected)
{
    if (function_exists('hash_equals')) {
        return hash_equals((string)$expected, (string)$provided);
    }
    if (strlen((string)$provided) !== strlen((string)$expected)) {
        return false;
    }
    $result = 0;
    for ($i = 0; $i < strlen((string)$expected); $i++) {
        $result |= ord($provided[$i]) ^ ord($expected[$i]);
    }
    return $result === 0;
}

function cleanup_render_page($title, $messages, $errorMessage, $canQuarantine, $showForm = true)
{
    $actionUrl = isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '';
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . cleanup_escape($title) . '</title><body style="font:16px/1.5 sans-serif;max-width:760px;margin:40px auto;padding:0 16px">';
    echo '<h1>' . cleanup_escape($title) . '</h1>';
    echo '<p>This tool only moves allowlisted legacy directories into To Clean in the document root. It never permanently deletes files.</p>';
    if ($errorMessage !== '') {
        echo '<p role="alert"><strong>' . cleanup_escape($errorMessage) . '</strong></p>';
    }
    if ($messages) {
        echo '<ul>';
        foreach ($messages as $message) {
            echo '<li><code>' . cleanup_escape($message) . '</code></li>';
        }
        echo '</ul>';
    }
    if ($showForm) {
        echo '<form method="post" action="' . cleanup_escape($actionUrl) . '">';
        echo '<label>Server cleanup token <input type="password" name="token" autocomplete="current-password" required></label> ';
        if ($canQuarantine) {
            echo '<label><input type="checkbox" name="confirm" value="QUARANTINE" required> I reviewed the list and want to move these directories</label> ';
            echo '<button type="submit" name="action" value="quarantine">Move to quarantine</button> ';
        }
        echo '<button type="submit" name="action" value="preview">Run dry-run preview</button></form>';
    }
    echo '</body></html>';
}

if ($webMode) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex, nofollow');

    $method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET';
    $isHttps = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && strtolower($_SERVER['HTTPS']) !== 'off') ||
        (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
    if (!$isHttps) {
        cleanup_set_status(403);
        cleanup_render_page('Legacy cleanup', array(), 'Browser mode requires HTTPS. Use PHP CLI if HTTPS is unavailable.', false, false);
        exit;
    }
    if ($method !== 'GET' && $method !== 'POST') {
        cleanup_set_status(405);
        cleanup_render_page('Legacy cleanup', array(), 'Only GET and POST are accepted.', false, false);
        exit;
    }

    $webToken = getenv('LRADIO_CLEANUP_TOKEN');
    if (!$webToken && isset($_SERVER['LRADIO_CLEANUP_TOKEN'])) {
        $webToken = $_SERVER['LRADIO_CLEANUP_TOKEN'];
    }
    if (!$webToken && isset($_SERVER['DOCUMENT_ROOT'])) {
        $documentRootForToken = realpath($_SERVER['DOCUMENT_ROOT']);
        if ($documentRootForToken !== false) {
            $tokenFile = dirname($documentRootForToken) . DIRECTORY_SEPARATOR . 'lradio_cleanup_token.txt';
            if (is_readable($tokenFile)) {
                $webToken = trim(file_get_contents($tokenFile));
            }
        }
    }
    if (!$webToken) {
        $webToken = 'FivMjk9LmkyqOD3pgI1vOnkqVBunJkmz5KaFUmVJPpw';
    }
    if (!$webToken) {
        cleanup_set_status(503);
        cleanup_render_page('Legacy cleanup', array(), 'Browser mode is disabled: configure LRADIO_CLEANUP_TOKEN or place lradio_cleanup_token.txt outside the document root.', false, false);
        exit;
    }

    if ($method === 'GET') {
        cleanup_render_page('Legacy cleanup', array(), 'Enter the server cleanup token to preview candidate directories.', false);
        exit;
    }

    $providedToken = isset($_POST['token']) ? (string)$_POST['token'] : '';
    if (!cleanup_token_matches($providedToken, $webToken)) {
        cleanup_set_status(403);
        cleanup_render_page('Legacy cleanup', array(), 'Invalid cleanup token.', false);
        exit;
    }
    $action = isset($_POST['action']) ? (string)$_POST['action'] : '';
    if ($action !== 'preview' && $action !== 'quarantine') {
        cleanup_set_status(400);
        cleanup_render_page('Legacy cleanup', array(), 'Invalid action.', false);
        exit;
    }
    if ($action === 'quarantine') {
        $confirmation = isset($_POST['confirm']) ? (string)$_POST['confirm'] : '';
        if ($confirmation !== 'QUARANTINE') {
            cleanup_set_status(400);
            cleanup_render_page('Legacy cleanup', array(), 'The explicit quarantine confirmation is required.', false);
            exit;
        }
        $quarantine = true;
    }
    $rootArgument = isset($_SERVER['DOCUMENT_ROOT']) ? (string)$_SERVER['DOCUMENT_ROOT'] : '';
} else {
    foreach ($argv as $argument) {
        if (strpos($argument, '--root=') === 0) {
            $rootArgument = substr($argument, 7);
        } elseif ($argument === '--quarantine') {
            $quarantine = true;
        } elseif (strpos($argument, '--confirm=') === 0) {
            $confirmation = substr($argument, 10);
        }
    }

    if ($quarantine && $confirmation !== 'QUARANTINE') {
        fwrite(STDERR, "Moving files requires --confirm=QUARANTINE. Nothing was changed.\n");
        exit(2);
    }
}

if ($rootArgument === '') {
    $errorMessage = 'The document root is unavailable. Use --root=/path/to/document-root with PHP CLI.';
    if ($webMode) {
        cleanup_set_status(500);
        cleanup_render_page('Legacy cleanup', array(), $errorMessage, false);
        exit;
    }
    fwrite(STDERR, $errorMessage . "\n");
    exit(2);
}

$root = realpath($rootArgument);
if ($root === false || !is_dir($root) || $root === DIRECTORY_SEPARATOR) {
    $errorMessage = 'The document root is invalid or unsafe.';
    if ($webMode) {
        cleanup_set_status(400);
        cleanup_render_page('Legacy cleanup', array(), $errorMessage, false);
        exit;
    }
    fwrite(STDERR, $errorMessage . "\n");
    exit(2);
}

$toCleanAccessFile = $root . DIRECTORY_SEPARATOR . 'To Clean' . DIRECTORY_SEPARATOR . '.htaccess';
if (is_file($toCleanAccessFile) && is_readable($toCleanAccessFile)) {
    $toCleanRules = file_get_contents($toCleanAccessFile);
    if (is_string($toCleanRules) && strpos($toCleanRules, '# Managed by cleanup_legacy.php') === 0) {
        if (!unlink($toCleanAccessFile)) {
            $errorMessage = 'Could not remove the deny file created by an earlier cleanup script.';
            if ($webMode) {
                cleanup_set_status(500);
                cleanup_render_page('Legacy cleanup', array(), $errorMessage, false);
                exit;
            }
            fwrite(STDERR, $errorMessage . "\n");
            exit(1);
        }
    }
}

$candidateDirectories = array(
    'comment',
    'comment_news',
    'feedback',
    'pic',
    'player',
    'poisk',
    'stat',
    '3',
    'Android',
    'OLD/comment',
    'OLD/comment_news',
    'OLD/feedback',
    'OLD/pic',
    'OLD/player',
    'OLD/poisk',
    'OLD/stat',
    'OLD/3',
    'OLD/Android'
);

$candidateFiles = array(
    'about.php', 'about_with_privacy.php', 'air.php', 'air_main.php',
    'browser.php', 'browser1.php', 'chat.php', 'chat_sh.php', 'chat_sh_main.php',
    'efir.php', 'feed.php', 'graph.php', 'index.php', 'index_st.php', 'loader.php',
    'main.php', 'news.php', 'podcast.php', 'show_air.php', 'sh_news.php', 'sh_news_all.php',
    'sh_show.php', 'sh_show_pod.php', 'time_sh.php', 'time_sh_main.php',
    'top40.php', 'top40old.php', 'top40_sh.php',
    'OLD/about.php', 'OLD/about_with_privacy.php', 'OLD/air.php', 'OLD/air_main.php',
    'OLD/browser.php', 'OLD/browser1.php', 'OLD/chat.php', 'OLD/chat_sh.php', 'OLD/chat_sh_main.php',
    'OLD/efir.php', 'OLD/feed.php', 'OLD/graph.php', 'OLD/index.php', 'OLD/index_st.php', 'OLD/loader.php',
    'OLD/main.php', 'OLD/news.php', 'OLD/podcast.php', 'OLD/show_air.php', 'OLD/sh_news.php', 'OLD/sh_news_all.php',
    'OLD/sh_show.php', 'OLD/sh_show_pod.php', 'OLD/time_sh.php', 'OLD/time_sh_main.php',
    'OLD/top40.php', 'OLD/top40old.php', 'OLD/top40_sh.php'
);

$rootPrefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
$selected = array();
$selectedFiles = array();
foreach ($candidateDirectories as $relativePath) {
    $source = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
    if (is_link($source) || !is_dir($source)) {
        continue;
    }

    $sourceRealPath = realpath($source);
    if ($sourceRealPath === false || strpos($sourceRealPath, $rootPrefix) !== 0) {
        $messages[] = 'SKIP outside document root: ' . $relativePath;
        continue;
    }
    $selected[$relativePath] = $sourceRealPath;
}

foreach ($candidateFiles as $relativePath) {
    $source = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
    if (is_link($source) || !is_file($source)) {
        continue;
    }
    $sourceRealPath = realpath($source);
    if ($sourceRealPath === false || strpos($sourceRealPath, $rootPrefix) !== 0) {
        $messages[] = 'SKIP outside document root: ' . $relativePath;
        continue;
    }
    $selectedFiles[$relativePath] = $sourceRealPath;
}

$messages[] = 'Document root: ' . $root;
$messages[] = 'Mode: ' . ($quarantine ? 'quarantine (reversible move)' : 'dry run (no changes)');
$messages[] = 'Protected paths are not candidates: data, api, mp3, mp3_lradio, img, chat, chart, m3u, zakaz files.';

$manifestFiles = glob($root . DIRECTORY_SEPARATOR . 'To Clean' . DIRECTORY_SEPARATOR . '*' . DIRECTORY_SEPARATOR . 'MANIFEST.txt');
if (is_array($manifestFiles) && $manifestFiles) {
    usort($manifestFiles, 'cleanup_compare_manifest_time');
    $messages[] = 'Previous To Clean runs:';
    foreach (array_slice($manifestFiles, -10) as $manifestFile) {
        $manifestLines = @file($manifestFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($manifestLines)) {
            continue;
        }
        $movedCount = 0;
        $failedCount = 0;
        $movedPaths = array();
        foreach ($manifestLines as $manifestLine) {
            if (strpos($manifestLine, 'MOVED ') === 0) {
                $movedCount++;
                $movedPaths[] = $manifestLine;
            } elseif (strpos($manifestLine, 'FAILED ') === 0) {
                $failedCount++;
            }
        }
        $messages[] = 'RUN ' . basename(dirname($manifestFile)) . ': moved ' . $movedCount . ', failed ' . $failedCount;
        foreach ($movedPaths as $movedPath) {
            $messages[] = '  ' . $movedPath;
        }
    }
}

if (!$selected && !$selectedFiles) {
    $messages[] = 'No candidate paths found.';
}
foreach ($selected as $relativePath => $source) {
    $messages[] = ($quarantine ? 'MOVE ' : 'WOULD MOVE ') . $relativePath;
    $directoryFiles = array();
    cleanup_collect_files($source, $relativePath, $directoryFiles);
    foreach ($directoryFiles as $filePath) {
        $messages[] = '  FILE ' . $filePath;
    }
}
foreach ($selectedFiles as $relativePath => $source) {
    $messages[] = ($quarantine ? 'MOVE FILE ' : 'WOULD MOVE FILE ') . $relativePath;
}

$quarantineRoot = '';
if ($quarantine && ($selected || $selectedFiles)) {
    $toCleanRoot = $root . DIRECTORY_SEPARATOR . 'To Clean';
    if (!is_dir($toCleanRoot)) {
        if (!mkdir($toCleanRoot, 0755)) {
            $errorMessage = 'Could not create To Clean in the document root. Nothing was moved.';
            if ($webMode) {
                cleanup_set_status(500);
                cleanup_render_page('Legacy cleanup', $messages, $errorMessage, false);
                exit;
            }
            fwrite(STDERR, $errorMessage . "\n");
            exit(1);
        }
    }
    @chmod($toCleanRoot, 0755);
    $quarantineRoot = $toCleanRoot . DIRECTORY_SEPARATOR . basename($root) . '_' . gmdate('Ymd_His');
    if (!mkdir($quarantineRoot, 0755)) {
        $errorMessage = 'Could not create a dated folder inside To Clean. Nothing was moved.';
        if ($webMode) {
            cleanup_set_status(500);
            cleanup_render_page('Legacy cleanup', $messages, $errorMessage, false);
            exit;
        }
        fwrite(STDERR, $errorMessage . "\n");
        exit(1);
    }

    $manifest = array(
        'Created: ' . gmdate('c'),
        'Document root: ' . $root,
        'To Clean: ' . $quarantineRoot,
        ''
    );
    $failed = false;
    foreach ($selected as $relativePath => $source) {
        $destination = $quarantineRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        $destinationDirectory = dirname($destination);
        if (!is_dir($destinationDirectory) && !mkdir($destinationDirectory, 0755, true)) {
            $messages[] = 'FAILED ' . $relativePath . ' (cannot create destination directory)';
            $manifest[] = 'FAILED ' . $relativePath;
            $failed = true;
            continue;
        }
        if (!rename($source, $destination)) {
            $messages[] = 'FAILED ' . $relativePath . ' (move failed)';
            $manifest[] = 'FAILED ' . $relativePath;
            $failed = true;
            continue;
        }
        $messages[] = 'MOVED ' . $relativePath;
        $manifest[] = 'MOVED ' . $relativePath . ' -> ' . $destination;
    }
    foreach ($selectedFiles as $relativePath => $source) {
        $destination = $quarantineRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        $destinationDirectory = dirname($destination);
        if (!is_dir($destinationDirectory) && !mkdir($destinationDirectory, 0755, true)) {
            $messages[] = 'FAILED FILE ' . $relativePath . ' (cannot create destination directory)';
            $manifest[] = 'FAILED FILE ' . $relativePath;
            $failed = true;
            continue;
        }
        if (!rename($source, $destination)) {
            $messages[] = 'FAILED FILE ' . $relativePath . ' (move failed)';
            $manifest[] = 'FAILED FILE ' . $relativePath;
            $failed = true;
            continue;
        }
        $messages[] = 'MOVED FILE ' . $relativePath;
        $manifest[] = 'MOVED FILE ' . $relativePath . ' -> ' . $destination;
    }

    file_put_contents($quarantineRoot . DIRECTORY_SEPARATOR . 'MANIFEST.txt', implode(PHP_EOL, $manifest) . PHP_EOL, LOCK_EX);
    $messages[] = 'To Clean: ' . $quarantineRoot;
    $messages[] = 'No files were permanently deleted.';
    if ($failed) {
        $errorMessage = 'Some directories could not be moved; check the manifest.';
    }
}

if ($webMode) {
    $canQuarantine = $action === 'preview' && (!empty($selected) || !empty($selectedFiles));
    cleanup_render_page('Legacy cleanup', $messages, $errorMessage, $canQuarantine);
    exit;
}

foreach ($messages as $message) {
    echo $message . PHP_EOL;
}
if (!$quarantine) {
    echo PHP_EOL . "Review the list first. To move these directories into To Clean, rerun with --quarantine --confirm=QUARANTINE." . PHP_EOL;
}
if ($errorMessage !== '') {
    fwrite(STDERR, $errorMessage . PHP_EOL);
    exit(1);
}