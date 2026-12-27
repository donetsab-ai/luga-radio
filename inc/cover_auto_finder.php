<?php
// Auto-finder for missing track covers.
// Search order: iTunes -> Deezer -> Cover Art Archive (MusicBrainz).
// Apple's image CDN (is1-ssl.mzstatic.com) is blocked on some shared hosts, so every
// artwork URL is tried against several CDN hosts / protocols / sizes before giving up.
// Compatible with PHP 5.3 (production server runs 5.3.29).

require_once dirname(__FILE__) . '/track_covers.php';

class CoverAutoFinder
{
    const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36';
    // MusicBrainz asks for an application user agent with a contact URL
    const MB_UA = 'LRadioCoverFinder/1.1 (https://lradio.in)';

    private $logFile;
    private $downloadDir;
    private $timeout = 5;
    private $maxAttemptsPerProvider = 2;
    private $maxArtworkVariants = 6;

    public function __construct($baseDir = '')
    {
        if ($baseDir === '') {
            $baseDir = tc_document_root();
        }
        // Set the cached root so tc_index_path() and tc_directory() use it
        tc_set_document_root($baseDir);

        $this->downloadDir = $baseDir . '/img/covers';
        $this->logFile = $baseDir . '/data/cover_finder_log.txt';

        // Log initialization
        $this->log("=== CoverAutoFinder initialized ===");
        $this->log("Base directory: $baseDir");
        $this->log("Download directory: $this->downloadDir");
        $this->log("Log file: $this->logFile");
        $this->log("PHP version: " . phpversion());
        $this->log("cURL available: " . (function_exists('curl_init') ? 'YES' : 'NO'));
        $this->log("allow_url_fopen: " . (ini_get('allow_url_fopen') ? 'YES' : 'NO'));
        $this->log("Resolved is1-ssl.mzstatic.com: " . $this->resolveHost('is1-ssl.mzstatic.com'));
    }

    // Log action
    private function log($message, $level = 'INFO')
    {
        $timestamp = date('Y-m-d H:i:s');
        $line = "[$timestamp] [$level] $message\n";

        // Ensure log directory exists
        $logDir = dirname($this->logFile);
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }

        // Try to write log file
        $result = @file_put_contents($this->logFile, $line, FILE_APPEND);

        // If file append fails, try error_log as fallback
        if ($result === false) {
            @error_log("COVER_FINDER [$level] $message");
        }
    }

    // Host lookup helper - a DNS failure is the most common reason artwork downloads die
    private function resolveHost($host)
    {
        $ip = @gethostbyname($host);
        return $ip === $host ? 'DNS FAILED' : $ip;
    }

    // ------------------------------------------------------------------
    // Low level HTTP
    // ------------------------------------------------------------------

    // libcurl here is built against GnuTLS, which Apple's CDN and MusicBrainz reject with a
    // fatal TLS alert. PHP's own SSL streams (OpenSSL) and plain HTTP work, so both are used
    // as fallbacks. Returns true for TLS/handshake related curl error numbers.
    private function isTlsError($errno)
    {
        return in_array($errno, array(35, 51, 53, 54, 55, 56, 58, 59, 60, 64, 66, 77, 80, 83, 90, 91), true);
    }

    // GET through PHP streams (OpenSSL stack instead of GnuTLS).
    private function streamGet($url, $timeout, $userAgent, &$info)
    {
        $context = stream_context_create(array(
            'http' => array(
                'timeout' => $timeout,
                'user_agent' => $userAgent,
                'header' => "Accept: */*\r\nReferer: https://itunes.apple.com/\r\n"
            ),
            'ssl' => array('verify_peer' => false, 'verify_peer_name' => false)
        ));

        $data = @file_get_contents($url, false, $context);

        $code = 0;
        if (isset($http_response_header) && is_array($http_response_header)) {
            foreach ($http_response_header as $header) {
                if (preg_match('#^HTTP/\d(?:\.\d)?\s+(\d{3})#', $header, $match)) {
                    $code = (int)$match[1];
                }
            }
        }

        $info['code'] = $data === false ? 0 : $code;
        $info['errno'] = $data === false ? 35 : 0;
        $info['error'] = $data === false ? 'stream request failed' : '';
        return $data;
    }

    // GET a URL. Returns the body or false. $info receives code/errno/error/type.
    private function httpGet($url, $timeout = 0, &$info = null, $userAgent = '')
    {
        $info = array('code' => 0, 'errno' => 0, 'error' => '', 'type' => '');
        if ($timeout <= 0) {
            $timeout = $this->timeout;
        }
        if ($userAgent === '') {
            $userAgent = self::UA;
        }

        // 1) libcurl (fast path). The first try is forced to IPv4, the second one to TLS 1.2.
        if (function_exists('curl_init')) {
            $attempts = array(
                array(CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4),
                array(CURLOPT_SSLVERSION => 6) // CURL_SSLVERSION_TLSv1_2
            );

            foreach ($attempts as $index => $extra) {
                $ch = curl_init();
                $options = array(
                    CURLOPT_URL => $url,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT => $timeout,
                    CURLOPT_CONNECTTIMEOUT => $timeout,
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_MAXREDIRS => 3,
                    CURLOPT_SSL_VERIFYPEER => false,
                    CURLOPT_SSL_VERIFYHOST => false,
                    CURLOPT_ENCODING => '',
                    CURLOPT_USERAGENT => $userAgent,
                    CURLOPT_REFERER => 'https://itunes.apple.com/',
                    CURLOPT_HTTPHEADER => array('Accept: */*')
                );
                foreach ($extra as $key => $value) {
                    $options[$key] = $value;
                }
                curl_setopt_array($ch, $options);

                $data = @curl_exec($ch);
                $info['code'] = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $info['errno'] = (int)curl_errno($ch);
                $info['error'] = (string)curl_error($ch);
                $info['type'] = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
                curl_close($ch);

                if ($data !== false && $info['errno'] === 0 && $info['code'] === 200) {
                    return $data;
                }
                $this->log("cURL attempt " . ($index + 1) . " failed for $url (code {$info['code']}, errno {$info['errno']}: {$info['error']})", 'WARNING');

                // A second curl attempt only helps with TLS/handshake problems
                if ($index === 0 && !$this->isTlsError($info['errno'])) {
                    break;
                }
            }
        }

        // 2) PHP streams - different TLS stack, works where GnuTLS is refused
        if (ini_get('allow_url_fopen')) {
            $data = $this->streamGet($url, $timeout, $userAgent, $info);
            if ($data !== false && $info['code'] === 200) {
                $this->log("Fetched via stream fallback: $url");
                return $data;
            }
            $this->log("Stream request failed for $url (code {$info['code']}, errno {$info['errno']}: {$info['error']})", 'WARNING');
        }

        // 3) Last resort: plain HTTP for the same host
        if (strpos($url, 'https://') === 0 && ini_get('allow_url_fopen')) {
            $plain = 'http://' . substr($url, 8);
            $data = $this->streamGet($plain, $timeout, $userAgent, $info);
            if ($data !== false && $info['code'] === 200) {
                $this->log("Fetched via plain HTTP fallback: $plain");
                return $data;
            }
        }

        return false;
    }

    // ------------------------------------------------------------------
    // Search providers - each one returns a list of candidate artwork URLs
    // ------------------------------------------------------------------

    // Search term variants: the raw name first, then cleaned up variants. iTunes and
    // Deezer match much better without bootleg/remix bracket noise.
    private function searchTerms($term)
    {
        $variants = array($term);

        $stripped = trim(preg_replace('/[\(\[]\s*[^\)\]]*[\)\]]/', ' ', $term));
        $stripped = trim(preg_replace('/\s+/', ' ', $stripped));
        if ($stripped !== '' && $stripped !== $term) {
            $variants[] = $stripped;
        }

        $titleOnly = '';
        $parts = explode(' - ', $term, 2);
        if (count($parts) === 2) {
            $titleOnly = trim(preg_replace('/[\(\[]\s*[^\)\]]*[\)\]]/', ' ', $parts[1]));
            $titleOnly = trim(preg_replace('/\s+/', ' ', $titleOnly));
        }
        if ($titleOnly !== '' && !in_array($titleOnly, $variants, true)) {
            $variants[] = $titleOnly;
        }

        return array_slice($variants, 0, 3);
    }

    private function searchItunes($term, $limit = 3)
    {
        $url = 'https://itunes.apple.com/search?media=music&entity=song&limit=' . (int)$limit
            . '&term=' . rawurlencode($term);

        $json = $this->httpGet($url, 8, $info);
        if ($json === false && ($info['code'] === 403 || $info['code'] === 429)) {
            // Throttled - back off once
            $this->log("iTunes throttled (HTTP {$info['code']}), retrying in 2s", 'WARNING');
            sleep(2);
            $json = $this->httpGet($url, 8, $info);
        }
        if ($json === false || $info['code'] !== 200) {
            $this->log("iTunes search failed (code {$info['code']}, errno {$info['errno']}: {$info['error']})", 'WARNING');
            return array();
        }

        $data = @json_decode($json, true);
        if (!is_array($data) || !isset($data['results']) || !is_array($data['results'])) {
            $this->log("iTunes returned invalid JSON (" . strlen($json) . " bytes)", 'WARNING');
            return array();
        }

        $artworks = array();
        foreach ($data['results'] as $result) {
            if (!isset($result['artworkUrl100'])) {
                continue;
            }
            if (isset($result['kind']) && $result['kind'] !== 'song') {
                continue;
            }
            $art = preg_replace('/\/[0-9]+x[0-9]+bb\./', '/600x600bb.', $result['artworkUrl100']);
            if (strpos($art, 'https://') !== 0) {
                continue;
            }
            $this->log("iTunes match: " . (isset($result['artistName']) ? $result['artistName'] : '?')
                . ' - ' . (isset($result['trackName']) ? $result['trackName'] : '?'));
            $artworks[] = $art;
            if (count($artworks) >= 2) {
                break;
            }
        }

        $this->log("iTunes candidates: " . count($artworks));
        return $artworks;
    }

    private function searchDeezer($term, $limit = 3)
    {
        $url = 'https://api.deezer.com/search?limit=' . (int)$limit . '&q=' . rawurlencode($term);

        $json = $this->httpGet($url, 8, $info);
        if ($json === false || $info['code'] !== 200) {
            $this->log("Deezer search failed (code {$info['code']}, errno {$info['errno']}: {$info['error']})", 'WARNING');
            return array();
        }

        $data = @json_decode($json, true);
        if (!is_array($data) || !isset($data['data']) || !is_array($data['data'])) {
            $this->log("Deezer returned invalid JSON", 'WARNING');
            return array();
        }

        $artworks = array();
        foreach ($data['data'] as $result) {
            if (!isset($result['album'])) {
                continue;
            }
            $album = $result['album'];
            $cover = '';
            if (!empty($album['cover_xl'])) {
                $cover = $album['cover_xl'];
            } elseif (!empty($album['cover_big'])) {
                $cover = $album['cover_big'];
            }
            if ($cover === '' || strpos($cover, 'https://') !== 0) {
                continue;
            }
            $this->log("Deezer match: " . (isset($result['artist']['name']) ? $result['artist']['name'] : '?')
                . ' - ' . (isset($result['title']) ? $result['title'] : '?'));
            $artworks[] = $cover;
            if (count($artworks) >= 2) {
                break;
            }
        }

        $this->log("Deezer candidates: " . count($artworks));
        return $artworks;
    }

    private function searchCoverArtArchive($term)
    {
        $url = 'https://musicbrainz.org/ws/2/recording/?fmt=json&limit=1&query=' . rawurlencode($term);

        $json = $this->httpGet($url, 10, $info, self::MB_UA);
        if ($json === false && $info['code'] === 503) {
            // MusicBrainz answers 503 when a client is too fast
            $this->log("MusicBrainz throttled (HTTP 503), retrying in 2s", 'WARNING');
            sleep(2);
            $json = $this->httpGet($url, 10, $info, self::MB_UA);
        }
        if ($json === false || $info['code'] !== 200) {
            $this->log("MusicBrainz search failed (code {$info['code']}, errno {$info['errno']}: {$info['error']})", 'WARNING');
            return array();
        }

        $data = @json_decode($json, true);
        if (!is_array($data) || empty($data['recordings'][0]['releases'][0]['id'])) {
            $this->log("MusicBrainz: no release for this term", 'WARNING');
            return array();
        }

        $release = $data['recordings'][0]['releases'][0]['id'];
        $this->log("MusicBrainz release found: $release");
        return array('https://coverartarchive.org/release/' . $release . '/front-1200');
    }

    // ------------------------------------------------------------------
    // Artwork download
    // ------------------------------------------------------------------

    // Build alternative URLs for a blocked artwork CDN (protocol, host and size variants).
    private function artworkVariants($url)
    {
        $variants = array($url);

        if (preg_match('#^(https?)://(is[0-9])-?ssl\.mzstatic\.com(/.*)$#', $url, $match)) {
            $path = $match[3];
            // Same host over plain HTTP comes first: Apple serves it and it avoids the TLS
            // layer that this host's GnuTLS cannot negotiate
            $variants[] = 'http://' . $match[2] . '-ssl.mzstatic.com' . $path;
            foreach (array('is1', 'is2', 'is3', 'is4', 'is5') as $host) {
                $variants[] = 'https://' . $host . '-ssl.mzstatic.com' . $path;
            }
            // smaller / bigger sizes are served by different cache tiers
            $variants[] = str_replace('/600x600bb.', '/100x100bb.', $url);
            $variants[] = str_replace('/600x600bb.', '/1200x1200bb.', $url);
            // hosts without -ssl are HTTP only
            foreach (array('is1', 'is2', 'is3') as $host) {
                $variants[] = 'http://' . $host . '.mzstatic.com' . $path;
            }
        } elseif (strpos($url, 'https://') === 0) {
            $variants[] = 'http://' . substr($url, 8);
        }

        return array_values(array_unique($variants));
    }

    // Try every URL variant until an image arrives. Returns the binary image or false.
    private function downloadArtwork($url)
    {
        $tried = 0;
        foreach ($this->artworkVariants($url) as $candidate) {
            if ($tried >= $this->maxArtworkVariants) {
                break;
            }
            if (!filter_var($candidate, FILTER_VALIDATE_URL)) {
                continue;
            }
            $tried++;
            $data = $this->downloadImage($candidate);
            if ($data !== false) {
                return $data;
            }
        }
        $this->log("All artwork hosts failed for: $url", 'WARNING');
        return false;
    }

    // Download image with size validation
    private function downloadImage($url)
    {
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            $this->log("Invalid URL format: $url", 'WARNING');
            return false;
        }

        $data = $this->httpGet($url, $this->timeout, $info);
        if ($data === false || $info['code'] !== 200) {
            $this->log("Download failed: $url (code {$info['code']}, errno {$info['errno']}: {$info['error']})", 'WARNING');
            return false;
        }

        if (strlen($data) === 0) {
            $this->log("No data received from: $url", 'WARNING');
            return false;
        }

        // Check size limits (5KB - 8MB)
        $size = strlen($data);
        if ($size < 5120 || $size > 8388608) {
            $this->log("Image size out of range from $url: {$size} bytes (must be 5KB-8MB)", 'WARNING');
            return false;
        }

        $this->log("Downloaded image from $url ({$size} bytes)");
        return $data;
    }

    // ------------------------------------------------------------------
    // Saving
    // ------------------------------------------------------------------

    // Find and save a cover for one track. Returns true when a cover was stored.
    public function findCover($trackName)
    {
        $term = trim(preg_replace('/\.mp3$/i', '', $trackName));
        if ($term === '') {
            $this->log("Skipping track with empty name", 'WARNING');
            return false;
        }

        if (!function_exists('curl_init') && !ini_get('allow_url_fopen')) {
            $this->log("Cannot search - allow_url_fopen disabled AND cURL not available", 'ERROR');
            return false;
        }

        $this->log("Searching cover for: $term");
        $terms = $this->searchTerms($term);

        foreach (array('itunes', 'deezer', 'coverartarchive') as $provider) {
            $searches = 0;
            foreach ($terms as $searchTerm) {
                if ($searches >= $this->maxAttemptsPerProvider) {
                    break;
                }
                $searches++;

                if ($provider === 'itunes') {
                    $artworks = $this->searchItunes($searchTerm);
                } elseif ($provider === 'deezer') {
                    $artworks = $this->searchDeezer($searchTerm);
                } else {
                    $artworks = $this->searchCoverArtArchive($searchTerm);
                }

                foreach ($artworks as $artwork) {
                    $image = $this->downloadArtwork($artwork);
                    if ($image === false) {
                        continue;
                    }
                    if ($this->saveImage($image, $trackName)) {
                        $this->log("SUCCESS: cover saved via $provider for: $trackName");
                        return true;
                    }
                }

                // MusicBrainz allows about one request per second
                if ($provider === 'coverartarchive') {
                    sleep(1);
                }
            }
        }

        $this->log("FAILED: no cover found for: $trackName", 'WARNING');
        return false;
    }

    // Save image and process it
    private function saveImage($imageData, $trackName)
    {
        if (!is_dir($this->downloadDir) && !@mkdir($this->downloadDir, 0755, true)) {
            $this->log("Cannot create download directory: $this->downloadDir", 'ERROR');
            return false;
        }

        $tmpFile = $this->downloadDir . '/' . uniqid('tmp_', true);
        if (!@file_put_contents($tmpFile, $imageData)) {
            $this->log("Cannot write temporary image: $tmpFile", 'ERROR');
            return false;
        }

        $key = tc_key($trackName);
        $result = $this->processImage($tmpFile, $this->downloadDir, $key);
        @unlink($tmpFile);

        return $result;
    }

    // Convert image to 512x512 JPEG (square, centered)
    private function processImage($tmpFile, $targetDir, $trackKey, $size = 512)
    {
        // Check if GD library is available
        if (!function_exists('imagecreatetruecolor') || !function_exists('imagejpeg')) {
            $this->log("GD library not available - cannot process images", 'ERROR');
            return false;
        }

        $info = @getimagesize($tmpFile);
        if (!$info) {
            $this->log("Cannot get image info for: $tmpFile", 'WARNING');
            return false;
        }

        $this->log("Image info: {$info[0]}x{$info[1]}, MIME: {$info['mime']}");

        // Map MIME types to image creation functions
        $creators = array(
            'image/jpeg' => 'imagecreatefromjpeg',
            'image/png' => 'imagecreatefrompng',
            'image/gif' => 'imagecreatefromgif',
            'image/webp' => function_exists('imagecreatefromwebp') ? 'imagecreatefromwebp' : null
        );

        if (!isset($creators[$info['mime']]) || !$creators[$info['mime']] || !function_exists($creators[$info['mime']])) {
            $this->log("Unsupported image MIME type: {$info['mime']}", 'WARNING');
            return false;
        }

        $funcName = $creators[$info['mime']];
        $source = @call_user_func($funcName, $tmpFile);
        if (!$source) {
            $this->log("Failed to create image resource from: $tmpFile using $funcName", 'WARNING');
            return false;
        }

        // Create square by cropping to smaller dimension
        $side = min($info[0], $info[1]);
        $output = imagecreatetruecolor($size, $size);
        imagefill($output, 0, 0, imagecolorallocate($output, 255, 255, 255));

        // Copy and resize - centered
        imagecopyresampled(
            $output, $source,
            0, 0,
            (int)(($info[0] - $side) / 2), (int)(($info[1] - $side) / 2),
            $size, $size,
            $side, $side
        );

        $fileName = tc_file_name($trackKey);
        $filePath = $targetDir . '/' . $fileName;
        $temporary = $targetDir . '/' . uniqid('tmp_', true) . '.jpg';

        // Save as JPEG with 82% quality
        $saved = imagejpeg($output, $temporary, 82);
        imagedestroy($source);
        imagedestroy($output);

        if (!$saved) {
            $this->log("Failed to save JPEG to temporary file: $temporary", 'WARNING');
            return false;
        }

        if (!@rename($temporary, $filePath)) {
            $this->log("Failed to rename $temporary to $filePath", 'WARNING');
            @unlink($temporary);
            return false;
        }

        $this->log("Successfully processed and saved image to: $filePath");

        // Update index to register the cover
        if (!tc_index_update($trackKey, true)) {
            $this->log("Failed to register cover in the index: $trackKey", 'ERROR');
            return false;
        }

        return true;
    }

    // Build the ordered list of catalog tracks (key => name) from base.txt and top40.txt
    private function catalogTracks($dataDirectory)
    {
        $tracks = array();
        foreach (array('base.txt' => 0, 'top40.txt' => 1) as $file => $column) {
            $filepath = $dataDirectory . '/' . $file;
            if (!is_readable($filepath)) {
                $this->log("File not readable: $filepath", 'WARNING');
                continue;
            }
            foreach (file($filepath, FILE_IGNORE_NEW_LINES) as $line) {
                $fields = explode('|', $line);
                if (!isset($fields[$column])) {
                    continue;
                }
                // base.txt rows carry an "inactive" flag in field 4 once the file is gone.
                if ($file === 'base.txt' && isset($fields[4]) && trim($fields[4]) === 'inactive') {
                    continue;
                }
                $trackName = trim(preg_replace('/^\xEF\xBB\xBF/', '', $fields[$column]));
                if ($trackName === '' || !preg_match('/\.mp3$/i', $trackName)) {
                    continue;
                }
                $key = tc_key($trackName);
                if ($key === '' || isset($tracks[$key])) {
                    continue;
                }
                $tracks[$key] = $trackName;
            }
        }
        return $tracks;
    }

    // Active catalogue tracks that still have no stored cover (name + genre).
    public function missingCovers($dataDirectory)
    {
        $existing = tc_list();
        $missing = array();
        foreach (array('base.txt' => 0, 'top40.txt' => 1) as $file => $column) {
            $filepath = $dataDirectory . '/' . $file;
            if (!is_readable($filepath)) {
                continue;
            }
            foreach (file($filepath, FILE_IGNORE_NEW_LINES) as $line) {
                $fields = explode('|', $line);
                if (!isset($fields[$column])) {
                    continue;
                }
                if ($file === 'base.txt' && isset($fields[4]) && trim($fields[4]) === 'inactive') {
                    continue;
                }
                $trackName = trim(preg_replace('/^\xEF\xBB\xBF/', '', $fields[$column]));
                if ($trackName === '' || !preg_match('/\.mp3$/i', $trackName)) {
                    continue;
                }
                $key = tc_key($trackName);
                if ($key === '' || isset($missing[$key]) || isset($existing[$key])) {
                    continue;
                }
                $missing[$key] = array(
                    'name' => $trackName,
                    'genre' => isset($fields[3]) ? trim($fields[3]) : ''
                );
            }
        }
        $list = array_values($missing);
        usort($list, function ($a, $b) {
            return strcasecmp($a['name'], $b['name']);
        });
        return $list;
    }

    // Finds and stores a cover for one catalogue track (manual per-track request).
    public function findOne($dataDirectory, $trackName)
    {
        $trackName = trim(preg_replace('/^\xEF\xBB\xBF/', '', (string)$trackName));
        if ($trackName === '') {
            return false;
        }
        $tracks = $this->catalogTracks($dataDirectory);
        $key = tc_key($trackName);
        if ($key === '' || !isset($tracks[$key])) {
            return false;
        }
        $existing = tc_list();
        if (isset($existing[$key])) {
            return true;
        }
        return $this->findCover($tracks[$key]);
    }

    // Find covers for missing tracks (batch operation).
    // $after is the key of the last track processed in the previous batch, so the cursor
    // stays correct even when covers were added and therefore left the "missing" list.
    public function findMissingCovers($dataDirectory, $limit = 50, $after = '')
    {
        $this->log("=== findMissingCovers started: limit=$limit, after=" . ($after === '' ? '-' : $after) . " ===");

        $existing = tc_list();
        $this->log("Existing covers found: " . count($existing));

        $tracks = $this->catalogTracks($dataDirectory);
        $keys = array_keys($tracks);
        $total = count($keys);
        $this->log("Catalog tracks: $total");

        // Position the cursor and count missing tracks
        $missingTotal = 0;
        $start = 0;
        $cursorFound = ($after === '');
        for ($i = 0; $i < $total; $i++) {
            $key = $keys[$i];
            if (!$cursorFound && $key === $after) {
                $cursorFound = true;
                $start = $i + 1;
                continue;
            }
            if (!isset($existing[$key])) {
                $missingTotal++;
            }
        }
        if (!$cursorFound) {
            $this->log("Cursor track not found, starting from the beginning", 'WARNING');
            $start = 0;
        }

        $missingBeforeStart = 0;
        for ($i = 0; $i < $start; $i++) {
            if (!isset($existing[$keys[$i]])) {
                $missingBeforeStart++;
            }
        }

        $processed = 0;
        $found = 0;
        $skipped = 0;
        $lastKey = $after;
        $done = true;

        for ($i = $start; $i < $total; $i++) {
            $key = $keys[$i];

            // Skip if it already has a cover
            if (isset($existing[$key])) {
                $skipped++;
                continue;
            }

            // Stop when this batch is full - the client asks for the next slice
            if ($processed >= $limit) {
                $done = false;
                break;
            }

            if ($this->findCover($tracks[$key])) {
                $found++;
            }
            $processed++;
            $lastKey = $key;

            // Rate limiting - 250ms between tracks to stay under provider limits
            usleep(250000);
        }

        // Nothing left after the cursor
        if ($start >= $total) {
            $done = true;
        }

        $this->log("=== findMissingCovers completed: processed=$processed, found=$found, skipped=$skipped ===");

        return array(
            'processed' => $processed,
            'found' => $found,
            'skipped' => $skipped,
            'missing_total' => $missingTotal,
            'remaining' => max(0, $missingTotal - $missingBeforeStart - $processed),
            'next' => $lastKey,
            'done' => $done,
            'total_covers' => count($existing) + $found
        );
    }

    // Get statistics about cover coverage
    public function getStats($dataDirectory)
    {
        $existing = tc_list();
        $tracks = $this->catalogTracks($dataDirectory);
        $totalTracks = count($tracks);
        $missing = 0;
        $activeCovers = 0;
        foreach ($tracks as $key => $name) {
            if (!isset($existing[$key])) {
                $missing++;
            } else {
                $activeCovers++;
            }
        }
        // Stored covers that do not match an active track (inactive/removed tracks, unindexed files).
        $unusedCovers = max(0, count($existing) - $activeCovers);

        return array(
            'total_tracks' => $totalTracks,
            'covers_found' => count($existing),
            'active_covers' => $activeCovers,
            'unused_covers' => $unusedCovers,
            'missing' => $missing,
            'coverage_percent' => $totalTracks > 0 ? round($activeCovers / $totalTracks * 100, 1) : 0
        );
    }
}
?>
