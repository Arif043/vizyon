<?php declare(strict_types=1);
/** Local demo website: one layout, page bodies in templates/website/demo/<pageKey>.php. */
$nav = ['home' => 'Start', 'services' => 'Leistungen', 'journal' => 'Gartenjournal', 'contact' => 'Kontakt', 'legal' => 'Impressum'];
$urlOf = static fn (string $key): string => $basePath . $websiteRouter->url($key, $locale);
?>
<!doctype html>
<html lang="<?= $escape($locale) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php require __DIR__ . '/seo-head.php'; ?>
<link rel="stylesheet" href="<?= $escape($basePath) ?>/assets/css/theme.css">
<link rel="stylesheet" href="<?= $escape($basePath) ?>/demo/demo.css">
</head>
<body class="demo">
<header class="demo-header">
    <a class="demo-brand" href="<?= $escape($urlOf('home')) ?>"><?= $escape($general['defaultTitle'] ?? 'Demo') ?></a>
    <nav aria-label="Hauptnavigation"><ul>
    <?php foreach ($nav as $key => $label): ?>
        <li><a href="<?= $escape($urlOf($key)) ?>"<?= $key === $pageKey ? ' aria-current="page"' : '' ?>><?= $escape($label) ?></a></li>
    <?php endforeach; ?>
    </ul></nav>
</header>
<main id="main" class="demo-main">
<?php if (!empty($blogPost)): ?>
    <?php require __DIR__ . '/demo/post.php'; ?>
<?php else: ?>
    <?php require __DIR__ . '/demo/' . $pageKey . '.php'; ?>
<?php endif; ?>
</main>
<footer class="demo-footer">
    <p>Telefon: <?= $escape($content->generalText('contact', 'phone') ?? '–') ?> · E-Mail: <?= $escape($content->generalText('contact', 'email') ?? '–') ?></p>
    <?php if (($general['socialProfiles'] ?? []) !== []): ?>
        <ul class="demo-social" aria-label="Social Media">
            <?php foreach ($general['socialProfiles'] as $profile): ?>
                <li><a href="<?= $escape($profile['url']) ?>" rel="me noopener" target="_blank"><?= $escape($profile['label']) ?></a></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <p>Lokale Demo-Website für Vizyon CMS.</p>
</footer>
<?php require __DIR__ . '/popups.php'; ?>
</body>
</html>
