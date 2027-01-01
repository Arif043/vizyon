<?php declare(strict_types=1);
/** Upsell or downsell: one product, one binding button and a clear "no". */
if (empty($data['offer'])): ?><p role="status">Dieses Angebot gibt es direkt nach einer Bestellung.</p><?php return; endif;
$offer = $data['offer']; $product = $offer['product']; $sale = $offer['sale'];
?>
<p class="funnel-hint" role="status">Deine Bestellung ist bezahlt.</p>
<h2><?= $escape($product['name']) ?></h2>
<?php if ($product['description'] !== ''): ?><p class="sale-text"><?= $escape($product['description']) ?></p><?php endif; ?>
<p class="sale-price"><strong><?= $money($product['cents']) ?></strong> <span><?= $escape($product['taxNote']) ?></span></p>
<?php require __DIR__ . '/legal.php'; ?>
<p class="funnel-hint">Das ist eine neue Bestellung. Du bezahlst sie noch einmal auf der Seite des Zahlungsanbieters.<?= $sale['waiverText'] !== '' ? ' Mit dem Bestellen bestätigst du: ' . $escape($sale['waiverText']) : '' ?></p>
<form class="sale-form" method="post" action="<?= $escape($basePath . "/api/v1/orders/{$data['token']}/{$page['role']}") ?>">
    <button class="button button-primary" type="submit" name="answer" value="yes"><?= $escape($sale['orderButton']) ?></button>
    <button class="button button-secondary" type="submit" name="answer" value="no">Nein danke</button>
</form>
