<?php
// SEO helpers and read-only catalogue access for LUGA RADIO. Compatible with PHP 5.3.
// Only whitelisted public data files are read: main.txt, air_base.txt, base.txt, top40.txt.

if (!defined('LR_BASE_URL')) {
    define('LR_BASE_URL', 'https://www.lradio.in');
}
if (!defined('LR_MEDIA_URL')) {
    define('LR_MEDIA_URL', 'https://lradio.in');
}

function lr_h($value)
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function lr_root()
{
    $script = isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '/index.php';
    $root = rtrim(dirname($script), '/\\');
    return ($root === '' || $root === '.') ? '/' : $root . '/';
}

function lr_utf8($text)
{
    if (preg_match('//u', $text)) {
        return $text;
    }
    return function_exists('utf8_encode') ? utf8_encode($text) : $text;
}

function lr_lower($text)
{
    return function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
}

function lr_length($text)
{
    return function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
}

function lr_substr($text, $length)
{
    return function_exists('mb_substr') ? mb_substr($text, 0, $length, 'UTF-8') : substr($text, 0, $length);
}

function lr_truncate($text, $max)
{
    $text = trim(preg_replace('/\s+/', ' ', $text));
    if (lr_length($text) <= $max) {
        return $text;
    }
    $cut = lr_substr($text, $max - 1);
    $space = strrpos($cut, ' ');
    if ($space !== false && $space > $max * 0.6) {
        $cut = substr($cut, 0, $space);
    }
    return rtrim($cut, " ,;:.-") . '…';
}

function lr_plain($html)
{
    $html = preg_replace('/<br\s*\/?>/i', "\n", $html);
    $html = html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8');
    return trim($html);
}

function lr_data_dirs()
{
    $dirs = array();
    if (!empty($_SERVER['DOCUMENT_ROOT'])) {
        $dirs[] = rtrim($_SERVER['DOCUMENT_ROOT'], '/\\') . '/data/';
    }
    $here = dirname(dirname(__FILE__));
    $dirs[] = $here . '/data/';
    $dirs[] = $here . '/OLD/data/';
    return $dirs;
}

function lr_data_file($name)
{
    $allowed = array('main.txt', 'air_base.txt', 'base.txt', 'top40.txt', 'signatures.txt', 'tracks.txt');
    if (!in_array($name, $allowed, true)) {
        return '';
    }
    $dirs = lr_data_dirs();
    foreach ($dirs as $dir) {
        if (is_file($dir . $name)) {
            return $dir . $name;
        }
    }
    return '';
}

function lr_read_rows($name, $minimumFields)
{
    $file = lr_data_file($name);
    if ($file === '') {
        return null;
    }
    $text = @file_get_contents($file);
    if ($text === false) {
        return null;
    }
    return lr_parse_rows($text, $minimumFields);
}

function lr_parse_rows($text, $minimumFields)
{
    $text = lr_utf8(preg_replace('/^\xEF\xBB\xBF/', '', $text));
    $rows = array();
    $lines = preg_split('/\r\n|\n|\r/', $text);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || substr($line, 0, 1) === '#') {
            continue;
        }
        $fields = explode('|', $line);
        if (count($fields) < $minimumFields) {
            continue;
        }
        $rows[] = $fields;
    }
    return $rows;
}

function lr_catalogue_rows()
{
    static $loaded = false;
    static $rows = null;
    if (!$loaded) {
        $loaded = true;
        $rows = lr_read_rows('base.txt', 4);
        if (!$rows) {
            // Some installations serve the catalogue from the media host.
            $url = LR_MEDIA_URL . '/data/base.txt';
            $context = stream_context_create(array('http' => array('timeout' => 3)));
            $text = @file_get_contents($url, false, $context);
            if ($text === false && function_exists('curl_init')) {
                $request = curl_init($url);
                curl_setopt($request, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($request, CURLOPT_TIMEOUT, 3);
                curl_setopt($request, CURLOPT_FAILONERROR, true);
                $text = curl_exec($request);
                curl_close($request);
            }
            if ($text !== false) {
                $rows = lr_parse_rows($text, 4);
            }
        }
        if ($rows) {
            $rows = lr_catalogue_active_rows($rows);
        }
    }
    return $rows;
}

// base.txt row layout: name|likes|added|genre|flag. Records whose mp3 disappeared from the server
// are kept (likes survive) but flagged "inactive" by the admin "Update Base" scan; such tracks are
// skipped by rotation, search, the chart and the cover finder until the admin reactivates them.
function lr_row_inactive($fields)
{
    return isset($fields[4]) && trim($fields[4]) === 'inactive';
}

function lr_catalogue_active_rows($rows)
{
    $active = array();
    foreach ($rows as $fields) {
        if (!lr_row_inactive($fields)) {
            $active[] = $fields;
        }
    }
    return $active;
}


function lr_sort_episodes($a, $b)
{
    if ($a['date'] === $b['date']) {
        return strcmp($a['title'], $b['title']);
    }
    return ($a['date'] > $b['date']) ? -1 : 1;
}

// Returns null when the catalogue is unavailable, otherwise all episodes (newest first).
function lr_episodes()
{
    static $cache = false;
    if ($cache !== false) {
        return $cache;
    }
    $rows = lr_read_rows('main.txt', 3);
    if ($rows === null) {
        $cache = null;
        return $cache;
    }
    $episodes = array();
    foreach ($rows as $fields) {
        $name = trim($fields[0]);
        if (!preg_match('/\.mp3$/i', $name)) {
            continue;
        }
        $title = preg_replace('/\.mp3$/i', '', $name);
        $parts = explode(' - ', $title);
        $artist = trim($parts[0]);
        $episodes[] = array(
            'name' => $name,
            'title' => $title,
            'likes' => (int)$fields[1],
            'date' => (int)$fields[2],
            'artist' => ($artist !== '') ? $artist : 'LUGA RADIO',
            'removed' => (isset($fields[4]) && trim($fields[4]) === 'removed'),
            'url' => LR_MEDIA_URL . '/mp3_lradio/main/podcast/' . rawurlencode($name)
        );
    }
    usort($episodes, 'lr_sort_episodes');
    $cache = $episodes;
    return $cache;
}

function lr_public_episodes()
{
    $all = lr_episodes();
    if ($all === null) {
        return null;
    }
    $public = array();
    foreach ($all as $episode) {
        if (!$episode['removed']) {
            $public[] = $episode;
        }
    }
    return $public;
}

// Returns null when the catalogue is unavailable, false when the episode does not exist.
function lr_find_episode($title)
{
    $list = lr_public_episodes();
    if ($list === null) {
        return null;
    }
    $needle = lr_lower(preg_replace('/\.mp3$/i', '', trim($title)));
    foreach ($list as $episode) {
        if (lr_lower($episode['title']) === $needle) {
            return $episode;
        }
    }
    return false;
}

// Returns null when the schedule is unavailable, otherwise active shows.
function lr_shows()
{
    static $cache = false;
    if ($cache !== false) {
        return $cache;
    }
    $rows = lr_read_rows('air_base.txt', 9);
    if ($rows === null) {
        $cache = null;
        return $cache;
    }
    $shows = array();
    foreach ($rows as $fields) {
        if ($fields[4] !== '1' && $fields[5] !== '1' && $fields[6] !== '1' && $fields[7] !== '1') {
            continue;
        }
        $shows[] = array(
            'day' => (int)$fields[0],
            'time' => trim($fields[1]),
            'title' => trim($fields[2]),
            'author' => trim($fields[3]),
            'description' => lr_plain($fields[8])
        );
    }
    $cache = $shows;
    return $cache;
}

function lr_unique_shows()
{
    $shows = lr_shows();
    if ($shows === null) {
        return null;
    }
    $unique = array();
    foreach ($shows as $show) {
        $key = lr_lower($show['author'] . '|' . $show['title']);
        if (!isset($unique[$key])) {
            $unique[$key] = $show;
        }
    }
    return array_values($unique);
}

function lr_episode_matches_show($episode, $show)
{
    $author = lr_lower($show['author']);
    $showTitle = lr_lower(trim($show['title']));
    $title = lr_lower($episode['title']);
    if ($author === '') {
        return false;
    }
    if ($author === 'dj grom cy') {
        return strpos($title, $showTitle !== '' ? $showTitle : 'retro electro') !== false;
    }
    if (strpos($title, $author) !== 0) {
        return false;
    }
    // Episodes of a more specific author (e.g. "DJ Grom CY") do not belong to "DJ Grom".
    $allShows = lr_unique_shows();
    if ($allShows !== null) {
        foreach ($allShows as $other) {
            $otherAuthor = lr_lower($other['author']);
            if (strlen($otherAuthor) > strlen($author) && strpos($otherAuthor, $author) !== false
                && strpos($title, $otherAuthor) !== false) {
                return false;
            }
        }
    }
    // When one author hosts several shows, the episode must also name the show.
    if ($showTitle !== '' && lr_author_show_count($author) > 1) {
        return strpos($title, $showTitle) !== false;
    }
    return true;
}

function lr_author_show_count($author)
{
    $shows = lr_unique_shows();
    $count = 0;
    if ($shows === null) {
        return $count;
    }
    foreach ($shows as $show) {
        if (lr_lower($show['author']) === $author) {
            $count++;
        }
    }
    return $count;
}

function lr_show_episodes($show)
{
    $list = lr_public_episodes();
    $matches = array();
    if ($list === null) {
        return $matches;
    }
    foreach ($list as $episode) {
        if (lr_episode_matches_show($episode, $show)) {
            $matches[] = $episode;
        }
    }
    return $matches;
}

function lr_match_show_for_episode($episode)
{
    $shows = lr_unique_shows();
    if ($shows === null) {
        return null;
    }
    foreach ($shows as $show) {
        if (lr_episode_matches_show($episode, $show)) {
            return $show;
        }
    }
    return null;
}

// Returns null when the schedule is unavailable, false when no show matches.
function lr_find_show($author, $title)
{
    $shows = lr_unique_shows();
    if ($shows === null) {
        return null;
    }
    $authorKey = lr_lower(trim($author));
    $titleKey = lr_lower(trim($title));
    $byAuthor = array();
    foreach ($shows as $show) {
        if (lr_lower($show['author']) === $authorKey) {
            if ($titleKey !== '' && lr_lower($show['title']) === $titleKey) {
                return $show;
            }
            $byAuthor[] = $show;
        }
    }
    return count($byAuthor) ? $byAuthor[0] : false;
}

function lr_find_track($value, $allowFiles = false)
{
    $needle = lr_lower(preg_replace('/\.mp3$/i', '', trim($value)));
    if ($needle === '') {
        return false;
    }
    
    // Exact match in base catalogue
    $base = lr_catalogue_rows();
    if ($base !== null) {
        foreach ($base as $fields) {
            $name = trim($fields[0]);
            $catalogName = lr_lower(preg_replace('/\.mp3$/i', '', $name));
            if ($catalogName === $needle) {
                return array('name' => $name, 'title' => preg_replace('/\.mp3$/i', '', $name), 'style' => trim($fields[3]), 'likes' => (int) trim($fields[1]), 'catalogue' => true);
            }
        }
    }
    
    // Exact match in top40 chart
    $chart = lr_read_rows('top40.txt', 4);
    if ($chart !== null) {
        foreach ($chart as $fields) {
            $name = trim($fields[1]);
            $catalogName = lr_lower(preg_replace('/\.mp3$/i', '', $name));
            if ($catalogName === $needle) {
                return array('name' => $name, 'title' => preg_replace('/\.mp3$/i', '', $name), 'style' => trim($fields[3]), 'likes' => (int) trim($fields[0]));
            }
        }
    }
    
    // Fuzzy match: normalize and compare parts (for live metadata variations)
    // Extract artist and title from needle for better matching
    $needle_parts = explode(' - ', $needle);
    $needle_artist = isset($needle_parts[0]) ? trim($needle_parts[0]) : '';
    $needle_title = isset($needle_parts[1]) ? trim($needle_parts[1]) : (isset($needle_parts[0]) ? trim($needle_parts[0]) : '');
    
    // Try fuzzy matching in base catalogue
    if ($base !== null && ($needle_artist !== '' || $needle_title !== '')) {
        foreach ($base as $fields) {
            $name = trim($fields[0]);
            $catalogName = lr_lower(preg_replace('/\.mp3$/i', '', $name));
            $cat_parts = explode(' - ', $catalogName);
            $cat_artist = isset($cat_parts[0]) ? trim($cat_parts[0]) : '';
            $cat_title = isset($cat_parts[1]) ? trim($cat_parts[1]) : (isset($cat_parts[0]) ? trim($cat_parts[0]) : '');
            
            // Try different matching strategies
            // Strategy 1: Same artist and title (normalized, punctuation removed)
            if (($needle_artist !== '' && $cat_artist !== '' && lr_similar_ratio($needle_artist, $cat_artist) > 0.85) &&
                ($needle_title !== '' && $cat_title !== '' && lr_similar_ratio($needle_title, $cat_title) > 0.85)) {
                return array('name' => $name, 'title' => preg_replace('/\.mp3$/i', '', $name), 'style' => trim($fields[3]), 'likes' => (int) trim($fields[1]), 'catalogue' => true);
            }
            
            // Strategy 2: Title similarity (useful when artist not provided)
            if ($needle_title !== '' && $cat_title !== '' && lr_similar_ratio($needle_title, $cat_title) > 0.90) {
                // But only if artist also partially matches or is not critical
                if ($needle_artist === '' || stripos($catalogName, $needle_artist) !== false) {
                    return array('name' => $name, 'title' => preg_replace('/\.mp3$/i', '', $name), 'style' => trim($fields[3]), 'likes' => (int) trim($fields[1]), 'catalogue' => true);
                }
            }
            
            // Strategy 3: Check if entire needle is substring of catalogue name (for missing artist)
            if (stripos($catalogName, $needle) !== false && lr_length($needle) > 5) {
                return array('name' => $name, 'title' => preg_replace('/\.mp3$/i', '', $name), 'style' => trim($fields[3]), 'likes' => (int) trim($fields[1]), 'catalogue' => true);
            }
        }
    }
    
    // Try fuzzy matching in top40 chart
    if ($chart !== null && ($needle_artist !== '' || $needle_title !== '')) {
        foreach ($chart as $fields) {
            $name = trim($fields[1]);
            $catalogName = lr_lower(preg_replace('/\.mp3$/i', '', $name));
            $cat_parts = explode(' - ', $catalogName);
            $cat_artist = isset($cat_parts[0]) ? trim($cat_parts[0]) : '';
            $cat_title = isset($cat_parts[1]) ? trim($cat_parts[1]) : (isset($cat_parts[0]) ? trim($cat_parts[0]) : '');
            
            // Same matching strategies as above
            if (($needle_artist !== '' && $cat_artist !== '' && lr_similar_ratio($needle_artist, $cat_artist) > 0.85) &&
                ($needle_title !== '' && $cat_title !== '' && lr_similar_ratio($needle_title, $cat_title) > 0.85)) {
                return array('name' => $name, 'title' => preg_replace('/\.mp3$/i', '', $name), 'style' => trim($fields[3]), 'likes' => (int) trim($fields[0]));
            }
            
            if ($needle_title !== '' && $cat_title !== '' && lr_similar_ratio($needle_title, $cat_title) > 0.90) {
                if ($needle_artist === '' || stripos($catalogName, $needle_artist) !== false) {
                    return array('name' => $name, 'title' => preg_replace('/\.mp3$/i', '', $name), 'style' => trim($fields[3]), 'likes' => (int) trim($fields[0]));
                }
            }
            
            if (stripos($catalogName, $needle) !== false && lr_length($needle) > 5) {
                return array('name' => $name, 'title' => preg_replace('/\.mp3$/i', '', $name), 'style' => trim($fields[3]), 'likes' => (int) trim($fields[0]));
            }
        }
    }
    
    if ($allowFiles) {
        $fileTrack = lr_find_track_file($value);
        if ($fileTrack !== false) {
            return $fileTrack;
        }
    }

    return false;
}

// Audio folders that may hold tracks which are played on air but not yet listed in base.txt.
function lr_audio_base_dirs()
{
    $dirs = array();
    foreach (lr_data_dirs() as $dataDir) {
        $root = rtrim(str_replace('\\', '/', $dataDir), '/');
        if (substr($root, -5) === '/data') {
            $root = substr($root, 0, -5);
        }
        $dirs[] = $root . '/mp3_lradio/main/base';
    }
    return array_values(array_unique($dirs));
}

// Punctuation/case-insensitive key so stream metadata ("Don_t") matches file names ("Don't").
function lr_track_match_key($value)
{
    $value = preg_replace('/\.mp3$/i', '', trim((string)$value));
    if (function_exists('html_entity_decode')) {
        $value = html_entity_decode($value, ENT_QUOTES, 'UTF-8');
    }
    $value = lr_lower($value);
    $normalized = preg_replace('/[^\p{L}\p{N}]+/u', '', $value);
    if ($normalized === null) {
        $normalized = preg_replace('/[^a-z0-9]+/', '', $value);
    }
    return $normalized;
}

// Finds a track by its actual mp3 file in mp3_lradio/main/base/<genre>/ when the catalogue
// (base.txt) is outdated - the stream can play files that were added without "Update Base".
function lr_find_track_file($value)
{
    $needle = lr_track_match_key($value);
    if ($needle === '') {
        return false;
    }
    foreach (lr_audio_base_dirs() as $baseDir) {
        if (!is_dir($baseDir) || !is_readable($baseDir)) {
            continue;
        }
        $folders = @scandir($baseDir);
        if (!is_array($folders)) {
            continue;
        }
        foreach ($folders as $folder) {
            if ($folder === '.' || $folder === '..' || strcasecmp($folder, 'Waves') === 0) {
                continue;
            }
            $folderDir = $baseDir . '/' . $folder;
            if (!is_dir($folderDir) || is_link($folderDir)) {
                continue;
            }
            $files = @scandir($folderDir);
            if (!is_array($files)) {
                continue;
            }
            foreach ($files as $file) {
                if (!preg_match('/\.mp3$/i', $file)) {
                    continue;
                }
                $title = preg_replace('/\.mp3$/i', '', $file);
                $fileKey = lr_track_match_key($title);
                $matched = ($fileKey === $needle);
                if (!$matched) {
                    $stripped = trim(preg_replace('/[\(\[]\s*[^\)\]]*[\)\]]/', ' ', $title));
                    $matched = ($stripped !== '' && lr_track_match_key($stripped) === $needle);
                }
                if ($matched) {
                    return array(
                        'name' => $file,
                        'title' => $title,
                        'style' => $folder,
                        'likes' => 0,
                        'catalogue' => true
                    );
                }
            }
        }
    }
    return false;
}

// Helper function for similarity matching
function lr_similar_ratio($a, $b)
{
    // Use PHP's similar_text if available
    if (function_exists('similar_text')) {
        $len = max(lr_length($a), lr_length($b));
        if ($len === 0) return 1.0;
        similar_text($a, $b, $percent);
        return $percent / 100;
    }
    // Fallback: simple normalized equality
    $a_norm = preg_replace('/[^a-z0-9]+/', '', lr_lower($a));
    $b_norm = preg_replace('/[^a-z0-9]+/', '', lr_lower($b));
    if ($a_norm === $b_norm) return 1.0;
    // Simple Levenshtein-like approach
    if (strlen($a_norm) === 0 || strlen($b_norm) === 0) return 0.0;
    $distance = levenshtein($a_norm, $b_norm);
    $maxlen = max(strlen($a_norm), strlen($b_norm));
    return 1.0 - ($distance / $maxlen);
}

function lr_top40_rank($name)
{
    $needle = lr_lower(preg_replace('/\.mp3$/i', '', trim($name)));
    foreach (lr_top40_tracks() as $position => $track) {
        if (lr_lower(preg_replace('/\.mp3$/i', '', $track['name'])) === $needle) {
            return $position + 1;
        }
    }
    return 0;
}

function lr_top40_tracks()
{
    require_once dirname(__FILE__) . '/track_battles.php';
    require_once dirname(__FILE__) . '/track_dislikes.php';
    $catalogue = lr_catalogue_rows();
    $rows = $catalogue ? $catalogue : lr_read_rows('top40.txt', 4);
    if (!$rows) {
        return array();
    }

    $bonuses = $catalogue ? tb_top40_bonuses() : array();
    $dislikes = $catalogue ? td_top40_dislikes() : array();
    $now = time();
    $entries = array();
    foreach ($rows as $index => $fields) {
        $name = trim($fields[$catalogue ? 0 : 1]);
        $date = (int) trim($fields[2]);
        if ($name === '' || strcasecmp($name, 'Thumbs.db') === 0) {
            continue;
        }
        $score = (int) trim($fields[$catalogue ? 1 : 0]);
        if ($catalogue) {
            $trackKey = td_track_key($name);
            if (isset($dislikes[$trackKey])) {
                $score = max(0, $score - $dislikes[$trackKey]);
            }
            // Keep the age penalty used by the chart generators.
            $age = $date > 0 ? max(0, $now - $date) : $now;
            $score = max(0, $score - (int) round($age / 20085000) - 3);
            $battleKey = tb_normalize_top40_track($name);
            if (isset($bonuses[$battleKey])) {
                $score += $bonuses[$battleKey];
            }
        }
        $entries[] = array(
            'name' => $name, 'likes' => $score, 'date' => $date,
            'style' => trim($fields[3]), 'index' => $index
        );
    }
    usort($entries, 'lr_top40_compare');
    return array_slice($entries, 0, 40);
}

function lr_top40_compare($a, $b)
{
    if ($a['likes'] !== $b['likes']) {
        return $b['likes'] - $a['likes'];
    }
    if ($a['date'] !== $b['date']) {
        return $b['date'] - $a['date'];
    }
    return $a['index'] - $b['index'];
}

function lr_split_track($title)
{
    $pos = strpos($title, ' - ');
    if ($pos === false) {
        return array('artist' => '', 'title' => trim($title));
    }
    return array('artist' => trim(substr($title, 0, $pos)), 'title' => trim(substr($title, $pos + 3)));
}

// Optional tracklist: data/tracklists/<mix title>.txt, one track per line.
function lr_tracklist($title)
{
    if (strpos($title, '/') !== false || strpos($title, '\\') !== false || strpos($title, '..') !== false) {
        return array();
    }
    foreach (lr_data_dirs() as $dir) {
        $file = $dir . 'tracklists/' . $title . '.txt';
        if (is_file($file)) {
            $text = @file_get_contents($file);
            if ($text === false) {
                return array();
            }
            $lines = preg_split('/\r\n|\n|\r/', lr_utf8(preg_replace('/^\xEF\xBB\xBF/', '', $text)));
            $tracks = array();
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line !== '' && substr($line, 0, 1) !== '#') {
                    $tracks[] = lr_substr($line, 200);
                }
                if (count($tracks) >= 300) {
                    break;
                }
            }
            return $tracks;
        }
    }
    return array();
}

function lr_logo_url()
{
    return LR_BASE_URL . lr_root() . 'assets/img/mainlogo_m.png';
}

function lr_cover_exists($name)
{
    if ($name === '' || strpos($name, '/') !== false || strpos($name, '\\') !== false || strpos($name, '..') !== false) {
        return false;
    }
    $dirs = array();
    if (!empty($_SERVER['DOCUMENT_ROOT'])) {
        $dirs[] = rtrim($_SERVER['DOCUMENT_ROOT'], '/\\') . '/img/shows/';
    }
    $dirs[] = dirname(dirname(__FILE__)) . '/img/shows/';
    $dirs[] = dirname(dirname(__FILE__)) . '/OLD/img/shows/';
    foreach ($dirs as $dir) {
        if (is_file($dir . $name . '.jpg')) {
            return true;
        }
    }
    return false;
}

// Cache-busting token for show logos (img/shows/<author>.jpg). Bumped by admin_tools.php
// on every logo upload so updated logos show up immediately instead of browser cache.
function lr_show_logo_version()
{
    $files = array();
    if (!empty($_SERVER['DOCUMENT_ROOT'])) {
        $files[] = rtrim($_SERVER['DOCUMENT_ROOT'], '/\\') . '/data/show_logo_version.txt';
    }
    $files[] = dirname(dirname(__FILE__)) . '/data/show_logo_version.txt';
    foreach ($files as $file) {
        if (!is_file($file) || !is_readable($file)) {
            continue;
        }
        $value = trim((string) @file_get_contents($file));
        if ($value !== '' && preg_match('/^[A-Za-z0-9_-]{1,32}$/', $value)) {
            return $value;
        }
    }
    return '';
}

function lr_show_logo_query()
{
    $version = lr_show_logo_version();
    return $version === '' ? '' : '?v=' . rawurlencode($version);
}

// Existing show artwork, otherwise the station logo.
function lr_cover_url($names)
{
    foreach ((array)$names as $name) {
        if (lr_cover_exists($name)) {
            return LR_BASE_URL . '/img/shows/' . rawurlencode($name) . '.jpg' . lr_show_logo_query();
        }
    }
    return lr_logo_url();
}

// Cover uploaded for one mix/episode (img/covers/<hash>.jpg?v=<mtime>), '' when the mix
// has no own cover and the mixshow logo is used instead.
function lr_episode_cover_local($episode)
{
    require_once dirname(__FILE__) . '/track_covers.php';
    $name = '';
    if (isset($episode['name']) && trim((string)$episode['name']) !== '') {
        $name = trim((string)$episode['name']);
    } elseif (isset($episode['title']) && trim((string)$episode['title']) !== '') {
        $name = trim((string)$episode['title']) . '.mp3';
    }
    if ($name === '') {
        return '';
    }
    return tc_find($name, false);
}

// Absolute URL of the episode cover for og:image, falls back to the mixshow logo.
function lr_episode_cover_url($episode)
{
    $local = lr_episode_cover_local($episode);
    if ($local !== '') {
        return LR_BASE_URL . lr_root() . ltrim($local, '/');
    }
    $names = array();
    if (isset($episode['artist'])) {
        $names[] = $episode['artist'];
    }
    return lr_cover_url($names);
}

function lr_page_url($page, $params = array())
{
    $root = LR_BASE_URL . lr_root();
    if ($page === 'main') {
        return $root;
    }
    $query = 'page=' . rawurlencode($page);
    foreach ($params as $key => $value) {
        $query .= '&' . $key . '=' . rawurlencode($value);
    }
    return $root . 'index.php?' . $query;
}

function lr_episode_url($episode)
{
    return lr_page_url('episode', array('mix' => $episode['title']));
}

function lr_show_url($show)
{
    return lr_page_url('podcasts', array('show' => $show['author'], 'show_title' => $show['title']));
}

function lr_track_url($track)
{
    return lr_page_url('track', array('t' => $track['title']));
}

function lr_iso_date($timestamp)
{
    $timestamp = (int)$timestamp;
    if ($timestamp <= 0 || $timestamp > time()) {
        $timestamp = time();
    }
    return gmdate('Y-m-d\TH:i:s\Z', $timestamp);
}

function lr_station_jsonld()
{
    return array(
        '@context' => 'https://schema.org',
        '@type' => 'RadioStation',
        '@id' => lr_page_url('main') . '#station',
        'name' => 'LUGA RADIO',
        'url' => lr_page_url('main'),
        'logo' => lr_logo_url(),
        'image' => lr_logo_url(),
        'description' => 'LUGA RADIO is an online dance radio station from Cyprus broadcasting Trance and Progressive music and exclusive DJ mix shows 24/7.',
        'foundingDate' => '2005',
        'address' => array('@type' => 'PostalAddress', 'addressCountry' => 'CY')
    );
}

function lr_website_jsonld()
{
    return array(
        '@context' => 'https://schema.org',
        '@type' => 'WebSite',
        'name' => 'LUGA RADIO',
        'url' => lr_page_url('main'),
        'publisher' => array('@id' => lr_page_url('main') . '#station')
    );
}

function lr_breadcrumb_jsonld($items)
{
    $list = array();
    $position = 1;
    foreach ($items as $item) {
        $list[] = array('@type' => 'ListItem', 'position' => $position, 'name' => $item[0], 'item' => $item[1]);
        $position++;
    }
    return array('@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $list);
}

// Builds all SEO data for the requested page. Keys: status, title, description, canonical,
// robots, type, image, image_alt, audio, jsonld, episode, show, track, tracklist, redirect.
function lr_build_seo($page, $showAuthor, $showTitle, $mixParam, $trackParam)
{
    $seo = array(
        'status' => 200,
        'title' => '',
        'description' => '',
        'canonical' => lr_page_url($page),
        'robots' => 'index, follow, max-image-preview:large',
        'type' => 'website',
        'image' => lr_logo_url(),
        'image_alt' => 'LUGA RADIO logo',
        'audio' => '',
        'jsonld' => array(),
        'episode' => null,
        'show' => null,
        'track' => null,
        'tracklist' => array(),
        'gdj' => array('dj' => null, 'mix' => null, 'mixes' => array(), 'djs' => array(), 'missing' => false),
        'redirect' => ''
    );
    $noindex = 'noindex, follow';

    $static = array(
        'main' => array('LUGA RADIO — Dance Radio Station Online from Cyprus', 'Listen to LUGA RADIO live 24/7: Trance and Progressive dance radio from Cyprus with exclusive DJ mix shows, track history and a weekly schedule.'),
        'battle' => array('Track Battle — LUGA RADIO', 'Two tracks. One winner. Vote in the LUGA RADIO Track Battle and see the live results.'),
        'schedule' => array('MixShows Schedule — Weekly DJ Shows', 'Weekly schedule of LUGA RADIO mix shows: guest DJs, Trance and Progressive sets with broadcast days and times in Cyprus time.'),
        'podcasts' => array('Podcast — DJ Mixes and Radio Shows Archive', 'Listen to and download exclusive DJ mixes and radio shows from the LUGA RADIO on-demand archive.'),
        'top40' => array('Top 40 — Community Chart of Dance Tracks', 'The LUGA RADIO Top 40: dance tracks supported by our listeners right now. Play and vote for your favourites.'),
        'about' => array('About LUGA RADIO — Dance Radio from Cyprus', 'LUGA RADIO, founded in 2005 and broadcasting from Cyprus, streams Trance and Progressive music around the clock with exclusive radio shows.'),
        'chat' => array('Live Chat', 'Join the LUGA RADIO community and chat with other listeners.'),
        'listeners' => array('Listeners', 'Private audience analytics for authorized administrators.'),
        'orders' => array('Track Orders', 'Send a request to the LUGA RADIO team.'),
        'account' => array('My Account', 'Your LUGA RADIO account.'),
        'playlists' => array('My Playlists', 'Sign in to save mixes and build your personal LUGA playlist.'),
        'playlist' => array('Playlist', 'Listen to your playlist in sequence or in random order.')
    );
    $private = array('chat', 'listeners', 'orders', 'account', 'playlists', 'playlist');

    if (isset($static[$page])) {
        $seo['title'] = $static[$page][0];
        $seo['description'] = $static[$page][1];
    }
    if (in_array($page, $private, true)) {
        $seo['robots'] = $noindex;
    }
    if ($page === 'main') {
        $seo['jsonld'][] = lr_station_jsonld();
        $seo['jsonld'][] = lr_website_jsonld();
    } elseif ($page === 'about') {
        $seo['jsonld'][] = lr_station_jsonld();
    }

    if ($page === 'podcasts' && $showAuthor !== '') {
        $show = lr_find_show($showAuthor, $showTitle);
        if ($show === false) {
            $seo['status'] = 404;
            $seo['robots'] = $noindex;
            $seo['title'] = 'Mixshow not found';
            $seo['description'] = 'This LUGA RADIO mixshow could not be found.';
            $seo['canonical'] = lr_page_url('podcasts');
        } elseif ($show !== null) {
            $episodes = lr_show_episodes($show);
            $seo['show'] = $show;
            $seo['title'] = $show['title'] . ' with ' . $show['author'] . ' — MixShow';
            $seo['canonical'] = lr_show_url($show);
            $seo['image'] = lr_cover_url($show['author']);
            $seo['image_alt'] = $show['title'] . ' — ' . $show['author'];
            if ($show['description'] !== '') {
                $seo['description'] = lr_truncate($show['description'], 155);
            } else {
                $seo['description'] = lr_truncate($show['title'] . ' with ' . $show['author'] . ' on LUGA RADIO: broadcast schedule and ' . count($episodes) . ' on-demand episodes.', 155);
            }
            $seo['jsonld'][] = array(
                '@context' => 'https://schema.org',
                '@type' => 'RadioSeries',
                'name' => $show['title'],
                'url' => $seo['canonical'],
                'description' => $seo['description'],
                'image' => $seo['image'],
                'creator' => array('@type' => 'Person', 'name' => $show['author']),
                'provider' => array('@id' => lr_page_url('main') . '#station')
            );
            $seo['jsonld'][] = lr_breadcrumb_jsonld(array(
                array('LUGA RADIO', lr_page_url('main')),
                array('Podcast', lr_page_url('podcasts')),
                array($show['title'], $seo['canonical'])
            ));
        }
    }

    if ($page === 'episode') {
        $episode = ($mixParam !== '') ? lr_find_episode($mixParam) : false;
        if (!$episode) {
            $seo['status'] = 404;
            $seo['robots'] = $noindex;
            $seo['title'] = 'Episode not found';
            $seo['description'] = 'This LUGA RADIO episode could not be found.';
            $seo['canonical'] = lr_page_url('podcasts');
            return $seo;
        }
        $show = lr_match_show_for_episode($episode);
        $seo['episode'] = $episode;
        $seo['show'] = $show;
        $seo['tracklist'] = lr_tracklist($episode['title']);
        $seo['type'] = 'music.song';
        $seo['audio'] = $episode['url'];
        $seo['canonical'] = lr_episode_url($episode);
        $names = array($episode['artist']);
        if ($show) {
            $names[] = $show['author'];
        }
        // A cover uploaded for this mix wins over the mixshow logo (og:image + episode page).
        $episodeCoverLocal = lr_episode_cover_local($episode);
        $episodeCoverUrl = $episodeCoverLocal !== ''
            ? LR_BASE_URL . lr_root() . ltrim($episodeCoverLocal, '/')
            : '';
        $seo['episode_cover'] = $episodeCoverLocal;
        $seo['image'] = $episodeCoverUrl !== '' ? $episodeCoverUrl : lr_cover_url($names);
        $seo['image_alt'] = $episode['title'];
        $seo['title'] = $episode['title'] . ' — DJ Mix';
        $description = 'Listen to ' . $episode['title'] . ', a DJ mix by ' . $episode['artist'] . ' on LUGA RADIO';
        if ($show) {
            $description .= ' (' . $show['title'] . ')';
        }
        $description .= '. Stream online or download the full set.';
        $seo['description'] = lr_truncate($description, 158);
        $audio = array(
            '@context' => 'https://schema.org',
            '@type' => 'AudioObject',
            'name' => $episode['title'],
            'description' => $seo['description'],
            'url' => $seo['canonical'],
            'contentUrl' => $episode['url'],
            'encodingFormat' => 'audio/mpeg',
            'uploadDate' => lr_iso_date($episode['date']),
            'image' => $seo['image'],
            'creator' => array('@type' => 'Person', 'name' => $episode['artist']),
            'publisher' => array('@id' => lr_page_url('main') . '#station')
        );
        if ($show) {
            $audio['isPartOf'] = array('@type' => 'RadioSeries', 'name' => $show['title'], 'url' => lr_show_url($show));
        }
        $seo['jsonld'][] = $audio;
        $seo['jsonld'][] = lr_breadcrumb_jsonld(array(
            array('LUGA RADIO', lr_page_url('main')),
            array('Podcast', lr_page_url('podcasts')),
            array($episode['title'], $seo['canonical'])
        ));
    }

    if ($page === 'track') {
        $asEpisode = ($trackParam !== '') ? lr_find_episode($trackParam) : false;
        if ($asEpisode) {
            $seo['redirect'] = lr_episode_url($asEpisode);
            return $seo;
        }
        $track = ($trackParam !== '') ? lr_find_track($trackParam, true) : false;
        $seo['robots'] = $noindex;
        if (!$track) {
            $seo['status'] = 404;
            $seo['title'] = 'Track not found';
            $seo['description'] = 'This track could not be found on LUGA RADIO.';
            $seo['canonical'] = lr_page_url('main');
            return $seo;
        }
        $seo['track'] = $track;
        $seo['type'] = 'music.song';
        $seo['canonical'] = lr_track_url($track);
        $seo['title'] = $track['title'];
        $trackInfo = lr_split_track($track['title']);
        $seo['description'] = lr_truncate(($trackInfo['artist'] !== '' ? 'Dance track by ' . $trackInfo['artist'] : 'Dance track') . ' from the LUGA RADIO playlist — Trance and Progressive from Cyprus. Listen online.', 158);
        $seo['image_alt'] = $track['title'];
        $artwork = lr_itunes_artwork($track['title']);
        if ($artwork !== '') {
            $seo['image'] = $artwork;
        }
    }

    if ($page === 'submit' || $page === 'dj' || $page === 'gmix') {
        $seo = lr_guest_dj_seo($seo, $page, $mixParam);
    }

    if ($seo['title'] === '') {
        $seo['title'] = 'LUGA RADIO';
    }
    return $seo;
}

// Guest DJ pages: submit form, DJ directory/profile, guest mix. Only published data is ever read.
function lr_guest_dj_seo($seo, $page, $mixParam)
{
    require_once dirname(__FILE__) . '/guest_dj.php';
    $seo['gdj'] = array('dj' => null, 'mix' => null, 'mixes' => array(), 'djs' => array(), 'missing' => false);
    $noindex = 'noindex, follow';
    $base = LR_BASE_URL . lr_root();
    if ($page === 'submit') {
        $seo['title'] = 'Submit Your Mix — Guest DJ on LUGA RADIO';
        $seo['description'] = 'Send your mix to LUGA RADIO: Trance, Progressive and Melodic Techno DJs are invited. All submissions are moderated.';
        return $seo;
    }
    if ($page === 'dj') {
        $name = (isset($_GET['name']) && is_string($_GET['name'])) ? trim($_GET['name']) : '';
        if ($name === '') {
            $seo['gdj']['djs'] = gdj_public_djs();
            $seo['title'] = 'Guest DJs';
            $seo['description'] = 'Guest DJs who played on LUGA RADIO: profiles, mixes and links.';
            return $seo;
        }
        $dj = gdj_public_dj($name);
        if (!$dj) {
            $seo['gdj']['missing'] = true;
            $seo['status'] = 404;
            $seo['robots'] = $noindex;
            $seo['title'] = 'DJ not found';
            $seo['description'] = 'This guest DJ profile could not be found.';
            return $seo;
        }
        $mixes = gdj_public_mixes($dj['slug']);
        $seo['gdj']['dj'] = $dj;
        $seo['gdj']['mixes'] = $mixes;
        $seo['canonical'] = lr_page_url('dj', array('name' => $dj['slug']));
        $seo['title'] = $dj['name'] . ' — Guest DJ';
        $seo['description'] = lr_truncate($dj['bio'] !== '' ? $dj['bio'] : $dj['name'] . ' on LUGA RADIO: guest DJ profile and mixes.', 158);
        if ($dj['image'] !== '') {
            $seo['image'] = $base . $dj['image'];
            $seo['image_alt'] = $dj['name'];
        }
        $person = array('@context' => 'https://schema.org', '@type' => 'Person', 'name' => $dj['name'], 'url' => $seo['canonical'],
            'description' => $seo['description'], 'sameAs' => array_values($dj['socials']));
        if ($dj['image'] !== '') {
            $person['image'] = $seo['image'];
        }
        $seo['jsonld'][] = $person;
        return $seo;
    }
    $mix = ($mixParam !== '') ? gdj_public_mix($mixParam) : null;
    if (!$mix) {
        $seo['gdj']['missing'] = true;
        $seo['status'] = 404;
        $seo['robots'] = $noindex;
        $seo['title'] = 'Mix not found';
        $seo['description'] = 'This guest mix could not be found.';
        return $seo;
    }
    $seo['gdj']['mix'] = $mix;
    $seo['gdj']['dj'] = gdj_public_dj($mix['dj_slug']);
    $seo['gdj']['mixes'] = array();
    foreach (gdj_public_mixes($mix['dj_slug']) as $other) {
        if ($other['slug'] !== $mix['slug']) {
            $seo['gdj']['mixes'][] = $other;
        }
    }
    $seo['canonical'] = lr_page_url('gmix', array('mix' => $mix['slug']));
    $seo['title'] = $mix['title'] . ' — ' . $mix['dj_name'];
    $seo['type'] = 'music.song';
    $seo['description'] = lr_truncate($mix['description'] !== '' ? $mix['description'] : 'Guest DJ mix by ' . $mix['dj_name'] . ' on LUGA RADIO.', 158);
    if ($mix['image'] !== '') {
        $seo['image'] = $base . $mix['image'];
        $seo['image_alt'] = $mix['title'];
    }
    $audioObject = array('@context' => 'https://schema.org', '@type' => 'AudioObject', 'name' => $mix['title'], 'description' => $seo['description'],
        'url' => $seo['canonical'], 'uploadDate' => lr_iso_date($mix['published_at']), 'image' => $seo['image'],
        'creator' => array('@type' => 'Person', 'name' => $mix['dj_name'], 'url' => lr_page_url('dj', array('name' => $mix['dj_slug']))));
    if ($mix['audio_url'] !== '') {
        $audioObject['contentUrl'] = $mix['audio_url'];
        $seo['audio'] = $mix['audio_url'];
    }
    $seo['jsonld'][] = $audioObject;
    return $seo;
}

// Track artwork from the iTunes Search API (same source the player uses); cached on disk, empty string if unavailable.
function lr_itunes_artwork($title)
{
    require_once dirname(__FILE__) . '/track_covers.php';
    $local = tc_find($title, true);
    if ($local !== '') {
        return $local;
    }
    $term = trim(preg_replace('/\.mp3$/i', '', $title));
    if ($term === '' || !ini_get('allow_url_fopen')) {
        return '';
    }
    $cache = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'lr_art_' . md5(strtolower($term)) . '.txt';
    if (is_file($cache) && filemtime($cache) > time() - 2592000) {
        return trim((string)file_get_contents($cache));
    }
    $context = stream_context_create(array('http' => array('timeout' => 3)));
    $json = @file_get_contents('https://itunes.apple.com/search?media=music&limit=1&term=' . rawurlencode($term), false, $context);
    $url = '';
    if ($json !== false) {
        $data = json_decode($json, true);
        if (isset($data['results'][0]['artworkUrl100'])) {
            $url = preg_replace('/\/[0-9]+x[0-9]+bb\./', '/600x600bb.', $data['results'][0]['artworkUrl100']);
            if (strpos($url, 'https://') !== 0) {
                $url = '';
            }
        }
        @file_put_contents($cache, $url);
    }
    return $url;
}

function lr_send_seo_headers($seo)
{
    if ($seo['status'] === 404) {
        header('HTTP/1.1 404 Not Found');
        header('Status: 404 Not Found');
    }
    if (strpos($seo['robots'], 'noindex') !== false) {
        header('X-Robots-Tag: noindex, follow');
    }
}

function lr_full_title($seo)
{
    return $seo['title'] . ' | LUGA RADIO';
}

function lr_render_head($seo)
{
    $title = lr_full_title($seo);
    $out = '<title>' . lr_h($title) . '</title>' . "\n";
    $meta = array(
        array('name', 'description', $seo['description']),
        array('name', 'robots', $seo['robots']),
        array('property', 'og:site_name', 'LUGA RADIO'),
        array('property', 'og:locale', 'en_US'),
        array('property', 'og:type', $seo['type']),
        array('property', 'og:title', $title),
        array('property', 'og:description', $seo['description']),
        array('property', 'og:url', isset($seo['og_url']) ? $seo['og_url'] : $seo['canonical']),
        array('property', 'og:image', $seo['image']),
        array('property', 'og:image:secure_url', $seo['image']),
        array('property', 'og:image:alt', $seo['image_alt']),
        array('name', 'twitter:card', $seo['image'] === lr_logo_url() ? 'summary' : 'summary_large_image'),
        array('name', 'twitter:title', $title),
        array('name', 'twitter:description', $seo['description']),
        array('name', 'twitter:image', $seo['image']),
        array('name', 'twitter:image:alt', $seo['image_alt'])
    );
    if ($seo['audio'] !== '') {
        $meta[] = array('property', 'og:audio', $seo['audio']);
        $meta[] = array('property', 'og:audio:type', 'audio/mpeg');
    }
    foreach ($meta as $item) {
        $out .= '    <meta ' . $item[0] . '="' . lr_h($item[1]) . '" content="' . lr_h($item[2]) . '" data-seo="1">' . "\n";
    }
    if (!empty($seo['image_width']) && !empty($seo['image_height'])) {
        $out .= '    <meta property="og:image:type" content="image/jpeg" data-seo="1">' . "\n";
        $out .= '    <meta property="og:image:width" content="' . (int)$seo['image_width'] . '" data-seo="1">' . "\n";
        $out .= '    <meta property="og:image:height" content="' . (int)$seo['image_height'] . '" data-seo="1">' . "\n";
    }
    $out .= '    <link rel="canonical" href="' . lr_h($seo['canonical']) . '" data-seo="1">' . "\n";
    foreach ($seo['jsonld'] as $data) {
        $out .= '    <script type="application/ld+json" data-seo="1">' . json_encode($data) . '</script>' . "\n";
    }
    return $out;
}
