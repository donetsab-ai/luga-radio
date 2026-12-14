<?php
// Read-only status page for the sampler (included by listeners_sampler.php when opened in a browser).
// Written for old PHP versions: no short tags, closures, __DIR__ or array dereferencing of call results.
if (!defined('PHP_VERSION_ID')) {
    exit;
}
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');

$statusRoot = dirname(__FILE__);
$tzName = getenv('LRADIO_TIMEZONE');
if (!$tzName) {
    $tzName = date_default_timezone_get();
}
$tz = new DateTimeZone($tzName);

function st_h($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function st_time($ts, $tz)
{
    if (!$ts) {
        return '—';
    }
    $date = new DateTime('@' . (int)$ts);
    $date->setTimezone($tz);
    return $date->format('d.m.Y H:i:s');
}

function st_ago($ts)
{
    if (!$ts) {
        return '';
    }
    $diff = max(0, time() - (int)$ts);
    if ($diff < 60) {
        return $diff . ' s ago';
    }
    if ($diff < 3600) {
        return floor($diff / 60) . ' min ago';
    }
    return floor($diff / 3600) . ' h ago';
}

function st_when($ts, $tz)
{
    return $ts ? st_h(st_time($ts, $tz)) . ' (' . st_h(st_ago($ts)) . ')' : '—';
}

function st_lines($path)
{
    $lines = is_readable($path) ? file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : false;
    return is_array($lines) ? $lines : array();
}

function st_m3u_tracks($path)
{
    $tracks = array();
    foreach (st_lines($path) as $line) {
        if (strpos($line, '#EXTINF:') === 0) {
            $name = trim(substr($line, strpos($line, ',') + 1));
            if (!preg_match('/^(sttop3_\d|intop3)\.mp3$/i', $name)) {
                $tracks[] = $name;
            }
        }
    }
    return $tracks;
}

function st_list($tag, $items)
{
    if (!$items) {
        return '<div class="muted">No data</div>';
    }
    $html = '<' . $tag . '>';
    foreach ($items as $item) {
        $html .= '<li>' . st_h($item) . '</li>';
    }
    return $html . '</' . $tag . '>';
}

// Samples: ts|total|192|128
$samples = array();
$rangeHours = isset($_GET['hours']) ? (int)$_GET['hours'] : 6;
if (!in_array($rangeHours, array(24, 12, 6, 2, 1), true)) {
    $rangeHours = 6;
}
$since = time() - $rangeHours * 3600;
foreach (st_lines($statusRoot . '/data/listeners_15s.txt') as $line) {
    $f = explode('|', $line);
    if (count($f) >= 4 && (int)$f[0] >= $since) {
        $samples[] = array((int)$f[0], (int)$f[1], (int)$f[2], (int)$f[3]);
    }
}
$last = $samples ? $samples[count($samples) - 1] : null;
$peak = 0;
$sum = 0;
foreach ($samples as $s) {
    $peak = max($peak, $s[1]);
    $sum += $s[1];
}
$avg = $samples ? round($sum / count($samples), 1) : 0;

// Keep every 15-second sample; the plotted time span grows as samples arrive.
$points = $samples;
$width = 900;
$height = 260;
$plotLeft = 42;
$plotTop = 8;
$plotBottom = 238;
$tickStep = max(1, (int)ceil($peak / 10));
$max = max(1, (int)(ceil($peak / $tickStep) * $tickStep));
$plotWidth = $width - $plotLeft;
$plotHeight = $plotBottom - $plotTop;
$paths = array(1 => '', 2 => '', 3 => '');
$coordinates = array(1 => array(), 2 => array(), 3 => array());
if (count($points) > 1) {
    $t0 = $points[0][0];
    $span = max(1, $points[count($points) - 1][0] - $t0);
    foreach ($points as $p) {
        $x = round($plotLeft + ($p[0] - $t0) / $span * $plotWidth, 1);
        foreach (array(1, 2, 3) as $k) {
            $y = round($plotBottom - ($p[$k] / $max) * $plotHeight, 1);
            $coordinates[$k][] = array($x, $y);
        }
    }
    foreach (array(1, 2, 3) as $k) {
        $series = $coordinates[$k];
        $paths[$k] = 'M' . $series[0][0] . ' ' . $series[0][1] . ' ';
        for ($i = 0; $i < count($series) - 1; $i++) {
            $current = $series[$i];
            $next = $series[$i + 1];
            $previous = $series[$i > 0 ? $i - 1 : $i];
            $following = $series[$i + 2 < count($series) ? $i + 2 : $i + 1];
            $x1 = $current[0] + ($next[0] - $previous[0]) / 6;
            $y1 = $current[1] + ($next[1] - $previous[1]) / 6;
            $x2 = $next[0] - ($following[0] - $current[0]) / 6;
            $y2 = $next[1] - ($following[1] - $current[1]) / 6;
            $minY = min($current[1], $next[1]);
            $maxY = max($current[1], $next[1]);
            $y1 = max($minY, min($maxY, $y1));
            $y2 = max($minY, min($maxY, $y2));
            $paths[$k] .= 'C' . round($x1, 1) . ' ' . round($y1, 1) . ' ' . round($x2, 1) . ' ' . round($y2, 1) . ' ' . $next[0] . ' ' . $next[1] . ' ';
        }
    }
}

$current = null;
$currentTrackLines = st_lines($statusRoot . '/data/current_track.txt');
if ($currentTrackLines) {
    $fields = explode('|', end($currentTrackLines));
    if (count($fields) >= 4) {
        $current = array($fields[0], (int)$fields[1], (int)$fields[2], (int)$fields[3]);
    }
}

$playlistDir = $statusRoot . '/m3u';
if (!is_dir($playlistDir)) {
    $playlistDir = $statusRoot . '/OLD/m3u';
}
$documentRoot = isset($_SERVER['DOCUMENT_ROOT']) ? rtrim($_SERVER['DOCUMENT_ROOT'], '/\\') : '';
if (!is_dir($playlistDir) && $documentRoot !== '' && $documentRoot !== $statusRoot) {
    $playlistDir = $documentRoot . '/m3u';
}
$newTrackFile = $playlistDir . '/new_track.m3u';
$topFile = $playlistDir . '/5from40.m3u';
$stampFile = $statusRoot . '/data/hourly_playlists.stamp';
$hourlyStatusFile = $statusRoot . '/data/hourly_playlists.status';
$hourly = is_file($stampFile) ? (int)file_get_contents($stampFile) : 0;
$hourlyStatusLines = st_lines($hourlyStatusFile);
$hourlyStatusFields = $hourlyStatusLines ? explode('|', end($hourlyStatusLines)) : array();
$hourlyStatus = isset($hourlyStatusFields[1]) ? $hourlyStatusFields[1] : '';
$newTrackTime = is_file($newTrackFile) ? filemtime($newTrackFile) : 0;
$topTime = is_file($topFile) ? filemtime($topFile) : 0;
$top40Count = count(st_lines($statusRoot . '/data/top40.txt'));
$fresh = $last && time() - $last[0] < 120;
$lastTs = $last ? $last[0] : 0;
$partial = isset($_GET['partial']);
if (!$partial) {
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>LUGA RADIO · Listeners status</title>
<link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
<link rel="icon" href="assets/img/favicon-32.png" type="image/png" sizes="32x32">
<link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png" sizes="180x180">
<style>
body{margin:0;min-height:100vh;color:#fff;font:14px/1.45 system-ui,Segoe UI,Arial,sans-serif;padding:16px;background:radial-gradient(ellipse at 16% 12%,rgba(249,117,25,.24),transparent 32%),radial-gradient(ellipse at 84% 20%,rgba(188,0,0,.28),transparent 38%),linear-gradient(145deg,#a51a1a 0%,#841616 38%,#5b1010 72%,#3b0b0b 100%);background-attachment:fixed}
.wrap{max-width:1040px;margin:0 auto}
h1{font-size:20px;margin:0 0 4px}
h2{font-size:15px;margin:18px 0 8px;color:#f97519}
.muted{color:rgba(255,255,255,.68);font-size:12px}
.cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:8px;margin:12px 0}
.card{background:#1e1e1e;border:1px solid rgba(255,255,255,.1);border-radius:10px;padding:8px 12px}
.card b{display:block;font-size:20px}
.card span{color:rgba(255,255,255,.68);font-size:12px}
.box{background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.1);border-radius:10px;padding:10px 12px;margin-bottom:10px}
.box ol,.box ul{margin:6px 0 0 18px;padding:0}
.listeners-detail-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:16px}
.listeners-detail-stream h3{margin:0 0 8px;font-size:14px}
.listeners-detail-scroll{max-height:320px;overflow:auto}
.listeners-detail th{position:sticky;top:0;background:#3b3030}
.listeners-detail td:nth-child(2){max-width:180px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.listeners-detail td:last-child{white-space:nowrap}
svg{width:100%;height:auto;background:#1e1e1e;border:1px solid rgba(255,255,255,.1);border-radius:10px}
table{width:100%;border-collapse:collapse}
td,th{text-align:left;padding:4px 6px;border-bottom:1px solid rgba(255,255,255,.1);font-size:13px}
.ok{color:#7ee08f}.bad{color:#ffd0a0}
.legend i{display:inline-block;width:10px;height:10px;border-radius:2px;margin:0 4px 0 12px}
.range-tabs{display:flex;gap:4px;margin:8px 0}
.range-tabs a{padding:5px 10px;color:#fff;text-decoration:none;border:1px solid rgba(255,255,255,.2);border-radius:4px}
.range-tabs a.active{background:#f97519;border-color:#f97519;color:#1e1e1e}
</style>
</head>
<body>
<div class="wrap">
<h1>Listeners status</h1>
<div id="live">
<?php
}
if (defined('SAMPLER_ERROR')) {
    echo '<div class="box bad">' . st_h(SAMPLER_ERROR) . '</div>';
}
echo '<div class="muted">Sampler: <span class="' . ($fresh ? 'ok' : 'bad') . '">' . ($fresh ? 'running' : 'no recent data') . '</span> · last sample ' . st_when($lastTs, $tz) . ' · browser refresh is a fallback; configure server cron for reliable background sampling</div>';

echo '<div class="cards">';
echo '<div class="card"><b>' . ($last ? $last[1] : '—') . '</b><span>Now · total</span></div>';
echo '<div class="card"><b>' . ($last ? $last[2] : '—') . '</b><span>Channel 192</span></div>';
echo '<div class="card"><b>' . ($last ? $last[3] : '—') . '</b><span>Channel 128</span></div>';
echo '<div class="card"><b>' . $peak . '</b><span>Peak · ' . $rangeHours . ' h</span></div>';
echo '<div class="card"><b>' . $avg . '</b><span>Average · ' . $rangeHours . ' h</span></div>';
echo '<div class="card"><b>' . count($samples) . '</b><span>Samples · ' . $rangeHours . ' h</span></div>';
echo '</div>';

echo '<h2>Listeners · last ' . $rangeHours . ' hours</h2>';
echo '<nav class="range-tabs" aria-label="Chart time range">';
foreach (array(24, 12, 6, 2, 1) as $hours) {
    echo '<a href="?hours=' . $hours . '"' . ($hours === $rangeHours ? ' class="active" aria-current="page"' : '') . '>' . $hours . ' h</a>';
}
echo '</nav>';
if ($paths[1] !== '') {
    echo '<svg viewBox="0 0 ' . $width . ' ' . $height . '" preserveAspectRatio="none">';
    for ($tick = 0; $tick <= $max; $tick += $tickStep) {
        $y = round($plotBottom - ($tick / $max) * $plotHeight, 1);
        echo '<line x1="' . $plotLeft . '" y1="' . $y . '" x2="' . $width . '" y2="' . $y . '" stroke="rgba(255,255,255,.16)" stroke-width="1"/>';
        echo '<text x="34" y="' . ($y + 4) . '" fill="rgba(255,255,255,.7)" font-size="12" text-anchor="end">' . $tick . '</text>';
    }
    echo '<path d="' . $paths[1] . '" fill="none" stroke="#f97519" stroke-width="2"/>';
    echo '<path d="' . $paths[2] . '" fill="none" stroke="#ffffff" stroke-width="1.2"/>';
    echo '<path d="' . $paths[3] . '" fill="none" stroke="#ff6b6b" stroke-width="1.2"/>';
    echo '</svg>';
    echo '<div class="muted legend"><i style="background:#f97519"></i>Total<i style="background:#fff"></i>192<i style="background:#ff6b6b"></i>128 · scale 0–' . $max . ' · step ' . $tickStep . '</div>';
} else {
    echo '<div class="box muted">Not enough samples yet. Keep this page open for a minute, or check that <code>data/</code> is writable.</div>';
}

echo '<div id="listener-ips-slot"></div>';
echo '<h2>Now playing</h2>';
echo '<div class="box">';
if ($current) {
    echo '<b>' . st_h($current[0]) . '</b> <span class="muted">· peak ' . $current[1] . ' listeners · since ' . st_when($current[2], $tz) . '</span>';
} else {
    echo '—';
}
echo '</div>';
echo '<div class="box"><b>New track</b> <span class="muted">· last update: ' . st_when($newTrackTime, $tz) . '</span>' . st_list('ul', st_m3u_tracks($newTrackFile)) . '</div>';
echo '<div class="box"><b>3 from Top 40</b> <span class="muted">· last selection: ' . st_when($topTime, $tz) . ' · Top 40 rows: ' . $top40Count . '</span>' . st_list('ol', st_m3u_tracks($topFile)) . '</div>';
$hourlyStatusLabels = array(
    'catalog_unavailable' => 'track catalog unavailable',
    'catalog_has_fewer_than_3_tracks' => 'fewer than 3 catalog tracks',
    'playlist_directory_unavailable' => 'playlist folder is not writable',
    'write_failed' => 'failed to write playlist data'
);
echo '<div class="muted">Hourly job last run: ' . st_when($hourly, $tz);
if (isset($hourlyStatusLabels[$hourlyStatus])) {
    echo ' · status: ' . st_h($hourlyStatusLabels[$hourlyStatus]);
}
echo '</div>';

if (!$partial) {
?>
</div>
<section class="box listeners-detail" id="listener-ips" aria-live="polite">
<h2>Connected listeners</h2>
<div class="muted" data-listener-ips-status>Loading listener details…</div>
<div data-listener-ips-content></div>
</section>
</div>
<script>
(function () {
    var box = document.getElementById('live');
    var listenerSection = document.getElementById('listener-ips');
    var busy = false;
    function refresh() {
        if (busy) {
            return;
        }
        busy = true;
        var xhr = new XMLHttpRequest();
        var params = new URLSearchParams(location.search);
        params.set('partial', '1');
        params.set('_', new Date().getTime());
        xhr.open('GET', location.pathname + '?' + params.toString(), true);
        xhr.onreadystatechange = function () {
            if (xhr.readyState !== 4) {
                return;
            }
            busy = false;
            if (xhr.status === 200 && xhr.responseText) {
                box.innerHTML = xhr.responseText;
                var slot = box.querySelector('#listener-ips-slot');
                if (slot && listenerSection) {
                    slot.appendChild(listenerSection);
                }
            }
        };
        xhr.send(null);
    }
    setInterval(refresh, 15000);
    document.addEventListener('visibilitychange', refresh);
})();
(function () {
    var section = document.getElementById('listener-ips');
    var busy = false;
    var apiUrl = 'admin_stats.php?days=7&live=1';
    var slot = document.getElementById('listener-ips-slot');
    if (slot) {
        slot.appendChild(section);
    }

    function formatOnlineTime(seconds) {
        seconds = parseInt(seconds, 10) || 0;
        var pad = function (value) { return (value < 10 ? '0' : '') + value; };
        return Math.floor(seconds / 3600) + ':' +
            pad(Math.floor((seconds % 3600) / 60)) + ':' + pad(seconds % 60);
    }

    function setStatus(message) {
        var status = section.querySelector('[data-listener-ips-status]');
        var content = section.querySelector('[data-listener-ips-content]');
        if (status) {
            status.textContent = message;
        }
        if (content) {
            while (content.firstChild) {
                content.removeChild(content.firstChild);
            }
        }
    }

    function renderListeners(detail) {
        var status = section.querySelector('[data-listener-ips-status]');
        var content = section.querySelector('[data-listener-ips-content]');
        var grid = document.createElement('div');
        var streams = ['192', '128'];
        var i;
        if (status) {
            status.textContent = '';
        }
        while (content.firstChild) {
            content.removeChild(content.firstChild);
        }
        grid.className = 'listeners-detail-grid';
        for (i = 0; i < streams.length; i++) {
            var bitrate = streams[i];
            var entries = detail && detail[bitrate];
            var column = document.createElement('div');
            var heading = document.createElement('h3');
            heading.textContent = bitrate + ' kbps' +
                (entries instanceof Array ? ' · ' + entries.length : '');
            column.className = 'listeners-detail-stream';
            column.appendChild(heading);
            if (!(entries instanceof Array)) {
                var unavailable = document.createElement('p');
                unavailable.className = 'muted';
                unavailable.textContent = 'Stream data unavailable.';
                column.appendChild(unavailable);
            } else if (!entries.length) {
                var empty = document.createElement('p');
                empty.className = 'muted';
                empty.textContent = 'No listeners connected.';
                column.appendChild(empty);
            } else {
                var scroll = document.createElement('div');
                var table = document.createElement('table');
                var head = document.createElement('thead');
                var headerRow = document.createElement('tr');
                var body = document.createElement('tbody');
                var labels = ['IP', 'Player', 'Online'];
                var h;
                var e;
                scroll.className = 'listeners-detail-scroll';
                for (h = 0; h < labels.length; h++) {
                    var cell = document.createElement('th');
                    cell.textContent = labels[h];
                    headerRow.appendChild(cell);
                }
                head.appendChild(headerRow);
                for (e = 0; e < entries.length; e++) {
                    var row = document.createElement('tr');
                    var ipCell = document.createElement('td');
                    var ip = document.createElement('code');
                    var playerCell = document.createElement('td');
                    var onlineCell = document.createElement('td');
                    ip.textContent = entries[e].ip || '';
                    playerCell.textContent = entries[e].agent || '—';
                    playerCell.title = entries[e].agent || '';
                    onlineCell.textContent = formatOnlineTime(entries[e].seconds);
                    ipCell.appendChild(ip);
                    row.appendChild(ipCell);
                    row.appendChild(playerCell);
                    row.appendChild(onlineCell);
                    body.appendChild(row);
                }
                table.appendChild(head);
                table.appendChild(body);
                scroll.appendChild(table);
                column.appendChild(scroll);
            }
            grid.appendChild(column);
        }
        content.appendChild(grid);
        var updated = document.createElement('p');
        updated.className = 'muted';
        updated.textContent = 'Updated ' + new Date().toLocaleTimeString() + ' · refreshes every 15 seconds';
        content.appendChild(updated);
    }

    function refreshListeners() {
        var token;
        var xhr;
        if (busy) {
            return;
        }
        try {
            token = window.localStorage.getItem('lradio_token') || '';
        } catch (error) {
            setStatus('Sign in as an Admin to view listener IP addresses.');
            return;
        }
        if (!token) {
            setStatus('Sign in as an Admin to view listener IP addresses.');
            return;
        }
        busy = true;
        xhr = new XMLHttpRequest();
        xhr.open('GET', apiUrl + '&_=' + new Date().getTime(), true);
        xhr.setRequestHeader('Authorization', 'Bearer ' + token);
        xhr.onreadystatechange = function () {
            var data;
            if (xhr.readyState !== 4) {
                return;
            }
            busy = false;
            try {
                data = JSON.parse(xhr.responseText);
            } catch (error) {
                setStatus('Listener details are temporarily unavailable.');
                return;
            }
            if (xhr.status === 200 && data && data.ok) {
                renderListeners(data.listeners_detail);
            } else if (xhr.status === 401 || xhr.status === 403) {
                setStatus('Sign in with an Admin account to view listener IP addresses.');
            } else {
                setStatus('Listener details are temporarily unavailable.');
            }
        };
        xhr.onerror = function () {
            busy = false;
            setStatus('Listener details are temporarily unavailable.');
        };
        xhr.send(null);
    }

    refreshListeners();
    window.setInterval(refreshListeners, 15000);
    document.addEventListener('visibilitychange', refreshListeners);
})();
</script>
</body>
</html>
<?php
}
