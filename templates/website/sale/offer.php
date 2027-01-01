<?php declare(strict_types=1);
/** Upsell or downsell: one product, one binding button and a clear "no". */
$product = $data['product']; $sale = $data['offer']->sale(); $action = $basePath . "/order/{$data['token']}/{$data['step']}";
?>
<p class="download-offer-hint" role="status">Deine Bestellung ist bezahlt.</p>
<h1><?= $escape($data['heading']) ?></h1>
<?php if ($data['text'] !== ''): ?><p class="sale-text"><?= $escape($data['text']) ?></p><?php endif; ?>
<h2><?= $escape($product['name']) ?></h2>
<?php if ($product['description'] !== ''): ?><p class="sale-text"><?= $escape($product['description']) ?></p><?php endif; ?>
<p class="sale-price"><strong><?= $money($product['cents']) ?></strong> <span><?= $escape($product['taxNote']) ?></span></p>
<?php require __DIR__ . '/legal.php'; ?>
<p class="download-offer-hint">Das ist eine neue Bestellung. Du bezahlst sie noch einmal auf der Seite des Zahlungsanbieters.<?= $sale['waiverText'] !== '' ? ' Mit dem Bestellen bestätigst du: ' . $escape($sale['waiverText']) : '' ?></p>
<form class="sale-form" method="post" action="<?= $escape($action) ?>">
    <button class="button button-primary" type="submit" name="answer" value="yes"><?= $escape($data['button']) ?></button>
    <button class="button button-secondary" type="submit" name="answer" value="no">Nein danke</button>
</form>
