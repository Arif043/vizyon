<?php declare(strict_types=1); ?>
<h1><?= $escape($content->text('intro', 'heading') ?? 'Ratgeber') ?></h1>
<?php if ($text = $content->text('intro', 'text')): ?><p class="site-lead"><?= $escape($text) ?></p><?php endif; ?>
<?php if (($blogPosts ?? []) === []): ?>
    <p class="site-muted">Noch keine veröffentlichten Beiträge.</p>
<?php else: ?>
    <ul class="site-cards" role="list">
    <?php foreach ($blogPosts as $item): ?>
        <li class="site-card">
            <h2><a href="<?= $escape($basePath . $websiteRouter->postUrl($pageKey, $item['slug'], $locale)) ?>"><?= $escape($item['title']) ?></a></h2>
            <p class="site-muted"><time datetime="<?= $escape($dates->iso($item['publishedAt']) ?? '') ?>"><?= $escape($dates->date($item['publishedAt']) ?? '') ?></time></p>
            <p><?= $escape(mb_strimwidth(trim(strip_tags($item['bodyHtml'])), 0, 160, '…')) ?></p>
        </li>
    <?php endforeach; ?>
    </ul>
<?php endif; ?>
