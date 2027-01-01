<?php declare(strict_types=1);
/**
 * The built-in page behind every standard template: the texts of the page and the block of its station, without
 * navigation. A website replaces it per station with its own templates/website/funnel/<template>.php.
 */
$values = $page['values'];
$text = static fn (string $key): string => is_string($values[$key] ?? null) ? $values[$key] : '';
$points = array_values(array_filter(array_map('trim', explode("\n", $text('contents')))));
?>
<!doctype html>
<html lang="<?= $escape($locale) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php require dirname(__DIR__) . '/seo-head.php'; ?>
<link rel="stylesheet" href="<?= $escape($funnelAssets) ?>/css/theme.css">
<link rel="stylesheet" href="<?= $escape($funnelAssets) ?>/css/funnels.css">
</head>
<body class="funnel-confirm-page">
<main class="funnel-landing">
    <?php if ($text('eyebrow') !== ''): ?><p class="funnel-hint"><?= $escape($text('eyebrow')) ?></p><?php endif; ?>
    <?php if ($text('heading') !== ''): ?><h1><?= nl2br($escape($text('heading'))) ?></h1><?php endif; ?>
    <?php foreach (['intro', 'text'] as $key): if ($text($key) !== ''): ?><p class="sale-text"><?= $escape($text($key)) ?></p><?php endif; endforeach; ?>
    <?php if ($points !== []): ?><ul><?php foreach ($points as $point): ?><li><?= $escape($point) ?></li><?php endforeach; ?></ul><?php endif; ?>
    <?php if ($text('facts') !== ''): ?><p class="funnel-hint"><?= $escape($text('facts')) ?></p><?php endif; ?>
    <?php require $funnelStation; ?>
</main>
</body>
</html>
