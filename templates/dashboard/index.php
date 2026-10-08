<?php
declare(strict_types=1);
$areas = ['general' => 'Allgemein', 'pages' => 'Seiten', 'statistics' => 'Statistik', 'users' => 'Benutzer und Gruppen', 'settings' => 'Einstellungen'];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Startseite · Vizyon CMS</title>
    <link rel="stylesheet" href="<?= $escape($basePath) ?>/assets/css/theme.css">
    <link rel="stylesheet" href="<?= $escape($basePath) ?>/assets/css/dashboard.css">
    <script type="module" src="<?= $escape($basePath) ?>/assets/js/dashboard/bootstrap.js"></script>
</head>
<body>
<a class="skip-link" href="#main">Zum Inhalt</a>
<div class="cms-shell" data-dashboard data-base-path="<?= $escape($basePath) ?>">
    <aside class="cms-sidebar" aria-label="CMS-Navigation">
        <a class="cms-brand" href="<?= $escape($basePath) ?>/" data-app-link><span class="cms-mark" aria-hidden="true">V</span><span>vizyon<small>CONTENT MANAGEMENT</small></span></a>
        <p class="sidebar-label">DEIN ARBEITSPLATZ</p>
        <nav class="cms-nav" aria-label="Hauptnavigation">
            <?php foreach ($areas as $key => $label): ?>
            <a href="#<?= $escape($key) ?>" data-area="<?= $escape($key) ?>" <?= $key === 'general' ? 'aria-current="page"' : '' ?>><span class="nav-marker" aria-hidden="true"></span><?= $escape($label) ?></a>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-note"><span class="sidebar-label">KLARE STRUKTUREN.</span><p>Mehr Raum für deine Inhalte.</p></div>
    </aside>
    <div class="cms-workspace">
        <header class="cms-topbar"><span>Dein CMS <span class="topbar-divider" aria-hidden="true">/</span> <span id="current-area">Allgemein</span></span><div class="account-actions"><span id="account-email"></span><button id="logout" class="button button-secondary" type="button" hidden>Abmelden</button></div></header>
        <main id="main" class="cms-main">
            <header class="cms-heading"><p class="eyebrow">ALLES AN EINEM ORT</p><h1 id="area-title" tabindex="-1">Allgemein</h1><p id="area-description">Die Grundlage für deinen Webauftritt.</p></header>
            <section id="dashboard-loading" class="cms-notice" role="status">Dein Arbeitsplatz wird geladen …</section>
            <section id="dashboard-error" class="cms-notice cms-error" role="alert" hidden><p id="dashboard-error-message"></p><button id="dashboard-retry" class="button button-secondary" type="button">Erneut versuchen</button></section>
            <section id="dashboard-guest" class="cms-card" hidden><p class="eyebrow">DEIN ZUGANG</p><h2 id="guest-title">Bitte zuerst anmelden</h2><p id="guest-description">Melde dich an, um deine Website zu verwalten.</p><a id="guest-action" class="button button-primary" href="<?= $escape($basePath) ?>/login" data-app-link>Zur Anmeldung</a></section>
            <div id="dashboard-content" hidden>
                <?php require __DIR__ . '/panels.php'; ?>
            </div>
            <noscript><p class="cms-notice cms-error">Bitte aktiviere JavaScript, um das CMS zu verwenden.</p><a class="button button-secondary" href="<?= $escape($basePath) ?>/login">Zur Anmeldung</a></noscript>
            <footer class="cms-footer">Vizyon CMS <span>Struktur im Code. Inhalte in deiner Hand.</span></footer>
        </main>
    </div>
</div>
</body>
</html>
