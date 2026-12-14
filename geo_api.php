<?php
// Public aggregate of listener geography: counts per country, no raw addresses.
// Filled by geo_sampler.php (cron). Cached for a minute to keep it cheap.
ini_set('display_errors', 0);
error_reporting(E_ALL);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=60');

require_once dirname(__FILE__) . '/inc/geo.php';

function gea_respond($code, $data)
{
    header('X-PHP-Response-Code: ' . $code, true, $code);
    echo json_encode($data);
    exit;
}

$root = geo_data_root();
if ($root === '') {
    gea_respond(500, array('ok' => false, 'error' => 'storage_unavailable'));
}

$snapshot = geo_snapshot($root);
$list = array_slice($snapshot['countries'], 0, 30);
$countries = array();
foreach ($list as $row) {
    $countries[] = array(
        'cc' => $row['cc'],
        'country' => $row['country'],
        'current' => $row['current'],
        'today' => $row['today']
    );
}

gea_respond(200, array(
    'ok' => true,
    'countries' => $countries,
    'current_total' => $snapshot['current_total'],
    'countries_24h' => $snapshot['countries_24h'],
    'samples_24h' => $snapshot['samples_24h'],
    'updated' => $snapshot['updated'],
    'available' => ($snapshot['updated'] > 0)
));
