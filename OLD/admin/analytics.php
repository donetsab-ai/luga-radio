<?php
header('Content-Type: text/html; charset=utf-8');

// ========= НАСТРОЙКИ =========
define('ADMIN_KEY', 'QaZwSxEdC1209'); // <-- поставь свой ключ
$reqKey = isset($_GET['key']) ? $_GET['key'] : '';
if ($reqKey !== ADMIN_KEY) {
  header('HTTP/1.1 403 Forbidden');
  echo "Forbidden";
  exit;
}

$AN_DIR = dirname(__FILE__) . '/../data/analitics';
$INSTALLS_FILE = $AN_DIR . '/installs.json';

// Период (по умолчанию 14 дней)
$days = isset($_GET['days']) ? (int)$_GET['days'] : 14;
if ($days < 1) $days = 1;
if ($days > 120) $days = 120;

$tz = 'UTC'; // статистика у нас в UTC
date_default_timezone_set($tz);

$end = gmdate('Y-m-d');
$startTs = time() - ($days - 1) * 86400;

// ========= загрузка installs.json =========
$installs = array();
if (file_exists($INSTALLS_FILE)) {
  $tmp = json_decode(@file_get_contents($INSTALLS_FILE), true);
  if (is_array($tmp)) $installs = $tmp;
}

// ========= чтение daily файлов =========
$labels = array();
$dau = array();
$opens = array();
$sessions = array();
$totalTime = array();
$avgSession = array();

$periodTotals = array(
  'dau_sum' => 0,
  'opens' => 0,
  'sessions' => 0,
  'time' => 0
);

$aggByInstall = array(); // install_id => metrics over period

for ($i = 0; $i < $days; $i++) {
  $dayTs = $startTs + $i * 86400;
  $date = gmdate('Y-m-d', $dayTs);
  $labels[] = $date;

  $file = $AN_DIR . '/daily_' . $date . '.stats';

  $dayDAU = 0;
  $dayOpens = 0;
  $daySessions = 0;
  $dayTime = 0;

  if (file_exists($file)) {
    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    for ($j = 0; $j < count($lines); $j++) {
      $p = explode('|', $lines[$j]);
      if (count($p) < 7) continue;

      $install_id = $p[1];
      $user_id = $p[2];
      $s = (int)$p[3];
      $t = (int)$p[4];
      $o = (int)$p[5];

      $dayDAU += 1;
      $dayOpens += $o;
      $daySessions += $s;
      $dayTime += $t;

      if (!isset($aggByInstall[$install_id])) {
        $aggByInstall[$install_id] = array(
          'install_id' => $install_id,
          'user_id' => $user_id,
          'opens' => 0,
          'sessions' => 0,
          'time' => 0,
          'last_ts' => 0
        );
      } else {
        if ($aggByInstall[$install_id]['user_id'] === '' && $user_id !== '') {
          $aggByInstall[$install_id]['user_id'] = $user_id;
        }
      }

      $aggByInstall[$install_id]['opens'] += $o;
      $aggByInstall[$install_id]['sessions'] += $s;
      $aggByInstall[$install_id]['time'] += $t;

      $last_ts = (int)$p[6];
      if ($last_ts > $aggByInstall[$install_id]['last_ts']) $aggByInstall[$install_id]['last_ts'] = $last_ts;
    }
  }

  $labels[$i] = $date;
  $dau[] = $dayDAU;
  $opens[] = $dayOpens;
  $sessions[] = $daySessions;
  $totalTime[] = $dayTime;
  $avgSession[] = ($daySessions > 0) ? round($dayTime / $daySessions, 2) : 0;

  $periodTotals['dau_sum'] += $dayDAU;
  $periodTotals['opens'] += $dayOpens;
  $periodTotals['sessions'] += $daySessions;
  $periodTotals['time'] += $dayTime;
}

$uniqueInstalls = count($aggByInstall);
$periodAvgSession = ($periodTotals['sessions'] > 0) ? round($periodTotals['time'] / $periodTotals['sessions'], 2) : 0;
$periodAvgDailyDAU = ($days > 0) ? round(array_sum($dau) / $days, 2) : 0;

// ========= топы =========
$top = array_values($aggByInstall);
usort($top, function($a, $b) {
  // сортируем по времени, потом по opens
  if ($a['time'] == $b['time']) return $b['opens'] - $a['opens'];
  return $b['time'] - $a['time'];
});
$top = array_slice($top, 0, 50);

// helper для “читаемого” времени
function fmt_time($sec) {
  $sec = (int)$sec;
  $h = floor($sec / 3600);
  $m = floor(($sec % 3600) / 60);
  $s = $sec % 60;
  if ($h > 0) return $h . "h " . $m . "m";
  if ($m > 0) return $m . "m " . $s . "s";
  return $s . "s";
}
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1"/>
  <title>LRadio Analytics</title>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
  <style>
    body { font-family: Arial, sans-serif; background:#0b1020; color:#e9eefc; margin:0; }
    a { color:#9bd0ff; }
    .wrap { max-width: 1200px; margin: 0 auto; padding: 20px; }
    .topbar { display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; }
    .cards { display:grid; grid-template-columns: repeat(4, minmax(160px, 1fr)); gap:12px; margin-top:14px; }
    .card { background:#121a33; border:1px solid rgba(255,255,255,0.08); border-radius:14px; padding:14px; }
    .card .k { font-size:12px; opacity:.8; }
    .card .v { font-size:22px; font-weight:bold; margin-top:6px; }
    .grid { display:grid; grid-template-columns: 1fr; gap:12px; margin-top:14px; }
    @media (min-width: 960px) { .grid { grid-template-columns: 1fr 1fr; } }
    .panel { background:#121a33; border:1px solid rgba(255,255,255,0.08); border-radius:14px; padding:14px; }
    table { width:100%; border-collapse:collapse; margin-top:10px; }
    th, td { padding:10px; border-bottom:1px solid rgba(255,255,255,0.08); text-align:left; font-size:13px; }
    th { opacity:.85; }
    .muted { opacity:.75; }
    .pill { display:inline-block; padding:2px 8px; border-radius:999px; background:rgba(155,208,255,0.12); border:1px solid rgba(155,208,255,0.25); font-size:12px; }
    .controls { display:flex; gap:10px; align-items:center; flex-wrap:wrap; }
    select, input { background:#0f1730; color:#e9eefc; border:1px solid rgba(255,255,255,0.15); border-radius:10px; padding:8px 10px; }
    button { background:#2b6cff; color:white; border:none; border-radius:10px; padding:9px 12px; cursor:pointer; }
    button:hover { opacity:.95; }
  </style>
</head>
<body>
<div class="wrap">
  <div class="topbar">
    <div>
      <div style="font-size:20px;font-weight:bold;">LRadio Analytics</div>
      <div class="muted">Период: последние <span class="pill"><?php echo (int)$days; ?> дней</span> (UTC)</div>
    </div>
    <form class="controls" method="GET">
      <input type="hidden" name="key" value="<?php echo htmlspecialchars($reqKey, ENT_QUOTES, 'UTF-8'); ?>"/>
      <label class="muted">Days:</label>
      <select name="days">
        <?php
          $opts = array(7,14,30,60,90,120);
          for ($i=0; $i<count($opts); $i++) {
            $v = $opts[$i];
            $sel = ($v == $days) ? 'selected' : '';
            echo "<option value=\"$v\" $sel>$v</option>";
          }
        ?>
      </select>
      <button type="submit">Обновить</button>
    </form>
  </div>

  <div class="cards">
    <div class="card"><div class="k">Unique installs (period)</div><div class="v"><?php echo $uniqueInstalls; ?></div></div>
    <div class="card"><div class="k">Avg DAU</div><div class="v"><?php echo $periodAvgDailyDAU; ?></div></div>
    <div class="card"><div class="k">Total time</div><div class="v"><?php echo fmt_time($periodTotals['time']); ?></div></div>
    <div class="card"><div class="k">Avg session</div><div class="v"><?php echo fmt_time($periodAvgSession); ?></div></div>
  </div>

  <div class="grid">
    <div class="panel">
      <div style="font-weight:bold;margin-bottom:8px;">DAU (активные установки)</div>
      <canvas id="chartDAU" height="120"></canvas>
    </div>
    <div class="panel">
      <div style="font-weight:bold;margin-bottom:8px;">Время использования (сек)</div>
      <canvas id="chartTime" height="120"></canvas>
    </div>
    <div class="panel">
      <div style="font-weight:bold;margin-bottom:8px;">Открытия (opens)</div>
      <canvas id="chartOpens" height="120"></canvas>
    </div>
    <div class="panel">
      <div style="font-weight:bold;margin-bottom:8px;">Сессии (sessions)</div>
      <canvas id="chartSessions" height="120"></canvas>
    </div>
  </div>

  <div class="panel" style="margin-top:14px;">
    <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap;">
      <div style="font-weight:bold;">Top installs/users за период (по времени)</div>
      <div class="muted">Показывает до 50</div>
    </div>
    <table>
      <thead>
        <tr>
          <th>#</th>
          <th>install_id</th>
          <th>user_id</th>
          <th>opens</th>
          <th>sessions</th>
          <th>time</th>
          <th>last_seen</th>
        </tr>
      </thead>
      <tbody>
        <?php
        for ($i=0; $i<count($top); $i++) {
          $r = $top[$i];
          $install_id = $r['install_id'];
          $user_id = $r['user_id'];
          $o = (int)$r['opens'];
          $s = (int)$r['sessions'];
          $t = (int)$r['time'];

          $lastSeen = '';
          if (isset($installs[$install_id]) && isset($installs[$install_id]['last_seen'])) {
            $lastSeen = gmdate('Y-m-d H:i:s', (int)$installs[$install_id]['last_seen']) . " UTC";
          } else if ((int)$r['last_ts'] > 0) {
            $lastSeen = gmdate('Y-m-d H:i:s', (int)$r['last_ts']) . " UTC";
          }

          echo "<tr>";
          echo "<td>".($i+1)."</td>";
          echo "<td style=\"font-family:monospace; font-size:12px;\">".htmlspecialchars($install_id, ENT_QUOTES, 'UTF-8')."</td>";
          echo "<td>".htmlspecialchars($user_id, ENT_QUOTES, 'UTF-8')."</td>";
          echo "<td>$o</td>";
          echo "<td>$s</td>";
          echo "<td>".htmlspecialchars(fmt_time($t), ENT_QUOTES, 'UTF-8')."</td>";
          echo "<td class=\"muted\">".htmlspecialchars($lastSeen, ENT_QUOTES, 'UTF-8')."</td>";
          echo "</tr>";
        }
        if (count($top) === 0) {
          echo "<tr><td colspan=\"7\" class=\"muted\">Нет данных за период</td></tr>";
        }
        ?>
      </tbody>
    </table>
  </div>

</div>

<script>
  const labels = <?php echo json_encode($labels); ?>;
  const dau = <?php echo json_encode($dau); ?>;
  const opens = <?php echo json_encode($opens); ?>;
  const sessions = <?php echo json_encode($sessions); ?>;
  const totalTime = <?php echo json_encode($totalTime); ?>;
  const avgSession = <?php echo json_encode($avgSession); ?>;

  function makeLine(id, label, data) {
    const ctx = document.getElementById(id);
    return new Chart(ctx, {
      type: 'line',
      data: { labels, datasets: [{ label, data, tension: 0.35, pointRadius: 2 }] },
      options: {
        responsive: true,
        plugins: {
          legend: { labels: { color: "#e9eefc" } },
          tooltip: { mode: 'index', intersect: false }
        },
        scales: {
          x: { ticks: { color: "rgba(233,238,252,0.75)" }, grid: { color: "rgba(255,255,255,0.06)" } },
          y: { ticks: { color: "rgba(233,238,252,0.75)" }, grid: { color: "rgba(255,255,255,0.06)" } }
        }
      }
    });
  }

  makeLine("chartDAU", "DAU", dau);
  makeLine("chartTime", "Total time (sec)", totalTime);
  makeLine("chartOpens", "Opens", opens);
  makeLine("chartSessions", "Sessions", sessions);
</script>
</body>
</html>
