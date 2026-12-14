<?php
header('Content-Type: application/json; charset=utf-8');

$API_KEY = 'QaZwSxEdC1209';
$AN_DIR = dirname(__FILE__) . '/../data/analitics';
$INSTALLS = $AN_DIR . '/installs.json';

$apiKey = '';
if (isset($_SERVER['HTTP_X_API_KEY'])) $apiKey = $_SERVER['HTTP_X_API_KEY'];
if ($apiKey === '' && isset($_GET['api_key'])) $apiKey = $_GET['api_key'];

if ($apiKey !== $API_KEY) {
  header('HTTP/1.1 401 Unauthorized');
  echo '{"ok":false,"error":"unauthorized"}';
  exit;
}

$body = file_get_contents('php://input');
$data = json_decode($body, true);

$install_id = isset($data['install_id']) ? trim($data['install_id']) : '';
$user_id    = isset($data['user_id']) ? trim($data['user_id']) : '';

if ($install_id === '' || $user_id === '') {
  header('HTTP/1.1 400 Bad Request');
  echo '{"ok":false,"error":"install_id_and_user_id_required"}';
  exit;
}

$installs = array();
if (file_exists($INSTALLS)) {
  $tmp = json_decode(file_get_contents($INSTALLS), true);
  if (is_array($tmp)) $installs = $tmp;
}

if (!isset($installs[$install_id])) {
  $installs[$install_id] = array('first_seen' => time(), 'last_seen' => time());
}

$installs[$install_id]['user_id'] = $user_id;
$installs[$install_id]['last_seen'] = time();

file_put_contents($INSTALLS, json_encode($installs));

echo '{"ok":true}';
