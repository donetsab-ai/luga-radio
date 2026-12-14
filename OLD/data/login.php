<?php
// login.php (English UI, for /data/ folder) — PHP 5.3+ compatible
session_start();

// If these files are in /data, BASE_URL becomes "/data"
$BASE_URL = rtrim(str_replace('\\', '/', dirname(isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '')), '/');
if ($BASE_URL === '') $BASE_URL = '';

define('DB_FILE', __DIR__ . '/log_base.txt');

$ACCOUNT_URL = $BASE_URL . '/account.php';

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
        if (preg_match('/^\|+$/', $line)) continue; // "||||||"

        $parts = explode('|', $line);
        if (count($parts) && end($parts) === '') array_pop($parts); // trailing |
        while (count($parts) < 7) $parts[] = '';

        $u = trim((string)$parts[0]);
        if ($u === '') continue;

        $parts = array_slice($parts, 0, 7);
        for ($i=0; $i<count($parts); $i++) $parts[$i] = trim((string)$parts[$i]);
        $out[] = implode('|', $parts) . '|';
    }
    return $out;
}

function find_user_record($user) {
    $user = (string)$user;
    if (!is_file(DB_FILE)) return null;

    $content = @file_get_contents(DB_FILE);
    if ($content === false) return null;

    $lines = preg_split("/\r\n|\n|\r/", $content);
    $lines = normalize_db_lines($lines);

    foreach ($lines as $line) {
        $parts = explode('|', $line);
        if (count($parts) && end($parts) === '') array_pop($parts);

        $u = isset($parts[0]) ? trim((string)$parts[0]) : '';
        if ($u === $user) {
            return array(
                'user' => $u,
                'pass' => isset($parts[1]) ? (string)$parts[1] : '',
                'type' => isset($parts[2]) ? (string)$parts[2] : '',
                'email'=> isset($parts[3]) ? (string)$parts[3] : '',
                'reg'  => isset($parts[4]) ? (string)$parts[4] : '',
                'last' => isset($parts[5]) ? (string)$parts[5] : '',
                'country' => isset($parts[6]) ? (string)$parts[6] : '',
            );
        }
    }
    return null;
}

// Already logged in → account page
if (isset($_SESSION['user']) && $_SESSION['user'] !== '') {
    header('Location: ' . $ACCOUNT_URL);
    exit;
}

$csrf = csrf_token('csrf_login');
$error = '';
$info = '';
if (isset($_GET['deleted']) && $_GET['deleted'] === '1') {
    $info = 'Your account has been deleted and you have been signed out.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedCsrf = isset($_POST['csrf']) ? (string)$_POST['csrf'] : '';
    $user = isset($_POST['user']) ? trim((string)$_POST['user']) : '';
    $pass = isset($_POST['pass']) ? (string)$_POST['pass'] : '';

    if (!safe_equals($csrf, $postedCsrf)) {
        $error = 'Security check failed (CSRF). Please refresh the page.';
    } elseif ($user === '' || $pass === '') {
        $error = 'Please enter username and password.';
    } elseif (preg_match('/[|\r\n]/', $user) || preg_match('/[|\r\n]/', $pass)) {
        $error = 'Invalid characters.';
    } else {
        $rec = find_user_record($user);
        if (!$rec) {
            $error = 'Invalid username or password.';
        } else {
            $stored = (string)$rec['pass'];
            $ok = safe_equals($stored, $pass);

            // If bcrypt hashes are used and password_verify exists (PHP 5.5+)
            if (!$ok && function_exists('password_verify') && substr($stored, 0, 4) === '$2y$') {
                $ok = password_verify($pass, $stored);
            }

            if ($ok) {
                $_SESSION['user'] = $rec['user'];
                $_SESSION['email'] = $rec['email'];
                $_SESSION['type'] = $rec['type'];
                $_SESSION['country'] = $rec['country'];
                header('Location: ' . $ACCOUNT_URL);
                exit;
            } else {
                $error = 'Invalid username or password.';
            }
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Sign In</title>
  <style>
    :root{--bg:#0b1020;--text:#eef2ff;--muted:#aab3d6;--line:rgba(255,255,255,.10);--accent:#6d8bff;--danger:#ff4d6d;--ok:#38d39f;}
    *{box-sizing:border-box}
    body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;font-family:Arial,sans-serif;color:var(--text);
      background: radial-gradient(1200px 700px at 20% 10%, rgba(109,139,255,.20), transparent 60%),
                  radial-gradient(1000px 600px at 80% 70%, rgba(255,77,109,.15), transparent 55%),
                  var(--bg);padding:24px;}
    .card{width:420px;max-width:100%;background:rgba(255,255,255,.05);border:1px solid var(--line);border-radius:18px;padding:22px;box-shadow:0 16px 50px rgba(0,0,0,.40);}
    .brand{display:flex;gap:10px;align-items:center;margin-bottom:14px;}
    .logo{width:34px;height:34px;border-radius:12px;background:linear-gradient(135deg,var(--accent),#9b7bff);}
    h1{font-size:20px;margin:0;}
    .sub{margin:6px 0 0;color:var(--muted);font-size:13px;}
    .field{margin-top:14px;}
    label{display:block;font-size:13px;color:var(--muted);margin-bottom:6px;}
    input{width:100%;padding:12px;border-radius:12px;border:1px solid var(--line);background:rgba(10,14,30,.55);color:var(--text);outline:none;}
    .btn{margin-top:16px;width:100%;padding:12px 14px;border-radius:12px;border:0;cursor:pointer;font-weight:700;color:#0b1020;background:linear-gradient(135deg,var(--accent),#9b7bff);}
    .msg{margin-top:12px;padding:10px 12px;border-radius:12px;font-size:13px;}
    .err{border:1px solid rgba(255,77,109,.35);background:rgba(255,77,109,.12);color:#ffd4dc;}
    .ok{border:1px solid rgba(56,211,159,.35);background:rgba(56,211,159,.10);color:#caffef;}
  </style>
</head>
<body>
  <div class="card">
    <div class="brand">
      <div class="logo"></div>
      <div>
        <h1>Sign In</h1>
        <div class="sub">Enter your username and password</div>
      </div>
    </div>

    <?php if ($info !== ''): ?>
      <div class="msg ok"><?php echo h($info); ?></div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
      <div class="msg err"><?php echo h($error); ?></div>
    <?php endif; ?>

    <form method="post" autocomplete="off">
      <input type="hidden" name="csrf" value="<?php echo h($csrf); ?>">
      <div class="field">
        <label>Username</label>
        <input name="user" placeholder="e.g. check123" required>
      </div>
      <div class="field">
        <label>Password</label>
        <input type="password" name="pass" placeholder="••••••••" required>
      </div>
      <button class="btn" type="submit">Sign In</button>
    </form>
  </div>
</body>
</html>
