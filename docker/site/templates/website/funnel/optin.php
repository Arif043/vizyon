<?php declare(strict_types=1);
/** Station "optin" of the example website: only the offer and its form below the brand, no navigation. */
$vizyon = \Vizyon\Core\ApplicationFactory::directory() . '/templates/website';
$values = $page['values'];
$text = static fn (string $key): string => is_string($values[$key] ?? null) ? $values[$key] : '';
$points = array_values(array_filter(array_map('trim', explode("\n", $text('contents')))));
$privacyUrl = $basePath . $websiteRouter->url('privacy', $locale);
?>
<!doctype html>
<html lang="<?= $escape($locale) ?>">
<head>
<?php require dirname(__DIR__) . '/head.php'; ?>
</head>
<body class="site site-landing">
<header class="site-header"><a class="site-brand" href="<?= $escape($basePath . $websiteRouter->url('home', $locale)) ?>">Klarwerk</a></header>
<main id="inhalt" class="site-main">
    <section class="site-hero">
        <?php if ($text('eyebrow') !== ''): ?><p class="site-eyebrow"><?= $escape($text('eyebrow')) ?></p><?php endif; ?>
        <h1><?= nl2br($escape($text('heading'))) ?></h1>
        <?php if ($text('intro') !== ''): ?><p class="site-lead"><?= $escape($text('intro')) ?></p><?php endif; ?>
        <?php if ($points !== []): ?>
        <h2>Das steckt drin</h2>
        <ul class="site-list"><?php foreach ($points as $point): ?><li><?= $escape($point) ?></li><?php endforeach; ?></ul>
        <?php endif; ?>
        <?php if ($text('facts') !== ''): ?><p class="site-muted"><?= $escape($text('facts')) ?></p><?php endif; ?>
    </section>
    <section class="site-funnel">
        <?php require $funnelStation; ?>
    </section>
</main>
<footer class="site-footer"><ul>
    <li><a href="<?= $escape($basePath . $websiteRouter->url('imprint', $locale)) ?>">Impressum</a></li>
    <li><a href="<?= $escape($privacyUrl) ?>">Datenschutz</a></li>
</ul></footer>
</body>
</html>
