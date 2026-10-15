<?php declare(strict_types=1); ?>
<!doctype html>
<html lang="<?= $escape($locale) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php require \Vizyon\Core\ApplicationFactory::directory() . '/templates/website/seo-head.php'; ?>
    <?php if ($icon = $general['favicon']['faviconUrl'] ?? null): ?>
        <link rel="icon" href="<?= $escape($icon) ?>">
    <?php endif; ?>
    <link rel="stylesheet" href="<?= $escape($basePath) ?>/assets/vizyon/css/theme.css">
    <link rel="stylesheet" href="<?= $escape($basePath) ?>/assets/website.css">
</head>
<body>
<a class="skip-link" href="#content">Zum Inhalt</a>
<header>
    <strong><?= $escape($general['defaultTitle'] ?: 'Vizyon Beispielwebsite') ?></strong>
    <nav aria-label="Hauptnavigation">
        <?php foreach ($navigation as $key => $page):
            try { $url = $basePath . $websiteRouter->url($key, $locale); }
            catch (\InvalidArgumentException) { continue; } ?>
            <a href="<?= $escape($url) ?>"<?= $key === $pageKey ? ' aria-current="page"' : '' ?>><?= $escape($page['label']) ?></a>
        <?php endforeach; ?>
    </nav>
    <?php if (count($routingSettings['routing']['languages']) > 1): ?>
    <nav aria-label="Website-Sprache">
        <?php foreach ($routingSettings['routing']['languages'] as $language):
            try { $url = $basePath . $websiteRouter->url($pageKey, $language['locale']); }
            catch (\InvalidArgumentException) { continue; } ?>
            <a href="<?= $escape($url) ?>" hreflang="<?= $escape($language['locale']) ?>"<?= $language['locale'] === $locale ? ' aria-current="true"' : '' ?>><?= $escape($language['locale']) ?></a>
        <?php endforeach; ?>
    </nav>
    <?php endif; ?>
</header>
<main id="content">
    <aside class="preview-note">
        Lokale Entwurfsvorschau – zeigt gespeicherte, noch nicht veröffentlichte CMS-Inhalte.
        <a href="<?= $escape($basePath) ?>/admin#content/<?= $escape($pageKey) ?>">Im CMS bearbeiten</a>
    </aside>
    <h1><?= $escape($title ?: ($general['defaultTitle'] ?: $pageLabel)) ?></h1>
    <?php require __DIR__ . '/elements.php'; ?>
    <?php foreach ($sections as $id => $section): ?>
    <section aria-labelledby="section-<?= $escape($id) ?>">
        <h2 id="section-<?= $escape($id) ?>"><?= $escape($section['label']) ?></h2>
        <?php if ($section['elements'] === []): ?>
            <p>Noch keine Inhalte gespeichert. Öffne den Abschnitt im CMS und speichere deine Eingaben.</p>
            <a href="<?= $escape($basePath) ?>/admin#content/<?= $escape($pageKey) ?>/sections/<?= $escape($id) ?>">Abschnitt bearbeiten</a>
        <?php else: $renderElements($section['elements']); endif; ?>
    </section>
    <?php endforeach; ?>
    <?php if ($sections === [] && !$blog): ?>
        <p>Für diese Seite sind noch keine Abschnitte konfiguriert.</p>
    <?php endif; ?>
    <?php if ($blog): ?>
    <section aria-labelledby="blog-title">
        <h2 id="blog-title"><?= $escape($blog['label']) ?></h2>
        <?php if ($posts === []): ?>
            <p>Noch keine Blog-Beiträge gespeichert.</p>
            <a href="<?= $escape($basePath) ?>/admin#content/<?= $escape($pageKey) ?>/blog">Blog bearbeiten</a>
        <?php endif; ?>
        <?php foreach ($posts as $post): ?>
        <article>
            <h3><?= $escape($post['title']) ?></h3>
            <p class="text"><?= $escape($post['excerpt']) ?></p>
            <p class="text"><?= $escape($post['body']) ?></p>
        </article>
        <?php endforeach; ?>
    </section>
    <?php endif; ?>
</main>
<footer>
    <a href="<?= $escape($basePath) ?>/admin">CMS öffnen</a>
    <?php foreach ($general['socialProfiles'] ?? [] as $profile): ?>
        <a href="<?= $escape($profile['url']) ?>"><?= $escape($profile['label'] ?? $profile['platform'] ?? 'Social Media') ?></a>
    <?php endforeach; ?>
</footer>
</body>
</html>
