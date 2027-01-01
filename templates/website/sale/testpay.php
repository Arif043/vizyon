<?php declare(strict_types=1);
/** Stands in for the provider's payment page while no real provider is configured; asks for no payment data. */
$order = $data['order'];
?>
<h1>Testzahlung</h1>
<p>Hier stünde die Bezahlseite des Zahlungsanbieters. Gib nirgends echte Zahlungsdaten ein.</p>
<ul class="sale-items">
<?php foreach ($order['items'] as $item): ?><li><span><?= $escape($item['name']) ?> – <?= $money($item['cents']) ?></span></li><?php endforeach; ?>
</ul>
<p class="sale-price"><strong>Gesamt: <?= $money($order['cents']) ?></strong></p>
<form class="sale-form" method="post" action="<?= $escape($basePath . '/api/v1/payments/test/' . $data['reference']) ?>">
    <button class="button button-primary" type="submit" name="answer" value="pay">Zahlung erfolgreich simulieren</button>
    <button class="button button-secondary" type="submit" name="answer" value="cancel">Abbrechen</button>
</form>
