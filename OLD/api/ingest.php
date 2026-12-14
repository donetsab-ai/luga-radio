<?php
header('Content-Type: application/json; charset=utf-8');

// ====== НАСТРОЙКИ ======
$API_KEY = 'QaZwSxEdC1209'; // тот же ключ, что в curl
$AN_DIR = dirname(__FILE__) . '/../data/analitics';

if (!is_dir($AN_DIR)) {
  @mkdir($AN_DIR, 0755, true);
}
if (!is_dir($AN_DIR)) {
  echo '{"ok":false,"error":"analitics_dir_not_found","path":"' . $AN_DIR . '"}';
  exit;
}

$RAW_LOG  = $AN_DIR . '/analitics.txt';
$INSTALLS = $AN_DIR . '/installs.json';

// ====== ПРОВЕРКА КЛЮЧА ======
$apiKey = '';
if (isset($_SERVER['HTTP_X_API_KEY'])) $apiKey = $_SERVER['HTTP_X_API_KEY'];
if ($apiKey === '' && isset($_GET['api_key'])) $apiKey = $_GET['api_key'];

if ($apiKey !== $API_KEY) {
  header('HTTP/1.1 401 Unauthorized');
  echo '{"ok":false,"error":"unauthorized"}';
  exit;
}

// ====== ЧТЕНИЕ JSON ======
$body = file_get_contents('php://input');
$data = json_decode($body, true);

if (!is_array($data)) {
  header('HTTP/1.1 400 Bad Request');
  echo '{"ok":false,"error":"invalid_json"}';
  exit;
}

$install_id = isset($data['install_id']) ? trim($data['install_id']) : '';
$user_id    = isset($data['user_id']) ? trim($data['user_id']) : '';

if ($install_id === '') {
  header('HTTP/1.1 400 Bad Request');
  echo '{"ok":false,"error":"install_id_required"}';
  exit;
}

$app_version = isset($data['app_version']) ? (string)$data['app_version'] : '';
$os          = isset($data['os']) ? (string)$data['os'] : '';
$device      = isset($data['device']) ? (string)$data['device'] : '';
$events      = isset($data['events']) ? $data['events'] : array();

if (!is_array($events) || count($events) === 0) {
  header('HTTP/1.1 400 Bad Request');
  echo '{"ok":false,"error":"events_required"}';
  exit;
}

$now = time();

// ====== ОБНОВЛЯЕМ installs.json ======
$installs = array();
if (file_exists($INSTALLS)) {
  $raw = file_get_contents($INSTALLS);
  $tmp = json_decode($raw, true);
  if (is_array($tmp)) $installs = $tmp;
}

if (!isset($installs[$install_id])) {
  $installs[$install_id] = array(
    'first_seen' => $now,
    'last_seen' => $now,
    'user_id' => $user_id,
    'app_version' => $app_version,
    'os' => $os,
    'device' => $device
  );
} else {
  $installs[$install_id]['last_seen'] = $now;
  if ($user_id !== '') $installs[$install_id]['user_id'] = $user_id;
  if ($app_version !== '') $installs[$install_id]['app_version'] = $app_version;
  if ($os !== '') $installs[$install_id]['os'] = $os;
  if ($device !== '') $installs[$install_id]['device'] = $device;
}

file_put_contents($INSTALLS, json_encode($installs));

// ====== ОТКРЫВАЕМ ЛОГ НА ДОПИСЫВАНИЕ ======
$fh = fopen($RAW_LOG, 'a');
if (!$fh) {
  header('HTTP/1.1 500 Internal Server Error');
  echo '{"ok":false,"error":"cannot_open_log"}';
  exit;
}
flock($fh, LOCK_EX);

// Сюда соберём, что надо агрегировать
$agg = array(); // each: array(date,type,duration,ts)

for ($i=0; $i<count($events); $i++) {
  $e = $events[$i];
  if (!is_array($e)) continue;

  $name = isset($e['name']) ? (string)$e['name'] : '';
  $ts = isset($e['ts']) ? (int)$e['ts'] : 0;
  if ($ts <= 0) $ts = $now;

  $session_id = isset($e['session_id']) ? (string)$e['session_id'] : '-';
  $extra = isset($e['extra']) ? $e['extra'] : array();

  $date = gmdate('Y-m-d', $ts);

  if ($name === 'app_open') {
    $agg[] = array('date'=>$date, 'type'=>'open', 'duration'=>0, 'ts'=>$ts);
  }

  if ($name === 'session_end') {
    $duration = 0;
    if (isset($e['duration'])) $duration = (int)$e['duration'];
    if ($duration <= 0 && is_array($extra) && isset($extra['duration'])) $duration = (int)$extra['duration'];
    if ($duration < 0) $duration = 0;

    if (is_array($extra)) $extra['duration'] = $duration;

    $agg[] = array('date'=>$date, 'type'=>'session', 'duration'=>$duration, 'ts'=>$ts);
  }

  $line = $ts . '|'
        . $name . '|'
        . $install_id . '|'
        . $user_id . '|'
        . $session_id . '|'
        . $app_version . '|'
        . $os . '|'
        . $device . '|'
        . json_encode($extra);

  fwrite($fh, $line . "\n");
}

flock($fh, LOCK_UN);
fclose($fh);

// ====== ОБНОВЛЯЕМ daily_YYYY-MM-DD.stats ======
for ($i=0; $i<count($agg); $i++) {
  $u = $agg[$i];
  $dailyFile = $AN_DIR . '/daily_' . $u['date'] . '.stats';
  updateDaily($dailyFile, $u['date'], $install_id, $user_id, $u['type'], (int)$u['duration'], (int)$u['ts']);
}

echo '{"ok":true}';
exit;

// ---- функции ----
function updateDaily($file, $date, $install_id, $user_id, $type, $duration, $ts) {
  // date|install_id|user_id|sessions|total_time_sec|opens|last_ts
  $rows = array();

  if (file_exists($file)) {
    $lines = file($file);
    for ($i=0; $i<count($lines); $i++) {
      $ln = trim($lines[$i]);
      if ($ln === '') continue;
      $p = explode('|', $ln);
      if (count($p) < 7) continue;
      $rows[$p[1]] = $p;
    }
  }

  if (!isset($rows[$install_id])) {
    $rows[$install_id] = array($date, $install_id, $user_id, '0', '0', '0', (string)$ts);
  } else {
    if ($user_id !== '' && $rows[$install_id][2] === '') $rows[$install_id][2] = $user_id;
  }

  if ($type === 'open') {
    $rows[$install_id][5] = (string)((int)$rows[$install_id][5] + 1);
  } else if ($type === 'session') {
    $rows[$install_id][3] = (string)((int)$rows[$install_id][3] + 1);
    $rows[$install_id][4] = (string)((int)$rows[$install_id][4] + $duration);
  }

  $last = (int)$rows[$install_id][6];
  if ($ts > $last) $rows[$install_id][6] = (string)$ts;

  // атомарно: пишем tmp и переименовываем
  $tmp = $file . '.tmp';
  $out = '';
  foreach ($rows as $r) {
    $out .= implode('|', $r) . "\n";
  }
  file_put_contents($tmp, $out);
  @rename($tmp, $file);
}
