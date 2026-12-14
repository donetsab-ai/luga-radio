<?php
// delete_account.php
declare(strict_types=1);
session_start();

// ====== НАСТРОЙКИ ======
const DB_FILE = __DIR__ . '/log_base.txt';   // <-- поставь ваш путь к базе
const LOGIN_PAGE = '/login.php';            // <-- куда редиректить после выхода (поменяй под себя)
// =======================

function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function json_or_redirect_error(string $msg, int $code = 400): void {
    http_response_code($code);
    echo "<h2>Ошибка</h2><p>" . h($msg) . "</p>";
    exit;
}

// Проверка авторизации: ожидаем, что где-то в системе уже выставляется $_SESSION['user']
$currentUser = $_SESSION['user'] ?? '';
$currentUser = is_string($currentUser) ? trim($currentUser) : '';

if ($currentUser === '') {
    // Не авторизован — отправим на логин
    header('Location: ' . LOGIN_PAGE);
    exit;
}

// CSRF
if (empty($_SESSION['csrf_delete'])) {
    $_SESSION['csrf_delete'] = bin2hex(random_bytes(16));
}

function normalize_db_lines(array $lines): array {
    $out = [];
    foreach ($lines as $line) {
        $line = trim((string)$line);
        if ($line === '') continue;

        // выкидываем строки вида "||||||" / "|||||||"
        if (preg_match('/^\|+$/', $line)) continue;

        // разбираем поля (ожидаем 7 полей: user|pass|type|email|reg_ts|last_login|country|)
        $parts = explode('|', $line);

        // иногда из-за завершающего "|" появляется пустой хвост — ок
        if (end($parts) === '') array_pop($parts);

        // добиваем до 7 полей
        while (count($parts) < 7) $parts[] = '';

        // user обязателен
        $u = trim((string)$parts[0]);
        if ($u === '') continue;

        // сохраняем строго 7 полей + завершающий |
        $parts = array_slice($parts, 0, 7);
        $parts = array_map(static fn($x) => trim((string)$x), $parts);
        $out[] = implode('|', $parts) . '|';
    }
    return $out;
}

function delete_user_from_db(string $user): array {
    if (!file_exists(DB_FILE)) {
        return ['ok' => false, 'error' => 'db_file_not_found'];
    }

    $content = @file_get_contents(DB_FILE);
    if ($content === false) {
        return ['ok' => false, 'error' => 'db_read_failed'];
    }

    $lines = preg_split("/\r\n|\n|\r/", $content);
    if (!is_array($lines)) $lines = [];

    // Нормализуем перед работой (убираем мусор)
    $lines = normalize_db_lines($lines);

    $foundIndex = -1;
    foreach ($lines as $i => $line) {
        $parts = explode('|', $line);
        if (end($parts) === '') array_pop($parts);
        $u = trim((string)($parts[0] ?? ''));
        if ($u === $user) {
            $foundIndex = $i;
            break;
        }
    }

    if ($foundIndex < 0) {
        return ['ok' => false, 'error' => 'user_not_found'];
    }

    array_splice($lines, $foundIndex, 1);

    // Ещё раз нормализуем (на всякий)
    $lines = normalize_db_lines($lines);

    $newContent = implode("\n", $lines);
    if ($newContent !== '') $newContent .= "\n";

    $ok = @file_put_contents(DB_FILE, $newContent, LOCK_EX);
    if ($ok === false) {
        return ['ok' => false, 'error' => 'db_write_failed'];
    }

    return ['ok' => true, 'deleted' => true, 'user' => $user];
}

$success = false;
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = (string)($_POST['csrf'] ?? '');
    $confirm = trim((string)($_POST['confirm_text'] ?? ''));
    $agree = (string)($_POST['agree'] ?? '');

    if (!hash_equals((string)($_SESSION['csrf_delete'] ?? ''), $csrf)) {
        $error = 'Неверный CSRF-токен. Обновите страницу и попробуйте снова.';
    } elseif ($agree !== '1') {
        $error = 'Нужно поставить галочку подтверждения.';
    } elseif ($confirm !== 'DELETE') {
        $error = 'Для подтверждения нужно ввести слово DELETE.';
    } else {
        $res = delete_user_from_db($currentUser);
        if (!($res['ok'] ?? false)) {
            $error = 'Не удалось удалить аккаунт: ' . (($res['error'] ?? 'unknown') ?: 'unknown');
        } else {
            // Sign Out
            $_SESSION = [];
            if (ini_get("session.use_cookies")) {
                $params = session_get_cookie_params();
                setcookie(session_name(), '', time() - 42000,
                    $params["path"], $params["domain"],
                    (bool)$params["secure"], (bool)$params["httponly"]
                );
            }
            session_destroy();
            $success = true;
        }
    }
}
?>
<!doctype html>
<html lang="ru">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Удаление аккаунта</title>
  <style>
    body{font-family:system-ui, -apple-system, Segoe UI, Roboto, Arial; margin:40px; max-width:720px;}
    .box{border:1px solid #ddd; border-radius:12px; padding:18px;}
    .warn{background:#fff3cd; border:1px solid #ffeeba; padding:14px; border-radius:10px;}
    .err{background:#f8d7da; border:1px solid #f5c6cb; padding:12px; border-radius:10px; margin-top:12px;}
    .ok{background:#d4edda; border:1px solid #c3e6cb; padding:12px; border-radius:10px; margin-top:12px;}
    input[type=text]{padding:10px; width:240px;}
    button{padding:12px 16px; border:0; border-radius:10px; background:#c1121f; color:#fff; font-weight:600; cursor:pointer;}
    button:hover{opacity:.92;}
    .muted{color:#666; font-size:14px;}
  </style>
</head>
<body>
  <h1>Удаление учётной записи</h1>

  <?php if ($success): ?>
    <div class="ok">
      <b>Аккаунт удалён.</b><br>
      Вы вышли из системы. Сейчас вы будете перенаправлены на страницу входа.
    </div>
    <script>
      setTimeout(() => { window.location.href = <?= json_encode(LOGIN_PAGE) ?>; }, 1200);
    </script>
  <?php else: ?>
    <div class="box">
      <p>Вы вошли как: <b><?= h($currentUser) ?></b></p>

      <div class="warn">
        <b>Внимание!</b> Удаление аккаунта необратимо. Ваши данные будут удалены из базы.
      </div>

      <?php if ($error !== ''): ?>
        <div class="err"><?= h($error) ?></div>
      <?php endif; ?>

      <form method="post" style="margin-top:16px;">
        <input type="hidden" name="csrf" value="<?= h((string)$_SESSION['csrf_delete']) ?>">

        <p>
          <label>
            <input type="checkbox" name="agree" value="1">
            Я понимаю, что это действие необратимо
          </label>
        </p>

        <p>
          Для подтверждения введите <b>DELETE</b>:
          <br>
          <input type="text" name="confirm_text" autocomplete="off" placeholder="DELETE">
        </p>

        <button type="submit">Удалить аккаунт</button>
        <p class="muted">После удаления вы автоматически выйдете из системы.</p>
      </form>
    </div>
  <?php endif; ?>
</body>
</html>
