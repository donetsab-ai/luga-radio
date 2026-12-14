<?php
$scriptName = isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '/account_removal.php';
$siteRoot = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
if ($siteRoot === '.') {
    $siteRoot = '';
}
$siteRoot = $siteRoot === '' ? '/' : $siteRoot . '/';
$escapedRoot = htmlspecialchars($siteRoot, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#9d0101">
    <meta name="robots" content="noindex, nofollow">
    <title>Delete Account — LUGA RADIO</title>
    <link rel="icon" href="<?php echo $escapedRoot; ?>assets/img/favicon.svg" type="image/svg+xml">
    <link rel="icon" href="<?php echo $escapedRoot; ?>assets/img/favicon-32.png" type="image/png" sizes="32x32">
    <link rel="icon" href="<?php echo $escapedRoot; ?>assets/img/favicon-16.png" type="image/png" sizes="16x16">
    <link rel="apple-touch-icon" href="<?php echo $escapedRoot; ?>assets/img/apple-touch-icon.png" sizes="180x180">
    <link rel="stylesheet" href="<?php echo $escapedRoot; ?>assets/css/site.css?v=20261105-account-delete-1">
</head>
<body data-site-root="<?php echo $escapedRoot; ?>">
    <main class="account-delete-standalone">
        <a class="account-delete-brand" href="<?php echo $escapedRoot; ?>index.php" aria-label="LUGA RADIO home">
            <img src="<?php echo $escapedRoot; ?>assets/img/lugaradio_header_low.png" alt="LUGA RADIO">
        </a>
        <section class="content-card account-delete-card account-delete-standalone-card" aria-labelledby="delete-account-title">
            <div class="section-heading">
                <div>
                    <p class="eyebrow">ACCOUNT REMOVAL</p>
                    <h1 id="delete-account-title">Delete your account</h1>
                </div>
            </div>
            <div class="account-delete-content">
                <p class="account-delete-copy">This permanently removes your account, profile photo, saved playlists, chat messages and track comments. Your votes will no longer be linked to your account. You will be signed out on all devices.</p>
                <p class="account-delete-identity" id="account-delete-identity" hidden></p>
                <p class="form-status" id="account-delete-status" role="status" aria-live="polite">Checking your account session…</p>
                <div class="account-delete-signin" id="account-delete-signin" hidden>
                    <p>Sign in to the account you want to delete, then open this page again.</p>
                    <a class="primary-link" href="<?php echo $escapedRoot; ?>index.php?page=playlists">Sign in</a>
                </div>
                <form id="account-delete-form" class="account-delete-form" novalidate hidden>
                    <label>Current password<input name="current_password" type="password" autocomplete="current-password" required></label>
                    <label>Type <strong>DELETE</strong> to confirm<input name="confirmation" type="text" autocomplete="off" required></label>
                    <button class="account-delete-button" type="submit">Permanently delete account</button>
                </form>
                <div class="account-delete-result is-success" id="account-delete-success" role="status" hidden>
                    <strong>Your account has been deleted.</strong>
                    <a href="<?php echo $escapedRoot; ?>index.php">Return to LUGA RADIO</a>
                </div>
            </div>
        </section>
    </main>
    <script src="<?php echo $escapedRoot; ?>assets/js/delete-account.js?v=20261105-account-delete-1" defer></script>
</body>
</html>