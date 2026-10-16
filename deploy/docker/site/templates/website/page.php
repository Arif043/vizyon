<?php declare(strict_types=1); ?>
<!DOCTYPE html>
<html lang="<?= $escape($locale) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php require \Vizyon\Core\ApplicationFactory::directory() . '/templates/website/seo-head.php'; ?>
    <link rel="stylesheet" href="<?= $escape($basePath) ?>/assets/vizyon/css/theme.css">
</head>
<body>
<main>
    <h1><?= $escape($blogPost['title'] ?? ($general['defaultTitle'] ?: 'Vizyon Docker-Test')) ?></h1>
    <?php if (isset($blogPost)): ?>
        <article><?= $blogPost['bodyHtml'] ?></article>
    <?php else: ?>
        <p>Diese Testwebsite liest ihre Einstellungen über die Vizyon-CMS-Schnittstelle.</p>
    <?php endif; ?>
    <nav aria-label="Navigation">
        <a href="<?= $escape($websiteRouter->url('home', $locale)) ?>">Startseite</a>
        <a href="<?= $escape($websiteRouter->url('journal', $locale)) ?>">Testblog</a>
        <a href="<?= $escape($basePath) ?>/admin">CMS öffnen</a>
    </nav>
</main>
</body>
</html>
