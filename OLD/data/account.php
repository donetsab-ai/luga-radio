<?php
// account.php (English UI, for /data/ folder) — PHP 5.3+ compatible
session_start();

$BASE_URL = rtrim(str_replace('\\', '/', dirname(isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '')), '/');
if ($BASE_URL === '') $BASE_URL = '';

define('DB_FILE', __DIR__ . '/log_base.txt');

$LOGIN_URL  = $BASE_URL . '/login.php';
$LOGOUT_URL = $BASE_URL . '/logout.php';
$ACCOUNT_URL= $BASE_URL . '/account.php';

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function safe_equals($a, $b) {
    $a = (string)$a; $b = (string)$b;
    if (function_exists('hash_equals')) return hash_equals($a, $b);
    $len = strlen($a);
    if ($len !== strlen($b)) return false;
    $res = 0;
    for ($i=0; $i<$len; $i++) $res |= ord($a[$i]) ^ ord($b[$i]);
    return $res === 0;
}

function csrf_token($key) {
    if (!isset($_SESSION[$key]) || $_SESSION[$key] === '') {
        if (function_exists('openssl_random_pseudo_bytes')) $_SESSION[$key] = bin2hex(openssl_random_pseudo_bytes(16));
        else $_SESSION[$key] = md5(uniqid('', true));
    }
    return $_SESSION[$key];
}

function normalize_db_lines($lines) {
    $out = array();
    foreach ((array)$lines as $line) {
        $line = trim((string)$line);
        if ($line === '') continue;
        if (preg_match('/^\|+$/', $line)) continue;

        $parts = explode('|', $line);
        if (count($parts) && end($parts) === '') array_pop($parts);
        while (count($parts) < 7) $parts[] = '';

        $u = trim((string)$parts[0]);
        if ($u === '') continue;

        $parts = array_slice($parts, 0, 7);
        for ($i=0; $i<count($parts); $i++) $parts[$i] = trim((string)$parts[$i]);
        $out[] = implode('|', $parts) . '|';
    }
    return $out;
}

function delete_user_from_db($user) {
    $user = (string)$user;
    if (!is_file(DB_FILE)) return false;

    $content = @file_get_contents(DB_FILE);
    if ($content === false) return false;

    $lines = preg_split("/\r\n|\n|\r/", $content);
    $lines = normalize_db_lines($lines);

    $found = false;
    $new = array();
    foreach ($lines as $line) {
        $parts = explode('|', $line);
        if (count($parts) && end($parts) === '') array_pop($parts);
        $u = isset($parts[0]) ? trim((string)$parts[0]) : '';
        if ($u === $user) { $found = true; continue; }
        $new[] = $line;
    }
    if (!$found) return false;

    $out = implode("\n", $new);
    if ($out !== '') $out .= "\n";

    return @file_put_contents(DB_FILE, $out, LOCK_EX) !== false;
}

$user = isset($_SESSION['user']) ? trim((string)$_SESSION['user']) : '';
if ($user === '') {
    header('Location: ' . $LOGIN_URL);
    exit;
}

$csrf = csrf_token('csrf_del');
$error = '';
$showConfirm = (isset($_GET['confirm']) && $_GET['confirm'] === '1');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedCsrf  = isset($_POST['csrf']) ? (string)$_POST['csrf'] : '';
    $confirmText = isset($_POST['confirm_text']) ? trim((string)$_POST['confirm_text']) : '';
    $agree       = isset($_POST['agree']) ? (string)$_POST['agree'] : '';

    if (!safe_equals($csrf, $postedCsrf)) {
        $error = 'Security check failed (CSRF). Please refresh the page.';
        $showConfirm = true;
    } elseif ($agree !== '1') {
        $error = 'Please tick the confirmation checkbox.';
        $showConfirm = true;
    } elseif ($confirmText !== 'DELETE') {
        $error = 'Type DELETE to confirm.';
        $showConfirm = true;
    } else {
        if (delete_user_from_db($user)) {
            // Sign out
            $_SESSION = array();
            if (ini_get("session.use_cookies")) {
                $params = session_get_cookie_params();
                setcookie(session_name(), '', time() - 42000,
                    $params["path"], $params["domain"],
                    (bool)$params["secure"], (bool)$params["httponly"]
                );
            }
            session_destroy();
            header('Location: ' . $LOGIN_URL . '?deleted=1');
            exit;
        } else {
            $error = 'Delete failed (user not found or write error).';
            $showConfirm = true;
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>My Account</title>
  <style>
    :root{--bg:#0b1020;--text:#eef2ff;--muted:#aab3d6;--line:rgba(255,255,255,.10);--accent:#6d8bff;--danger:#ff4d6d;}
    *{box-sizing:border-box}
    body{margin:0;min-height:100vh;padding:24px;font-family:Arial,sans-serif;color:var(--text);
      background: radial-gradient(1200px 700px at 20% 10%, rgba(109,139,255,.20), transparent 60%),
                  radial-gradient(1000px 600px at 80% 70%, rgba(255,77,109,.15), transparent 55%),
                  var(--bg);}
    .wrap{max-width:920px;margin:0 auto;display:grid;gap:16px;}
    .top{display:flex;justify-content:space-between;align-items:center;gap:12px;}
    .title{font-size:22px;margin:0;}
    .pill{padding:8px 12px;border-radius:999px;border:1px solid var(--line);background:rgba(255,255,255,.04);color:var(--muted);font-size:13px;}
    .grid{display:grid;grid-template-columns:1.2fr .8fr;gap:16px;}
    .card{background:rgba(255,255,255,.05);border:1px solid var(--line);border-radius:18px;padding:18px;box-shadow:0 16px 50px rgba(0,0,0,.35);}
    .muted{color:var(--muted);font-size:13px;}
    .row{display:flex;justify-content:space-between;gap:10px;padding:10px 0;border-bottom:1px solid rgba(255,255,255,.06);}
    .row:last-child{border-bottom:0;}
    a.btn{display:inline-block;padding:10px 12px;border-radius:12px;border:1px solid var(--line);background:rgba(255,255,255,.04);color:var(--text);text-decoration:none;font-weight:700;}
    a.btn-danger{border-color:rgba(255,77,109,.40);background:rgba(255,77,109,.10);color:#ffd4dc;}
    a.btn-logout{border-color:rgba(109,139,255,.35);background:rgba(109,139,255,.10);}
    .err{margin-top:12px;padding:10px 12px;border-radius:12px;border:1px solid rgba(255,77,109,.35);background:rgba(255,77,109,.12);color:#ffd4dc;font-size:13px;}
    .warn{margin-top:10px;padding:12px;border-radius:14px;border:1px solid rgba(255,77,109,.30);background:rgba(255,77,109,.10);}
    input[type=text]{width:240px;max-width:100%;padding:10px;border-radius:12px;border:1px solid var(--line);background:rgba(10,14,30,.55);color:var(--text);outline:none;}
    .actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:12px;}
    button{display:inline-block;padding:10px 12px;border-radius:12px;border:1px solid rgba(255,77,109,.40);background:rgba(255,77,109,.10);color:#ffd4dc;font-weight:700;cursor:pointer;}
  </style>
</head>
<body>
  <div class="wrap">
    <div class="top">
      <h1 class="title">My Account</h1>
      <div class="pill">Signed in as: <b><?php echo h($user); ?></b></div>
    </div>

    <div class="grid">
      <div class="card">
        <h2 style="margin:0 0 10px; font-size:16px;">Profile</h2>

        <div class="row"><span class="muted">Email</span><span><?php echo h(isset($_SESSION['email'])?$_SESSION['email']:''); ?></span></div>
        <div class="row"><span class="muted">Type</span><span><?php echo h(isset($_SESSION['type'])?$_SESSION['type']:''); ?></span></div>
        <div class="row"><span class="muted">Country</span><span><?php echo h(isset($_SESSION['country'])?$_SESSION['country']:''); ?></span></div>

        <div class="actions">
          <a class="btn btn-logout" href="<?php echo h($LOGOUT_URL); ?>">Sign Out</a>
          <a class="btn btn-danger" href="<?php echo h($ACCOUNT_URL); ?>?confirm=1">Delete Account</a>
        </div>

        <?php if ($showConfirm): ?>
          <div class="warn">
            <b>Warning:</b> this action is irreversible. Tick the checkbox and type <b>DELETE</b>.
            <?php if ($error !== ''): ?>
              <div class="err"><?php echo h($error); ?></div>
            <?php endif; ?>

            <form method="post" style="margin-top:12px;">
              <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>">

              <p style="margin:10px 0;">
                <label>
                  <input type="checkbox" name="agree" value="1">
                  I understand this cannot be undone
                </label>
              </p>

              <p style="margin:10px 0;">
                <input type="text" name="confirm_text" placeholder="DELETE" autocomplete="off">
              </p>

              <button type="submit">Confirm Delete</button>
            </form>
          </div>
        <?php endif; ?>
      </div>

      <div class="card">
        <h2 style="margin:0 0 10px; font-size:16px;">Notes</h2>
        <div class="muted">
          <p style="margin-top:0;">All redirects stay inside <b><?php echo h($BASE_URL !== '' ? $BASE_URL : '/'); ?></b> (your /data folder).</p>
        </div>
      </div>
    </div>
  </div>
</body>
</html>
