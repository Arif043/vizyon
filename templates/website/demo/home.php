<?php declare(strict_types=1); ?>
<section class="demo-hero">
    <h1><?= $escape($content->text('hero', 'headline') ?? 'Willkommen') ?></h1>
    <?php if ($intro = $content->text('hero', 'intro')): ?><p class="demo-lead"><?= $escape($intro) ?></p><?php endif; ?>
    <?php if ($action = $content->link('hero', 'action')): ?>
        <a class="button button-primary" href="<?= $escape($action) ?>"><?= $escape($content->text('hero', 'action', 'label') ?? 'Kontakt aufnehmen') ?></a>
    <?php endif; ?>
    <?php $picture = $content->image('hero', 'image'); require __DIR__ . '/image.php'; ?>
</section>
<section>
    <h2>Eindrücke</h2>
    <?php $gallery = $content->images('impressions', 'gallery'); ?>
    <?php if ($gallery === []): ?><p class="demo-muted">Noch keine Bilder in „Eindrücke“.</p><?php endif; ?>
    <div class="demo-gallery">
        <?php foreach ($gallery as $picture) require __DIR__ . '/image.php'; ?>
    </div>
    <?php if ($film = $content->video('impressions', 'film')): ?>
        <video controls preload="metadata" src="<?= $escape($film['src']) ?>"></video>
    <?php endif; ?>
</section>
