<?php
// Dynamic XML sitemap: public pages, mixshows and on-demand episodes only. PHP 5.3 compatible.
require_once dirname(__FILE__) . '/inc/seo.php';

header('Content-Type: application/xml; charset=utf-8');

function sitemap_entry($url, $lastmod, $changefreq, $priority)
{
    $out = "  <url>\n    <loc>" . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . "</loc>\n";
    if ($lastmod > 0) {
        $out .= '    <lastmod>' . gmdate('Y-m-d', min($lastmod, time())) . "</lastmod>\n";
    }
    $out .= '    <changefreq>' . $changefreq . "</changefreq>\n    <priority>" . $priority . "</priority>\n  </url>\n";
    return $out;
}

$episodes = lr_public_episodes();
$latest = 0;
if ($episodes) {
    $latest = $episodes[0]['date'];
}

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
echo sitemap_entry(lr_page_url('main'), 0, 'daily', '1.0');
echo sitemap_entry(lr_page_url('schedule'), 0, 'weekly', '0.8');
echo sitemap_entry(lr_page_url('podcasts'), $latest, 'daily', '0.9');
echo sitemap_entry(lr_page_url('top40'), 0, 'weekly', '0.6');
echo sitemap_entry(lr_page_url('about'), 0, 'monthly', '0.4');
echo sitemap_entry(lr_page_url('submit'), 0, 'monthly', '0.4');
require_once dirname(__FILE__) . '/inc/guest_dj.php';
foreach (gdj_public_djs() as $guestDj) {
    echo sitemap_entry(lr_page_url('dj', array('name' => $guestDj['slug'])), 0, 'monthly', '0.5');
}
foreach (gdj_public_mixes('') as $guestMix) {
    echo sitemap_entry(lr_page_url('gmix', array('mix' => $guestMix['slug'])), $guestMix['published_at'], 'monthly', '0.5');
}
echo sitemap_entry(LR_BASE_URL . lr_root() . 'privacy.php', 0, 'yearly', '0.2');

$shows = lr_unique_shows();
if ($shows) {
    foreach ($shows as $show) {
        $showEpisodes = lr_show_episodes($show);
        $showLast = count($showEpisodes) ? $showEpisodes[0]['date'] : 0;
        echo sitemap_entry(lr_show_url($show), $showLast, 'weekly', '0.7');
    }
}
if ($episodes) {
    foreach ($episodes as $episode) {
        echo sitemap_entry(lr_episode_url($episode), $episode['date'], 'monthly', '0.6');
    }
}
echo '</urlset>' . "\n";
