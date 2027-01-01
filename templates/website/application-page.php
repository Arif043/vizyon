<?php declare(strict_types=1);
/** Built-in application page for funnels without a content page for the application. */
$escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$applicationFunnelId = $funnelId; $funnelAssets = $assetsPath; $locale = 'de-DE';
?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= $escape($title) ?></title>
<link rel="stylesheet" href="<?= $escape($assetsPath) ?>/css/theme.css">
<link rel="stylesheet" href="<?= $escape($assetsPath) ?>/css/funnels.css">
</head>
<body class="funnel-confirm-page">
<main>
    <h1><?= $escape($title) ?></h1>
    <?php require __DIR__ . '/application.php'; ?>
</main>
</body>
</html>
