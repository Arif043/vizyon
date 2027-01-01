<?php declare(strict_types=1);
/** Layout of the example website: header, the page body from pages/<key>.php (pages/post.php for a post) and footer. */
$nav = ['home' => 'Start', 'guide' => 'Ratgeber', 'booking' => 'Termin'];
$urlOf = static fn (string $key): string => $basePath . $websiteRouter->url($key, $locale);
$body = !empty($blogPost) ? 'post' : (in_array($pageKey, ['home', 'guide', 'booking', 'landing'], true) ? $pageKey : 'text');
$privacyUrl = $urlOf('privacy');
?>
<!doctype html>
<html lang="<?= $escape($locale) ?>">
<head>
<?php require __DIR__ . '/head.php'; ?>
</head>
<body class="site">
<a class="site-skip" href="#inhalt">Zum Inhalt</a>
<header class="site-header">
    <a class="site-brand" href="<?= $escape($urlOf('home')) ?>">Klarwerk</a>
    <nav aria-label="Hauptnavigation"><ul>
    <?php foreach ($nav as $key => $label): ?>
        <li><a href="<?= $escape($urlOf($key)) ?>"<?= $key === $pageKey ? ' aria-current="page"' : '' ?>><?= $escape($label) ?></a></li>
    <?php endforeach; ?>
    </ul></nav>
</header>
<main id="inhalt" class="site-main">
<?php require __DIR__ . '/pages/' . $body . '.php'; ?>
<div id="formular">
<?php require $vizyon . '/funnel-step.php'; ?>
</div>
<?php if ($pageKey === 'landing' && ($proof = $content->text('proof', 'text'))): ?><p class="site-muted"><?= $escape($proof) ?></p><?php endif; ?>
</main>
<footer class="site-footer">
    <p>Klarwerk ist eine erfundene Firma, die Beispiel-Website des Docker-Setups von Vizyon.</p>
    <ul>
        <li><a href="<?= $escape($urlOf('imprint')) ?>">Impressum</a></li>
        <li><a href="<?= $escape($privacyUrl) ?>">Datenschutz</a></li>
    </ul>
</footer>
<?php require $vizyon . '/statistics.php'; ?>
</body>
</html>
