<?php
ini_set('display_errors', 0);
error_reporting(E_ALL);
require_once dirname(__FILE__) . '/inc/track_battles.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Vary: Authorization, Cookie');

function tb_api_respond($status, $payload)
{
    $messages = array(
        200 => 'OK',
        400 => 'Bad Request',
        404 => 'Not Found',
        405 => 'Method Not Allowed',
        403 => 'Forbidden',
        409 => 'Conflict',
        413 => 'Payload Too Large',
        429 => 'Too Many Requests',
        503 => 'Service Unavailable'
    );
    $message = isset($messages[$status]) ? $messages[$status] : 'Internal Server Error';
    header('HTTP/1.1 ' . $status . ' ' . $message);
    echo json_encode($payload);
    exit;
}

$method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '';
$identity = tb_voter_identity();
if ($identity === '') {
    tb_api_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
}
$action = isset($_GET['action']) ? (string)$_GET['action'] : '';

if ($method === 'GET') {
    if ($action === 'current') {
        $generation = tb_generate_daily_battle(false);
        if (empty($generation['ok'])) {
            tb_api_respond(503, array(
                'ok' => false,
                'error' => isset($generation['error']) ? $generation['error'] : 'battle_generation_failed'
            ));
        }
    }
    if (in_array($action, array('current', 'battle', 'history'), true)) {
        $settlement = tb_settle_completed_battles();
        if (empty($settlement['ok'])) {
            $error = isset($settlement['error']) ? $settlement['error'] : 'top40_credit_failed';
            error_log('Track Battle Top 40 credit failed: ' . $error);
            tb_api_respond(503, array('ok' => false, 'error' => 'top40_credit_failed'));
        }
    }
    $store = tb_read_store();
    if ($store === false) {
        tb_api_respond(503, array('ok' => false, 'error' => 'storage_unavailable'));
    }
    if ($action === 'current') {
        $battle = tb_active_battle($store, time());
        tb_api_respond(200, array(
            'ok' => true,
            'battle' => $battle ? tb_public_battle($battle, $identity) : null,
            'csrf_token' => tb_csrf_token($identity)
        ));
    }
    if ($action === 'battle') {
        $id = isset($_GET['id']) ? tb_clean_text($_GET['id'], 80) : '';
        $found = tb_find_battle($store, $id);
        if ($found === false || tb_status($found[1], time()) === 'draft' || tb_status($found[1], time()) === 'cancelled') {
            tb_api_respond(404, array('ok' => false, 'error' => 'battle_not_found'));
        }
        $battle = $found[1];
        tb_api_respond(200, array(
            'ok' => true,
            'battle' => tb_public_battle($battle, $identity),
            'yesterday' => tb_yesterday_winner($store, $battle, $identity),
            'csrf_token' => tb_csrf_token($identity)
        ));
    }
    if ($action === 'history') {
        $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
        $history = tb_history($store, $page, $identity);
        tb_api_respond(200, array('ok' => true, 'history' => $history));
    }
    tb_api_respond(400, array('ok' => false, 'error' => 'unknown_action'));
}

if ($method !== 'POST') {
    tb_api_respond(405, array('ok' => false, 'error' => 'method_not_allowed'));
}
if ($action !== 'vote' && $action !== 'story_upload') {
    tb_api_respond(400, array('ok' => false, 'error' => 'unknown_action'));
}
$length = isset($_SERVER['CONTENT_LENGTH']) ? (int)$_SERVER['CONTENT_LENGTH'] : 0;
if ($action === 'vote' && $length > 4096) {
    tb_api_respond(413, array('ok' => false, 'error' => 'request_too_large'));
}
if ($action === 'story_upload' && $length > 7000000) {
    tb_api_respond(413, array('ok' => false, 'error' => 'request_too_large'));
}
$raw = file_get_contents('php://input');
$input = json_decode($raw, true);
if (!is_array($input)) {
    tb_api_respond(400, array('ok' => false, 'error' => 'invalid_request'));
}
if (!tb_check_csrf(isset($input['csrf_token']) ? $input['csrf_token'] : '', $identity)) {
    tb_api_respond(403, array('ok' => false, 'error' => 'csrf_invalid'));
}
$id = isset($input['battle_id']) ? tb_clean_text($input['battle_id'], 80) : '';
$ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
$secret = tb_secret();
$ipKey = hash_hmac('sha256', 'rate:' . $ip, $secret);
if ($action === 'story_upload') {
    $encoded = isset($input['image']) && is_string($input['image']) ? $input['image'] : '';
    if (preg_match('/^data:image\/png;base64,/', $encoded)) {
        $encoded = substr($encoded, strpos($encoded, ',') + 1);
    }
    if ($id === '' || !preg_match('/^[A-Za-z0-9_-]{1,80}$/', $id) ||
            $encoded === '' || strlen($encoded) > 6700000) {
        tb_api_respond(400, array('ok' => false, 'error' => 'invalid_story_image'));
    }
    $image = base64_decode($encoded, true);
    if ($image === false || strlen($image) > 5000000 ||
            substr($image, 0, 8) !== "\x89PNG\r\n\x1a\n" || substr($image, 12, 4) !== 'IHDR') {
        tb_api_respond(400, array('ok' => false, 'error' => 'invalid_story_image'));
    }
    $dimensions = unpack('Nwidth/Nheight', substr($image, 16, 8));
    if (!is_array($dimensions) || $dimensions['width'] !== 1080 || $dimensions['height'] !== 1920) {
        tb_api_respond(400, array('ok' => false, 'error' => 'invalid_story_dimensions'));
    }
    $directory = tb_story_directory(true);
    $path = tb_story_file_path($id);
    if ($path === false || $directory === false) {
        tb_api_respond(503, array('ok' => false, 'error' => 'story_storage_unavailable'));
    }
    $result = tb_update_store(function (&$store) use ($id, $image, $path, $ipKey) {
        $now = time();
        $found = tb_find_battle($store, $id);
        if ($found === false || tb_status($found[1], $now) === 'draft' ||
                tb_status($found[1], $now) === 'cancelled') {
            return array('ok' => true, 'status' => 404, 'response' => array('ok' => false, 'error' => 'battle_not_found'));
        }
        foreach ($store['battles'] as $index => $battle) {
            if (isset($battle['story_image']['expires_at']) &&
                    (int)$battle['story_image']['expires_at'] <= $now) {
                $expiredPath = tb_story_file_path($battle['id']);
                if ($expiredPath !== false && is_file($expiredPath)) {
                    @unlink($expiredPath);
                }
                unset($battle['story_image']);
                $store['battles'][$index] = $battle;
            }
        }
        $battle = $store['battles'][$found[0]];
        if (isset($battle['story_image']['expires_at']) &&
                (int)$battle['story_image']['expires_at'] > $now && is_file($path)) {
            return array('ok' => true, 'status' => 200, 'response' => array(
                'ok' => true,
                'story_url' => tb_story_url($id, $battle['story_image']['expires_at']),
                'expires_at' => (int)$battle['story_image']['expires_at']
            ));
        }
        if (!isset($store['story_rate']) || !is_array($store['story_rate'])) {
            $store['story_rate'] = array();
        }
        foreach ($store['story_rate'] as $rateKey => $attempts) {
            $validAttempts = array();
            if (is_array($attempts)) {
                foreach ($attempts as $stamp) {
                    if ((int)$stamp > $now - 3600) {
                        $validAttempts[] = (int)$stamp;
                    }
                }
            }
            if (count($validAttempts)) {
                $store['story_rate'][$rateKey] = $validAttempts;
            } else {
                unset($store['story_rate'][$rateKey]);
            }
        }
        $valid = isset($store['story_rate'][$ipKey]) ? $store['story_rate'][$ipKey] : array();
        if (count($valid) >= 6) {
            return array('ok' => true, 'status' => 429, 'response' => array('ok' => false, 'error' => 'rate_limited'));
        }
        $temporary = $path . '.tmp_' . md5(uniqid(mt_rand(), true));
        $written = @file_put_contents($temporary, $image, LOCK_EX);
        if ($written === false || $written !== strlen($image) || !@chmod($temporary, 0600) ||
                !@rename($temporary, $path)) {
            if (file_exists($temporary)) {
                @unlink($temporary);
            }
            return array('ok' => false, 'error' => 'story_storage_unavailable');
        }
        $expires = $now + 2592000;
        $battle['story_image'] = array('updated_at' => $now, 'expires_at' => $expires);
        $store['battles'][$found[0]] = $battle;
        $valid[] = $now;
        $store['story_rate'][$ipKey] = $valid;
        return array('ok' => true, 'status' => 200, 'response' => array(
            'ok' => true,
            'story_url' => tb_story_url($id, $expires),
            'expires_at' => $expires
        ));
    });
    if (empty($result['ok'])) {
        error_log('Track Battle Story upload failed: ' . (isset($result['error']) ? $result['error'] : 'storage_unavailable'));
        tb_api_respond(503, array('ok' => false, 'error' => 'story_storage_unavailable'));
    }
    tb_api_respond(isset($result['status']) ? (int)$result['status'] : 500,
        isset($result['response']) ? $result['response'] : array('ok' => false, 'error' => 'story_upload_failed'));
}
$choice = isset($input['choice']) ? (string)$input['choice'] : '';
if ($id === '' || !in_array($choice, array('a', 'b'), true)) {
    tb_api_respond(400, array('ok' => false, 'error' => 'invalid_vote'));
}
$identityKey = $identity;
$identityParts = tb_identity_parts($identityKey);
$result = tb_update_store(function (&$store) use ($id, $choice, $identityKey, $identityParts, $ipKey) {
    $now = time();
    foreach ($store['rate'] as $key => $timestamps) {
        $valid = array();
        if (is_array($timestamps)) {
            foreach ($timestamps as $stamp) {
                if ((int)$stamp > $now - 3600) {
                    $valid[] = (int)$stamp;
                }
            }
        }
        if (count($valid)) {
            $store['rate'][$key] = $valid;
        } else {
            unset($store['rate'][$key]);
        }
    }
    $attempts = isset($store['rate'][$ipKey]) && is_array($store['rate'][$ipKey]) ? $store['rate'][$ipKey] : array();
    if (count($attempts) >= 20) {
        return array('ok' => true, 'status' => 429, 'response' => array('ok' => false, 'error' => 'rate_limited'));
    }
    $store['rate'][$ipKey][] = $now;
    $found = tb_find_battle($store, $id);
    if ($found === false) {
        return array('ok' => true, 'status' => 404, 'response' => array('ok' => false, 'error' => 'battle_not_found'));
    }
    $index = $found[0];
    $battle = $found[1];
    if (tb_status($battle, $now) !== 'active') {
        return array('ok' => true, 'status' => 409, 'response' => array('ok' => false, 'error' => 'voting_closed'));
    }
    if (!isset($battle['votes']) || !is_array($battle['votes'])) {
        $battle['votes'] = array();
    }
    foreach ($battle['votes'] as $vote) {
        $aliases = isset($vote['identity_aliases']) && is_array($vote['identity_aliases']) ?
            $vote['identity_aliases'] : (isset($vote['identity']) ? array($vote['identity']) : array());
        foreach ($identityParts as $candidateIdentity) {
            if (in_array($candidateIdentity, $aliases, true)) {
                return array('ok' => true, 'status' => 409, 'response' => array('ok' => false, 'error' => 'already_voted'));
            }
        }
    }
    $battle['votes'][] = array(
        'identity' => $identityKey,
        'identity_aliases' => $identityParts,
        'track' => $choice,
        'created_at' => $now
    );
    $store['battles'][$index] = $battle;
    return array(
        'ok' => true,
        'status' => 200,
        'response' => array('ok' => true, 'battle' => tb_public_battle($battle, $identityKey))
    );
});
if (empty($result['ok'])) {
    tb_api_respond(503, array('ok' => false, 'error' => isset($result['error']) ? $result['error'] : 'storage_unavailable'));
}
$status = isset($result['status']) ? (int)$result['status'] : 500;
$payload = isset($result['response']) ? $result['response'] : array('ok' => false, 'error' => 'vote_failed');
tb_api_respond($status, $payload);
