<?php
ini_set('display_errors', 0);
error_reporting(E_ALL);

header('Content-Type: application/json; charset=utf-8');
date_default_timezone_set('UTC');

$DATA_DIR   = dirname(__FILE__) . '/../data';
$USERS_FILE = $DATA_DIR . '/log_base.txt';
$TRACKS_FILE = $DATA_DIR . '/base.txt';
$MIXES_FILE  = $DATA_DIR . '/main.txt';
$BASE_FILE   = $TRACKS_FILE; // backward-compat

$PL_DIR      = $DATA_DIR . '/playlists';
$TOKENS_FILE = $PL_DIR . '/tokens.txt';
$PL_INDEX    = $PL_DIR . '/index.txt';
$PL_ITEMS    = $PL_DIR . '/items.txt';

if (!is_dir($PL_DIR)) @mkdir($PL_DIR, 0755, true);

/* ================== HELPERS ================== */

function respond($code, $data){
  header('Content-Type: application/json; charset=utf-8');
  header('X-PHP-Response-Code: '.$code, true, $code);
  echo json_encode($data);
  exit;
}

function read_json(){
  $raw = file_get_contents('php://input');
  if(!$raw) return array();
  $data = json_decode($raw, true);
  return is_array($data) ? $data : array();
}

function parse_line($line){ return explode('|', $line); }

function read_lines($file){
  if(!file_exists($file)) return array();
  $lines = file($file, FILE_IGNORE_NEW_LINES);
  return is_array($lines) ? $lines : array();
}

function write_lines_atomic($file, $lines){
  $tmp = $file.'.tmp_'.uniqid('', true);
  $fp = fopen($tmp, 'w');
  if(!$fp) respond(500, array('error'=>'cannot_write_tmp'));
  foreach($lines as $l){
    if($l === null) continue;
    fwrite($fp, $l."\n");
  }
  fclose($fp);
  rename($tmp, $file);
}

function with_lock($file, $mode, $fn){
  $fp = fopen($file, $mode);
  if(!$fp) $fp = fopen($file, 'c+');
  if(!$fp) respond(500, array('error'=>'cannot_open_file', 'file'=>$file));
  if(!flock($fp, LOCK_EX)) respond(500, array('error'=>'cannot_lock'));
  $res = $fn($fp);
  flock($fp, LOCK_UN);
  fclose($fp);
  return $res;
}

function make_token(){
  return sha1(uniqid('', true).mt_rand().microtime(true))
       . sha1(uniqid('x', true).mt_rand());
}

function normalize_spaces($s){
  $s = trim($s);
  $s = preg_replace('/\s+/', ' ', $s);
  return $s;
}

function make_external_id($name){
  $n = strtolower(normalize_spaces($name));
  return sha1($n);
}

function get_bearer(){
  if(isset($_SERVER['HTTP_AUTHORIZATION'])){
    if(preg_match('/Bearer\s+(.*)$/i', $_SERVER['HTTP_AUTHORIZATION'], $m))
      return trim($m[1]);
  }
  if(isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])){
    if(preg_match('/Bearer\s+(.*)$/i', $_SERVER['REDIRECT_HTTP_AUTHORIZATION'], $m))
      return trim($m[1]);
  }
  if(isset($_GET['token'])) return trim($_GET['token']); // fallback for tests
  return null;
}

function str_contains_ci($haystack, $needle){
  return (strpos(strtolower($haystack), strtolower($needle)) !== false);
}

/* ================== ROUTING ================== */

$route  = isset($_GET['r']) ? $_GET['r'] : '';
$method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : 'GET';

// Allow method override (useful on old servers/proxies)
if ($method === 'POST' && isset($_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'])) {
  $method = strtoupper($_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE']);
}
$body   = read_json();

/* ================== TOKENS CLEANUP ==================
   Удаляем протухшие токены на каждом запросе (дёшево и просто)
*/

function cleanup_tokens($tokensFile){
  $now = time();
  $lines = read_lines($tokensFile);
  if(count($lines) === 0) return;

  $new = array();
  $changed = false;

  foreach($lines as $ln){
    $p = parse_line(trim($ln));
    if(count($p) < 3) { $changed = true; continue; }
    $exp = (int)trim($p[2]);
    if($exp < $now){
      $changed = true;
      continue;
    }
    $new[] = trim($p[0]).'|'.trim($p[1]).'|'.$exp;
  }

  if($changed){
    // атомарно с lock
    with_lock($tokensFile, 'c+', function($fp) use ($tokensFile, $new){
      write_lines_atomic($tokensFile, $new);
    });
  }
}

cleanup_tokens($TOKENS_FILE);

/* ================== AUTH ================== */

if($route === 'auth/login' && $method === 'POST'){
  $username = isset($body['username']) ? trim($body['username']) : '';
  $password = isset($body['password']) ? (string)$body['password'] : '';

  if($username === '' || $password === '')
    respond(400, array('error'=>'bad_request'));

  $ok = false;
  $level = 0;

  foreach(read_lines($USERS_FILE) as $line){
    $line = trim($line);
    if($line === '') continue;

    $p = parse_line($line);
    // login|password|level|email|...
    if(count($p) < 3) continue;

    if(trim($p[0]) === $username && trim($p[1]) === $password){
      $ok = true;
      $level = (int)trim($p[2]);
      break;
    }
  }

  if(!$ok) respond(401, array('error'=>'invalid_credentials'));

  $token = make_token();
  $exp   = time() + 30*24*3600;

  with_lock($TOKENS_FILE, 'c+', function($fp) use ($token, $username, $exp){
    fseek($fp, 0, SEEK_END);
    fwrite($fp, $token.'|'.$username.'|'.$exp."\n");
  });

  respond(200, array('token'=>$token,'expires_at'=>$exp,'level'=>$level));
}

/* ================== REQUIRE AUTH ================== */

$token = get_bearer();
if(!$token) respond(401, array('error'=>'missing_token'));

$user = null;
$now  = time();

foreach(read_lines($TOKENS_FILE) as $line){
  $p = parse_line(trim($line));
  if(count($p) < 3) continue;
  if(trim($p[0]) === $token){
    $exp = (int)trim($p[2]);
    if($exp < $now) respond(401, array('error'=>'token_expired'));
    $user = trim($p[1]);
    break;
  }
}
if(!$user) respond(401, array('error'=>'invalid_token'));

/* ================== UTIL ROUTES ================== */

if($route === 'ping'){
  respond(200, array('ok'=>true, 'user'=>$user, 'time'=>time()));
}

if($route === 'catalog/version' && $method === 'GET'){
  // backward: "version" refers to tracks catalog
  if(!file_exists($TRACKS_FILE)) respond(404, array('error'=>'tracks_not_found'));

  $t_mtime = filemtime($TRACKS_FILE);
  $t_size  = filesize($TRACKS_FILE);
  $tracks_version = $t_mtime . '_' . $t_size;

  $mixes_version = null;
  if(file_exists($MIXES_FILE)){
    $m_mtime = filemtime($MIXES_FILE);
    $m_size  = filesize($MIXES_FILE);
    $mixes_version = $m_mtime . '_' . $m_size;
  }

  respond(200, array(
    'version' => $tracks_version,
    'tracks' => array('version'=>$tracks_version, 'mtime'=>$t_mtime, 'size'=>$t_size),
    'mixes'  => array('version'=>$mixes_version)
  ));
}

/* ================== CATALOG MAP ================== */

function load_base_rows($baseFile, $catalogName){
  // main.txt: name.mp3|likes|added|style|
  $rows = array();
  foreach(read_lines($baseFile) as $ln){
    $ln = trim($ln);
    if($ln === '') continue;
    $p = parse_line($ln);
    $name  = isset($p[0]) ? trim($p[0]) : '';
    if($name === '') continue;

    $rows[] = array(
      'external_id' => make_external_id($name),
      'name' => $name,
      'likes' => isset($p[1]) ? (int)trim($p[1]) : 0,
      'added_at' => isset($p[2]) ? (int)trim($p[2]) : 0,
      'style' => isset($p[3]) ? trim($p[3]) : '',
      'catalog' => $catalogName
    );
  }
  return $rows;
}

function load_base_map($baseFile){
  $map = array();
  $rows = load_base_rows($baseFile, 'tracks');
  foreach($rows as $r){
    $map[$r['external_id']] = $r;
  }
  return $map;
}
function load_all_catalogs_rows($tracksFile, $mixesFile){
  $rows = array();
  if(file_exists($tracksFile)){
    $rows = array_merge($rows, load_base_rows($tracksFile, 'tracks'));
  }
  if(file_exists($mixesFile)){
    $rows = array_merge($rows, load_base_rows($mixesFile, 'mixes'));
  }
  return $rows;
}

function load_all_catalogs_map($tracksFile, $mixesFile){
  $map = array();
  $rows = load_all_catalogs_rows($tracksFile, $mixesFile);
  foreach($rows as $r){
    // if collision, keep first (tracks first by merge order)
    if(!isset($map[$r['external_id']])) $map[$r['external_id']] = $r;
  }
  return $map;
}


/* ================== NEW: CATALOG SEARCH ================== */

if($route === 'catalog/search' && $method === 'GET'){
  if(!file_exists($TRACKS_FILE) && !file_exists($MIXES_FILE)) respond(404, array('error'=>'catalog_not_found'));

  $q = isset($_GET['q']) ? trim($_GET['q']) : '';
  $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 30;
  if($limit <= 0) $limit = 30;
  if($limit > 100) $limit = 100;

  $catalog = isset($_GET['catalog']) ? trim($_GET['catalog']) : '';
  if($catalog !== '' && $catalog !== 'tracks' && $catalog !== 'mixes') respond(400, array('error'=>'bad_catalog'));

  if($q === ''){
    respond(200, array('q'=>'', 'results'=>array()));
  }

  $rows = load_all_catalogs_rows($TRACKS_FILE, $MIXES_FILE);
  $res = array();

  foreach($rows as $r){
    // ищем в name и style
    if(($catalog==='' || $r['catalog']===$catalog) && (str_contains_ci($r['name'], $q) || str_contains_ci($r['style'], $q))){
      $res[] = $r;
      if(count($res) >= $limit) break;
    }
  }

  respond(200, array('q'=>$q, 'count'=>count($res), 'results'=>$res));
}

/* ================== PLAYLISTS STORAGE ================== */

function ensure_default_playlist($plIndex, $username){
  foreach(read_lines($plIndex) as $ln){
    $p = parse_line(trim($ln));
    if(count($p) < 5) continue;
    if(trim($p[1]) === $username && trim($p[3]) === '1'){
      return trim($p[0]);
    }
  }

  $id = 'pl_'.uniqid();
  $now = time();

  with_lock($plIndex, 'c+', function($fp) use ($id, $username, $now){
    fseek($fp, 0, SEEK_END);
    fwrite($fp, $id.'|'.$username.'|default|1|'.$now."\n");
  });

  return $id;
}

function get_playlist_owned($plIndex, $username, $playlistId){
  ensure_default_playlist($plIndex, $username);
  foreach(read_lines($plIndex) as $ln){
    $p = parse_line(trim($ln));
    if(count($p) < 5) continue;
    if(trim($p[0]) === $playlistId && trim($p[1]) === $username){
      return array(
        'id'=>trim($p[0]),
        'name'=>trim($p[2]),
        'is_default'=>trim($p[3]) === '1',
        'updated_at'=>(int)trim($p[4])
      );
    }
  }
  return null;
}

function load_playlist_items($plItems, $playlistId){
  $out = array();
  foreach(read_lines($plItems) as $ln){
    $p = parse_line(trim($ln));
    if(count($p) < 4) continue;
    if(trim($p[0]) !== $playlistId) continue;
    $out[] = array(
      'external_id' => trim($p[1]),
      'position' => (int)trim($p[2]),
      'added_at' => (int)trim($p[3])
    );
  }
  usort($out, function($a,$b){ return $a['position'] - $b['position']; });
  return $out;
}

/* ================== ROUTES: PLAYLISTS ================== */

// GET playlists
if($route === 'playlists' && $method === 'GET'){
  $default_id = ensure_default_playlist($GLOBALS['PL_INDEX'], $user);

  $out = array();
  foreach(read_lines($GLOBALS['PL_INDEX']) as $ln){
    $p = parse_line(trim($ln));
    if(count($p) < 5) continue;
    if(trim($p[1]) !== $user) continue;

    $out[] = array(
      'id'=>trim($p[0]),
      'name'=>trim($p[2]),
      'is_default'=>trim($p[3]) === '1',
      'updated_at'=>(int)trim($p[4])
    );
  }

  respond(200, array('playlists'=>$out, 'default_id'=>$default_id));
}

// POST playlists/create
if($route === 'playlists/create' && $method === 'POST'){
  $name = isset($body['name']) ? normalize_spaces($body['name']) : '';
  if($name === '' || strlen($name) > 200) respond(400, array('error'=>'bad_name'));
  if(strtolower($name) === 'default') respond(409, array('error'=>'reserved_name'));

  with_lock($GLOBALS['PL_INDEX'], 'c+', function($fp) use ($user, $name){
    $lines = read_lines($GLOBALS['PL_INDEX']);

    foreach($lines as $ln){
      $p = parse_line(trim($ln));
      if(count($p) < 5) continue;
      if(trim($p[1]) === $user && trim($p[2]) === $name){
        respond(409, array('error'=>'playlist_exists'));
      }
    }

    $id = 'pl_'.uniqid();
    $now = time();
    fseek($fp, 0, SEEK_END);
    fwrite($fp, $id.'|'.$user.'|'.$name.'|0|'.$now."\n");

    respond(200, array('id'=>$id, 'name'=>$name));
  });
}

// PATCH playlists/rename&id=...
if($route === 'playlists/rename' && ($method === 'PATCH' || $method === 'POST')){
  $id = isset($_GET['id']) ? trim($_GET['id']) : '';
  $name = isset($body['name']) ? normalize_spaces($body['name']) : '';
  if($id === '' || $name === '') respond(400, array('error'=>'bad_request'));

  with_lock($GLOBALS['PL_INDEX'], 'c+', function($fp) use ($user, $id, $name){
    $lines = read_lines($GLOBALS['PL_INDEX']);

    // unique per user
    foreach($lines as $ln){
      $p = parse_line(trim($ln));
      if(count($p) < 5) continue;
      if(trim($p[1]) === $user && trim($p[2]) === $name){
        respond(409, array('error'=>'playlist_exists'));
      }
    }

    $new = array();
    $found = false;

    foreach($lines as $ln){
      $p = parse_line(trim($ln));
      if(count($p) < 5){ $new[] = $ln; continue; }

      if(trim($p[0]) === $id && trim($p[1]) === $user){
        if(trim($p[3]) === '1') respond(409, array('error'=>'cannot_rename_default'));
        $p[2] = $name;
        $p[4] = (string)time();
        $new[] = implode('|', $p);
        $found = true;
      } else {
        $new[] = implode('|', $p);
      }
    }

    if(!$found) respond(404, array('error'=>'not_found'));
    write_lines_atomic($GLOBALS['PL_INDEX'], $new);
    respond(200, array('ok'=>true));
  });
}

// DELETE playlists/delete&id=...
if($route === 'playlists/delete' && $method === 'DELETE'){
  $id = isset($_GET['id']) ? trim($_GET['id']) : '';
  if($id === '') respond(400, array('error'=>'bad_request'));

  // lock both index+items to avoid races
  with_lock($GLOBALS['PL_INDEX'], 'c+', function($fp1) use ($user, $id){
    with_lock($GLOBALS['PL_ITEMS'], 'c+', function($fp2) use ($user, $id){
      $lines = read_lines($GLOBALS['PL_INDEX']);
      $newIndex = array();
      $deleted = false;
      $isDefault = false;

      foreach($lines as $ln){
        $p = parse_line(trim($ln));
        if(count($p) < 5){ $newIndex[] = $ln; continue; }

        if(trim($p[0]) === $id && trim($p[1]) === $user){
          $deleted = true;
          $isDefault = (trim($p[3]) === '1');
          continue;
        }
        $newIndex[] = implode('|', $p);
      }

      if(!$deleted) respond(404, array('error'=>'not_found'));
      if($isDefault) respond(409, array('error'=>'cannot_delete_default'));

      write_lines_atomic($GLOBALS['PL_INDEX'], $newIndex);

      $items = read_lines($GLOBALS['PL_ITEMS']);
      $newItems = array();
      foreach($items as $ln){
        $p = parse_line(trim($ln));
        if(count($p) < 4){ $newItems[] = $ln; continue; }
        if(trim($p[0]) === $id) continue;
        $newItems[] = implode('|', $p);
      }
      write_lines_atomic($GLOBALS['PL_ITEMS'], $newItems);

      respond(200, array('ok'=>true));
    });
  });
}

// GET playlists/get&id=...
if($route === 'playlists/get' && $method === 'GET'){
  $id = isset($_GET['id']) ? trim($_GET['id']) : '';
  if($id === '') respond(400, array('error'=>'bad_request'));

  $pl = get_playlist_owned($GLOBALS['PL_INDEX'], $user, $id);
  if(!$pl) respond(404, array('error'=>'not_found'));

  $map = load_all_catalogs_map($GLOBALS['TRACKS_FILE'], $GLOBALS['MIXES_FILE']);
  $items = load_playlist_items($GLOBALS['PL_ITEMS'], $id);

  $tracks = array();
  foreach($items as $it){
    $eid = $it['external_id'];
    $meta = isset($map[$eid]) ? $map[$eid] : null;

    $tracks[] = array(
      'external_id' => $eid,
      'position' => $it['position'],
      'added_to_playlist_at' => $it['added_at'],
      'exists_in_catalog' => $meta ? true : false,
      'name' => $meta ? $meta['name'] : null,
      'likes' => $meta ? $meta['likes'] : null,
      'added_to_catalog_at' => $meta ? $meta['added_at'] : null,
      'style' => $meta ? $meta['style'] : null
    );
  }

  respond(200, array('playlist'=>$pl, 'tracks'=>$tracks));
}

/* ================== NEW: ADD TRACK TO DEFAULT ==================
   POST r=playlists/add_track_default
   body: { "name":"..." } OR { "external_id":"..." }
*/

if($route === 'playlists/add_track_default' && $method === 'POST'){
  $default_id = ensure_default_playlist($GLOBALS['PL_INDEX'], $user);
  // просто прокидываем в add_track
  $_GET['id'] = $default_id;
  $route = 'playlists/add_track';
  // fallthrough в следующий блок
}

// POST playlists/add_track&id=...
if($route === 'playlists/add_track' && $method === 'POST'){
  $id = isset($_GET['id']) ? trim($_GET['id']) : '';
  if($id === '') respond(400, array('error'=>'bad_request'));

  $pl = get_playlist_owned($GLOBALS['PL_INDEX'], $user, $id);
  if(!$pl) respond(404, array('error'=>'not_found'));

  $external_id = isset($body['external_id']) ? trim($body['external_id']) : '';
  $name = isset($body['name']) ? trim($body['name']) : '';

  if($external_id === '' && $name !== ''){
    $external_id = make_external_id($name);
  }
  if($external_id === '') respond(400, array('error'=>'bad_external_id'));

  $map = load_all_catalogs_map($GLOBALS['TRACKS_FILE'], $GLOBALS['MIXES_FILE']);
  if(!isset($map[$external_id])) respond(404, array('error'=>'track_not_found_in_catalog'));

  with_lock($GLOBALS['PL_ITEMS'], 'c+', function($fp) use ($id, $external_id){
    $lines = read_lines($GLOBALS['PL_ITEMS']);
    $maxPos = 0;

    foreach($lines as $ln){
      $p = parse_line(trim($ln));
      if(count($p) < 4) continue;
      if(trim($p[0]) !== $id) continue;

      if(trim($p[1]) === $external_id) respond(409, array('error'=>'already_in_playlist'));
      $pos = (int)trim($p[2]);
      if($pos > $maxPos) $maxPos = $pos;
    }

    $newPos = $maxPos + 1;
    fseek($fp, 0, SEEK_END);
    fwrite($fp, $id.'|'.$external_id.'|'.$newPos.'|'.time()."\n");

    respond(200, array('ok'=>true, 'position'=>$newPos));
  });
}

// DELETE playlists/remove_track&id=...&external_id=...
if($route === 'playlists/remove_track' && $method === 'DELETE'){
  $id = isset($_GET['id']) ? trim($_GET['id']) : '';
  $external_id = isset($_GET['external_id']) ? trim($_GET['external_id']) : '';
  if($id === '' || $external_id === '') respond(400, array('error'=>'bad_request'));

  $pl = get_playlist_owned($GLOBALS['PL_INDEX'], $user, $id);
  if(!$pl) respond(404, array('error'=>'not_found'));

  with_lock($GLOBALS['PL_ITEMS'], 'c+', function($fp) use ($id, $external_id){
    $lines = read_lines($GLOBALS['PL_ITEMS']);
    $new = array();
    $removedPos = null;

    foreach($lines as $ln){
      $p = parse_line(trim($ln));
      if(count($p) < 4){ $new[] = $ln; continue; }

      if(trim($p[0]) === $id && trim($p[1]) === $external_id){
        $removedPos = (int)trim($p[2]);
        continue;
      }
      $new[] = implode('|', $p);
    }

    if($removedPos === null) respond(404, array('error'=>'not_found'));

    $final = array();
    foreach($new as $ln){
      $p = parse_line(trim($ln));
      if(count($p) < 4){ $final[] = $ln; continue; }

      if(trim($p[0]) === $id){
        $pos = (int)trim($p[2]);
        if($pos > $removedPos) $p[2] = (string)($pos - 1);
        $final[] = implode('|', $p);
      } else {
        $final[] = implode('|', $p);
      }
    }

    write_lines_atomic($GLOBALS['PL_ITEMS'], $final);
    respond(200, array('ok'=>true));
  });
}

// PUT playlists/reorder&id=...
if($route === 'playlists/reorder' && $method === 'PUT'){
  $id = isset($_GET['id']) ? trim($_GET['id']) : '';
  if($id === '') respond(400, array('error'=>'bad_request'));

  $pl = get_playlist_owned($GLOBALS['PL_INDEX'], $user, $id);
  if(!$pl) respond(404, array('error'=>'not_found'));

  $order = isset($body['order']) ? $body['order'] : null;
  if(!is_array($order) || count($order) === 0) respond(400, array('error'=>'bad_order'));

  // lock items for reorder
  with_lock($GLOBALS['PL_ITEMS'], 'c+', function($fp) use ($id, $order){
    $items = load_playlist_items($GLOBALS['PL_ITEMS'], $id);
    $set = array();
    foreach($items as $it) $set[$it['external_id']] = true;

    foreach($order as $eid){
      $eid = trim((string)$eid);
      if($eid === '' || !isset($set[$eid])) respond(400, array('error'=>'order_mismatch'));
      $set[$eid] = 'used';
    }
    foreach($set as $k=>$v){
      if($v !== 'used') respond(400, array('error'=>'order_mismatch'));
    }

    $lines = read_lines($GLOBALS['PL_ITEMS']);
    $kept = array();
    foreach($lines as $ln){
      $p = parse_line(trim($ln));
      if(count($p) < 4){ $kept[] = $ln; continue; }
      if(trim($p[0]) === $id) continue;
      $kept[] = implode('|', $p);
    }

    $now2 = time();
    $pos = 1;
    foreach($order as $eid){
      $eid = trim((string)$eid);
      $kept[] = $id.'|'.$eid.'|'.$pos.'|'.$now2;
      $pos++;
    }

    write_lines_atomic($GLOBALS['PL_ITEMS'], $kept);
    respond(200, array('ok'=>true));
  });
}

/* ================== FALLBACK ================== */
respond(404, array('error'=>'not_found'));
