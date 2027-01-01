<?php
require_once dirname(__FILE__) . '/inc/seo.php';
require_once dirname(__FILE__) . '/inc/track_battles.php';
require_once dirname(__FILE__) . '/inc/track_dislikes.php';

$pages = array(
    'main' => 'Main',
    'battle' => 'Track Battle',
    'schedule' => 'MixShows',
    'podcasts' => 'Podcast',
    'top40' => 'Top 40',
    'chat' => 'Chat',
    'listeners' => 'Listeners',
    'orders' => 'Orders',
    'account' => 'My Account',
    'about' => 'About',
    'playlists' => 'My Playlists',
    'playlist' => 'Playlist',
    'episode' => 'Podcast',
    'track' => 'Track',
    'submit' => 'Submit Your Mix',
    'dj' => 'Guest DJ',
    'gmix' => 'Guest Mix'
);

$page = (isset($_GET['page']) && is_string($_GET['page'])) ? $_GET['page'] : 'main';
if (!isset($pages[$page])) {
    $page = 'main';
}
if ($page === 'top40' && isset($_GET['format']) && $_GET['format'] === 'feed') {
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    $tracks = lr_top40_tracks();
    if (!$tracks) {
        header('HTTP/1.1 503 Service Unavailable');
    }
    foreach ($tracks as $entry) {
        echo $entry['likes'] . '|' . $entry['name'] . '|' . $entry['date'] . '|' . $entry['style'] . "|\n";
    }
    exit;
}
$googleClientId = getenv('GOOGLE_CLIENT_ID');
if (!is_string($googleClientId)) {
    $googleClientId = '';
}
if (trim($googleClientId) === '') {
    $googleClientId = getenv('LRADIO_GMAIL_CLIENT_ID');
}
if (!is_string($googleClientId) || trim($googleClientId) === '') {
    $googleClientId = '';
    $googleConfigFiles = array();
    $documentRoot = isset($_SERVER['DOCUMENT_ROOT']) ? rtrim($_SERVER['DOCUMENT_ROOT'], '/\\') : '';
    if ($documentRoot !== '') {
        $googleConfigFiles[] = $documentRoot . '/data/gmail_oauth.json';
    }
    $googleConfigFiles[] = dirname(__FILE__) . '/data/gmail_oauth.json';
    $googleConfigFiles[] = dirname(__FILE__) . '/OLD/data/gmail_oauth.json';
    foreach ($googleConfigFiles as $googleConfigFile) {
        if (!is_readable($googleConfigFile)) {
            continue;
        }
        $googleConfigContents = file_get_contents($googleConfigFile);
        $googleConfig = $googleConfigContents === false ? null : json_decode($googleConfigContents, true);
        if (is_array($googleConfig) && isset($googleConfig['client_id']) &&
                is_string($googleConfig['client_id']) && trim($googleConfig['client_id']) !== '') {
            $googleClientId = trim($googleConfig['client_id']);
            break;
        }
    }
}

$mixshow = (isset($_GET['show']) && is_string($_GET['show'])) ? trim($_GET['show']) : '';
$showTitleParam = (isset($_GET['show_title']) && is_string($_GET['show_title'])) ? trim($_GET['show_title']) : '';
$mixParam = (isset($_GET['mix']) && is_string($_GET['mix'])) ? trim($_GET['mix']) : '';
$trackParam = (isset($_GET['t']) && is_string($_GET['t'])) ? trim($_GET['t']) : '';
$battleId = (isset($_GET['id']) && is_string($_GET['id'])) ? trim($_GET['id']) : '';
$pageTitle = ($page === 'podcasts' && $mixshow !== '') ? 'Mixshow' : $pages[$page];
$battleRecord = null;
$battleStore = null;
if ($page === 'battle') {
    $battleStore = tb_read_store();
    if (is_array($battleStore)) {
        if ($battleId !== '') {
            $foundBattle = tb_find_battle($battleStore, $battleId);
            if ($foundBattle !== false && tb_status($foundBattle[1], time()) !== 'draft' &&
                    tb_status($foundBattle[1], time()) !== 'cancelled') {
                $battleRecord = $foundBattle[1];
            }
        } else {
            $battleRecord = tb_active_battle($battleStore, time());
            if ($battleRecord) {
                $battleId = $battleRecord['id'];
            }
        }
    }
}

$seo = lr_build_seo($page, $mixshow, $showTitleParam, $mixParam, $trackParam);
if ($page === 'battle') {
    $seo['canonical'] = tb_public_url($battleRecord ? $battleRecord['id'] : '');
    if ($battleRecord) {
        if (isset($_GET['fbshare']) && preg_match('/^[0-9]{8}-2$/', (string)$_GET['fbshare'])) {
            $seo['canonical'] .= '&fbshare=' . (string)$_GET['fbshare'];
            $seo['og_url'] = $seo['canonical'];
        }
        $seo['title'] = $battleRecord['title'] . ' — Track Battle';
        $seo['description'] = $battleRecord['track_a']['artist'] . ' vs ' . $battleRecord['track_b']['artist'] .
            '. ' . $battleRecord['track_a']['title'] . ' vs ' . $battleRecord['track_b']['title'] .
            '. Vote in the LUGA RADIO Track Battle and see the live results.';
        $seo['type'] = 'article';
        $cover = isset($battleRecord['track_a']['cover']) ? $battleRecord['track_a']['cover'] : '';
        $fallbackCover = 'assets/img/lugaradio_white.jpg';
        if ($cover === '' || $cover === $fallbackCover) {
            $artwork = lr_itunes_artwork($battleRecord['track_a']['artist'] . ' ' . $battleRecord['track_a']['title']);
            if ($artwork !== '') {
                $cover = $artwork;
                $seo['image_width'] = 600;
                $seo['image_height'] = 600;
            }
        }
        if (preg_match('/^https:\/\//i', $cover)) {
            $seo['image'] = $cover;
        } elseif ($cover !== '') {
            $origin = '';
            if (preg_match('/^(https?:\/\/[^\/]+)/', $seo['canonical'], $matches)) {
                $origin = $matches[1];
            }
            $seo['image'] = $origin . lr_root() . ltrim($cover, '/');
            if ($cover === $fallbackCover) {
                $seo['image_width'] = 250;
                $seo['image_height'] = 250;
            }
        }
        if ($seo['image'] === '' || !preg_match('/^https:\/\//i', $seo['image'])) {
            $seo['image'] = lr_logo_url();
        }
        if (!isset($seo['image_width'])) {
            $seo['image_width'] = 0;
            $seo['image_height'] = 0;
        }
        $seo['image_alt'] = $battleRecord['track_a']['artist'] . ' vs ' . $battleRecord['track_b']['artist'];
    } elseif ($battleId !== '') {
        $seo['status'] = 404;
        $seo['robots'] = 'noindex, follow';
        $seo['title'] = 'Track Battle not found';
        $seo['description'] = 'This LUGA RADIO Track Battle could not be found.';
    }
}
if ($seo['redirect'] !== '') {
    header('Location: ' . $seo['redirect'], true, 301);
    exit;
}
lr_send_seo_headers($seo);
$siteRoot = rtrim(dirname(isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '/index.php'), '/\\');
$siteRoot = ($siteRoot === '' || $siteRoot === '.') ? '/' : $siteRoot . '/';
$episodeReturnUrl = 'index.php?page=podcasts';
if (isset($_GET['return']) && is_string($_GET['return']) && strlen($_GET['return']) <= 2048) {
    $returnParts = parse_url($_GET['return']);
    $siteIndexPath = rtrim($siteRoot, '/') . '/index.php';
    if (is_array($returnParts) && isset($returnParts['path']) &&
            $returnParts['path'] === $siteIndexPath &&
            !isset($returnParts['scheme']) && !isset($returnParts['host'])) {
        $episodeReturnUrl = $returnParts['path'];
        if (isset($returnParts['query'])) {
            $episodeReturnUrl .= '?' . $returnParts['query'];
        }
        if (isset($returnParts['fragment'])) {
            $episodeReturnUrl .= '#' . $returnParts['fragment'];
        }
    }
}
$streamUrls = array(
    '192' => 'https://91.200.41.23:8443/192/stream',
    '128' => 'https://91.200.41.23:8443/128/stream'
);

function h($value)
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#9d0101">
    <?php echo lr_render_head($seo); ?>
    <link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
    <link rel="icon" href="assets/img/favicon-32.png" type="image/png" sizes="32x32">
    <link rel="icon" href="assets/img/favicon-16.png" type="image/png" sizes="16x16">
    <link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png" sizes="180x180">
    <link rel="manifest" href="site.webmanifest">
    <link rel="stylesheet" href="assets/css/site.css?v=20261227-mixcovers1">
    <?php // Applies the current day/night factor before the first paint, so opening the site in
          // the evening starts dark instead of fading in for 30 seconds. ?>
    <script>
        (function () {
            var now = new Date();
            var hour = now.getHours() + now.getMinutes() / 60;
            var factor;
            var ease = function (t) {
                t = Math.min(1, Math.max(0, t));
                return t * t * (3 - 2 * t);
            };
            if (hour < 5 || hour >= 21) {
                factor = 1;
            } else if (hour < 7.5) {
                factor = 1 - ease((hour - 5) / 2.5);
            } else if (hour < 17.5) {
                factor = 0;
            } else {
                factor = ease((hour - 17.5) / 3.5);
            }
            var root = document.documentElement;
            root.style.setProperty('--night', factor.toFixed(3));
            root.style.setProperty('--twilight', (1 - Math.abs(2 * factor - 1)).toFixed(3));
            root.classList.add('night-boot');
            var release = function () {
                root.classList.remove('night-boot');
            };
            if (window.requestAnimationFrame) {
                window.requestAnimationFrame(function () {
                    window.requestAnimationFrame(release);
                });
            }
            window.setTimeout(release, 150);
        }());
    </script>
</head>
<body data-page="<?php echo h($page); ?>">
    <div class="ambient-effects" aria-hidden="true">
        <span class="ambient-orb ambient-orb-one"></span>
        <span class="ambient-orb ambient-orb-two"></span>
        <span class="ambient-orb ambient-orb-three"></span>
        <i class="ambient-particle ambient-particle-one"></i>
        <i class="ambient-particle ambient-particle-two"></i>
        <i class="ambient-particle ambient-particle-three"></i>
        <i class="ambient-particle ambient-particle-four"></i>
        <i class="ambient-particle ambient-particle-five"></i>
        <i class="ambient-particle ambient-particle-six"></i>
        <i class="ambient-particle ambient-particle-seven"></i>
        <i class="ambient-particle ambient-particle-eight"></i>
        <i class="ambient-particle ambient-particle-nine"></i>
        <i class="ambient-particle ambient-particle-ten"></i>
        <i class="ambient-particle ambient-particle-eleven"></i>
        <i class="ambient-particle ambient-particle-twelve"></i>
        <i class="ambient-particle ambient-particle-thirteen"></i>
        <i class="ambient-particle ambient-particle-fourteen"></i>
        <i class="ambient-particle ambient-particle-fifteen"></i>
        <i class="ambient-particle ambient-particle-sixteen"></i>
        <span class="ambient-orb ambient-orb-four"></span>
        <span class="ambient-orb ambient-orb-five"></span>
    </div>
    <div class="night-veil" aria-hidden="true"></div>
    <div class="site-shell">
        <header class="topbar">
            <span class="wx-stage" aria-hidden="true">
                <span class="wx-phase"></span>
                <span class="wx-glow"></span>
                <span class="wx-far"></span>
                <span class="wx-near"></span>
                <span class="wx-flash"></span>
                <canvas class="wx-canvas" aria-hidden="true"></canvas>
            </span>
            <a class="brand" data-page="main" href="index.php" aria-label="LUGA RADIO home">
                <img src="assets/img/lugaradio_header_low.png" alt="Luga Radio" onerror="this.onerror=null;this.src='assets/img/mainlogo_m.png';">
            </a>
            <div class="topbar-current">
                <span class="topbar-indicator" aria-hidden="true"></span>
                <span><?php echo h($pageTitle); ?></span>
            </div>
            <button class="menu-toggle" type="button" aria-expanded="false" aria-controls="site-navigation" aria-label="Open menu">
                <span></span><span></span><span></span>
            </button>
            <aside class="weather-chip" id="weather-chip" hidden aria-label="Local weather">
                <span class="weather-visual" id="weather-visual" aria-hidden="true"></span>
                <span class="weather-copy"><strong data-weather-temp>—</strong><small data-weather-state></small></span>
            </aside>
            <nav class="navigation" id="site-navigation" aria-label="Main navigation">
                <?php foreach ($pages as $key => $label) { ?>
                    <?php if ($key === 'account' || $key === 'orders' || $key === 'listeners' || $key === 'playlist' || $key === 'episode' || $key === 'track' || $key === 'battle' || $key === 'dj' || $key === 'gmix' || $key === 'submit') { continue; } ?>
                    <a class="navigation-link<?php if ($page === $key) { ?> is-current<?php } ?>" data-page="<?php echo h($key); ?>" href="index.php?page=<?php echo h($key); ?>"<?php if ($key === 'playlists') { ?> hidden<?php } ?><?php if ($page === $key) { ?> aria-current="page"<?php } ?>>
                        <?php echo h($label); ?>
                    </a>
                <?php } ?>
                <a class="navigation-link account-navigation-link" id="account-navigation-link" data-page="playlists" href="index.php?page=playlists">
                    <span class="account-navigation-avatar" id="account-navigation-avatar" hidden aria-hidden="true">
                        <span id="account-navigation-initial"></span>
                        <img id="account-navigation-photo" alt="">
                    </span>
                    <span id="account-navigation-label">Sign In</span>
                </a>
            </nav>
        </header>

        <section class="player-panel" aria-label="Live radio player">
            <audio id="radio-audio" preload="none" crossorigin="anonymous" src="<?php echo h($streamUrls['192']); ?>"></audio>
            <button class="play-button" id="play-toggle" type="button" aria-label="Play radio" aria-pressed="false">
                <span class="play-glyph" aria-hidden="true"></span>
            </button>
            <label class="stream-select-wrap" for="stream-quality">
                <span class="visually-hidden">Stream quality</span>
                <select id="stream-quality">
                    <option value="192" data-url="<?php echo h($streamUrls['192']); ?>">LUGA RADIO · 192 kbps</option>
                    <option value="128" data-url="<?php echo h($streamUrls['128']); ?>">LUGA RADIO · 128 kbps</option>
                </select>
                <span class="player-track-ticker" id="player-track-ticker" hidden aria-label="Now playing">
                    <span class="player-track-ticker-track">
                        <span id="player-track-title"></span>
                    </span>
                </span>
                <span class="select-chevron" aria-hidden="true"></span>
            </label>
            <button class="eq-toggle" id="eq-toggle" type="button" aria-pressed="false" aria-expanded="false" aria-controls="eq-panel" aria-label="Equalizer" title="Equalizer">EQ</button>
            <button class="live-return" id="return-live" type="button" hidden>Return to live</button>
            <canvas class="equalizer" id="player-equalizer" aria-hidden="true"></canvas>
            <label class="volume-control" for="volume">
                <span class="volume-icon" aria-hidden="true">♪</span>
                <input id="volume" type="range" min="0" max="1" step="0.01" value="0.8" aria-label="Volume">
            </label>
            <p class="player-status" id="player-status" role="status" aria-live="polite">Ready to play</p>
            <section class="eq-panel" id="eq-panel" hidden aria-label="Equalizer">
                <div class="eq-inner">
                    <div class="eq-head">
                        <button class="eq-power" id="eq-power" type="button" aria-pressed="false">
                            <span class="eq-power-dot" aria-hidden="true"></span>
                            <span data-eq-power-label>Off</span>
                        </button>
                        <div class="eq-actions">
                            <label class="eq-preset" for="eq-band-count">Bands
                                <select id="eq-band-count">
                                    <option value="6">6</option>
                                    <option value="10" selected>10</option>
                                    <option value="20">20</option>
                                </select>
                            </label>
                            <label class="eq-preset" for="eq-preset">Preset
                                <select id="eq-preset">
                                    <option value="flat">Flat</option>
                                    <option value="bass">Bass</option>
                                    <option value="trance">Trance</option>
                                    <option value="vocal">Vocal</option>
                                    <option value="night">Night</option>
                                    <option value="custom">Custom</option>
                                </select>
                            </label>
                            <button class="eq-link" id="eq-reset" type="button">Reset</button>
                            <button class="eq-link" id="eq-close" type="button">Close</button>
                        </div>
                    </div>
                    <div class="eq-graph" id="eq-graph">
                        <div class="eq-scale" aria-hidden="true"><span>+12</span><span>+6</span><span>0</span><span>−6</span><span>−12</span></div>
                        <canvas class="eq-spectrum" id="eq-spectrum" aria-hidden="true"></canvas>
                        <div class="eq-bands" id="eq-bands" role="group" aria-label="Equalizer bands 32 Hz to 16 kHz"></div>
                    </div>
                    <p class="eq-note">Adjusts the sound in your browser only. The stream itself is unchanged.</p>
                </div>
            </section>
        </section>

        <main class="main-content">
            <?php if ($page === 'main') { ?>
                <section class="hero-panel" aria-labelledby="now-playing-title">
                    <div class="artwork-frame">
                        <img id="live-artwork" src="assets/img/lugaradio_white.jpg" alt="Current track artwork">
                        <div class="artwork-badges">
                            <span id="live-track-new" class="chart-new-badge" title="Recently added to the catalogue" hidden>NEW</span>
                            <span id="live-track-category" class="style-badge" hidden></span>
                        </div>
                    </div>
                    <div class="hero-details">
                        <p class="eyebrow" id="now-playing-title"><span class="live-dot"></span> ON AIR · CYPRUS</p>
                        <h1 id="live-track-title">LUGA RADIO</h1>
                        <p class="hero-subtitle" id="live-track-artist">Dance Radio Station · Trance · Progressive</p>
                        <div class="track-actions" aria-label="Track actions">
                            <button class="action-button" type="button" data-action="like-current" aria-label="Like current track" title="Like current track">♥</button>
                            <button class="action-button dislike-button" type="button" data-action="dislike-current" aria-label="Dislike current track" title="Dislike current track"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 15H5.5a2 2 0 0 1-2-2.3l1.2-7A2 2 0 0 1 6.7 4H17v11l-4 6a2.2 2.2 0 0 1-3-1.6z"/><path d="M17 4h3v11h-3"/></svg></button>
                            <button class="action-button" type="button" data-action="add-current" aria-label="Add current track to playlist" title="Add current track to playlist">☷<b>+</b></button>
                            <button class="action-button" type="button" data-action="propose-cover-current" aria-label="Propose cover for current track" title="Propose cover">🖼</button>
                            <button class="action-button" type="button" data-action="share-current" aria-label="Share current track" title="Share current track">⤴</button>
                            <button class="action-button" type="button" data-action="comments-current" aria-label="Comments on current track" title="Comments on current track">&#128172;</button>
                        </div>
                        <div class="live-stats">
                            <span class="quality-badge">LIVE · 24/7</span>
                            <span class="live-listeners" id="live-listeners" hidden title="Connected listeners (admins only)" aria-live="polite">
                                <span class="live-listeners-dot" aria-hidden="true"></span>
                                <span data-live-listeners-value>—</span>
                                <span class="live-listeners-delta" data-live-listeners-delta></span>
                            </span>
                            <span class="live-listen-note">Streaming worldwide from Cyprus</span>
                        </div>
                        <p class="metadata-note" id="live-update-status">Connecting to live broadcast…</p>
                    </div>
                </section>

                <div class="dashboard-grid">
                    <section class="content-card track-history" aria-labelledby="history-title">
                        <div class="section-heading">
                            <div><p class="eyebrow">THE SOUND OF LUGARADIO</p><h2 id="history-title">Tracks played</h2></div>
                            <span class="live-chip"><i></i> LIVE</span>
                        </div>
                        <div class="track-list" id="track-history-list" aria-live="polite">
                            <div class="loading-state"><span class="loading-spinner"></span><span>Loading track history…</span></div>
                        </div>
                    </section>

                    <section class="content-card today-shows" aria-labelledby="shows-title">
                        <div class="section-heading">
                            <div><p class="eyebrow">YOUR NEXT MIXSHOW</p><h2 id="shows-title">On Air Today</h2></div>
                            <a class="schedule-cta" data-page="schedule" href="index.php?page=schedule" aria-label="Full schedule" title="Full schedule"><svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="5" width="17" height="15.5" rx="3.5"/><path d="M8 3.5v3.5M16 3.5v3.5M3.5 11h17"/><circle cx="9" cy="15.5" r="1.1" fill="currentColor" stroke="none"/><circle cx="13.5" cy="15.5" r="1.1" fill="currentColor" stroke="none"/></svg></a>
                        </div>
                        <div class="show-list" id="today-show-list">
                            <div class="loading-state"><span class="loading-spinner"></span><span>Loading today's shows…</span></div>
                        </div>
                    </section>
                </div>

                <section class="content-card battle-widget battle-widget-compact" id="home-track-battle" aria-label="Track Battle of the Day" hidden></section>

                <section class="content-card home-chat-card" aria-labelledby="home-chat-title">
                    <div class="section-heading">
                        <div><p class="eyebrow">LUGA RADIO COMMUNITY</p><h2 id="home-chat-title">Live Chat</h2></div>
                    </div>
                    <div class="chat-messages" id="chat-messages" aria-live="polite">
                        <div class="loading-state"><span class="loading-spinner"></span><span>Loading the latest messages…</span></div>
                    </div>
                    <div class="chat-signin" id="home-chat-signin" hidden>
                        <p>Please log in or register to send a message.</p>
                        <a class="primary-link" data-page="playlists" href="index.php?page=playlists">Log in or register →</a>
                    </div>
                    <form id="chat-form" class="chat-composer" hidden>
                        <div class="chat-smiley-bar" data-chat-media></div>
                        <div class="chat-composer-row">
                            <span class="chat-user" id="home-chat-user"></span>
                            <div class="chat-editor" contenteditable="true" role="textbox" aria-multiline="false" aria-label="Message" data-placeholder="Share what you are listening to…"></div>
                            <input name="message" type="hidden">
                            <button class="primary-button" type="submit">Send</button>
                        </div>
                    </form>
                </section>

                <aside class="content-card geo-card" id="geo-card" hidden aria-labelledby="geo-title">
                    <div class="section-heading">
                        <div><p class="eyebrow">LISTENERS WORLDWIDE</p><h2 id="geo-title">Listening from <span data-geo-countries>—</span> countries</h2></div>
                        <span class="live-chip"><i></i> LIVE</span>
                    </div>
                    <div class="geo-flags" id="geo-list" aria-live="polite"></div>
                    <p class="analytics-footnote" data-geo-note></p>
                </aside>

                <section class="content-card home-partners-card" aria-label="Partners">
                    <div class="partner-links">
                        <a href="https://www.radiobells.com" target="_blank" rel="noopener noreferrer" title="RadioBells — online radio">
                            <img src="assets/img/partners/radiobells.png" alt="RadioBells" height="35">
                        </a>
                        <a href="https://market.android.com/details?id=com.nobexinc.rc" target="_blank" rel="noopener noreferrer" title="Nobex for Android">
                            <img src="assets/img/partners/nobex-for-android_button.png" alt="Nobex for Android" height="35">
                        </a>
                        <a href="https://www.internet-radio.com" target="_blank" rel="noopener noreferrer" title="Internet Radio">
                            <img src="assets/img/partners/internet-radio-badge.gif" alt="Internet Radio" height="35">
                        </a>
                        <a href="https://www.online-radio.nl" target="_blank" rel="noopener noreferrer" title="Online Radio NL">
                            <img src="assets/img/partners/online_nl.png" alt="Online Radio NL" height="35">
                        </a>
                        <a class="partner-app-link" href="https://play.google.com/store/apps/details?id=lradio.app&amp;hl=en" target="_blank" rel="noopener noreferrer" title="LUGA RADIO on Google Play">
                            <svg class="google-play-icon" viewBox="0 0 48 48" role="img" aria-hidden="true" focusable="false">
                                <path fill="#4285F4" d="M5.2 3.8C4.4 4.7 4 6 4 7.8v32.4c0 1.8.4 3.1 1.2 4l18-20.2L5.2 3.8z"/>
                                <path fill="#34A853" d="M5.2 3.8 27.1 24l8.4-9.4L10.8 2.2C8.5.9 6.5 1.5 5.2 3.8z"/>
                                <path fill="#EA4335" d="M5.2 44.2c1.3 2.3 3.3 2.9 5.6 1.6l24.7-12.4L27.1 24 5.2 44.2z"/>
                                <path fill="#FBBC04" d="m35.5 14.6-8.4 9.4 8.4 9.4 7.2-3.6c4.2-2.1 4.2-5.5 0-7.6l-7.2-3.6z"/>
                            </svg>
                            <span>LUGA RADIO on Google Play</span>
                        </a>
                    </div>
                </section>
            <?php } elseif ($page === 'submit' || $page === 'dj' || $page === 'gmix') { ?>
                <?php require_once dirname(__FILE__) . '/inc/guest_dj_pages.php'; gdj_render_page($page, $seo, $siteRoot); ?>
            <?php } elseif ($page === 'episode' || $page === 'track') { ?>
                <?php
                $episode = $seo['episode'];
                $track = $seo['track'];
                if ($episode) {
                    $coverName = $episode['artist'];
                    // A cover attached to this mix wins; otherwise the mixshow logo is used.
                    $episodeCoverLocal = isset($seo['episode_cover']) ? $seo['episode_cover'] : '';
                    $coverPath = $episodeCoverLocal !== ''
                        ? $episodeCoverLocal
                        : '/img/shows/' . rawurlencode($coverName) . '.jpg' . lr_show_logo_query();
                    $detailShow = $seo['show'];
                    $waveformPath = '/mp3_lradio/main/podcast/Waves/' . rawurlencode($episode['title'] . '.png');
                    ?>
                <a class="section-link mixshow-back" data-action="detail-back" href="<?php echo h($episodeReturnUrl); ?>">← Back</a>
                <section class="content-card mixshow-detail episode-detail">
                    <img class="mixshow-detail-cover" src="<?php echo h($coverPath); ?>" alt="<?php echo h($episode['title']); ?>" onerror="this.onerror=null;this.src='<?php echo h($siteRoot); ?>assets/img/lugaradio_white.jpg'">
                    <div class="mixshow-detail-copy">
                        <p class="eyebrow">LUGA RADIO MIX</p>
                        <h1><?php echo h($episode['title']); ?></h1>
                        <p class="mixshow-author"><?php echo h($episode['artist']); ?></p>
                        <p class="mixshow-description"><?php echo h($seo['description']); ?></p>
                        <?php if ($detailShow) { ?>
                            <p class="mixshow-description">Part of <a data-page="podcasts" href="<?php echo h('index.php?page=podcasts&show=' . rawurlencode($detailShow['author']) . '&show_title=' . rawurlencode($detailShow['title'])); ?>"><?php echo h($detailShow['title']); ?></a> with <?php echo h($detailShow['author']); ?>.</p>
                        <?php } ?>
                        <div class="episode-page-actions">
                            <button class="primary-button" type="button" data-action="play-podcast" data-url="<?php echo h($episode['url']); ?>" data-title="<?php echo h($episode['title']); ?>" data-artist="<?php echo h($episode['artist']); ?>" data-cover="<?php echo h($coverPath); ?>" data-track="<?php echo h($episode['name']); ?>" data-waveform="<?php echo h($waveformPath); ?>">▶ Play mix</button>
                            <button class="icon-action like-button episode-page-like" type="button" data-action="like-episode" data-track="<?php echo h($episode['name']); ?>" aria-pressed="false" aria-label="Like this mix" title="Like this mix"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8l1.1 1.1L12 21l7.8-7.5 1.1-1.1a5.5 5.5 0 0 0-.1-7.8z"/></svg><span class="like-count"><?php echo (int)$episode['likes']; ?></span></button>
                            <button class="icon-action share-button" aria-label="Share" title="Share" type="button" data-action="share" data-share-url="<?php echo h($seo['canonical']); ?>" data-share-title="<?php echo h($episode['title']); ?>" data-share-text="Listen to <?php echo h($episode['title']); ?> on LUGA RADIO"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.6 13.5 6.8 4M15.4 6.5l-6.8 4"/></svg></button>
                            <a class="icon-action episode-page-download" href="<?php echo h($episode['url']); ?>" download="<?php echo h($episode['name']); ?>" aria-label="Download mix" title="Download mix"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12"/><path d="m7 10 5 5 5-5"/><path d="M5 21h14"/></svg></a>
                        </div>
                    </div>
                </section>
                <section class="podcast-inline-player content-card" id="podcast-inline-player" hidden></section>
                <section class="content-card chat-card track-comments" id="track-comments" data-track="<?php echo h($episode['name']); ?>"></section>
                <?php if (count($seo['tracklist'])) { ?>
                    <section class="content-card episode-tracklist">
                        <div class="section-heading"><div><p class="eyebrow">WHAT YOU WILL HEAR</p><h2>Tracklist</h2></div></div>
                        <ol>
                            <?php foreach ($seo['tracklist'] as $tracklistItem) { ?>
                                <li><?php echo h($tracklistItem); ?></li>
                            <?php } ?>
                        </ol>
                    </section>
                <?php } ?>
                <?php } elseif ($track) {
                    $trackParts = lr_split_track($track['title']);
                    $trackStyle = ($track['style'] !== '') ? $track['style'] : 'trance';
                    $trackAudio = '/mp3_lradio/main/base/' . rawurlencode($trackStyle) . '/' . rawurlencode($track['name']);
                    $trackRank = lr_top40_rank($track['name']);
                    ?>
                <a class="section-link mixshow-back" data-action="track-back" href="<?php echo h($siteRoot); ?>">← Back</a>
                <section class="content-card mixshow-detail episode-detail">
                    <?php if ($trackRank > 0) { ?><a class="track-top40-badge" data-page="top40" href="<?php echo h($siteRoot); ?>index.php?page=top40" title="Position in the LUGA RADIO Top 40"><span class="track-top40-medal">&#9733;</span><span class="track-top40-label">TOP 40</span><strong>#<?php echo (int) $trackRank; ?></strong></a><?php } ?>
                    <img class="mixshow-detail-cover" src="<?php echo h($seo['image']); ?>" alt="<?php echo h($track['title']); ?>" onerror="this.onerror=null;this.src='<?php echo h($siteRoot); ?>assets/img/lugaradio_white.jpg'">
                    <div class="mixshow-detail-copy">
                        <p class="eyebrow">LUGA RADIO TRACK</p>
                        <h1><?php echo h($trackParts['artist'] !== '' ? $trackParts['title'] : $track['title']); ?></h1>
                        <?php if ($trackParts['artist'] !== '') { ?><p class="mixshow-author"><?php echo h($trackParts['artist']); ?></p><?php } ?>
                        <?php if ($track['style'] !== '') { ?>
                        <p class="track-detail-style style-badge style-<?php echo h(preg_replace('/[^a-z0-9]/', '', strtolower($track['style']))); ?>"><?php echo h($track['style']); ?></p>
                        <?php } ?>
                        <div class="episode-page-actions">
                            <button class="primary-button" type="button" data-track-play data-action="play-podcast" data-url="<?php echo h($trackAudio); ?>" data-title="<?php echo h($track['title']); ?>" data-artist="<?php echo h($trackParts['artist'] !== '' ? $trackParts['artist'] : 'LUGA RADIO'); ?>" data-cover="<?php echo h($seo['image']); ?>" data-track="<?php echo h($track['name']); ?>" data-style="<?php echo h($track['style']); ?>">▶ Play track</button>
                            <button class="icon-action" type="button" data-action="add-track" data-track="<?php echo h($track['name']); ?>" aria-label="Add to playlist" title="Add to playlist">&#65291;</button>
                            <button class="icon-action like-button" type="button" data-action="like-episode" data-like-kind="track" data-track="<?php echo h($track['name']); ?>" aria-pressed="false" aria-label="Like this track" title="Like this track">♥ <span class="like-count"><?php echo (int) $track['likes']; ?></span></button>
                            <button class="icon-action dislike-button" type="button" data-action="dislike-track" data-track="<?php echo h($track['name']); ?>" aria-label="Dislike this track" title="Dislike this track"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 15H5.5a2 2 0 0 1-2-2.3l1.2-7A2 2 0 0 1 6.7 4H17v11l-4 6a2.2 2.2 0 0 1-3-1.6z"/><path d="M17 4h3v11h-3"/></svg></button>
                            <button class="icon-action share-button" aria-label="Share" title="Share" type="button" data-action="share" data-share-url="<?php echo h($seo['canonical']); ?>" data-share-title="<?php echo h($track['title']); ?>" data-share-text="Listen to <?php echo h($track['title']); ?> on LUGA RADIO"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.6 13.5 6.8 4M15.4 6.5l-6.8 4"/></svg></button>
                        </div>
                    </div>
                </section>
                <?php
                $trackBattleId = (isset($_GET['battle']) && is_string($_GET['battle'])) ? trim($_GET['battle']) : '';
                $trackBattleChoice = (isset($_GET['choice']) && is_string($_GET['choice'])) ? $_GET['choice'] : '';
                if ($trackBattleId !== '' && preg_match('/^[A-Za-z0-9_-]{1,80}$/', $trackBattleId) &&
                        in_array($trackBattleChoice, array('a', 'b'), true)) {
                    ?>
                <section class="content-card track-battle-vote" data-track-battle-vote
                    data-battle-id="<?php echo h($trackBattleId); ?>"
                    data-choice="<?php echo h($trackBattleChoice); ?>"
                    data-track-name="<?php echo h(preg_replace('/\.mp3$/i', '', $track['name'])); ?>" hidden>
                    <p class="eyebrow">TRACK BATTLE</p>
                    <h2 data-track-battle-status></h2>
                    <button class="primary-button" type="button" data-action="track-battle-vote" disabled>Loading battle…</button>
                    <p class="form-status" data-track-battle-feedback role="status" aria-live="polite"></p>
                </section>
                <?php } ?>
                <section class="podcast-inline-player content-card" id="podcast-inline-player" hidden></section>
                <section class="content-card chat-card track-comments" id="track-comments" data-track="<?php echo h($track['name']); ?>"></section>
                <?php } else { ?>
                <section class="content-card empty-state">
                    <p>This <?php echo ($page === 'episode') ? 'episode' : 'track'; ?> could not be found.</p>
                    <a class="primary-link" data-page="<?php echo ($page === 'episode') ? 'podcasts' : 'main'; ?>" href="<?php echo ($page === 'episode') ? 'index.php?page=podcasts' : 'index.php'; ?>">Browse LUGA RADIO →</a>
                </section>
                <?php } ?>
            <?php } else { ?>
                <?php if ($page === 'playlists' || $page === 'playlist') { ?>
                <section class="page-heading playlist-page-heading content-card">
                    <h1><?php echo h($pages['playlists']); ?></h1>
                    <div class="playlist-heading-actions" id="playlist-heading-actions"></div>
                </section>
                <?php } elseif ($page === 'top40') { ?>
                <section class="chart-intro content-card">
                    <div>
                        <p class="eyebrow">LUGA COMMUNITY CHART</p>
                        <h1>Top 40 tracks</h1>
                        <p>Support your favourites and help shape the sound of the station.</p>
                    </div>
                    <span class="chart-orbit" aria-hidden="true">40</span>
                </section>
                <?php } else { ?>
                <section class="page-heading">
                    <p class="eyebrow">DISCOVER LUGA RADIO</p>
                    <h1><?php echo h(($page === 'podcasts' && $seo['show']) ? $seo['show']['title'] : $pageTitle); ?></h1>
                    <p id="page-description"><?php
                        $descriptions = array(
                            'schedule' => 'Weekly mix shows, guest DJs and the sounds shaping your week.',
                            'podcasts' => ($mixshow !== '') ? 'Explore available episodes from this LUGA RADIO mixshow.' : 'Listen to exclusive mixes and shows from the LUGA RADIO archive.',
                            'battle' => 'Two tracks. One winner. Which one gets your vote?',
                            'chat' => 'Join the LUGA RADIO community and chat with other listeners.',
                            'listeners' => 'Private audience analytics for authorized administrators and Resident DJs.',
                            'orders' => 'Send a request to the LUGA RADIO team.',
                            'account' => 'Your LUGA RADIO account and role-based options.',
                            'about' => 'Dance music, Cyprus and the story of LUGA RADIO.'
                        );
                        echo h(isset($descriptions[$page]) ? $descriptions[$page] : 'Explore LUGA RADIO.');
                    ?></p>
                </section>
                <?php } ?>
                <?php if ($page === 'account') { ?>
                    <div class="global-user-menu">
                        <div id="global-account-menu"></div>
                        <section id="global-admin-panel" class="content-card admin-panel" hidden></section>
                    </div>
                <?php } ?>
                <div id="route-content" data-route="<?php echo h($page); ?>">
                    <div class="loading-state"><span class="loading-spinner"></span><span>Loading <?php echo h($pageTitle); ?>…</span></div>
                    <?php
                    $crawlLinks = array();
                    if ($page === 'podcasts' && $seo['show']) {
                        foreach (lr_show_episodes($seo['show']) as $crawlEpisode) {
                            $crawlLinks[] = array('index.php?page=episode&mix=' . rawurlencode($crawlEpisode['title']), $crawlEpisode['title']);
                        }
                    } elseif ($page === 'podcasts' && $mixshow === '') {
                        $crawlList = lr_public_episodes();
                        if ($crawlList) {
                            foreach ($crawlList as $crawlEpisode) {
                                $crawlLinks[] = array('index.php?page=episode&mix=' . rawurlencode($crawlEpisode['title']), $crawlEpisode['title']);
                            }
                        }
                    } elseif ($page === 'schedule') {
                        $crawlList = lr_unique_shows();
                        if ($crawlList) {
                            foreach ($crawlList as $crawlShow) {
                                $crawlLinks[] = array('index.php?page=podcasts&show=' . rawurlencode($crawlShow['author']) . '&show_title=' . rawurlencode($crawlShow['title']), $crawlShow['title'] . ' — ' . $crawlShow['author']);
                            }
                        }
                    }
                    if (count($crawlLinks)) { ?>
                        <noscript>
                            <ul>
                                <?php foreach ($crawlLinks as $crawlLink) { ?>
                                    <li><a href="<?php echo h($crawlLink[0]); ?>"><?php echo h($crawlLink[1]); ?></a></li>
                                <?php } ?>
                            </ul>
                        </noscript>
                    <?php } ?>
                </div>
            <?php } ?>
        </main>

        <footer class="site-footer">
            <span>Copyright © 2005-<?php echo date('Y'); ?></span>
            <span class="footer-tagline">Dance Radio Station · Cyprus</span>
            <a class="iua-counter" href="http://www.i.ua/" target="_blank" rel="noopener noreferrer" onclick="this.href='http://i.ua/r.php?186412';" title="Rated by I.UA" aria-label="LUGA RADIO rating at I.UA">
                <script type="text/javascript">
                    (function () {
                        var imageUrl = 'https://r.i.ua/s?u186412&p264&n' + Math.random();
                        var referrer = document.referrer.replace(/^[a-z]*:\/\//, '');
                        var currentUrl = window.location.href.replace(/^[a-z]*:\/\//, '');
                        var hostEnd = referrer.indexOf('/');
                        if (!document.cookie) {
                            document.cookie = 'b=b; path=/';
                        }
                        if (document.cookie) {
                            imageUrl += '&c1';
                        }
                        imageUrl += '&d' + (screen.colorDepth ? screen.colorDepth : screen.pixelDepth);
                        imageUrl += '&w' + screen.width + '&h' + screen.height;
                        if (hostEnd === -1) {
                            hostEnd = referrer.length;
                        }
                        if (referrer.substring(0, hostEnd) !== currentUrl.substring(0, hostEnd)) {
                            imageUrl += '&f' + escape(referrer);
                        }
                        imageUrl += '&r' + escape(currentUrl);
                        document.write('<img src="' + imageUrl + '" border="0" width="88" height="15" alt="I.UA rating">');
                    }());
                </script>
            </a>
        </footer>
    </div>
    <script>
        window.LRadioConfig = {
            root: <?php echo json_encode($siteRoot); ?>,
            siteRoot: <?php echo json_encode($siteRoot); ?>,
            baseUrl: <?php echo json_encode(LR_BASE_URL); ?>,
            googleClientId: <?php echo json_encode($googleClientId); ?>,
            showLogoVersion: <?php echo json_encode(lr_show_logo_version()); ?>,
            pageNames: <?php echo json_encode($pages); ?>
        };
    </script>
    <script src="assets/js/ambient.js?v=20261212-season3"></script>
    <script src="assets/js/player.js?v=20261212-eqfix4"></script>
    <script src="assets/js/app.js?v=20261227-mixreschedule1"></script>
</body>
</html>

