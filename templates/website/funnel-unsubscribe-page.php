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
<link rel="stylesheet" href="<?= $escape($assetsPath) ?>/css/funnels.css">
<script type="module" src="<?= $escape($assetsPath) ?>/js/funnels/unsubscribe.js"></script>
</head>
<body class="funnel-confirm-page">
<main class="funnels" data-funnel-unsubscribe data-base-path="<?= $escape($basePath) ?>" aria-labelledby="funnel-unsubscribe-heading">
    <h1 id="funnel-unsubscribe-heading">E-Mails abbestellen</h1>
    <p data-funnel-part="loading" role="status">Wird geladen …</p>
    <div data-funnel-part="error" class="funnels-error" role="alert" tabindex="-1" hidden>
        <p data-funnel-part="error-message"></p>
        <button data-funnel-part="retry" class="button button-secondary" type="button">Erneut versuchen</button>
    </div>
    <div data-funnel-part="details" class="funnel-card" hidden>
        <p data-funnel-part="summary"></p>
        <button data-funnel-part="confirm" class="button button-primary" type="button">E-Mails abbestellen</button>
    </div>
    <p data-funnel-part="done" class="funnel-success" tabindex="-1" hidden>Du bist abgemeldet und bekommst keine weiteren E-Mails dieser Reihe.</p>
    <noscript><p>Zum Abbestellen bitte JavaScript aktivieren.</p></noscript>
</main>
</body>
</html>
