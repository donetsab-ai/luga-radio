<?php
$HOST_FALLBACK = 'lradio.in';

function has_curl() {
  return function_exists('curl_init');
}

function b64url($s) {
  return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
}

function b64url_dec($s) {
  return base64_decode(strtr($s, '-_', '+/'));
}

function is_https() {
  if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') return true;
  if (!empty($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == '443') return true;
  if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] == 'https') return true;
  return false;
}

function current_scheme() {
  return is_https() ? 'https' : 'http';
}

function current_host() {
  global $HOST_FALLBACK;
  return !empty($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : $HOST_FALLBACK;
}

function current_origin() {
  return current_scheme() . '://' . current_host();
}

function current_self() {
  return !empty($_SERVER['PHP_SELF']) ? $_SERVER['PHP_SELF'] : '/ptest.php';
}

$SCHEME = current_scheme();
$M3U_128 = $SCHEME . '://lradio.in/m3u/128.m3u';
$M3U_192 = $SCHEME . '://lradio.in/m3u/192.m3u';

function http_get_text($u, $t) {
  if (has_curl()) {
    $ch = curl_init($u);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_TIMEOUT, $t);
    curl_setopt($ch, CURLOPT_USERAGENT, 'LRadioFetcher/1.0');
    $body = curl_exec($ch);
    curl_close($ch);
    return ($body === false) ? null : $body;
  }

  if (!ini_get('allow_url_fopen')) return null;

  $opts = array(
    'http' => array(
      'timeout' => $t,
      'ignore_errors' => true,
      'header' => "User-Agent: LRadioFetcher/1.0\r\n"
    )
  );

  if (stripos($u, 'https://') === 0) {
    $opts['ssl'] = array(
      'verify_peer' => true,
      'verify_peer_name' => true
    );
  }

  $ctx = stream_context_create($opts);
  $body = @file_get_contents($u, false, $ctx);
  return ($body === false) ? null : $body;
}

function load_m3u_with_fallback($url, $timeout) {
  $txt = http_get_text($url, $timeout);
  if ($txt !== null && trim($txt) !== '') return $txt;

  if (stripos($url, 'https://') === 0) {
    $fallback = 'http://' . substr($url, 8);
    $txt = http_get_text($fallback, $timeout);
    if ($txt !== null && trim($txt) !== '') return $txt;
  }

  return null;
}

function first_url_from_m3u($txt) {
  if (!$txt) return null;

  $lines = preg_split("/\r?\n/", $txt);
  if (!$lines) return null;

  foreach ($lines as $l) {
    $l = trim($l);
    if ($l !== '' && substr($l, 0, 1) !== '#') return $l;
  }

  return null;
}

function build_proxy_url($src) {
  return current_origin() . current_self() . '?proxy=1&u=' . rawurlencode(b64url($src));
}

function resolve_playable($m3u) {
  $txt = load_m3u_with_fallback($m3u, 10);
  if ($txt === null) return null;

  $u = first_url_from_m3u($txt);
  if (!$u) return null;
  if (!preg_match('#^https?://#i', $u)) return null;

  if (is_https() && stripos($u, 'http://') === 0) {
    return build_proxy_url($u);
  }

  return $u;
}

/* ===== PROXY ===== */
if (isset($_GET['proxy']) && $_GET['proxy'] == '1') {
  $enc = isset($_GET['u']) ? $_GET['u'] : '';
  $src = b64url_dec(rawurldecode($enc));

  if (!$src || !preg_match('#^https?://#i', $src)) {
    header('HTTP/1.1 400 Bad Request');
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Bad stream URL';
    exit;
  }

  @set_time_limit(0);
  @ignore_user_abort(true);

  header('Content-Type: audio/mpeg');
  header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
  header('Pragma: no-cache');
  header('X-Accel-Buffering: no');
  header('Access-Control-Allow-Origin: ' . current_origin());

  if (has_curl()) {
    $ch = curl_init($src);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_TIMEOUT, 0);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, false);
    curl_setopt($ch, CURLOPT_USERAGENT, 'LRadioProxy/1.0');
    curl_setopt($ch, CURLOPT_HTTPHEADER, array('Icy-MetaData: 0'));
    curl_exec($ch);
    curl_close($ch);
    exit;
  }

  if (!ini_get('allow_url_fopen')) {
    header('HTTP/1.1 500 Internal Server Error');
    echo 'allow_url_fopen=0 and no cURL';
    exit;
  }

  $ctx = stream_context_create(array(
    'http' => array(
      'method' => 'GET',
      'header' => "Icy-MetaData: 0\r\nUser-Agent: LRadioProxy/1.0\r\n",
      'protocol_version' => 1.1
    )
  ));

  $fp = @fopen($src, 'rb', false, $ctx);
  if (!$fp) {
    header('HTTP/1.1 502 Bad Gateway');
    echo 'Cannot open source';
    exit;
  }

  while (!feof($fp)) {
    $b = fread($fp, 65536);
    if ($b === false) break;
    echo $b;
    flush();
    if (connection_aborted()) break;
  }

  fclose($fp);
  exit;
}

$SRC128 = resolve_playable($M3U_128);
$SRC192 = resolve_playable($M3U_192);
$DEFAULT = $SRC192 ? $SRC192 : $SRC128;
?>
<!doctype html>
<html>
<head>
  <meta charset="utf-8">
  <title>Lugaradio Player</title>
  <style>
    :root{ --barH:68px; --btn:#f8f8f8; --eq:#ff7a18; }

    .player-wrap{
      width:100%;
      background:url('//lradio.in/img/summer.jpg') left top no-repeat;
      background-size:auto;
      padding:10px 0;
      box-sizing:border-box;
    }

    .bar{
      width:100%;
      height:var(--barH);
      background:transparent;
      border:none;
      box-shadow:none;
      display:flex;
      align-items:center;
      gap:12px;
      padding:0 12px;
      box-sizing:border-box;
    }

    .btn{
      width:44px;
      height:44px;
      border-radius:50%;
      display:grid;
      place-items:center;
      background:var(--btn);
      color:#333;
      border:0;
      cursor:pointer;
      box-shadow:0 1px 2px rgba(0,0,0,.25), inset 0 0 0 1px #ddd;
      font-size:19px;
      font-family:inherit;
    }

    .btn:active{transform:scale(.98)}

    .pill{
      flex:1;
      height:44px;
      border-radius:22px;
      display:flex;
      align-items:center;
      padding:0 10px;
      background:rgba(255,255,255,.15);
      box-shadow:inset 0 0 0 1px rgba(255,255,255,.35);
      color:#fff;
    }

    .pill select{
      width:100%;
      border:none;
      background:transparent;
      color:#fff;
      font:14px/1.2 inherit;
      padding:0 6px;
      outline:none;
    }

    .pill select option{
      background-color:#b72a2a;
      color:#fff;
    }

    .pill select option:hover,
    .pill select option:checked,
    .pill select option:focus{
      background-color:#8e1919;
      color:#fff;
    }

    .vol{display:flex; align-items:center; gap:8px}
    .vol input[type=range]{width:140px; accent-color:#ffb56b; height:4px}
    .speaker{width:16px;height:16px;position:relative;display:inline-block;filter:drop-shadow(0 1px 0 rgba(0,0,0,.25))}
    .speaker:before{content:"";position:absolute;left:0;top:3px;width:8px;height:10px;background:#fff}
    .speaker:after{content:"";position:absolute;left:8px;top:1px;width:0;height:0;border-top:7px solid transparent;border-bottom:7px solid transparent;border-left:9px solid #fff}

    .eq{display:flex; gap:4px; height:36px; align-items:flex-end; margin-left:auto}
    .eq i{width:5px;height:8px;background:var(--eq); opacity:.95}
    .eq.playing i:nth-child(1){animation:up .9s linear infinite}
    .eq.playing i:nth-child(2){animation:up .7s linear infinite .1s}
    .eq.playing i:nth-child(3){animation:up 1.1s linear infinite .2s}
    .eq.playing i:nth-child(4){animation:up .8s linear infinite .15s}
    .eq.playing i:nth-child(5){animation:up 1s linear infinite .05s}
    @keyframes up{0%,100%{height:8px}50%{height:32px}}

    .status{
      color:#fff;
      font-size:12px;
      margin-left:10px;
      text-shadow:0 1px 2px rgba(0,0,0,.5);
      white-space:nowrap;
    }
  </style>
</head>
<body>

<?php if ($DEFAULT): ?>
  <audio id="a" preload="none" crossorigin="anonymous" src="<?php echo htmlspecialchars($DEFAULT, ENT_QUOTES); ?>" style="display:none"></audio>

  <div class="player-wrap">
    <div class="bar">
      <button class="btn" id="toggle" aria-label="Start/Stop">▶</button>

      <div class="pill">
        <select id="q">
          <?php if ($SRC192): ?>
            <option value="<?php echo htmlspecialchars($SRC192, ENT_QUOTES); ?>">Listen to stream Lugaradio 192 Mp3</option>
          <?php endif; ?>

          <?php if ($SRC128): ?>
            <option value="<?php echo htmlspecialchars($SRC128, ENT_QUOTES); ?>" <?php echo !$SRC192 ? 'selected="selected"' : ''; ?>>Listen to stream Lugaradio 128 Mp3</option>
          <?php endif; ?>
        </select>
      </div>

      <div class="vol">
        <span class="speaker"></span>
        <input id="vol" type="range" min="0" max="1" step="0.01" value="1">
      </div>

      <div class="eq" id="eq"><i></i><i></i><i></i><i></i><i></i></div>
      <div class="status" id="status"></div>
    </div>
  </div>

  <script>
    (function(){
      var a = document.getElementById('a');
      var btn = document.getElementById('toggle');
      var sel = document.getElementById('q');
      var vol = document.getElementById('vol');
      var eq = document.getElementById('eq');
      var status = document.getElementById('status');

      function setState() {
        var playing = !a.paused;
        if (eq) eq.className = 'eq' + (playing ? ' playing' : '');
        if (btn) btn.innerHTML = playing ? '⏹' : '▶';
      }

      function setStatus(msg) {
        if (status) status.innerHTML = msg || '';
      }

      if (sel && a) {
        sel.onchange = function() {
          var wasPlaying = !a.paused;
          try {
            a.pause();
            a.currentTime = 0;
          } catch(e) {}
          a.src = this.value;
          a.load();
          if (wasPlaying) {
            var p = a.play();
            if (p && p.catch) {
              p.catch(function(){});
            }
          }
          setState();
        };
      }

      if (btn && a) {
        btn.onclick = function() {
          if (a.paused) {
            var p = a.play();
            if (p && p.catch) {
              p.catch(function(){
                setStatus('Playback could not be started');
              });
            }
          } else {
            try {
              a.pause();
              a.currentTime = 0;
            } catch(e) {}
          }
          setState();
        };
      }

      if (vol && a) {
        vol.oninput = function() {
          a.volume = parseFloat(this.value) || 0;
        };
      }

      if (a) {
        a.addEventListener('play', function(){ setState(); setStatus(''); }, false);
        a.addEventListener('pause', function(){ setState(); }, false);
        a.addEventListener('ended', function(){ setState(); }, false);
        a.addEventListener('waiting', function(){ setStatus('Buffering...'); }, false);
        a.addEventListener('playing', function(){ setState(); setStatus(''); }, false);
        a.addEventListener('error', function(){ setState(); setStatus('Stream unavailable'); }, false);
      }

      setState();
    })();
  </script>
<?php else: ?>
  <div class="player-wrap">
    <div class="bar">
      <div class="status">Stream is temporarily unavailable.</div>
    </div>
  </div>
<?php endif; ?>

</body>
</html>