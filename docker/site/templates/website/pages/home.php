<?php declare(strict_types=1); ?>
<section class="site-hero">
    <h1><?= $escape($content->text('hero', 'headline') ?? 'Willkommen') ?></h1>
    <?php if ($intro = $content->text('hero', 'intro')): ?><p class="site-lead"><?= $escape($intro) ?></p><?php endif; ?>
    <a class="button button-primary" href="<?= $escape($content->link('hero', 'action') ?? $urlOf('booking')) ?>"><?= $escape($content->text('hero', 'action', 'label') ?? 'Erstgespräch buchen') ?></a>
</section>
<?php $items = $content->containers('benefits', 'items'); ?>
<?php if ($items !== []): ?>
<section>
    <h2><?= $escape($content->text('benefits', 'heading') ?? 'Vorteile') ?></h2>
    <ul class="site-cards" role="list">
    <?php foreach ($items as $item): ?>
        <li class="site-card"><h3><?= $escape($item->text('title') ?? '') ?></h3>
            <?php if ($text = $item->text('text')): ?><p><?= $escape($text) ?></p><?php endif; ?></li>
    <?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>
<?php if ($downloadOffer = $content->text('offer', 'download')): ?>
<section class="site-offer">
    <?php if ($text = $content->text('offer', 'text')): ?><p class="site-lead"><?= $escape($text) ?></p><?php endif; ?>
    <?php $downloadsHeading = $content->text('offer', 'heading') ?? 'Kostenlos anfordern'; require $vizyon . '/downloads.php'; ?>
</section>
<?php endif; ?>
