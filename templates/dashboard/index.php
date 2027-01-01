<?php
declare(strict_types=1);
$areas = ['general' => 'Allgemein', 'content' => 'Inhalt', 'blogs' => 'Blogs', 'popups' => 'Popups', 'funnels' => 'Funnels', 'emails' => 'E-Mails', 'appointments' => 'Termine', 'statistics' => 'Statistik', 'users' => 'Benutzer und Gruppen'];
$areaIcons = require __DIR__ . '/icons.php';
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" type="image/svg+xml" sizes="any" href="<?= $escape($assetsPath) ?>/images/vizyon-mark.svg">
    <meta name="robots" content="noindex, nofollow">
    <title>Startseite · Vizyon CMS</title>
    <link rel="stylesheet" href="<?= $escape($assetsPath) ?>/css/theme.css">
    <link rel="stylesheet" href="<?= $escape($assetsPath) ?>/css/dashboard.css">
    <link rel="stylesheet" href="<?= $escape($assetsPath) ?>/css/panes.css">
    <link rel="stylesheet" href="<?= $escape($assetsPath) ?>/css/settings.css">
    <link rel="stylesheet" href="<?= $escape($assetsPath) ?>/css/social.css">
    <link rel="stylesheet" href="<?= $escape($assetsPath) ?>/css/content.css">
    <link rel="stylesheet" href="<?= $escape($assetsPath) ?>/css/visual-editor.css">
    <link rel="stylesheet" href="<?= $escape($assetsPath) ?>/css/users.css">
    <link rel="stylesheet" href="<?= $escape($assetsPath) ?>/css/api-tokens.css">
    <link rel="stylesheet" href="<?= $escape($assetsPath) ?>/css/snackbar.css">
    <link rel="stylesheet" href="<?= $escape($assetsPath) ?>/vendor/quill/quill.core.css">
    <link rel="stylesheet" href="<?= $escape($assetsPath) ?>/css/blog-editor.css">
    <link rel="stylesheet" href="<?= $escape($assetsPath) ?>/css/comments.css">
    <link rel="stylesheet" href="<?= $escape($assetsPath) ?>/css/statistics.css">
    <link rel="stylesheet" href="<?= $escape($assetsPath) ?>/css/blogs.css">
    <link rel="stylesheet" href="<?= $escape($assetsPath) ?>/css/image-editor.css">
    <link rel="stylesheet" href="<?= $escape($assetsPath) ?>/css/campaigns.css">
    <link rel="stylesheet" href="<?= $escape($assetsPath) ?>/css/appointments.css">
    <link rel="stylesheet" href="<?= $escape($assetsPath) ?>/css/download-admin.css">
    <link rel="stylesheet" href="<?= $escape($assetsPath) ?>/css/funnel.css">
    <link rel="stylesheet" href="<?= $escape($assetsPath) ?>/css/funnel-detail.css">
    <link rel="stylesheet" href="<?= $escape($assetsPath) ?>/css/emails.css">
    <script type="module" src="<?= $escape($assetsPath) ?>/js/dashboard/bootstrap.js"></script>
</head>
<body>
<a class="skip-link" href="#main">Zum Inhalt</a>
<div class="cms-shell" data-dashboard data-base-path="<?= $escape($basePath) ?>">
    <header class="cms-appbar">
        <div class="cms-appbar-head">
            <a class="cms-brand" href="<?= $escape($adminPath) ?>" aria-label="Vizyon CMS, Version <?= $escape($coreVersion) ?> – Startseite"><img src="<?= $escape($assetsPath) ?>/images/vizyon-logo.svg" alt="" width="560" height="144"><span class="cms-brand-meta"><span class="cms-brand-caption">CMS</span><span class="cms-version">Version <?= $escape($coreVersion) ?></span></span></a>
            <button id="mobile-nav-toggle" class="mobile-nav-toggle" type="button" aria-expanded="false" aria-controls="cms-navigation" aria-label="Bereich wechseln. Aktuell: Allgemein" hidden>
                <span class="mobile-nav-caption">Bereich</span><span id="mobile-nav-label">Allgemein</span>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
            </button>
        </div>
        <div id="cms-navigation" class="cms-drawer">
            <nav class="cms-nav" aria-label="Hauptnavigation">
                <?php foreach ($areas as $key => $label): ?>
                <a href="#<?= $escape($key) ?>" data-area="<?= $escape($key) ?>" <?= $key === 'general' ? 'aria-current="page"' : '' ?>><svg class="cms-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><?= $areaIcons[$key] ?></svg><span><?= $escape($label) ?></span></a>
                <?php endforeach; ?>
            </nav>
            <?php require __DIR__ . '/content-language.php'; ?>
            <div class="cms-account">
                <a class="cms-site-link" href="<?= $escape($basePath) ?>/" target="_blank" rel="noopener"><svg class="cms-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><?= $areaIcons['external'] ?></svg><span>Website ansehen<span class="sr-only"> (neuer Tab)</span></span></a>
                <div class="cms-identity">
                    <span id="account-initials" class="cms-avatar" aria-hidden="true"></span>
                    <span class="cms-identity-text"><span id="account-username"></span><span id="account-group" class="cms-identity-group"></span></span>
                </div>
                <div class="account-actions">
                    <button id="password-open" class="button button-quiet" type="button" aria-controls="password-dialog" hidden>Passwort ändern</button>
                    <button id="logout" class="button button-quiet" type="button" hidden>Abmelden</button>
                </div>
            </div>
        </div>
    </header>
    <main id="main" class="cms-main">
        <h1 id="area-title" tabindex="-1">Allgemein</h1>
        <section id="dashboard-loading" class="cms-notice" role="status">Dein Arbeitsplatz wird geladen …</section>
        <section id="dashboard-error" class="cms-notice cms-error" role="alert" hidden><p id="dashboard-error-message"></p><button id="dashboard-retry" class="button button-secondary" type="button">Erneut versuchen</button></section>
        <section id="dashboard-guest" class="cms-section" hidden><h2 id="guest-title">Bitte zuerst anmelden</h2><p id="guest-description">Melde dich an, um deine Website zu verwalten.</p><a id="guest-action" class="button button-primary" href="<?= $escape($adminPath) ?>/login" data-app-link>Zur Anmeldung</a></section>
        <div id="dashboard-content" hidden>
            <?php require __DIR__ . '/panels.php'; ?>
        </div>
        <noscript><p class="cms-notice cms-error">Bitte aktiviere JavaScript, um das CMS zu verwenden.</p><a class="button button-secondary" href="<?= $escape($adminPath) ?>/login">Zur Anmeldung</a></noscript>
    </main>
    <?php require __DIR__ . '/image-editor.php'; ?>
    <?php require __DIR__ . '/api-tokens.php'; ?>
    <?php require __DIR__ . '/password-change.php'; ?>
    <?php require __DIR__ . '/action-dialog.php'; ?>
    <?php require __DIR__ . '/snackbar.php'; ?>
</div>
</body>
</html>
