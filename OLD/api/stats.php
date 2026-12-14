<?php
header('Content-Type: application/json; charset=utf-8');

$AN_DIR = dirname(__FILE__) . '/../data/analitics';
$date = isset($_GET['date']) ? $_GET['date'] : gmdate('Y-m-d');

if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', $date)) {
  echo '{"ok":false,"error":"bad_date"}';
  exit;
}

$file = $AN_DIR . '/daily_' . $date . '.stats';

if (!file_exists($file)) {
  echo '{"ok":true,"date":"' . $date . '","rows":[],"summary":{"dau":0}}';
  exit;
}

$lines = file($file);
$rows = array();
$totalTime = 0;
$totalSessions = 0;
$totalOpens = 0;

for ($i=0; $i<count($lines); $i++) {
  $ln = trim($lines[$i]);
  if ($ln === '') continue;

  $p = explode('|', $ln);
  if (count($p) < 7) continue;

  $sessions = (int)$p[3];
  $timeSec  = (int)$p[4];
  $opens    = (int)$p[5];

  $totalSessions += $sessions;
  $totalTime += $timeSec;
  $totalOpens += $opens;

  $rows[] = array(
    'install_id' => $p[1],
    'user_id' => $p[2],
    'sessions' => $sessions,
    'total_time_sec' => $timeSec,
    'opens' => $opens
  );
}

$dau = count($rows);
$avgSession = ($totalSessions > 0) ? ($totalTime / $totalSessions) : 0;

$out = array(
  'ok' => true,
  'date' => $date,
  'summary' => array(
    'dau' => $dau,
    'total_opens' => $totalOpens,
    'total_sessions' => $totalSessions,
    'total_time_sec' => $totalTime,
    'avg_session_sec' => $avgSession
  ),
  'rows' => $rows
);

echo json_encode($out);
