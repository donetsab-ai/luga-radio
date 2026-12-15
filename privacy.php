<?php
$appName = 'Luga Radio';
$effectiveDate = 'February 15, 2026';
$contactEmail = 'lugaradiocyprus@gmail.com';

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
    <meta name="description" content="Privacy Policy for the Luga Radio mobile application.">
    <title>Privacy Policy | LUGA RADIO</title>
    <link rel="canonical" href="https://www.lradio.in/privacy.php">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="LUGA RADIO">
    <meta property="og:title" content="Privacy Policy | LUGA RADIO">
    <meta property="og:description" content="Privacy Policy for the Luga Radio mobile application.">
    <meta property="og:url" content="https://www.lradio.in/privacy.php">
    <meta property="og:image" content="https://www.lradio.in/assets/img/mainlogo_m.png">
    <meta name="twitter:card" content="summary">
    <link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
    <link rel="icon" href="assets/img/favicon-32.png" type="image/png" sizes="32x32">
    <link rel="icon" href="assets/img/favicon-16.png" type="image/png" sizes="16x16">
    <link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png" sizes="180x180">
    <link rel="stylesheet" href="assets/css/site.css?v=20261213-ambient1">
</head>
<body data-page="privacy">
    <div class="ambient-effects" aria-hidden="true">
        <span class="ambient-orb ambient-orb-one"></span>
        <span class="ambient-orb ambient-orb-two"></span>
        <span class="ambient-orb ambient-orb-three"></span>
        <i class="ambient-particle ambient-particle-one"></i>
        <i class="ambient-particle ambient-particle-two"></i>
        <i class="ambient-particle ambient-particle-three"></i>
    </div>
    <div class="site-shell">
        <header class="topbar">
            <a class="brand" href="index.php" aria-label="LUGA RADIO home">
                <img src="assets/img/lugaradio_header_low.png" alt="Luga Radio" onerror="this.onerror=null;this.src='assets/img/mainlogo_m.png';">
            </a>
            <div class="topbar-current">
                <span class="topbar-indicator" aria-hidden="true"></span>
                <span>Privacy Policy</span>
            </div>
            <a class="privacy-home-link" href="index.php">Back to LUGA RADIO <span aria-hidden="true">→</span></a>
        </header>

        <main class="main-content privacy-main">
            <section class="page-heading" aria-labelledby="privacy-title">
                <p class="eyebrow">YOUR PRIVACY MATTERS</p>
                <h1 id="privacy-title">Privacy Policy</h1>
                <p>How the LUGA RADIO mobile app handles information.</p>
            </section>

            <article class="content-card privacy-policy">
                <p class="privacy-meta"><strong><?php echo h($appName); ?></strong><br>
                Effective date: <?php echo h($effectiveDate); ?></p>

                <p>This Privacy Policy explains how the mobile application <?php echo h($appName); ?> collects, uses, and protects information when you use it.</p>

                <section>
                    <h2>Information We Collect</h2>
                    <p>The app does not require registration and does not collect personal information such as name, phone number, or address.</p>
                    <p>We may automatically collect technical information such as device type, OS version, IP address, app version, crash logs, and usage statistics.</p>
                </section>

                <section>
                    <h2>How We Use Information</h2>
                    <ul>
                        <li>To provide and maintain the radio streaming service</li>
                        <li>To improve app stability and performance</li>
                        <li>To analyze usage and fix technical issues</li>
                        <li>To display ads (if enabled)</li>
                    </ul>
                </section>

                <section>
                    <h2>Third-Party Services</h2>
                    <p>The app may use third-party services such as Google Play Services, Google AdMob, and Firebase Analytics. These services may collect data according to their own privacy policies.</p>
                    <p>Google Privacy Policy: <a href="https://policies.google.com/privacy" target="_blank" rel="noopener noreferrer">policies.google.com/privacy</a></p>
                </section>

                <section>
                    <h2>Children's Privacy</h2>
                    <p>The app is not directed to children under 13. We do not knowingly collect personal information from children.</p>
                </section>

                <section>
                    <h2>Security</h2>
                    <p>We take reasonable measures to protect information, but no method of transmission over the Internet is completely secure.</p>
                </section>

                <section>
                    <h2>Changes to This Policy</h2>
                    <p>We may update this Privacy Policy from time to time. Updates will be posted on this page with a revised effective date.</p>
                </section>

                <section>
                    <h2>Contact</h2>
                    <p>Email: <a href="mailto:<?php echo h($contactEmail); ?>"><?php echo h($contactEmail); ?></a></p>
                </section>
            </article>
        </main>

        <footer class="site-footer">
            <span>Copyright © 2005-<?php echo date('Y'); ?></span>
            <span class="footer-tagline">Dance Radio Station · Cyprus</span>
        </footer>
    </div>
</body>
</html>
