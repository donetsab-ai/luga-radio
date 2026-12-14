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


  <audio id="a" preload="none" src="https://91.200.41.23:8443/192/stream" style="display:none"></audio>

  <div class="player-wrap">
    <div class="bar">
      <button class="btn" id="toggle" aria-label="Start/Stop">▶</button>

      <div class="pill">
        <select id="q">
          <option value="https://91.200.41.23:8443/192/stream">Listen to stream Lugaradio 192 Mp3</option>
          <option value="https://91.200.41.23:8443/128/stream">Listen to stream Lugaradio 128 Mp3</option>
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


</body>
</html>