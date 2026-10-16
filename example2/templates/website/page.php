<?php
declare(strict_types=1);
$seoTitle = trim($seoTitle ?? '') ?: 'Example 2';
?>
<!DOCTYPE html>
<html lang="<?= $escape($locale) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php require \Vizyon\Core\ApplicationFactory::directory() . '/templates/website/seo-head.php'; ?>
    <link rel="stylesheet" href="<?= $escape($basePath) ?>/assets/vizyon/css/theme.css">
    <link rel="stylesheet" href="<?= $escape($basePath) ?>/assets/website.css">
</head>
<body>
<main class="example-page">
    <h1><?= $escape($general['defaultTitle'] ?: 'Example 2') ?></h1>
    <p>Eine eigenständige Vizyon-Installation auf demselben MariaDB-Server.</p>
    <p>Der Website-Titel, SEO und die Favicons werden aus diesem CMS gelesen.</p>
    <nav aria-label="CMS-Zugang"><a href="<?= $escape($basePath) ?>/admin">CMS öffnen</a><a href="<?= $escape($basePath) ?>/admin/register">Ersten Administrator registrieren</a></nav>
</main>
</body>
</html>
