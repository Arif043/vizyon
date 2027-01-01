<?php declare(strict_types=1);
/** The bought lines with their files and the next step. */
if (empty($data['order'])): ?><p role="status">Deine Bestellung erreichst du über den Link aus der Bestätigungs-E-Mail.</p><?php return; endif;
$order = $data['order']; $next = $order['next'];
?>
<p class="funnel-hint">Bestellung Nr. <?= (int) $order['number'] ?>. Speichere dir diese Seite; der Link steht auch in der Bestätigungs-E-Mail.</p>
<ul class="sale-items">
<?php foreach ($order['items'] as $index => $item): ?>
    <li><span><?= $escape($item['name']) ?> – <?= $money($item['cents']) ?></span>
        <?php if ($item['file'] !== ''): ?><a class="button button-primary" href="<?= $escape($basePath . "/api/v1/orders/{$data['token']}/file/{$index}") ?>">Herunterladen</a><?php endif; ?></li>
<?php endforeach; ?>
</ul>
<?php if ($next !== null): ?>
<div class="funnel-success">
    <h2><?= $escape($next['heading']) ?></h2>
    <?php if ($next['text'] !== ''): ?><p><?= $escape($next['text']) ?></p><?php endif; ?>
    <a class="button button-primary" href="<?= $escape($link($next['url'])) ?>"><?= $escape($next['label']) ?></a>
</div>
<?php endif; ?>
