<?php declare(strict_types=1);
/** Thank-you page: the bought lines with their files and the next step. */
$next = $data['next'];
?>
<h1>Danke für deine Bestellung</h1>
<?php if ($data['text'] !== ''): ?><p class="sale-text"><?= $escape($data['text']) ?></p><?php endif; ?>
<p class="download-offer-hint">Bestellung Nr. <?= (int) $data['number'] ?>. Speichere dir diese Seite; der Link steht auch in der Bestätigungs-E-Mail.</p>
<ul class="sale-items">
<?php foreach ($data['items'] as $index => $item): ?>
    <li><span><?= $escape($item['name']) ?> – <?= $money($item['cents']) ?></span>
        <?php if ($item['file'] !== ''): ?><a class="button button-primary" href="<?= $escape($basePath . "/order/{$data['token']}/file/{$index}") ?>">Herunterladen</a><?php endif; ?></li>
<?php endforeach; ?>
</ul>
<?php if ($next !== null): ?>
<div class="download-offer-success">
    <h2><?= $escape($next['heading']) ?></h2>
    <?php if ($next['text'] !== ''): ?><p><?= $escape($next['text']) ?></p><?php endif; ?>
    <a class="button button-primary" href="<?= $escape($link($next['url'])) ?>"><?= $escape($next['label']) ?></a>
</div>
<?php endif; ?>
