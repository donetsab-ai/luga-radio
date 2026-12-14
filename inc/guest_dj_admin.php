<?php
// Admin-side Guest DJ handlers. Included by admin_tools.php AFTER admin authentication; never call directly.
require_once dirname(__FILE__) . '/guest_dj.php';

function gdj_admin_image_data($sub)
{
    if (empty($sub['image']) || !preg_match('/^gs[0-9]{6}[a-f0-9]{8}\.jpg$/', $sub['image'])) {
        return '';
    }
    $path = gdj_dir('uploads') . '/' . $sub['image'];
    if (!is_file($path) || filesize($path) > 4000000) {
        return '';
    }
    return 'data:image/jpeg;base64,' . base64_encode(file_get_contents($path));
}

function gdj_admin_detail($sub)
{
    unset($sub['ip_hash']);
    $dj = !empty($sub['dj_slug']) && gdj_is_slug($sub['dj_slug']) ? gdj_read_json(gdj_dj_path($sub['dj_slug'])) : null;
    $mix = !empty($sub['mix_slug']) && gdj_is_slug($sub['mix_slug']) ? gdj_read_json(gdj_mix_path($sub['mix_slug'])) : null;
    if ($dj) {
        unset($dj['email_hash']);
    }
    return array(
        'submission' => $sub,
        'image_data' => gdj_admin_image_data($sub),
        'dj' => $dj,
        'mix' => $mix,
        'dj_url' => $dj ? gdj_dj_url($dj['slug']) : '',
        'mix_url_public' => $mix ? gdj_mix_url($mix['slug']) : '',
        'mail' => array(
            'approved' => gdj_mail_template('approved', $sub),
            'rejected' => gdj_mail_template('rejected', $sub)
        ),
        'genres' => gdj_genres(),
        'statuses' => gdj_statuses()
    );
}

function gdj_admin_get($section)
{
    if ($section === 'guest_submissions') {
        $status = isset($_GET['status']) ? (string)$_GET['status'] : '';
        $genre = isset($_GET['genre']) ? (string)$_GET['genre'] : '';
        $from = isset($_GET['from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['from']) ? strtotime($_GET['from'] . ' 00:00:00 UTC') : 0;
        $to = isset($_GET['to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['to']) ? strtotime($_GET['to'] . ' 23:59:59 UTC') : 0;
        $q = isset($_GET['q']) ? strtolower(gdj_clean_text($_GET['q'], 80, false)) : '';
        $counts = array();
        $items = array();
        foreach (gdj_all_submissions() as $sub) {
            $st = isset($sub['status']) ? $sub['status'] : 'pending';
            $counts[$st] = isset($counts[$st]) ? $counts[$st] + 1 : 1;
            if ($status !== '' && $st !== $status) {
                continue;
            }
            if ($genre !== '' && $sub['genre'] !== $genre) {
                continue;
            }
            if (($from && $sub['created'] < $from) || ($to && $sub['created'] > $to)) {
                continue;
            }
            if ($q !== '' && strpos(strtolower($sub['name'] . ' ' . $sub['title']), $q) === false) {
                continue;
            }
            $items[] = array('id' => $sub['id'], 'created' => (int)$sub['created'], 'status' => $st, 'name' => $sub['name'],
                'title' => $sub['title'], 'genre' => $sub['genre'], 'country' => $sub['country']);
            if (count($items) >= 300) {
                break;
            }
        }
        return array(200, array('ok' => true, 'items' => $items, 'counts' => $counts, 'genres' => gdj_genres(), 'statuses' => gdj_statuses()));
    }
    if ($section === 'guest_submission') {
        $sub = gdj_get_submission(isset($_GET['id']) ? (string)$_GET['id'] : '');
        if (!$sub) {
            return array(404, array('ok' => false, 'error' => 'submission_not_found'));
        }
        $detail = gdj_admin_detail($sub);
        $detail['ok'] = true;
        return array(200, $detail);
    }
    return null;
}

function gdj_admin_clean_socials($value)
{
    $out = array();
    if (!is_array($value)) {
        return $out;
    }
    $keys = gdj_social_keys();
    foreach ($keys as $key => $label) {
        $url = isset($value[$key]) ? gdj_clean_text($value[$key], 300, false) : '';
        if ($url !== '' && gdj_valid_url($url, false)) {
            $out[$key] = $url;
        }
    }
    return $out;
}

function gdj_admin_unique_slug($base, $pathFn, $emailHash)
{
    $slug = $base;
    $n = 2;
    while (true) {
        $existing = gdj_read_json(call_user_func($pathFn, $slug));
        if (!$existing || ($emailHash !== '' && isset($existing['email_hash']) && $existing['email_hash'] === $emailHash)) {
            return $slug;
        }
        $slug = substr($base, 0, 55) . '-' . $n;
        $n++;
    }
}

function gdj_admin_copy_image($sub, $slug)
{
    if (empty($sub['image']) || !preg_match('/^gs[0-9]{6}[a-f0-9]{8}\.jpg$/', $sub['image'])) {
        return '';
    }
    $source = gdj_dir('uploads') . '/' . $sub['image'];
    $file = $slug . '.jpg';
    if (!is_file($source) || !@copy($source, gdj_public_dir() . '/' . $file)) {
        return '';
    }
    return $file;
}

function gdj_admin_bad($error)
{
    return array(400, array('ok' => false, 'error' => $error));
}

function gdj_admin_post($action, $input, $admin)
{
    if (strpos($action, 'gdj_') !== 0) {
        return null;
    }
    $sub = gdj_get_submission(isset($input['id']) ? (string)$input['id'] : '');
    if (!$sub) {
        return array(404, array('ok' => false, 'error' => 'submission_not_found'));
    }
    $user = isset($admin['username']) ? $admin['username'] : 'admin';
    $notePush = function ($text) use (&$sub, $user) {
        $sub['notes'][] = array('time' => time(), 'user' => $user, 'text' => $text, 'system' => true);
    };

    if ($action === 'gdj_update') {
        $list = array('name' => 80, 'country' => 60, 'title' => 120, 'genre' => 40, 'duration' => 10, 'mix_url' => 500);
        foreach ($list as $key => $max) {
            if (isset($input[$key])) {
                $sub[$key] = gdj_clean_text($input[$key], $max, false);
            }
        }
        if (isset($input['email'])) {
            $email = strtolower(gdj_clean_text($input['email'], 254, false));
            if (!gdj_valid_email($email)) {
                return gdj_admin_bad('invalid_email');
            }
            $sub['email'] = $email;
        }
        if (isset($input['description'])) {
            $sub['description'] = gdj_clean_text($input['description'], 1500, true);
        }
        if (isset($input['tracklist'])) {
            $sub['tracklist'] = gdj_clean_text($input['tracklist'], 5000, true);
        }
        if (isset($input['socials'])) {
            $sub['socials'] = gdj_admin_clean_socials($input['socials']);
        }
        if ($sub['name'] === '' || $sub['title'] === '' || !in_array($sub['genre'], gdj_genres(), true) || !gdj_valid_url($sub['mix_url'], false) ||
                ($sub['duration'] !== '' && !ctype_digit($sub['duration']))) {
            return gdj_admin_bad('invalid_submission');
        }
        $notePush('Submission edited');
    } elseif ($action === 'gdj_status') {
        $status = isset($input['status']) ? (string)$input['status'] : '';
        $allowed = array('pending', 'review', 'approved', 'rejected');
        if (!in_array($status, $allowed, true)) {
            return gdj_admin_bad('invalid_status');
        }
        if ($sub['status'] === 'published') {
            return gdj_admin_bad('unpublish_first');
        }
        $sub['status'] = $status;
        $notePush('Status changed to ' . $status);
    } elseif ($action === 'gdj_note') {
        $text = gdj_clean_text(isset($input['text']) ? $input['text'] : '', 1000, true);
        if ($text === '') {
            return gdj_admin_bad('empty_note');
        }
        $sub['notes'][] = array('time' => time(), 'user' => $user, 'text' => $text);
    } elseif ($action === 'gdj_profile_save') {
        if ($sub['status'] !== 'approved' && $sub['status'] !== 'published') {
            return gdj_admin_bad('approve_first');
        }
        $emailHash = gdj_hash($sub['email']);
        $slug = !empty($sub['dj_slug']) ? $sub['dj_slug'] : gdj_admin_unique_slug(gdj_slug($sub['name']), 'gdj_dj_path', $emailHash);
        $dj = gdj_read_json(gdj_dj_path($slug));
        if (!$dj) {
            $dj = array('slug' => $slug, 'created' => time(), 'image' => '');
        }
        $dj['email_hash'] = $emailHash;
        $dj['name'] = gdj_clean_text(isset($input['name']) ? $input['name'] : $sub['name'], 80, false);
        $dj['country'] = gdj_clean_text(isset($input['country']) ? $input['country'] : $sub['country'], 60, false);
        $dj['bio'] = gdj_clean_text(isset($input['bio']) ? $input['bio'] : '', 1500, true);
        $genres = array();
        if (isset($input['genres']) && is_array($input['genres'])) {
            foreach ($input['genres'] as $g) {
                if (in_array($g, gdj_genres(), true)) {
                    $genres[] = $g;
                }
            }
        }
        $dj['genres'] = $genres;
        $dj['socials'] = gdj_admin_clean_socials(isset($input['socials']) ? $input['socials'] : $sub['socials']);
        if ($dj['name'] === '') {
            return gdj_admin_bad('invalid_profile');
        }
        if (!empty($input['use_image'])) {
            $copied = gdj_admin_copy_image($sub, 'dj-' . $slug);
            if ($copied === '') {
                return gdj_admin_bad('image_unavailable');
            }
            $dj['image'] = $copied;
        }
        $dj['public'] = !empty($input['public']);
        $dj['updated'] = time();
        if (!gdj_write_json(gdj_dj_path($slug), $dj)) {
            return array(503, array('ok' => false, 'error' => 'storage_failed'));
        }
        $sub['dj_slug'] = $slug;
        $notePush('DJ profile saved (' . ($dj['public'] ? 'public' : 'hidden') . ')');
    } elseif ($action === 'gdj_publish') {
        if ($sub['status'] !== 'approved' && $sub['status'] !== 'published') {
            return gdj_admin_bad('approve_first');
        }
        $dj = !empty($sub['dj_slug']) ? gdj_read_json(gdj_dj_path($sub['dj_slug'])) : null;
        if (!$dj || empty($dj['public'])) {
            return gdj_admin_bad('profile_required');
        }
        $audio = gdj_clean_text(isset($input['audio_url']) ? $input['audio_url'] : '', 500, false);
        $audioOk = !empty($input['audio_confirmed']);
        $broadcastOk = !empty($input['broadcast_confirmed']);
        if ($audio !== '' && (!gdj_valid_url($audio, true) || !$audioOk || !$broadcastOk)) {
            return gdj_admin_bad('audio_not_confirmed');
        }
        $external = gdj_clean_text(isset($input['external_url']) ? $input['external_url'] : $sub['mix_url'], 500, false);
        if ($external !== '' && !gdj_valid_url($external, false)) {
            return gdj_admin_bad('invalid_external_url');
        }
        $title = gdj_clean_text(isset($input['title']) ? $input['title'] : $sub['title'], 120, false);
        $genre = isset($input['genre']) ? (string)$input['genre'] : $sub['genre'];
        $duration = isset($input['duration']) ? gdj_clean_text($input['duration'], 10, false) : $sub['duration'];
        if ($title === '' || !in_array($genre, gdj_genres(), true) || ($duration !== '' && !ctype_digit($duration))) {
            return gdj_admin_bad('invalid_mix');
        }
        $slug = !empty($sub['mix_slug']) ? $sub['mix_slug'] : gdj_admin_unique_slug(gdj_slug($dj['slug'] . '-' . $title), 'gdj_mix_path', '');
        $mix = gdj_read_json(gdj_mix_path($slug));
        if (!$mix) {
            $mix = array('slug' => $slug, 'submission_id' => $sub['id'], 'published_at' => time(), 'image' => '');
        }
        $mix['dj_slug'] = $dj['slug'];
        $mix['title'] = $title;
        $mix['genre'] = $genre;
        $mix['duration'] = (int)$duration;
        $mix['description'] = gdj_clean_text(isset($input['description']) ? $input['description'] : $sub['description'], 1500, true);
        $mix['tracklist'] = gdj_clean_text(isset($input['tracklist']) ? $input['tracklist'] : $sub['tracklist'], 5000, true);
        $mix['audio_url'] = $audio;
        $mix['audio_confirmed'] = $audio !== '' && $audioOk;
        $mix['broadcast_confirmed'] = $audio !== '' && $broadcastOk;
        $mix['external_url'] = $external;
        if (!empty($input['use_image'])) {
            $copied = gdj_admin_copy_image($sub, 'mx-' . $slug);
            if ($copied === '') {
                return gdj_admin_bad('image_unavailable');
            }
            $mix['image'] = $copied;
        }
        $mix['published'] = true;
        $mix['updated'] = time();
        if (!gdj_write_json(gdj_mix_path($slug), $mix)) {
            return array(503, array('ok' => false, 'error' => 'storage_failed'));
        }
        $sub['mix_slug'] = $slug;
        $sub['status'] = 'published';
        $notePush('Mix published');
    } elseif ($action === 'gdj_unpublish') {
        $mix = !empty($sub['mix_slug']) ? gdj_read_json(gdj_mix_path($sub['mix_slug'])) : null;
        if ($mix) {
            $mix['published'] = false;
            $mix['updated'] = time();
            gdj_write_json(gdj_mix_path($sub['mix_slug']), $mix);
        }
        $sub['status'] = 'approved';
        $notePush('Mix unpublished');
    } else {
        return array(400, array('ok' => false, 'error' => 'unknown_action'));
    }

    if (!gdj_save_submission($sub)) {
        return array(503, array('ok' => false, 'error' => 'storage_failed'));
    }
    $detail = gdj_admin_detail($sub);
    $detail['ok'] = true;
    return array(200, $detail);
}
