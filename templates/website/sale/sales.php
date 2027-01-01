<?php declare(strict_types=1);
/** Built-in sales page: heading of the hook, the story and the one action. */
?>
<h1><?= $escape($data['heading']) ?></h1>
<?php if ($data['hook']['heading'] !== ''): ?><p class="funnel-step-heading"><?= nl2br($escape($data['hook']['heading'])) ?></p><?php endif; ?>
<?php if ($data['hook']['intro'] !== ''): ?><p><?= $escape($data['hook']['intro']) ?></p><?php endif; ?>
<?php if ($data['text'] !== ''): ?><p class="sale-text"><?= $escape($data['text']) ?></p><?php endif; ?>
<?php if ($data['product'] !== null): ?>
<p class="sale-price"><?= $escape($data['product']['name']) ?>: <strong><?= $money($data['product']['cents']) ?></strong> <span><?= $escape($data['product']['taxNote']) ?></span></p>
<a class="button button-primary" href="<?= $escape($basePath . $data['orderPath']) ?>">Jetzt bestellen</a>
<?php else: ?><p>Dieses Angebot ist gerade nicht verfügbar.</p><?php endif; ?>
<script type="module" src="<?= $escape($assetsPath) ?>/js/downloads/funnel-page.js"></script>
<div data-funnel-page="optin" data-offer="<?= $escape($data['offer']->id()) ?>" data-hook="<?= $escape($data['hook']['id']) ?>" data-base-path="<?= $escape($basePath) ?>"></div>
