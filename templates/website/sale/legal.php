<?php declare(strict_types=1);
/** Links to terms, withdrawal and privacy, as far as entered. Expects $sale, $link and $escape. */
$links = array_filter(['termsUrl' => 'AGB', 'revocationUrl' => 'Widerrufsbelehrung', 'privacyUrl' => 'Datenschutzerklärung'], static fn (string $key): bool => $sale[$key] !== '', ARRAY_FILTER_USE_KEY);
if ($links === []) return;
?>
<ul class="sale-legal">
    <?php foreach ($links as $key => $label): ?><li><a href="<?= $escape($link($sale[$key])) ?>" target="_blank" rel="noopener"><?= $escape($label) ?></a></li><?php endforeach; ?>
</ul>
