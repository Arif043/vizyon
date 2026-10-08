<?php declare(strict_types=1); ?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= $escape($title) ?> · Vizyon CMS</title>
    <link rel="stylesheet" href="<?= $escape($basePath) ?>/assets/css/theme.css">
    <link rel="stylesheet" href="<?= $escape($basePath) ?>/assets/css/auth.css">
    <script type="module" src="<?= $escape($basePath) ?>/assets/js/auth/bootstrap.js"></script>
</head>
<body>
<a class="skip-link" href="#main">Zum Inhalt</a>
<div class="auth-shell">
    <aside class="brand-panel" aria-label="Vizyon CMS">
        <a class="brand" href="<?= $escape($basePath) ?>/login"><span class="brand-mark" aria-hidden="true">V</span>vizyon<span class="brand-caption">CMS</span></a>
        <div class="brand-story">
            <p class="eyebrow">DEIN RAUM FÜR INHALTE</p>
            <h2>Eine klare Struktur.<br>Deine eigene Stimme.</h2>
            <p>Seiten gestalten. Geschichten erzählen.<br>Alles an einem Ort.</p>
            <div class="brand-illustration" aria-hidden="true"><span>Seiten</span><span>Beiträge</span><span>Sections</span></div>
        </div>
        <p class="brand-footer">Einfach verwalten. Mehr bewegen.</p>
    </aside>
    <main id="main" class="access-panel" data-auth-page data-mode="<?= $escape($mode) ?>" data-base-path="<?= $escape($basePath) ?>">
        <div class="access-content">
            <nav class="access-nav" aria-label="Kontozugang">
                <a href="<?= $escape($basePath) ?>/login" <?= $mode === 'login' ? 'aria-current="page"' : '' ?>>Anmelden</a>
                <a href="<?= $escape($basePath) ?>/register" <?= $mode === 'register' ? 'aria-current="page"' : '' ?>>Registrieren</a>
            </nav>
            <header class="access-heading">
                <p class="eyebrow">WILLKOMMEN BEI VIZYON</p>
                <h1 id="page-title" tabindex="-1"><?= $mode === 'login' ? 'Schön, dass du da bist.' : 'Dein Zugang beginnt hier.' ?></h1>
                <p id="page-intro"><?= $mode === 'login' ? 'Melde dich an und gib deinen Inhalten Raum.' : 'Richte deinen Zugang zur Website-Verwaltung ein.' ?></p>
            </header>
            <section id="loading-state" class="notice" role="status"><span class="loading-dot" aria-hidden="true"></span>Zugang wird vorbereitet …</section>
            <section id="error-state" class="notice notice-error" role="alert" hidden>
                <p id="error-message"></p><button id="retry-button" class="button button-secondary" type="button">Erneut versuchen</button>
            </section>
            <section id="empty-state" class="notice" hidden>
                <h2 id="empty-title"></h2><p id="empty-message"></p>
                <a id="empty-action" class="button button-secondary" href="<?= $escape($basePath) ?>/login">Zur Anmeldung</a>
            </section>
            <section id="success-state" class="notice notice-success" role="status" hidden>
                <h2 id="success-title"></h2><p id="success-message"></p>
                <a id="open-cms" class="button button-primary" href="<?= $escape($basePath) ?>/" data-app-link hidden>CMS öffnen</a>
                <a id="success-login" class="button button-secondary" href="<?= $escape($basePath) ?>/login" hidden>Jetzt anmelden</a>
                <a id="create-user-link" class="button button-secondary" href="<?= $escape($basePath) ?>/register" hidden>Benutzer anlegen</a>
                <button id="logout-button" class="button button-secondary" type="button" hidden>Abmelden</button>
                <button id="another-user-button" class="button button-secondary" type="button" hidden>Weiteren Benutzer anlegen</button>
            </section>
            <?php require __DIR__ . '/form.php'; ?>
            <noscript><p class="notice notice-error">Bitte aktiviere JavaScript, um dich anzumelden oder einen Zugang einzurichten.</p></noscript>
            <footer class="access-footer"><span class="footer-rule" aria-hidden="true"></span>Deine Inhalte. Dein Vizyon.</footer>
        </div>
    </main>
</div>
</body>
</html>
