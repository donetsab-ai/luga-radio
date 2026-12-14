<?php
// Public manifest of admin-uploaded track covers: {"covers": {"<track key>": "/img/covers/<hash>.jpg?v=<mtime>"}}
ini_set('display_errors', 0);
error_reporting(E_ALL);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache');
header('X-Content-Type-Options: nosniff');

require_once dirname(__FILE__) . '/inc/track_covers.php';

$covers = array();
foreach (tc_list() as $key => $mtime) {
    $covers[$key] = tc_url($key, $mtime, false);
}
echo json_encode(array('covers' => (object)$covers));
