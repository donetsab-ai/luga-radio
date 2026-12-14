<?php
ini_set('display_errors', 0);
error_reporting(E_ALL);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

function profile_respond($status, $payload)
{
    $messages = array(
        400 => 'Bad Request',
        401 => 'Unauthorized',
        403 => 'Forbidden',
        404 => 'Not Found',
        405 => 'Method Not Allowed',
        409 => 'Conflict',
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

function profile_bearer_token()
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

function profile_find_user($usersFile, $username)
{
    if (!is_readable($usersFile)) {
        profile_respond(503, array('error' => 'account_storage_unavailable'));
    }
    $lines = file($usersFile, FILE_IGNORE_NEW_LINES);
    if (!is_array($lines)) {
        profile_respond(503, array('error' => 'account_storage_unavailable'));
    }
    foreach ($lines as $line) {
        $fields = explode('|', trim($line));
        $recordUsername = count($fields) ? trim($fields[0]) : '';
        $recordUsername = preg_replace('/^\xEF\xBB\xBF/', '', $recordUsername);
        if (count($fields) < 3 || $recordUsername !== $username) {
            continue;
        }
        while (count($fields) < 7) {
            $fields[] = '';
        }
        return $fields;
    }
    profile_respond(401, array('error' => 'invalid_session'));
}

function profile_rename_username($dataDirectory, $documentRoot, $usersFile, $tokensFile, $token, $oldUsername, $newUsername)
{
    if ($oldUsername === $newUsername) {
        return array('ok' => true, 'username' => $newUsername);
    }
    if (!is_file($usersFile) || !is_readable($usersFile) || !is_writable($usersFile) ||
            !is_file($tokensFile) || !is_readable($tokensFile) || !is_writable($tokensFile)) {
        return array('error' => 'account_storage_unavailable');
    }

    $renameLock = @fopen($dataDirectory . '/account_rename.lock', 'c+');
    if (!$renameLock || !flock($renameLock, LOCK_EX)) {
        if ($renameLock) {
            fclose($renameLock);
        }
        return array('error' => 'account_storage_unavailable');
    }

    $specs = array(
        $usersFile => array('|', 0, true),
        $tokensFile => array('|', 1, true),
        $dataDirectory . '/account_aliases.txt' => array('|', 0, false)
    );
    $optionalFiles = array(
        $dataDirectory . '/playlists/index.txt' => array('|', 1, false),
        $dataDirectory . '/default_playlist_names.txt' => array('|', 0, false),
        $dataDirectory . '/mesage.db' => array('^', 0, false)
    );
    foreach ($optionalFiles as $path => $spec) {
        if (is_file($path)) {
            $specs[$path] = $spec;
        }
    }
    $commentFiles = glob($dataDirectory . '/track_comments_*.txt');
    if (is_array($commentFiles)) {
        foreach ($commentFiles as $path) {
            $specs[$path] = array('^', 2, false);
        }
    }
    ksort($specs, SORT_STRING);

    $handles = array();
    $originals = array();
    $updated = array();
    foreach ($specs as $path => $spec) {
        if (is_file($path) && (!is_readable($path) || !is_writable($path))) {
            foreach ($handles as $handle) {
                flock($handle, LOCK_UN);
                fclose($handle);
            }
            flock($renameLock, LOCK_UN);
            fclose($renameLock);
            return array('error' => 'account_storage_unavailable');
        }
        $handle = @fopen($path, 'c+');
        if (!$handle || !flock($handle, LOCK_EX)) {
            if ($handle) {
                fclose($handle);
            }
            foreach ($handles as $lockedHandle) {
                flock($lockedHandle, LOCK_UN);
                fclose($lockedHandle);
            }
            flock($renameLock, LOCK_UN);
            fclose($renameLock);
            return array('error' => 'account_storage_unavailable');
        }
        rewind($handle);
        $contents = stream_get_contents($handle);
        if ($contents === false) {
            flock($handle, LOCK_UN);
            fclose($handle);
            foreach ($handles as $lockedHandle) {
                flock($lockedHandle, LOCK_UN);
                fclose($lockedHandle);
            }
            flock($renameLock, LOCK_UN);
            fclose($renameLock);
            return array('error' => 'account_storage_unavailable');
        }
        $handles[$path] = $handle;
        $originals[$path] = $contents;
    }

    $usersContent = isset($originals[$usersFile]) ? $originals[$usersFile] : '';
    $usersLines = preg_split("/\r\n|\n|\r/", $usersContent);
    $userFound = false;
    foreach ($usersLines as $line) {
        if ($line === '') {
            continue;
        }
        $fields = explode('|', $line);
        $recordUsername = isset($fields[0]) ? preg_replace('/^\xEF\xBB\xBF/', '', trim($fields[0])) : '';
        if ($recordUsername !== '' && strtolower($recordUsername) === strtolower($newUsername) &&
                strtolower($recordUsername) !== strtolower($oldUsername)) {
            foreach ($handles as $handle) {
                flock($handle, LOCK_UN);
                fclose($handle);
            }
            flock($renameLock, LOCK_UN);
            fclose($renameLock);
            return array('error' => 'username_taken');
        }
        if ($recordUsername === $oldUsername) {
            if ($userFound) {
                foreach ($handles as $handle) {
                    flock($handle, LOCK_UN);
                    fclose($handle);
                }
                flock($renameLock, LOCK_UN);
                fclose($renameLock);
                return array('error' => 'account_storage_unavailable');
            }
            $userFound = true;
        }
    }
    if (!$userFound) {
        foreach ($handles as $handle) {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
        flock($renameLock, LOCK_UN);
        fclose($renameLock);
        return array('error' => 'invalid_session');
    }

    $tokenFound = false;
    foreach ($specs as $path => $spec) {
        $content = $originals[$path];
        $lines = preg_split("/\r\n|\n|\r/", $content);
        $changed = false;
        foreach ($lines as $lineIndex => $line) {
            if ($line === '') {
                continue;
            }
            $fields = explode($spec[0], $line);
            if (!isset($fields[$spec[1]])) {
                continue;
            }
            if ($path === $dataDirectory . '/account_aliases.txt') {
                if (strtolower(trim($fields[0])) === strtolower($oldUsername)) {
                    $fields[0] = $newUsername;
                    $changed = true;
                }
                $lines[$lineIndex] = implode($spec[0], $fields);
                continue;
            }
            if ($path === $usersFile) {
                $storedUsername = trim($fields[0]);
                $bom = '';
                if (substr($storedUsername, 0, 3) === "\xEF\xBB\xBF") {
                    $bom = "\xEF\xBB\xBF";
                    $storedUsername = substr($storedUsername, 3);
                }
                if ($storedUsername !== $oldUsername) {
                    continue;
                }
                $fields[0] = $bom . $newUsername;
            } else {
                if (strtolower(trim($fields[$spec[1]])) !== strtolower($oldUsername)) {
                    continue;
                }
                if ($path === $tokensFile && trim($fields[0]) === $token) {
                    $tokenFound = true;
                }
                $fields[$spec[1]] = $newUsername;
            }
            $lines[$lineIndex] = implode($spec[0], $fields);
            $changed = true;
        }
        if ($path === $usersFile && !$changed) {
            foreach ($handles as $handle) {
                flock($handle, LOCK_UN);
                fclose($handle);
            }
            flock($renameLock, LOCK_UN);
            fclose($renameLock);
            return array('error' => 'account_storage_unavailable');
        }
        if ($changed) {
            $updated[$path] = implode("\n", $lines);
            if (substr($content, -1) === "\n" && substr($updated[$path], -1) !== "\n") {
                $updated[$path] .= "\n";
            }
        }
    }
    if (!$tokenFound) {
        foreach ($handles as $handle) {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
        flock($renameLock, LOCK_UN);
        fclose($renameLock);
        return array('error' => 'invalid_session');
    }

    $aliasPath = $dataDirectory . '/account_aliases.txt';
    $aliasContent = isset($updated[$aliasPath]) ? $updated[$aliasPath] : $originals[$aliasPath];
    $aliasLines = preg_split("/\r\n|\n|\r/", $aliasContent);
    $aliasExists = false;
    foreach ($aliasLines as $line) {
        $fields = explode('|', $line);
        if (count($fields) >= 2 && strtolower(trim($fields[0])) === strtolower($newUsername) &&
                strtolower(trim($fields[1])) === strtolower($oldUsername)) {
            $aliasExists = true;
            break;
        }
    }
    if (!$aliasExists) {
        $aliasContent = rtrim($aliasContent, "\r\n");
        if ($aliasContent !== '') {
            $aliasContent .= "\n";
        }
        $aliasContent .= $newUsername . '|' . $oldUsername . "\n";
        $updated[$aliasPath] = $aliasContent;
    }

    $avatarDirectory = $documentRoot . '/img/users';
    $oldAvatar = $avatarDirectory . '/' . $oldUsername . '.jpg';
    $newAvatar = $avatarDirectory . '/' . $newUsername . '.jpg';
    $avatarMoved = false;
    if (is_file($oldAvatar)) {
        if (!is_writable($avatarDirectory) || file_exists($newAvatar) || !@rename($oldAvatar, $newAvatar)) {
            foreach ($handles as $handle) {
                flock($handle, LOCK_UN);
                fclose($handle);
            }
            flock($renameLock, LOCK_UN);
            fclose($renameLock);
            return array('error' => 'avatar_rename_failed');
        }
        $avatarMoved = true;
    }

    $writeFailed = false;
    foreach ($updated as $path => $content) {
        $handle = $handles[$path];
        rewind($handle);
        if (!ftruncate($handle, 0) || fwrite($handle, $content) !== strlen($content) || !fflush($handle)) {
            $writeFailed = true;
            break;
        }
    }
    if ($writeFailed) {
        $rollbackFailed = false;
        foreach ($handles as $path => $handle) {
            if (!rewind($handle) || !ftruncate($handle, 0) ||
                    fwrite($handle, $originals[$path]) !== strlen($originals[$path]) ||
                    !fflush($handle)) {
                $rollbackFailed = true;
                error_log('profile.php: account rename rollback failed for ' . basename($path) . '.');
            }
        }
        if ($avatarMoved && !@rename($newAvatar, $oldAvatar)) {
            $rollbackFailed = true;
            error_log('profile.php: account avatar rename rollback failed.');
        }
    }
    foreach ($handles as $handle) {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
    flock($renameLock, LOCK_UN);
    fclose($renameLock);

    if ($writeFailed) {
        return array('error' => $rollbackFailed ?
            'account_rename_rollback_failed' : 'account_storage_unavailable');
    }
    return array('ok' => true, 'username' => $newUsername);
}

function profile_release_account_locks($handles, $accountLock, $battleLock = false)
{
    foreach ($handles as $handle) {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
    if ($battleLock) {
        flock($battleLock, LOCK_UN);
        fclose($battleLock);
    }
    if ($accountLock) {
        flock($accountLock, LOCK_UN);
        fclose($accountLock);
    }
}

function profile_delete_account($documentRoot, $dataDirectory, $usersFile, $tokensFile, $token, $username, $currentPassword)
{
    if (!is_file($usersFile) || !is_readable($usersFile) || !is_writable($usersFile) ||
            !is_file($tokensFile) || !is_readable($tokensFile) || !is_writable($tokensFile)) {
        return array('error' => 'account_storage_unavailable');
    }

    $accountLock = @fopen($dataDirectory . '/account_rename.lock', 'c+');
    if (!$accountLock || !flock($accountLock, LOCK_EX)) {
        if ($accountLock) {
            fclose($accountLock);
        }
        return array('error' => 'account_storage_unavailable');
    }

    $battleFile = $dataDirectory . '/track_battles/battles.json';
    $battleLock = false;
    if (is_file($battleFile)) {
        $battleLock = @fopen(dirname($battleFile) . '/battles.lock', 'c');
        if (!$battleLock || !flock($battleLock, LOCK_EX)) {
            if ($battleLock) {
                fclose($battleLock);
            }
            profile_release_account_locks(array(), $accountLock);
            return array('error' => 'account_storage_unavailable');
        }
    }

    $paths = array($usersFile, $tokensFile);
    if ($battleLock) {
        $paths[] = $battleFile;
    }
    $optionalPaths = array(
        $dataDirectory . '/account_aliases.txt',
        $dataDirectory . '/default_playlist_names.txt',
        $dataDirectory . '/playlists/index.txt',
        $dataDirectory . '/playlists/items.txt',
        $dataDirectory . '/mesage.db'
    );
    foreach ($optionalPaths as $path) {
        if (is_file($path)) {
            $paths[] = $path;
        }
    }
    $commentFiles = glob($dataDirectory . '/track_comments_*.txt');
    if (is_array($commentFiles)) {
        foreach ($commentFiles as $path) {
            $paths[] = $path;
        }
    }
    $paths = array_values(array_unique($paths));
    sort($paths, SORT_STRING);

    $handles = array();
    $originals = array();
    foreach ($paths as $path) {
        if (!is_file($path) || !is_readable($path) || !is_writable($path)) {
            profile_release_account_locks($handles, $accountLock, $battleLock);
            return array('error' => 'account_storage_unavailable');
        }
        $handle = @fopen($path, 'c+');
        if (!$handle || !flock($handle, LOCK_EX)) {
            if ($handle) {
                fclose($handle);
            }
            profile_release_account_locks($handles, $accountLock, $battleLock);
            return array('error' => 'account_storage_unavailable');
        }
        rewind($handle);
        $content = stream_get_contents($handle);
        if ($content === false) {
            flock($handle, LOCK_UN);
            fclose($handle);
            profile_release_account_locks($handles, $accountLock, $battleLock);
            return array('error' => 'account_storage_unavailable');
        }
        $handles[$path] = $handle;
        $originals[$path] = $content;
    }

    $userMatches = 0;
    $tokenFound = false;
    foreach (preg_split("/\r\n|\n|\r/", $originals[$usersFile]) as $line) {
        $fields = explode('|', trim($line));
        $recordUsername = isset($fields[0]) ? preg_replace('/^\xEF\xBB\xBF/', '', trim($fields[0])) : '';
        if (strtolower($recordUsername) !== strtolower($username)) {
            continue;
        }
        $userMatches++;
        if (!isset($fields[1]) || !hash_equals(trim($fields[1]), $currentPassword)) {
            profile_release_account_locks($handles, $accountLock, $battleLock);
            return array('error' => 'current_password_incorrect');
        }
    }
    foreach (preg_split("/\r\n|\n|\r/", $originals[$tokensFile]) as $line) {
        $fields = explode('|', trim($line));
        if (count($fields) >= 3 && trim($fields[0]) === $token &&
                strtolower(trim($fields[1])) === strtolower($username) && (int)trim($fields[2]) >= time()) {
            $tokenFound = true;
            break;
        }
    }
    if ($userMatches !== 1 || !$tokenFound) {
        profile_release_account_locks($handles, $accountLock, $battleLock);
        return array('error' => 'invalid_session');
    }

    $playlistIds = array();
    $playlistIndex = $dataDirectory . '/playlists/index.txt';
    if (isset($originals[$playlistIndex])) {
        foreach (preg_split("/\r\n|\n|\r/", $originals[$playlistIndex]) as $line) {
            $fields = explode('|', trim($line));
            if (count($fields) >= 2 && strtolower(trim($fields[1])) === strtolower($username)) {
                $playlistIds[trim($fields[0])] = true;
            }
        }
    }

    $updated = array();
    foreach ($paths as $path) {
        $lines = preg_split("/\r\n|\n|\r/", $originals[$path]);
        $kept = array();
        $changed = false;
        foreach ($lines as $line) {
            if ($line === '') {
                continue;
            }
            $fields = explode($path === $dataDirectory . '/mesage.db' ||
                    strpos(basename($path), 'track_comments_') === 0 ? '^' : '|', $line);
            $remove = false;
            if ($path === $usersFile) {
                $recordUsername = isset($fields[0]) ? preg_replace('/^\xEF\xBB\xBF/', '', trim($fields[0])) : '';
                $remove = strtolower($recordUsername) === strtolower($username);
            } elseif ($path === $tokensFile) {
                $remove = isset($fields[1]) && strtolower(trim($fields[1])) === strtolower($username);
            } elseif ($path === $dataDirectory . '/account_aliases.txt') {
                $remove = isset($fields[0]) && strtolower(trim($fields[0])) === strtolower($username) ||
                    isset($fields[1]) && strtolower(trim($fields[1])) === strtolower($username);
            } elseif ($path === $playlistIndex) {
                $remove = isset($fields[1]) && strtolower(trim($fields[1])) === strtolower($username);
            } elseif ($path === $dataDirectory . '/playlists/items.txt') {
                $remove = isset($fields[0]) && isset($playlistIds[trim($fields[0])]);
            } elseif ($path === $dataDirectory . '/default_playlist_names.txt' || $path === $dataDirectory . '/mesage.db') {
                $remove = isset($fields[0]) && strtolower(trim($fields[0])) === strtolower($username);
            } elseif (strpos(basename($path), 'track_comments_') === 0) {
                $remove = isset($fields[2]) && strtolower(trim($fields[2])) === strtolower($username);
            }
            if ($remove) {
                $changed = true;
            } else {
                $kept[] = $line;
            }
        }
        if ($changed) {
            $updated[$path] = implode("\n", $kept);
            if (count($kept) && substr($originals[$path], -1) === "\n") {
                $updated[$path] .= "\n";
            }
        }
    }

    if (isset($originals[$battleFile])) {
        $secretPath = dirname($battleFile) . '/secret.key';
        $secret = is_readable($secretPath) ? trim((string)file_get_contents($secretPath)) : '';
        $battleStore = json_decode($originals[$battleFile], true);
        if (strlen($secret) < 48 || !is_array($battleStore) ||
                !isset($battleStore['battles']) || !is_array($battleStore['battles'])) {
            profile_release_account_locks($handles, $accountLock, $battleLock);
            return array('error' => 'account_storage_unavailable');
        }

        $identityHashes = array(hash_hmac('sha256', 'user:' . $username, $secret) => true);
        $aliasPath = $dataDirectory . '/account_aliases.txt';
        if (isset($originals[$aliasPath])) {
            foreach (preg_split("/\r\n|\n|\r/", $originals[$aliasPath]) as $line) {
                $fields = explode('|', trim($line), 2);
                if (count($fields) === 2 && trim($fields[0]) === $username &&
                        preg_match('/^[A-Za-z0-9_]{3,30}$/', trim($fields[1]))) {
                    $identityHashes[hash_hmac('sha256', 'user:' . trim($fields[1]), $secret)] = true;
                }
            }
        }

        $battleChanged = false;
        foreach ($battleStore['battles'] as $battleIndex => $battle) {
            if (!is_array($battle) || !isset($battle['votes']) || !is_array($battle['votes'])) {
                continue;
            }
            foreach ($battle['votes'] as $voteIndex => $vote) {
                if (!is_array($vote)) {
                    continue;
                }
                $identities = isset($vote['identity_aliases']) && is_array($vote['identity_aliases']) ?
                    $vote['identity_aliases'] : (isset($vote['identity']) ? explode(':', (string)$vote['identity']) : array());
                $remainingIdentities = array();
                $voteChanged = false;
                foreach ($identities as $identity) {
                    if (is_string($identity) && isset($identityHashes[$identity])) {
                        $voteChanged = true;
                    } else {
                        $remainingIdentities[] = $identity;
                    }
                }
                if ($voteChanged) {
                    $vote['identity_aliases'] = $remainingIdentities;
                    $vote['identity'] = implode(':', $remainingIdentities);
                    $battleStore['battles'][$battleIndex]['votes'][$voteIndex] = $vote;
                    $battleChanged = true;
                }
            }
        }
        if ($battleChanged) {
            $battleContent = json_encode($battleStore);
            if ($battleContent === false) {
                profile_release_account_locks($handles, $accountLock, $battleLock);
                return array('error' => 'account_storage_unavailable');
            }
            $updated[$battleFile] = $battleContent;
        }
    }

    $avatarDirectory = $documentRoot . '/img/users';
    $avatarPath = $avatarDirectory . '/' . $username . '.jpg';
    if (is_file($avatarPath) && (!is_dir($avatarDirectory) || !is_writable($avatarDirectory))) {
        profile_release_account_locks($handles, $accountLock, $battleLock);
        return array('error' => 'account_storage_unavailable');
    }

    $writeFailed = false;
    foreach ($updated as $path => $content) {
        $handle = $handles[$path];
        if (!rewind($handle) || !ftruncate($handle, 0) ||
                fwrite($handle, $content) !== strlen($content) || !fflush($handle)) {
            $writeFailed = true;
            break;
        }
    }
    if (!$writeFailed && is_file($avatarPath) && !@unlink($avatarPath)) {
        $writeFailed = true;
    }
    if ($writeFailed) {
        $rollbackFailed = false;
        foreach ($handles as $path => $handle) {
            if (!rewind($handle) || !ftruncate($handle, 0) ||
                    fwrite($handle, $originals[$path]) !== strlen($originals[$path]) || !fflush($handle)) {
                $rollbackFailed = true;
                error_log('profile.php: account deletion rollback failed for ' . basename($path) . '.');
            }
        }
        profile_release_account_locks($handles, $accountLock, $battleLock);
        return array('error' => $rollbackFailed ? 'account_delete_rollback_failed' : 'account_storage_unavailable');
    }

    profile_release_account_locks($handles, $accountLock, $battleLock);
    return array('ok' => true);
}

function profile_default_playlist_name($dataDirectory, $usersFile, $username, $method)
{
    $path = $dataDirectory . '/default_playlist_names.txt';
    if ($method === 'GET') {
        $lines = is_file($path) ? @file($path, FILE_IGNORE_NEW_LINES) : array();
        if ($lines === false) {
            profile_respond(503, array('error' => 'playlist_name_storage_unavailable'));
        }
        foreach ($lines as $line) {
            $fields = explode('|', $line, 2);
            if (isset($fields[1]) && $fields[0] === $username) {
                $name = base64_decode($fields[1], true);
                profile_respond(200, array('ok' => true, 'name' => $name === false ? '' : $name));
            }
        }
        profile_respond(200, array('ok' => true, 'name' => ''));
    }
    if ($method !== 'POST') {
        profile_respond(405, array('error' => 'method_not_allowed'));
    }
    $contentType = isset($_SERVER['CONTENT_TYPE']) ? strtolower(trim($_SERVER['CONTENT_TYPE'])) : '';
    if (!preg_match('/^application\/json(?:\s*;|$)/', $contentType)) {
        profile_respond(415, array('error' => 'json_required'));
    }
    $raw = file_get_contents('php://input', false, null, 0, 2049);
    $input = $raw === false || strlen($raw) > 2048 ? null : json_decode($raw, true);
    $name = is_array($input) && isset($input['name']) && is_string($input['name']) ? trim($input['name']) : '';
    if (!preg_match('/\A[^\p{Cc}]{1,80}\z/u', $name)) {
        profile_respond(400, array('error' => 'invalid_playlist_name'));
    }

    $accountLock = @fopen($dataDirectory . '/account_rename.lock', 'c+');
    if (!$accountLock || !flock($accountLock, LOCK_EX)) {
        profile_respond(503, array('error' => 'playlist_name_storage_unavailable'));
    }
    profile_find_user($usersFile, $username);
    $lines = is_file($path) ? @file($path, FILE_IGNORE_NEW_LINES) : array();
    $saved = false;
    if ($lines !== false) {
        $kept = array();
        foreach ($lines as $line) {
            $fields = explode('|', $line, 2);
            if ($line !== '' && $fields[0] !== $username) {
                $kept[] = $line;
            }
        }
        $kept[] = $username . '|' . base64_encode($name);
        $content = implode("\n", $kept) . "\n";
        $temporary = $path . '.tmp_' . uniqid('', true);
        $saved = @file_put_contents($temporary, $content) === strlen($content) && @rename($temporary, $path);
        if (!$saved && is_file($temporary)) {
            @unlink($temporary);
        }
    }
    flock($accountLock, LOCK_UN);
    fclose($accountLock);
    if (!$saved) {
        profile_respond(503, array('error' => 'playlist_name_storage_unavailable'));
    }
    profile_respond(200, array('ok' => true, 'name' => $name));
}

$documentRoot = isset($_SERVER['DOCUMENT_ROOT']) ? rtrim($_SERVER['DOCUMENT_ROOT'], '/\\') : '';
$dataDirectory = $documentRoot . '/data';
$usersFile = $dataDirectory . '/log_base.txt';
$tokensFile = $dataDirectory . '/playlists/tokens.txt';
$token = profile_bearer_token();

if ($documentRoot === '' || $token === '') {
    profile_respond(401, array('error' => 'authentication_required'));
}
if (!is_readable($tokensFile)) {
    profile_respond(503, array('error' => 'auth_storage_unavailable'));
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
            profile_respond(401, array('error' => 'token_expired'));
        }
        $username = trim($fields[1]);
        break;
    }
}
if ($username === '' || !preg_match('/^[A-Za-z0-9._@-]+$/', $username)) {
    profile_respond(401, array('error' => 'invalid_token'));
}

$method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '';
$action = isset($_GET['action']) ? trim((string)$_GET['action']) : '';

if ($action === 'default_playlist_name') {
    profile_default_playlist_name($dataDirectory, $usersFile, $username, $method);
}

if ($action === 'delete') {
    if ($method !== 'POST') {
        profile_respond(405, array('error' => 'method_not_allowed'));
    }
    $contentType = isset($_SERVER['CONTENT_TYPE']) ? strtolower(trim($_SERVER['CONTENT_TYPE'])) : '';
    if (!preg_match('/^application\/json(?:\s*;|$)/', $contentType)) {
        profile_respond(415, array('error' => 'json_required'));
    }
    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input) || !isset($input['confirmation']) || $input['confirmation'] !== 'DELETE') {
        profile_respond(400, array('error' => 'confirmation_required'));
    }
    $currentPassword = isset($input['current_password']) ? (string)$input['current_password'] : '';
    if ($currentPassword === '') {
        profile_respond(400, array('error' => 'current_password_required'));
    }
    $deleteResult = profile_delete_account(
        $documentRoot,
        $dataDirectory,
        $usersFile,
        $tokensFile,
        $token,
        $username,
        $currentPassword
    );
    if (isset($deleteResult['error'])) {
        $deleteStatus = $deleteResult['error'] === 'current_password_incorrect' ? 403 :
            ($deleteResult['error'] === 'invalid_session' ? 401 : 503);
        profile_respond($deleteStatus, array('error' => $deleteResult['error']));
    }
    profile_respond(200, array('ok' => true, 'deleted' => true));
}

if ($action === 'avatar') {
    if ($method !== 'POST') {
        profile_respond(405, array('error' => 'method_not_allowed'));
    }
    if (!isset($_FILES['avatar']) || !isset($_FILES['avatar']['error'])) {
        profile_respond(400, array('error' => 'avatar_required'));
    }

    $upload = $_FILES['avatar'];
    if ($upload['error'] !== UPLOAD_ERR_OK || !isset($upload['tmp_name']) ||
            $upload['tmp_name'] === '' || !is_uploaded_file($upload['tmp_name'])) {
        profile_respond(400, array('error' => 'upload_failed'));
    }
    if ((int)$upload['size'] > 10485760) {
        profile_respond(413, array('error' => 'avatar_too_large'));
    }

    $imageInfo = @getimagesize($upload['tmp_name']);
    if (!$imageInfo || !isset($imageInfo['mime'])) {
        profile_respond(415, array('error' => 'invalid_image'));
    }
    $width = (int)$imageInfo[0];
    $height = (int)$imageInfo[1];
    if ($width < 1 || $height < 1 || $width > 10000 || $height > 10000 ||
            $width * $height > 40000000) {
        profile_respond(413, array('error' => 'image_dimensions_too_large'));
    }
    if (!function_exists('imagecreatetruecolor') || !function_exists('imagejpeg') ||
            !function_exists('imagecopyresampled')) {
        profile_respond(503, array('error' => 'image_processing_unavailable'));
    }

    if ($imageInfo['mime'] === 'image/jpeg' && function_exists('imagecreatefromjpeg')) {
        $source = @imagecreatefromjpeg($upload['tmp_name']);
    } elseif ($imageInfo['mime'] === 'image/png' && function_exists('imagecreatefrompng')) {
        $source = @imagecreatefrompng($upload['tmp_name']);
    } elseif ($imageInfo['mime'] === 'image/gif' && function_exists('imagecreatefromgif')) {
        $source = @imagecreatefromgif($upload['tmp_name']);
    } elseif ($imageInfo['mime'] === 'image/jpeg') {
        profile_respond(503, array('error' => 'image_processing_unavailable'));
    } else {
        profile_respond(415, array('error' => 'unsupported_image_format'));
    }
    if (!$source) {
        profile_respond(415, array('error' => 'invalid_image'));
    }

    $avatarDirectory = $documentRoot . '/img/users';
    if (!is_dir($avatarDirectory) || !is_writable($avatarDirectory)) {
        imagedestroy($source);
        profile_respond(503, array('error' => 'avatar_storage_unavailable'));
    }
    $target = $avatarDirectory . '/' . $username . '.jpg';
    $temporary = $target . '.tmp_' . md5(uniqid('', true));
    $output = imagecreatetruecolor(512, 512);
    if (!$output) {
        imagedestroy($source);
        profile_respond(503, array('error' => 'image_processing_unavailable'));
    }
    $white = imagecolorallocate($output, 255, 255, 255);
    imagefill($output, 0, 0, $white);
    imagecopyresampled($output, $source, 0, 0, 0, 0, 512, 512, $width, $height);
    $saved = imagejpeg($output, $temporary, 82);
    imagedestroy($source);
    imagedestroy($output);
    if (!$saved || !@rename($temporary, $target)) {
        if (file_exists($temporary)) {
            @unlink($temporary);
        }
        profile_respond(503, array('error' => 'avatar_save_failed'));
    }

    profile_respond(200, array(
        'ok' => true,
        'avatar_url' => '/img/users/' . rawurlencode($username) . '.jpg?v=' . time()
    ));
}

if ($method === 'GET') {
    $fields = profile_find_user($usersFile, $username);
    $avatarPath = $documentRoot . '/img/users/' . $username . '.jpg';
    profile_respond(200, array(
        'ok' => true,
        'username' => $username,
        'email' => isset($fields[3]) ? trim($fields[3]) : '',
        'level' => (int)trim($fields[2]),
        'country' => isset($fields[6]) ? strtoupper(trim($fields[6])) : '',
        'avatar_url' => is_file($avatarPath) ?
            '/img/users/' . rawurlencode($username) . '.jpg?v=' . filemtime($avatarPath) : ''
    ));
}

if ($method !== 'POST') {
    profile_respond(405, array('error' => 'method_not_allowed'));
}

$contentType = isset($_SERVER['CONTENT_TYPE']) ? strtolower(trim($_SERVER['CONTENT_TYPE'])) : '';
if (!preg_match('/^application\/json(?:\s*;|$)/', $contentType)) {
    profile_respond(415, array('error' => 'json_required'));
}
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    profile_respond(400, array('error' => 'invalid_request'));
}

$hasUsername = array_key_exists('username', $input);
$newUsername = $hasUsername ? trim((string)$input['username']) : '';
if ($hasUsername) {
    if (!preg_match('/^[A-Za-z0-9_]{3,30}$/', $newUsername)) {
        profile_respond(400, array('error' => 'invalid_username'));
    }
    $renameResult = profile_rename_username(
        $dataDirectory,
        $documentRoot,
        $usersFile,
        $tokensFile,
        $token,
        $username,
        $newUsername
    );
    if (isset($renameResult['error'])) {
        $renameStatus = $renameResult['error'] === 'username_taken' ? 409 :
            ($renameResult['error'] === 'invalid_session' ? 401 : 503);
        profile_respond($renameStatus, array('error' => $renameResult['error']));
    }
    profile_respond(200, array('ok' => true, 'username' => $newUsername));
}

$hasEmail = array_key_exists('email', $input);
$hasCountry = array_key_exists('country', $input);
$hasNewPassword = array_key_exists('new_password', $input) && (string)$input['new_password'] !== '';
$currentPassword = isset($input['current_password']) ? (string)$input['current_password'] : '';
$email = $hasEmail ? trim((string)$input['email']) : '';
$country = $hasCountry ? strtoupper(trim((string)$input['country'])) : '';
$newPassword = $hasNewPassword ? (string)$input['new_password'] : '';

if (!$hasEmail && !$hasCountry && !$hasNewPassword) {
    profile_respond(400, array('error' => 'no_changes'));
}
if ($hasEmail && (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254 ||
        strpos($email, '|') !== false || strpos($email, "\r") !== false || strpos($email, "\n") !== false)) {
    profile_respond(400, array('error' => 'invalid_email'));
}
if ($hasCountry && !preg_match('/^[A-Z]{2}$/', $country)) {
    profile_respond(400, array('error' => 'invalid_country'));
}
if ($hasNewPassword && $currentPassword === '') {
    profile_respond(400, array('error' => 'current_password_required'));
}
if ($hasNewPassword && (strlen($newPassword) < 8 || strlen($newPassword) > 128 ||
        strpos($newPassword, '|') !== false || strpos($newPassword, "\r") !== false ||
        strpos($newPassword, "\n") !== false)) {
    profile_respond(400, array('error' => 'invalid_password'));
}
if (!is_readable($usersFile) || !is_writable($usersFile)) {
    profile_respond(503, array('error' => 'account_storage_unavailable'));
}

$handle = fopen($usersFile, 'c+');
if (!$handle || !flock($handle, LOCK_EX)) {
    if ($handle) {
        fclose($handle);
    }
    profile_respond(503, array('error' => 'account_storage_unavailable'));
}
$stats = fstat($handle);
if (!is_array($stats) || !isset($stats['size'])) {
    flock($handle, LOCK_UN);
    fclose($handle);
    profile_respond(503, array('error' => 'account_storage_unavailable'));
}
$originalContent = stream_get_contents($handle);
$lines = preg_split("/\r\n|\n|\r/", (string)$originalContent);
$found = false;
$updated = array();

foreach ($lines as $line) {
    if ($line === '') {
        continue;
    }
    $fields = explode('|', $line);
    while (count($fields) < 7) {
        $fields[] = '';
    }
    $recordUsername = preg_replace('/^\xEF\xBB\xBF/', '', trim($fields[0]));
    if ($recordUsername === $username) {
        if ($found) {
            flock($handle, LOCK_UN);
            fclose($handle);
            profile_respond(503, array('error' => 'account_storage_unavailable'));
        }
        if ($hasNewPassword && trim($fields[1]) !== $currentPassword) {
            flock($handle, LOCK_UN);
            fclose($handle);
            profile_respond(403, array('error' => 'current_password_incorrect'));
        }
        $found = true;
        if ($hasNewPassword) {
            $fields[1] = $newPassword;
        }
        if ($hasEmail) {
            $fields[3] = $email;
        }
        if ($hasCountry) {
            $fields[6] = $country;
        }
        $updated[] = implode('|', $fields);
        continue;
    }
    if ($hasEmail && isset($fields[3]) && strtolower(trim($fields[3])) === strtolower($email)) {
        flock($handle, LOCK_UN);
        fclose($handle);
        profile_respond(409, array('error' => 'email_taken'));
    }
    $updated[] = $line;
}

if (!$found) {
    flock($handle, LOCK_UN);
    fclose($handle);
    profile_respond(401, array('error' => 'invalid_session'));
}

$newContent = implode("\n", $updated) . "\n";

rewind($handle);
$truncated = ftruncate($handle, 0);
if (!$truncated) {
    flock($handle, LOCK_UN);
    fclose($handle);
    profile_respond(503, array('error' => 'account_storage_unavailable'));
}
$written = fwrite($handle, $newContent);
if ($written !== strlen($newContent)) {
    ftruncate($handle, 0);
    rewind($handle);
    fwrite($handle, (string)$originalContent);
}
fflush($handle);
flock($handle, LOCK_UN);
fclose($handle);

if ($written !== strlen($newContent)) {
    profile_respond(503, array('error' => 'account_storage_unavailable'));
}
profile_respond(200, array('ok' => true));
