<?php
// track_like.php (PHP 5.2+)
// track|likes|added_ts|style|
// Запрос: ?track=...&delta=1  или delta=-1

ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json; charset=UTF-8');

function set_status($code) {
    $codes = array(
        200 => 'OK',
        400 => 'Bad Request',
        404 => 'Not Found',
        500 => 'Internal Server Error'
    );
    $text = isset($codes[$code]) ? $codes[$code] : 'OK';
    header("HTTP/1.1 " . $code . " " . $text);
}

function jesc($s) {
    $s = (string)$s;
    $s = str_replace("\\", "\\\\", $s);
    $s = str_replace("\"", "\\\"", $s);
    $s = str_replace("\r", "\\r", $s);
    $s = str_replace("\n", "\\n", $s);
    $s = str_replace("\t", "\\t", $s);
    return $s;
}

function respond_ok($extra = '', $code = 200) {
    set_status($code);
    echo '{"ok":true,"result":"Saved"' . $extra . '}';
    exit;
}

function respond_err($err_code, $err_desc, $http_code = 400, $extra = '') {
    set_status($http_code);
    echo '{"ok":false,"result":"Error","error_code":"' . jesc($err_code) .
         '","error_desc":"' . jesc($err_desc) . '"' . $extra . '}';
    exit;
}

function norm_track($s) {
    $s = trim((string)$s);
    // убрать BOM
    $s = preg_replace('/^\xEF\xBB\xBF/', '', $s);
    // убрать .mp3 (в любом регистре) только если в конце
    $s = preg_replace('/\.mp3$/i', '', $s);
    // схлопнуть двойные пробелы
    $s = preg_replace('/\s+/', ' ', $s);
    return $s;
}

// params
$track = isset($_GET['track']) ? trim($_GET['track']) : '';
$delta = isset($_GET['delta']) ? trim($_GET['delta']) : '';

if ($track === '' || $delta === '') {
    respond_err('missing_params', 'Нужны параметры track и delta', 400);
}
if (strpos($track, "\n") !== false || strpos($track, "\r") !== false || strpos($track, '|') !== false) {
    respond_err('bad_track', 'Некорректное название трека', 400);
}
if (!preg_match('/^-?[0-9]+$/', $delta)) {
    respond_err('bad_delta', 'delta должен быть целым числом (например 1 или -1)', 400);
}
$deltaInt = (int)$delta;
if ($deltaInt === 0) {
    respond_err('bad_delta', 'delta не должен быть 0', 400);
}

$trackRaw  = $track;
$trackNorm = norm_track($trackRaw);

// db paths
$root = isset($_SERVER['DOCUMENT_ROOT']) ? $_SERVER['DOCUMENT_ROOT'] : '';

// Подключаем 2 базы:
// 1) /data/base.txt
// 2) /data/main.txt  (соответствует URL http://lradio.in/data/main.txt)
// Если трек найден в одной или обеих базах — ставим лайк/дизлайк в каждой найденной.

$dbPaths = array(
    rtrim($root, '/') . '/data/base.txt',
    rtrim($root, '/') . '/data/main.txt'
);

function update_db($dbPath, $trackRaw, $trackNorm, $deltaInt) {
    if (!file_exists($dbPath)) {
        return array('ok' => false, 'skip' => true, 'reason' => 'not_found', 'path' => $dbPath);
    }
    if (!is_readable($dbPath)) {
        return array('ok' => false, 'skip' => false, 'reason' => 'not_readable', 'path' => $dbPath);
    }
    if (!is_writable($dbPath)) {
        return array('ok' => false, 'skip' => false, 'reason' => 'not_writable', 'path' => $dbPath);
    }

    $fp = fopen($dbPath, 'c+');
    if (!$fp) return array('ok' => false, 'skip' => false, 'reason' => 'cannot_open', 'path' => $dbPath);
    if (!flock($fp, LOCK_EX)) { fclose($fp); return array('ok' => false, 'skip' => false, 'reason' => 'cannot_lock', 'path' => $dbPath); }

    rewind($fp);
    $content = stream_get_contents($fp);
    if ($content === false) $content = '';
    $lines = preg_split("/\r\n|\n|\r/", $content);

    // Если файл заканчивается переводом строки, preg_split добавит пустой элемент в конец.
    // Чтобы при записи не появлялась лишняя пустая строка, убираем только хвостовые пустые строки.
    while (count($lines) > 0) {
        $last = $lines[count($lines) - 1];
        if ($last === '' || trim($last) === '') {
            array_pop($lines);
            continue;
        }
        break;
    }

    $found = false;
    $lineIndex = -1;
    $oldLikes = 0;
    $newLikes = 0;
    $matchedName = '';

    for ($i = 0; $i < count($lines); $i++) {
        $line = $lines[$i];
        if ($line === '') continue;

        $parts = explode('|', $line);
        while (count($parts) > 0 && $parts[count($parts)-1] === '') array_pop($parts);
        while (count($parts) < 4) $parts[] = '';

        $nameRaw = trim(str_replace("\r", "", (string)$parts[0]));
        $nameRaw = preg_replace('/^\xEF\xBB\xBF/', '', $nameRaw);

        $exactMatch = ($nameRaw === $trackRaw);
        $normMatch  = (norm_track($nameRaw) === $trackNorm);

        if ($exactMatch || $normMatch) {
            $found = true;
            $lineIndex = $i;
            $matchedName = $nameRaw;

            $likesStr = isset($parts[1]) ? trim($parts[1]) : '0';
            $oldLikes = (ctype_digit($likesStr) ? (int)$likesStr : 0);

            $newLikes = $oldLikes + (int)$deltaInt;
            if ($newLikes < 0) $newLikes = 0;

            $parts[1] = (string)$newLikes;
            $lines[$i] = implode('|', array_slice($parts, 0, 4)) . '|';
            break;
        }
    }

    if (!$found) {
        flock($fp, LOCK_UN);
        fclose($fp);
        return array('ok' => false, 'skip' => true, 'reason' => 'track_not_found', 'path' => $dbPath);
    }

    // Всегда завершаем файл ровно одним переводом строки.
    $newContent = implode("\n", $lines) . "\n";
    ftruncate($fp, 0);
    rewind($fp);
    $w = fwrite($fp, $newContent);
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);

    if ($w === false) return array('ok' => false, 'skip' => false, 'reason' => 'cannot_write', 'path' => $dbPath);

    return array(
        'ok' => true,
        'path' => $dbPath,
        'track' => $matchedName,
        'line' => (int)$lineIndex,
        'old_likes' => (int)$oldLikes,
        'new_likes' => (int)$newLikes,
        'delta' => (int)$deltaInt
    );
}

$updates = array();
$anyUpdated = false;
$hardError = null;

for ($k = 0; $k < count($dbPaths); $k++) {
    $res = update_db($dbPaths[$k], $trackRaw, $trackNorm, $deltaInt);
    $updates[] = $res;
    if (isset($res['ok']) && $res['ok']) $anyUpdated = true;
    // ошибки доступа/записи считаем критичными
    if (!$res['ok'] && isset($res['skip']) && $res['skip'] === false) {
        $hardError = $res;
        break;
    }
}

if ($hardError !== null) {
    respond_err('db_error', 'Ошибка работы с базой: ' . $hardError['reason'], 500,
        ',"path":"' . jesc($hardError['path']) . '"'
    );
}

if (!$anyUpdated) {
    respond_err('track_not_found', 'Трек не найден ни в одной базе', 404,
        ',"track":"' . jesc($trackRaw) . '","track_norm":"' . jesc($trackNorm) . '"'
    );
}

// Ответ: общий результат + список баз
$extra = ',"track":"' . jesc($trackRaw) . '","delta":' . (int)$deltaInt . ',"db_updates":[';
for ($u = 0; $u < count($updates); $u++) {
    $r = $updates[$u];
    if ($u > 0) $extra .= ',';
    if (isset($r['ok']) && $r['ok']) {
        $extra .= '{"ok":true,"path":"' . jesc($r['path']) . '","line":' . (int)$r['line'] .
                  ',"track":"' . jesc($r['track']) . '","old_likes":' . (int)$r['old_likes'] .
                  ',"new_likes":' . (int)$r['new_likes'] . '}';
    } else {
        $extra .= '{"ok":false,"path":"' . jesc($r['path']) . '","reason":"' . jesc($r['reason']) . '"}';
    }
}
$extra .= ']';

respond_ok($extra, 200);
