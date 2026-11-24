<?php declare(strict_types=1); ?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Vorschau nicht verfügbar · Vizyon CMS</title>
    <link rel="stylesheet" href="<?= $escape($basePath) ?>/assets/css/theme.css">
    <link rel="stylesheet" href="<?= $escape($basePath) ?>/assets/css/preview.css">
</head>
<body class="preview-unavailable">
<main class="preview-unavailable-panel">
    <h1>Vorschau nicht verfügbar</h1>
    <p><?= $escape($message) ?></p>
    <a class="button button-primary" href="<?= $escape($basePath) ?>/admin">Zur Verwaltung</a>
</main>
</body>
</html>
