<?php declare(strict_types=1);
/** Page behind the e-mail link; the token is read from the URL fragment by JavaScript and sent only to the API. */
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<title>Bestätigung</title>
<link rel="stylesheet" href="<?= $escape($assetsPath) ?>/css/theme.css">
<link rel="stylesheet" href="<?= $escape($assetsPath) ?>/css/downloads.css">
<script type="module" src="<?= $escape($assetsPath) ?>/js/downloads/confirm.js"></script>
</head>
<body class="download-confirm-page">
<main class="download-offers" data-download-confirm data-base-path="<?= $escape($basePath) ?>" aria-labelledby="download-confirm-heading">
    <h1 id="download-confirm-heading" data-download="heading">Bestätigung</h1>
    <p data-download="loading" role="status">Wird geladen …</p>
    <div data-download="error" class="download-offers-error" role="alert" tabindex="-1" hidden>
        <p data-download="error-message"></p>
        <button data-download="retry" class="button button-secondary" type="button">Erneut versuchen</button>
    </div>
    <div data-download="details" class="download-offer" hidden>
        <h2 data-download="title"></h2>
        <p data-download="facts" class="download-offer-hint"></p>
        <p data-download="explain">Mit dem Klick bestätigst du deine E-Mail-Adresse.</p>
        <button data-download="download" class="button button-primary" type="button">Datei herunterladen</button>
        <p data-download="done" class="download-offer-success" tabindex="-1" hidden>Danke, deine E-Mail-Adresse ist bestätigt. Der Download hat begonnen.</p>
    </div>
    <div data-download="next" hidden></div>
    <noscript><p>Zum Bestätigen bitte JavaScript aktivieren.</p></noscript>
</main>
</body>
</html>
