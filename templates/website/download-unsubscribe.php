<?php declare(strict_types=1);
/** Page behind the unsubscribe link of follow-up e-mails; the token is read from the URL fragment by JavaScript and sent only to the API. */
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">
<title>E-Mails abbestellen</title>
<link rel="stylesheet" href="<?= $escape($assetsPath) ?>/css/theme.css">
<link rel="stylesheet" href="<?= $escape($assetsPath) ?>/css/downloads.css">
<script type="module" src="<?= $escape($assetsPath) ?>/js/downloads/unsubscribe.js"></script>
</head>
<body class="download-confirm-page">
<main class="download-offers" data-download-unsubscribe data-base-path="<?= $escape($basePath) ?>" aria-labelledby="download-unsubscribe-heading">
    <h1 id="download-unsubscribe-heading">E-Mails abbestellen</h1>
    <p data-download="loading" role="status">Wird geladen …</p>
    <div data-download="error" class="download-offers-error" role="alert" tabindex="-1" hidden>
        <p data-download="error-message"></p>
        <button data-download="retry" class="button button-secondary" type="button">Erneut versuchen</button>
    </div>
    <div data-download="details" class="download-offer" hidden>
        <p data-download="summary"></p>
        <button data-download="confirm" class="button button-primary" type="button">E-Mails abbestellen</button>
    </div>
    <p data-download="done" class="download-offer-success" tabindex="-1" hidden>Du bist abgemeldet und bekommst keine weiteren E-Mails zu diesem Download.</p>
    <noscript><p>Zum Abbestellen bitte JavaScript aktivieren.</p></noscript>
</main>
</body>
</html>
