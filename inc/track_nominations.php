<?php
require_once dirname(__FILE__) . '/track_battles.php';

function tn_empty_store()
{
    return array('tracks' => array(), 'search_rate' => array(), 'nomination_rate' => array());
}

function tn_store_update($callback)
{
    $directory = tb_storage_directory(true);
    if ($directory === false) {
        return array('ok' => false, 'error' => 'storage_unavailable');
    }
    $path = $directory . '/nominations.json';
    $lock = @fopen($directory . '/nominations.lock', 'c');
    if (!$lock || !@flock($lock, LOCK_EX)) {
        if ($lock) {
            fclose($lock);
        }
        return array('ok' => false, 'error' => 'storage_unavailable');
    }
    $contents = is_file($path) ? @file_get_contents($path) : '';
    if ($contents === false) {
        @flock($lock, LOCK_UN);
        fclose($lock);
        return array('ok' => false, 'error' => 'storage_unavailable');
    }
    $store = $contents === '' ? tn_empty_store() : json_decode($contents, true);
    if (!is_array($store) || !isset($store['tracks']) || !is_array($store['tracks'])) {
        @flock($lock, LOCK_UN);
        fclose($lock);
        return array('ok' => false, 'error' => 'storage_corrupt');
    }
    foreach (array('search_rate', 'nomination_rate') as $key) {
        if (!isset($store[$key]) || !is_array($store[$key])) {
            $store[$key] = array();
        }
    }
    $arguments = array(&$store);
    $result = call_user_func_array($callback, $arguments);
    if (!is_array($result) || empty($result['ok'])) {
        @flock($lock, LOCK_UN);
        fclose($lock);
        return is_array($result) ? $result : array('ok' => false, 'error' => 'update_failed');
    }
    if (!empty($result['unchanged'])) {
        @flock($lock, LOCK_UN);
        fclose($lock);
        return $result;
    }
    $json = json_encode($store);
    $temporary = $path . '.tmp_' . md5(uniqid(mt_rand(), true));
    $written = $json === false ? false : @file_put_contents($temporary, $json, LOCK_EX);
    if ($written === false || $written !== strlen($json) || !@chmod($temporary, 0600) ||
            !@rename($temporary, $path)) {
        if (file_exists($temporary)) {
            @unlink($temporary);
        }
        @flock($lock, LOCK_UN);
        fclose($lock);
        return array('ok' => false, 'error' => 'storage_unavailable');
    }
    @flock($lock, LOCK_UN);
    fclose($lock);
    return $result;
}

function tn_track_id($source)
{
    return hash('sha256', strtolower(trim((string)$source)));
}

function tn_normalize($value)
{
    $value = (string)$value;
    $value = strtr((string)$value, array(
        "\xE2\x80\x90" => '-',
        "\xE2\x80\x91" => '-',
        "\xE2\x80\x92" => '-',
        "\xE2\x80\x93" => '-',
        "\xE2\x80\x94" => '-',
        "\xE2\x88\x92" => '-'
    ));
    $normalized = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $value);
    if ($normalized === null) {
        $normalized = preg_replace('/[^A-Za-z0-9]+/', ' ', $value);
    }
    $value = $normalized;
    $value = preg_replace('/\s+/', ' ', trim($value));
    return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
}

function tn_catalog_tracks()
{
    $catalog = tb_track_catalog(0);
    if ($catalog === false) {
        return false;
    }
    $tracks = array();
    foreach ($catalog as $item) {
        $source = isset($item['source']) ? tb_clean_text($item['source'], 255) : '';
        if ($source === '') {
            continue;
        }
        $parts = preg_split('/\s+[-\x{2010}-\x{2015}\x{2212}]\s+/u', preg_replace('/\.mp3$/i', '', $source), 2);
        $artist = isset($parts[0]) ? tb_clean_text($parts[0], 120) : '';
        $title = isset($parts[1]) ? tb_clean_text($parts[1], 160) : tb_clean_text(preg_replace('/\.mp3$/i', '', $source), 160);
        $genre = isset($item['genre']) ? tb_clean_text($item['genre'], 60) : '';
        $trackPath = 'mp3_lradio/main/base/' . rawurlencode($genre !== '' ? $genre : 'trance') . '/';
        $tracks[] = array(
            'id' => tn_track_id($source),
            'source' => $source,
            'artist' => $artist,
            'title' => $title,
            'genre' => $genre,
            'cover' => 'assets/img/lugaradio_white.jpg',
            'preview_url' => '/' . $trackPath . rawurlencode($source),
            'waveform' => '/' . $trackPath . 'Waves/' . rawurlencode(preg_replace('/\.mp3$/i', '', $source)) . '.png'
        );
    }
    return $tracks;
}

function tn_rate_limit($kind, $rateKey, $limit, $window)
{
    $result = tn_store_update(function (&$store) use ($kind, $rateKey, $limit, $window) {
        $now = time();
        $attempts = isset($store[$kind][$rateKey]) && is_array($store[$kind][$rateKey]) ?
            $store[$kind][$rateKey] : array();
        $recent = array();
        foreach ($attempts as $stamp) {
            if ((int)$stamp > $now - $window) {
                $recent[] = (int)$stamp;
            }
        }
        if (count($recent) >= $limit) {
            $store[$kind][$rateKey] = $recent;
            return array('ok' => true, 'allowed' => false);
        }
        $recent[] = $now;
        $store[$kind][$rateKey] = $recent;
        foreach ($store[$kind] as $key => $stamps) {
            $valid = array();
            if (is_array($stamps)) {
                foreach ($stamps as $stamp) {
                    if ((int)$stamp > $now - $window) {
                        $valid[] = (int)$stamp;
                    }
                }
            }
            if ($valid) {
                $store[$kind][$key] = $valid;
            } else {
                unset($store[$kind][$key]);
            }
        }
        return array('ok' => true, 'allowed' => true);
    });
    if (empty($result['ok'])) {
        return null;
    }
    return !empty($result['allowed']);
}

function tn_search_tracks($query, $limit)
{
    $catalog = tn_catalog_tracks();
    if ($catalog === false) {
        return false;
    }
    $normalizedQuery = tn_normalize($query);
    $words = preg_split('/\s+/', $normalizedQuery);
    $words = array_values(array_filter($words, 'strlen'));
    $matches = array();
    foreach ($catalog as $track) {
        $artist = tn_normalize($track['artist']);
        $title = tn_normalize($track['title']);
        $combined = trim($artist . ' ' . $title);
        $score = 0;
        if ($title === $normalizedQuery) {
            $score = 1500;
        } else {
            $trackWords = preg_split('/\s+/', $combined);
            $matchedWords = 0;
            $wordScore = 0;
            foreach ($words as $word) {
                if ($word === '') {
                    continue;
                }
                $bestWordScore = tn_search_word_score($word, $trackWords);
                if ($bestWordScore > 0) {
                    $matchedWords++;
                    $wordScore += $bestWordScore;
                }
            }
            if ($matchedWords > 0) {
                $unmatchedWords = count($words) - $matchedWords;
                $score = 200 + $wordScore - ($unmatchedWords * 100);
                if (strpos($combined, $normalizedQuery) !== false) {
                    $score += 100;
                }
                if (strpos($title, $normalizedQuery) === 0) {
                    $score += 200;
                } elseif (strpos($artist, $normalizedQuery) === 0) {
                    $score += 150;
                }
            }
        }
        if ($score > 0) {
            $track['score'] = $score;
            $matches[] = $track;
        }
    }
    usort($matches, 'tn_sort_search_results');
    return array_slice($matches, 0, $limit);
}

function tn_search_word_score($queryWord, $trackWords)
{
    $best = 0;
    foreach ($trackWords as $trackWord) {
        if ($queryWord === $trackWord) {
            return 100;
        }
        if (strpos($trackWord, $queryWord) === 0) {
            $best = max($best, 80);
        } elseif (strpos($trackWord, $queryWord) !== false ||
                strpos($queryWord, $trackWord) === 0) {
            $best = max($best, 60);
        } elseif (strlen($queryWord) >= 5 && strlen($trackWord) >= 5 &&
                abs(strlen($queryWord) - strlen($trackWord)) <= 1 &&
                preg_match('/^[a-z0-9]+$/', $queryWord) &&
                preg_match('/^[a-z0-9]+$/', $trackWord) &&
                levenshtein($queryWord, $trackWord) <= 1) {
            $best = max($best, 35);
        }
    }
    return $best;
}

function tn_suggest_tracks($limit, $excludedIds)
{
    $catalog = tn_catalog_tracks();
    if ($catalog === false) {
        return false;
    }
    $available = array();
    foreach ($catalog as $track) {
        if (!isset($excludedIds[$track['id']])) {
            $available[] = $track;
        }
    }
    if (!$available) {
        return array();
    }
    usort($available, 'tn_sort_suggestions');
    return array_slice($available, 0, min((int)$limit, count($available)));
}

function tn_sort_suggestions($left, $right)
{
    $byArtist = strcasecmp($left['artist'], $right['artist']);
    return $byArtist !== 0 ? $byArtist : strcasecmp($left['title'], $right['title']);
}

function tn_sort_search_results($left, $right)
{
    if ($left['score'] === $right['score']) {
        $byArtist = strcasecmp($left['artist'], $right['artist']);
        return $byArtist !== 0 ? $byArtist : strcasecmp($left['title'], $right['title']);
    }
    return $left['score'] > $right['score'] ? -1 : 1;
}

function tn_find_catalog_track($id)
{
    if (!preg_match('/^[a-f0-9]{64}$/', (string)$id)) {
        return false;
    }
    $catalog = tn_catalog_tracks();
    if ($catalog === false) {
        return false;
    }
    foreach ($catalog as $track) {
        if (tn_track_id($track['source']) === $id) {
            return $track;
        }
    }
    return false;
}

function tn_submit($track, $identity)
{
    $parts = tb_identity_parts($identity);
    if (!$parts) {
        return array('ok' => false, 'error' => 'identity_unavailable');
    }
    $canonical = $parts[0];
    $result = tn_store_update(function (&$store) use ($track, $parts, $canonical) {
        $now = time();
        $id = $track['id'];
        $record = isset($store['tracks'][$id]) ? $store['tracks'][$id] : array(
            'id' => $id,
            'source' => $track['source'],
            'artist' => $track['artist'],
            'title' => $track['title'],
            'genre' => $track['genre'],
            'cover' => $track['cover'],
            'status' => 'pending',
            'approved' => false,
            'created_at' => $now,
            'first_nominated_at' => $now,
            'last_nominated_at' => $now,
            'updated_at' => $now,
            'supporters' => array(),
            'identity_aliases' => array(),
            'last_nominated' => array()
        );
        foreach ($parts as $identityPart) {
            if (isset($record['last_nominated'][$identityPart]) &&
                    (int)$record['last_nominated'][$identityPart] > $now - 604800) {
                return array('ok' => false, 'error' => 'duplicate_nomination');
            }
        }
        $record['last_nominated_at'] = $now;
        foreach ($parts as $identityPart) {
            if (isset($record['identity_aliases'][$identityPart])) {
                $canonical = $record['identity_aliases'][$identityPart];
                break;
            }
        }
        if (!isset($record['supporters'][$canonical])) {
            $record['supporters'][$canonical] = array('first_at' => $now, 'last_at' => $now);
        } else {
            $record['supporters'][$canonical]['last_at'] = $now;
        }
        foreach ($parts as $identityPart) {
            $record['identity_aliases'][$identityPart] = $canonical;
            $record['last_nominated'][$identityPart] = $now;
        }
        $record['updated_at'] = $now;
        $store['tracks'][$id] = $record;
        return array('ok' => true, 'message' => 'Thanks! Your track has been nominated.');
    });
    return $result;
}

function tn_admin_list()
{
    $directory = tb_storage_directory(false);
    if ($directory === false) {
        return array();
    }
    $path = $directory . '/nominations.json';
    $lock = @fopen($directory . '/nominations.lock', 'c');
    if (!$lock || !@flock($lock, LOCK_SH)) {
        if ($lock) {
            fclose($lock);
        }
        return false;
    }
    $contents = is_file($path) ? @file_get_contents($path) : '';
    @flock($lock, LOCK_UN);
    fclose($lock);
    if ($contents === false) {
        return false;
    }
    $store = $contents === '' ? tn_empty_store() : json_decode($contents, true);
    if (!is_array($store) || !isset($store['tracks']) || !is_array($store['tracks'])) {
        return false;
    }
    $items = array();
    foreach ($store['tracks'] as $record) {
        $supporters = isset($record['supporters']) && is_array($record['supporters']) ? $record['supporters'] : array();
        $items[] = array(
            'id' => $record['id'],
            'source' => $record['source'],
            'artist' => $record['artist'],
            'title' => $record['title'],
            'genre' => $record['genre'],
            'cover' => $record['cover'],
            'status' => isset($record['status']) ? $record['status'] : 'pending',
            'approved' => !empty($record['approved']),
            'created_at' => (int)$record['created_at'],
            'first_nominated_at' => isset($record['first_nominated_at']) ? (int)$record['first_nominated_at'] : (int)$record['created_at'],
            'last_nominated_at' => isset($record['last_nominated_at']) ? (int)$record['last_nominated_at'] : (int)$record['updated_at'],
            'updated_at' => (int)$record['updated_at'],
            'unique_nominations' => count($supporters),
            'battle_id' => isset($record['battle_id']) ? $record['battle_id'] : '',
            'queue_at' => isset($record['queue_at']) ? (int)$record['queue_at'] :
                (!empty($record['approved']) ? (int)$record['updated_at'] : 0)
        );
    }
    $queue = array();
    foreach ($items as $index => $item) {
        if (!empty($item['approved']) && in_array($item['status'], array('pending', 'shortlisted'), true)) {
            $queue[] = $index;
        }
    }
    usort($queue, function ($left, $right) use (&$items) {
        if ($items[$left]['queue_at'] === $items[$right]['queue_at']) {
            return strcmp($items[$left]['id'], $items[$right]['id']);
        }
        return $items[$left]['queue_at'] < $items[$right]['queue_at'] ? -1 : 1;
    });
    foreach ($queue as $position => $index) {
        $items[$index]['queue_position'] = $position + 1;
    }
    foreach ($items as $index => $item) {
        if (!isset($items[$index]['queue_position'])) {
            $items[$index]['queue_position'] = 0;
        }
    }
    usort($items, 'tn_sort_admin_items');
    return $items;
}

function tn_next_queued_track()
{
    $items = tn_admin_list();
    if ($items === false) {
        return false;
    }
    $next = null;
    foreach ($items as $item) {
        if ($item['queue_position'] > 0 &&
                ($next === null || $item['queue_position'] < $next['queue_position'])) {
            $next = $item;
        }
    }
    return $next;
}

function tn_sort_admin_items($left, $right)
{
    if ($left['unique_nominations'] === $right['unique_nominations']) {
        return $right['updated_at'] - $left['updated_at'];
    }
    return $left['unique_nominations'] > $right['unique_nominations'] ? -1 : 1;
}

function tn_set_status($id, $status)
{
    if (!preg_match('/^[a-f0-9]{64}$/', (string)$id) ||
            !in_array($status, array('pending', 'shortlisted', 'used', 'rejected'), true)) {
        return array('ok' => false, 'error' => 'invalid_nomination');
    }
    return tn_store_update(function (&$store) use ($id, $status) {
        if (!isset($store['tracks'][$id])) {
            return array('ok' => false, 'error' => 'nomination_not_found');
        }
        $current = isset($store['tracks'][$id]['status']) ? $store['tracks'][$id]['status'] : 'pending';
        if (($status === 'used' && !in_array($current, array('pending', 'shortlisted'), true)) ||
                ($status === 'pending' && $current !== 'rejected') ||
                ($status === 'shortlisted' && $current === 'used') ||
                ($status === 'rejected' && !in_array($current, array('pending', 'shortlisted'), true))) {
            return array('ok' => false, 'error' => 'invalid_status');
        }
        $store['tracks'][$id]['status'] = $status;
        if ($status === 'shortlisted') {
            $store['tracks'][$id]['approved'] = true;
            if (empty($store['tracks'][$id]['queue_at'])) {
                $store['tracks'][$id]['queue_at'] = time();
            }
        } elseif ($status === 'pending') {
            $store['tracks'][$id]['approved'] = false;
            unset($store['tracks'][$id]['queue_at']);
        } elseif ($status === 'rejected') {
            $store['tracks'][$id]['approved'] = false;
            unset($store['tracks'][$id]['queue_at']);
        }
        $store['tracks'][$id]['updated_at'] = time();
        return array('ok' => true);
    });
}

function tn_approve($id)
{
    if (!preg_match('/^[a-f0-9]{64}$/', (string)$id)) {
        return array('ok' => false, 'error' => 'invalid_nomination');
    }
    return tn_store_update(function (&$store) use ($id) {
        if (!isset($store['tracks'][$id])) {
            return array('ok' => false, 'error' => 'nomination_not_found');
        }
        if (!empty($store['tracks'][$id]['status']) && $store['tracks'][$id]['status'] !== 'pending') {
            return array('ok' => false, 'error' => 'invalid_status');
        }
        $store['tracks'][$id]['approved'] = true;
        if (empty($store['tracks'][$id]['queue_at'])) {
            $store['tracks'][$id]['queue_at'] = time();
        }
        $store['tracks'][$id]['updated_at'] = time();
        return array('ok' => true);
    });
}

function tn_delete($id)
{
    if (!preg_match('/^[a-f0-9]{64}$/', (string)$id)) {
        return array('ok' => false, 'error' => 'invalid_nomination');
    }
    return tn_store_update(function (&$store) use ($id) {
        if (!isset($store['tracks'][$id])) {
            return array('ok' => false, 'error' => 'nomination_not_found');
        }
        unset($store['tracks'][$id]);
        return array('ok' => true);
    });
}

function tn_mark_used($id, $battleId)
{
    if (!preg_match('/^[a-f0-9]{64}$/', (string)$id) ||
            !preg_match('/^[A-Za-z0-9_-]{1,80}$/', (string)$battleId)) {
        return array('ok' => false, 'error' => 'invalid_nomination');
    }
    return tn_store_update(function (&$store) use ($id, $battleId) {
        if (!isset($store['tracks'][$id])) {
            return array('ok' => false, 'error' => 'nomination_not_found');
        }
        if (isset($store['tracks'][$id]['status']) && $store['tracks'][$id]['status'] === 'used' &&
                isset($store['tracks'][$id]['battle_id']) && $store['tracks'][$id]['battle_id'] === $battleId) {
            return array('ok' => true, 'unchanged' => true);
        }
        $store['tracks'][$id]['status'] = 'used';
        $store['tracks'][$id]['battle_id'] = $battleId;
        $store['tracks'][$id]['updated_at'] = time();
        return array('ok' => true);
    });
}

function tn_admin_action($input)
{
    $action = isset($input['action']) ? (string)$input['action'] : '';
    $id = isset($input['nomination_id']) ? (string)$input['nomination_id'] : '';
    if ($action === 'nomination_approve') {
        return tn_approve($id);
    }
    if ($action === 'nomination_status') {
        $status = isset($input['status']) ? (string)$input['status'] : '';
        return tn_set_status($id, $status);
    }
    if ($action === 'nomination_delete') {
        return tn_delete($id);
    }
    return array('ok' => false, 'error' => 'unknown_action');
}
