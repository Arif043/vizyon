<?php declare(strict_types=1);
/** Own page of a lead magnet or a newsletter sign-up: only the offer and its form, no navigation. Vizyon passes $downloadPage. */
$page = $downloadPage['page'];
$downloadOffer = $downloadPage['id'];
$downloadsHeading = $downloadPage['application'] ? 'Jetzt eintragen' : ($downloadPage['newsletterOnly'] ? 'Jetzt anmelden' : 'Jetzt kostenlos anfordern');
$privacyUrl = $basePath . $websiteRouter->url('privacy', $locale);
?>
<!doctype html>
<html lang="<?= $escape($locale) ?>">
<head>
<?php require __DIR__ . '/head.php'; ?>
</head>
<body class="site site-landing">
<header class="site-header"><a class="site-brand" href="<?= $escape($basePath . $websiteRouter->url('home', $locale)) ?>">Klarwerk</a></header>
<main id="inhalt" class="site-main">
    <section class="site-hero">
        <?php if ($page['eyebrow'] !== ''): ?><p class="site-eyebrow"><?= $escape($page['eyebrow']) ?></p><?php endif; ?>
        <h1><?= nl2br($escape($page['heading'])) ?></h1>
        <?php if ($page['intro'] !== ''): ?><p class="site-lead"><?= $escape($page['intro']) ?></p><?php endif; ?>
        <?php if ($page['contents'] !== []): ?>
        <h2>Das steckt drin</h2>
        <ul class="site-list">
            <?php foreach ($page['contents'] as $item): ?><li><?= $escape($item) ?></li><?php endforeach; ?>
        </ul>
        <?php endif; ?>
        <?php if ($page['facts'] !== ''): ?><p class="site-muted"><?= $escape($page['facts']) ?></p><?php endif; ?>
    </section>
    <section class="site-offer">
        <?php require $vizyon . '/downloads.php'; ?>
    </section>
</main>
<footer class="site-footer"><ul>
    <li><a href="<?= $escape($basePath . $websiteRouter->url('imprint', $locale)) ?>">Impressum</a></li>
    <li><a href="<?= $escape($privacyUrl) ?>">Datenschutz</a></li>
</ul></footer>
</body>
</html>
