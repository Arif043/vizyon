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
<main class="download-offers" data-download-confirm data-base-path="<?= $escape($basePath) ?>" aria-labelledby="funnel-step-title">
    <?php require __DIR__ . '/funnel-confirm.php'; ?>
</main>
</body>
</html>
