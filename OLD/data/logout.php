<?php
// logout.php (for /data/ folder) — PHP 5.3+ compatible
session_start();

$BASE_URL = rtrim(str_replace('\\', '/', dirname(isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '')), '/');
if ($BASE_URL === '') $BASE_URL = '';

$LOGIN_URL = $BASE_URL . '/login.php';

$_SESSION = array();
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        (bool)$params["secure"], (bool)$params["httponly"]
    );
}
session_destroy();

header('Location: ' . $LOGIN_URL);
exit;
?>
