<?php declare(strict_types=1); ?>
<h1><?= $escape($title ?? '') ?: 'Leistungen' ?></h1>
<?php if ($intro = $content->text('offer', 'intro')): ?><p class="demo-lead"><?= $escape($intro) ?></p><?php endif; ?>
<div class="demo-cards">
<?php foreach ($content->containers('offer', 'services') as $service): ?>
    <article class="demo-card">
        <?php $picture = $service->image('image'); require __DIR__ . '/image.php'; ?>
        <h2><?= $escape($service->text('title') ?? 'Leistung') ?></h2>
        <?php if ($text = $service->text('description')): ?><p><?= $escape($text) ?></p><?php endif; ?>
        <?php if (($price = $service->number('price_from')) !== null): ?><p class="demo-muted">ab <?= $escape(number_format($price, 2, ',', '.')) ?> €</p><?php endif; ?>
    </article>
<?php endforeach; ?>
</div>
