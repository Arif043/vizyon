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
    <?php if ($blogPost['commentsEnabled'] ?? false): ?>
        <link rel="stylesheet" href="<?= $escape($basePath) ?>/assets/vizyon/css/comments.css">
        <script type="module" src="<?= $escape($basePath) ?>/assets/vizyon/js/comments/public.js"></script>
    <?php endif; ?>
</head>
<body>
<a class="skip-link" href="#content">Zum Inhalt</a>
<header>
    <strong><?= $escape($general['defaultTitle'] ?: 'Vizyon Beispielwebsite') ?></strong>
    <nav aria-label="Hauptnavigation">
        <?php foreach ($navigation as $key => $page):
            try { $url = $basePath . $websiteRouter->url($key, $locale); }
            catch (\InvalidArgumentException) { continue; } ?>
            <a href="<?= $escape($url) ?>"<?= $key === $pageKey ? (isset($blogPost) ? ' aria-current="location"' : ' aria-current="page"') : '' ?>><?= $escape($page['label']) ?></a>
        <?php endforeach; ?>
    </nav>
    <?php if (count($routingSettings['routing']['languages']) > 1): ?>
    <nav aria-label="Website-Sprache">
        <?php foreach ($routingSettings['routing']['languages'] as $language):
            try { $url = $basePath . $websiteRouter->url($pageKey, $language['locale']); }
            catch (\InvalidArgumentException) { continue; } ?>
            <?php if (isset($blogPost) && $language['locale'] === $locale) $url = $basePath . $websiteRouter->postUrl($pageKey, $blogPost['slug'], $locale); ?>
            <a href="<?= $escape($url) ?>" hreflang="<?= $escape($language['locale']) ?>"<?= $language['locale'] === $locale ? ' aria-current="true"' : '' ?>><?= $escape($language['locale']) ?></a>
        <?php endforeach; ?>
    </nav>
    <?php endif; ?>
</header>
<main id="content">
    <aside class="preview-note">
        Lokale Vorschau: Seitenabschnitte zeigen Entwürfe, der Blog zeigt nur veröffentlichte Beiträge.
        <a href="<?= $escape($basePath) ?>/admin#content/<?= $escape($pageKey) ?>">Im CMS bearbeiten</a>
    </aside>
    <h1><?= $escape($blogPost['title'] ?? ($title ?: ($general['defaultTitle'] ?: $pageLabel))) ?></h1>
    <?php require __DIR__ . '/elements.php'; ?>
    <?php if (isset($blogPost)): ?>
    <article>
        <a class="blog-post-back" href="<?= $escape($basePath . $websiteRouter->url($pageKey, $locale)) ?>">Zurück zu <?= $escape($pageLabel) ?></a>
        <?php $renderElements($postFields); ?>
        <div class="blog-text"><?= $blogPost['bodyHtml'] ?></div>
        <?php if ($blogPost['commentsEnabled'] ?? false) require \Vizyon\Core\ApplicationFactory::directory() . '/templates/website/comments.php'; ?>
    </article>
    <?php endif; ?>
    <?php foreach ($sections as $id => $section): ?>
    <section aria-labelledby="section-<?= $escape($id) ?>">
        <h2 id="section-<?= $escape($id) ?>"><?= $escape($section['label']) ?></h2>
        <?php if ($section['elements'] === []): ?>
            <p>Noch keine Inhalte gespeichert. Öffne den Abschnitt im CMS und speichere deine Eingaben.</p>
            <a href="<?= $escape($basePath) ?>/admin#content/<?= $escape($pageKey) ?>/sections/<?= $escape($id) ?>">Abschnitt bearbeiten</a>
        <?php else: $renderElements($section['elements']); endif; ?>
    </section>
    <?php endforeach; ?>
    <?php if ($sections === [] && !$blog && !isset($blogPost)): ?>
        <p>Für diese Seite sind noch keine Abschnitte konfiguriert.</p>
    <?php endif; ?>
    <?php if ($blog): ?>
    <section aria-labelledby="blog-title">
        <h2 id="blog-title"><?= $escape($blog['label']) ?></h2>
        <?php if ($posts === []): ?>
            <p>Noch keine Blog-Beiträge veröffentlicht.</p>
            <a href="<?= $escape($basePath) ?>/admin#content/<?= $escape($pageKey) ?>/blog">Blog bearbeiten</a>
        <?php endif; ?>
        <?php foreach ($posts as $post): ?>
        <article>
            <h3><a href="<?= $escape($basePath . $websiteRouter->postUrl($pageKey, $post['slug'], $locale)) ?>"><?= $escape($post['title']) ?></a></h3>
        </article>
        <?php endforeach; ?>
    </section>
    <?php endif; ?>
</main>
<footer>
    <?php $contact = $generalContent['elements']['contact']['elements'] ?? []; ?>
    <?php if ($contact['email'] ?? null): ?><a href="<?= $escape('mailto:' . $contact['email']) ?>"><?= $escape($contact['email']) ?></a><?php endif; ?>
    <?php if ($contact['phone'] ?? null): ?><a href="<?= $escape('tel:' . preg_replace('/[^+0-9]/', '', $contact['phone'])) ?>"><?= $escape($contact['phone']) ?></a><?php endif; ?>
    <?php require \Vizyon\Core\ApplicationFactory::directory() . '/templates/website/statistics.php'; ?>
    <a href="<?= $escape($basePath) ?>/admin">CMS öffnen</a>
    <?php foreach ($general['socialProfiles'] ?? [] as $profile): ?>
        <a href="<?= $escape($profile['url']) ?>"><?= $escape($profile['label'] ?? $profile['platform'] ?? 'Social Media') ?></a>
    <?php endforeach; ?>
</footer>
<?php require \Vizyon\Core\ApplicationFactory::directory() . '/templates/website/popups.php'; ?>
</body>
</html>
