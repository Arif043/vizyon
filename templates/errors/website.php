<?php declare(strict_types=1); ?>
<!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $escape($title) ?> (<?= $status ?>)</title>
    <link rel="stylesheet" href="<?= $escape($assetsPath) ?>/css/theme.css">
    <link rel="stylesheet" href="<?= $escape($assetsPath) ?>/css/website-error.css">
</head>
<body class="website-error">
<main class="website-error-content">
    <p class="website-error-status">HTTP <?= $status ?></p>
    <h1><?= $escape($title) ?></h1>
    <p class="website-error-description"><?= $escape($message) ?></p>
    <div class="website-error-actions">
        <?php if ($retryUrl !== null): ?>
            <a class="button button-primary" href="<?= $escape($retryUrl) ?>">Erneut versuchen</a>
        <?php endif; ?>
        <?php if ($status !== 503): ?>
            <a class="button <?= $retryUrl === null ? 'button-primary' : 'button-secondary' ?>"
                href="<?= $escape($homeUrl) ?>">Zur Startseite</a>
        <?php endif; ?>
    </div>
</main>
</body>
</html>
