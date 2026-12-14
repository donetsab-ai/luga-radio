<?php
// Server-rendered Guest DJ pages: submit form, DJ directory/profile, guest mix page. PHP 5.3 compatible.
require_once dirname(__FILE__) . '/guest_dj.php';

function gdj_e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function gdj_abs($path)
{
    return LR_BASE_URL . lr_root() . ltrim($path, '/');
}

function gdj_share_icon()
{
    return '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.6 13.5 6.8 4M15.4 6.5l-6.8 4"/></svg>';
}

function gdj_share_button($url, $title, $text, $image, $kind, $id)
{
    return '<button class="icon-action share-button" type="button" aria-label="Share" title="Share" data-action="share" data-share-url="' . gdj_e($url) .
        '" data-share-title="' . gdj_e($title) . '" data-share-text="' . gdj_e($text) . '" data-share-image="' . gdj_e($image) .
        '" data-share-kind="' . gdj_e($kind) . '" data-share-id="' . gdj_e($id) . '">' . gdj_share_icon() . '</button>';
}

function gdj_cover_src($image, $siteRoot)
{
    return $image !== '' ? $siteRoot . $image : $siteRoot . 'assets/img/lugaradio_white.jpg';
}

function gdj_render_socials($socials)
{
    $labels = gdj_social_keys();
    $html = '';
    foreach ($socials as $key => $url) {
        $label = isset($labels[$key]) ? $labels[$key] : 'Link';
        $html .= '<a class="gdj-social" target="_blank" rel="noopener noreferrer nofollow" href="' . gdj_e($url) . '">' . gdj_e($label) . '</a>';
    }
    return $html !== '' ? '<div class="gdj-socials">' . $html . '</div>' : '';
}

function gdj_render_mix_list($mixes, $siteRoot)
{
    $html = '<div class="gdj-mix-list">';
    foreach ($mixes as $mix) {
        $html .= '<a class="gdj-mix-row" data-page="gmix" href="' . gdj_e(gdj_mix_url($mix['slug'])) . '">' .
            '<img src="' . gdj_e(gdj_cover_src($mix['image'], $siteRoot)) . '" alt="" loading="lazy">' .
            '<span><strong>' . gdj_e($mix['title']) . '</strong><small>' . gdj_e($mix['genre']) .
            ($mix['duration'] > 0 ? ' · ' . (int)$mix['duration'] . ' min' : '') . '</small></span></a>';
    }
    return $html . '</div>';
}

function gdj_render_page($page, $seo, $siteRoot)
{
    $data = $seo['gdj'];
    if ($page === 'submit') {
        gdj_render_submit();
    } elseif ($page === 'dj') {
        gdj_render_dj($seo, $data, $siteRoot);
    } else {
        gdj_render_mix($seo, $data, $siteRoot);
    }
}

function gdj_render_submit()
{
    ?>
    <section class="page-heading">
        <p class="eyebrow">GUEST DJ</p>
        <h1>Get Your Mix Heard on LUGA RADIO</h1>
        <p>Invited DJs can send their mixes to LUGA RADIO. Approved guests get their own public page, a share link for their audience and a place in our programme.</p>
    </section>
    <section class="content-card gdj-intro">
        <div class="gdj-intro-grid">
            <div>
                <h2>What you get</h2>
                <ul class="gdj-list">
                    <li>A personal DJ page with your photo, bio and social links</li>
                    <li>A published mix page with a permanent share link</li>
                    <li>Preview cards for Telegram, WhatsApp and Facebook</li>
                    <li>Exposure to the LUGA RADIO audience</li>
                </ul>
            </div>
            <div>
                <h2>Directions we play</h2>
                <p class="gdj-tags"><?php foreach (gdj_genres() as $genre) { echo '<span>' . gdj_e($genre) . '</span>'; } ?></p>
                <p class="gdj-note">Every submission is moderated before anything is published. Sending the form does not transfer any rights; broadcast and publication always need your separate permission.</p>
            </div>
        </div>
    </section>
    <section class="content-card gdj-form-card">
        <form class="contact-form gdj-form" id="guest-submit-form" method="post" enctype="multipart/form-data" novalidate>
            <input type="hidden" name="token" value="">
            <div class="contact-honeypot" aria-hidden="true"><label>Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
            <div class="gdj-grid">
                <label>DJ / Artist Name *<input type="text" name="name" maxlength="80" required><span class="field-error" data-error-for="name"></span></label>
                <label>Email * <small>Not published</small><input type="email" name="email" maxlength="254" required><span class="field-error" data-error-for="email"></span></label>
                <label>Country<input type="text" name="country" maxlength="60"><span class="field-error" data-error-for="country"></span></label>
                <label>Mix Title *<input type="text" name="title" maxlength="120" required><span class="field-error" data-error-for="title"></span></label>
                <label>Music Genre *<select name="genre" required><option value="">Choose a genre</option><?php foreach (gdj_genres() as $genre) { echo '<option>' . gdj_e($genre) . '</option>'; } ?></select><span class="field-error" data-error-for="genre"></span>                </label>
                            </div>
                            <label>Mix URL * <small>SoundCloud, Mixcloud, Google Drive, Dropbox or another link</small><input type="url" name="mix_url" maxlength="500" placeholder="https://" required><span class="field-error" data-error-for="mix_url"></span></label>
            <label>Mix Description<textarea name="description" maxlength="1500" rows="4"></textarea><span class="field-error" data-error-for="description"></span></label>
            <label>Tracklist <small>Optional</small><textarea name="tracklist" maxlength="5000" rows="6"></textarea><span class="field-error" data-error-for="tracklist"></span></label>
            <label>DJ Photo / Artwork <small>Optional. JPG or PNG, up to 3 MB</small><input type="file" name="image" accept="image/jpeg,image/png"><span class="field-error" data-error-for="image"></span></label>
            <fieldset class="gdj-social-fields">
                <legend>Social Links <small>Optional</small></legend>
                <?php foreach (gdj_social_keys() as $key => $label) { ?>
                    <label><?php echo gdj_e($label); ?><input type="url" name="social_<?php echo gdj_e($key); ?>" maxlength="300" placeholder="https://"><span class="field-error" data-error-for="social_<?php echo gdj_e($key); ?>"></span></label>
                <?php } ?>
            </fieldset>
            <label class="gdj-check"><input type="checkbox" name="consent_rules" value="1"><span>I accept the submission rules and agree that LUGA RADIO processes my data to review this submission. My email will not be published.</span></label>
            <span class="field-error" data-error-for="consent_rules"></span>
            <label class="gdj-check"><input type="checkbox" name="consent_rights" value="1"><span>I confirm that I hold the rights and permissions for the recording, tracklist and images, and that LUGA RADIO may review them. Publication and broadcast require my separate permission.</span></label>
            <span class="field-error" data-error-for="consent_rights"></span>
            <button class="primary-button" type="submit">Submit your mix</button>
            <p class="form-status" role="status"></p>
        </form>
        <div class="gdj-done" id="guest-submit-done" hidden>
            <h2>Thank you!</h2>
            <p>Your mix was received and is waiting for moderation. Reference: <strong data-reference></strong></p>
            <p>We will contact you by email after the review. Nothing is published before approval.</p>
        </div>
    </section>
    <?php
}

function gdj_render_dj($seo, $data, $siteRoot)
{
    if ($data['missing']) {
        echo '<section class="content-card"><h1>DJ not found</h1><p>This guest DJ profile could not be found.</p><a class="primary-link" data-page="dj" href="index.php?page=dj">Guest DJs →</a></section>';
        return;
    }
    $dj = $data['dj'];
    if (!$dj) {
        ?>
        <section class="page-heading"><p class="eyebrow">GUEST DJ</p><h1>Guest DJs</h1><p>DJs who have shared their mixes with LUGA RADIO.</p></section>
        <section class="content-card">
            <?php if (!$data['djs']) { ?>
                <p>No guest DJ profiles yet.</p>
            <?php } else { ?>
                <div class="gdj-dj-grid">
                    <?php foreach ($data['djs'] as $item) { ?>
                        <a class="gdj-dj-card" data-page="dj" href="<?php echo gdj_e(gdj_dj_url($item['slug'])); ?>">
                            <img src="<?php echo gdj_e(gdj_cover_src($item['image'], $siteRoot)); ?>" alt="" loading="lazy">
                            <strong><?php echo gdj_e($item['name']); ?></strong>
                            <small><?php echo gdj_e(implode(', ', $item['genres'])); ?></small>
                        </a>
                    <?php } ?>
                </div>
            <?php } ?>
            <p><a class="primary-link" data-page="submit" href="index.php?page=submit">Submit Your Mix →</a></p>
        </section>
        <?php
        return;
    }
    $image = $dj['image'] !== '' ? gdj_abs($dj['image']) : '';
    ?>
    <a class="section-link mixshow-back" data-page="dj" href="index.php?page=dj">← Guest DJs</a>
    <section class="content-card mixshow-detail episode-detail gdj-profile">
        <img class="mixshow-detail-cover" src="<?php echo gdj_e(gdj_cover_src($dj['image'], $siteRoot)); ?>" alt="<?php echo gdj_e($dj['name']); ?>">
        <div class="mixshow-detail-copy">
            <p class="eyebrow">GUEST DJ<?php echo $dj['country'] !== '' ? ' · ' . gdj_e(strtoupper($dj['country'])) : ''; ?></p>
            <h1><?php echo gdj_e($dj['name']); ?></h1>
            <?php if ($dj['genres']) { ?><p class="mixshow-author"><?php echo gdj_e(implode(' · ', $dj['genres'])); ?></p><?php } ?>
            <?php if ($dj['bio'] !== '') { ?><p class="mixshow-description"><?php echo nl2br(gdj_e($dj['bio'])); ?></p><?php } ?>
            <?php echo gdj_render_socials($dj['socials']); ?>
            <div class="episode-page-actions">
                <?php echo gdj_share_button($seo['canonical'], $dj['name'] . ' — Guest DJ on LUGA RADIO', 'Listen to ' . $dj['name'] . ' on LUGA RADIO', $image, 'dj', $dj['slug']); ?>
            </div>
        </div>
    </section>
    <section class="content-card">
        <div class="section-heading"><div><p class="eyebrow">PUBLISHED</p><h2>Mixes by <?php echo gdj_e($dj['name']); ?></h2></div></div>
        <?php echo $data['mixes'] ? gdj_render_mix_list($data['mixes'], $siteRoot) : '<p>No published mixes yet.</p>'; ?>
    </section>
    <?php
}

function gdj_render_mix($seo, $data, $siteRoot)
{
    if ($data['missing'] || !$data['mix']) {
        echo '<section class="content-card"><h1>Mix not found</h1><p>This guest mix could not be found.</p><a class="primary-link" data-page="dj" href="index.php?page=dj">Guest DJs →</a></section>';
        return;
    }
    $mix = $data['mix'];
    $image = $mix['image'] !== '' ? gdj_abs($mix['image']) : '';
    $cover = gdj_cover_src($mix['image'], $siteRoot);
    ?>
    <a class="section-link mixshow-back" data-page="dj" href="<?php echo gdj_e(gdj_dj_url($mix['dj_slug'])); ?>">← <?php echo gdj_e($mix['dj_name']); ?></a>
    <section class="content-card mixshow-detail episode-detail gdj-mix">
        <img class="mixshow-detail-cover" src="<?php echo gdj_e($cover); ?>" alt="<?php echo gdj_e($mix['title']); ?>">
        <div class="mixshow-detail-copy">
            <p class="eyebrow">GUEST MIX<?php echo $mix['genre'] !== '' ? ' · ' . gdj_e(strtoupper($mix['genre'])) : ''; ?></p>
            <h1><?php echo gdj_e($mix['title']); ?></h1>
            <p class="mixshow-author"><a data-page="dj" href="<?php echo gdj_e(gdj_dj_url($mix['dj_slug'])); ?>"><?php echo gdj_e($mix['dj_name']); ?></a><?php echo $mix['duration'] > 0 ? ' · ' . (int)$mix['duration'] . ' min' : ''; ?></p>
            <?php if ($mix['description'] !== '') { ?><p class="mixshow-description"><?php echo nl2br(gdj_e($mix['description'])); ?></p><?php } ?>
            <div class="episode-page-actions">
                <?php if ($mix['audio_url'] !== '') { ?>
                    <button class="primary-button" type="button" data-action="play-podcast" data-url="<?php echo gdj_e($mix['audio_url']); ?>" data-title="<?php echo gdj_e($mix['title']); ?>" data-artist="<?php echo gdj_e($mix['dj_name']); ?>" data-cover="<?php echo gdj_e($cover); ?>">▶ Play mix</button>
                <?php } elseif ($mix['external_url'] !== '') { ?>
                    <a class="primary-link" target="_blank" rel="noopener noreferrer nofollow" href="<?php echo gdj_e($mix['external_url']); ?>">Listen on <?php echo gdj_e(gdj_url_host($mix['external_url'])); ?> →</a>
                <?php } ?>
                <?php echo gdj_share_button($seo['canonical'], $mix['title'] . ' — ' . $mix['dj_name'], 'Listen to ' . $mix['title'] . ' by ' . $mix['dj_name'] . ' on LUGA RADIO', $image, 'gmix', $mix['slug']); ?>
            </div>
        </div>
    </section>
    <section class="podcast-inline-player content-card" id="podcast-inline-player" hidden></section>
    <?php if ($mix['tracklist'] !== '') { ?>
        <section class="content-card episode-tracklist">
            <div class="section-heading"><div><p class="eyebrow">WHAT YOU WILL HEAR</p><h2>Tracklist</h2></div></div>
            <ol>
                <?php foreach (preg_split('/\n/', $mix['tracklist']) as $line) { $line = trim($line); if ($line !== '') { echo '<li>' . gdj_e($line) . '</li>'; } } ?>
            </ol>
        </section>
    <?php } ?>
    <?php if ($data['mixes']) { ?>
        <section class="content-card">
            <div class="section-heading"><div><p class="eyebrow">MORE FROM THIS DJ</p><h2>More by <?php echo gdj_e($mix['dj_name']); ?></h2></div></div>
            <?php echo gdj_render_mix_list($data['mixes'], $siteRoot); ?>
        </section>
    <?php } ?>
    <?php
}
