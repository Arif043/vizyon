<?php declare(strict_types=1); ?>
<h1><?= $escape($content->text('intro', 'headline') ?? 'Gartenjournal') ?></h1>
<?php if ($text = $content->text('intro', 'text')): ?><p class="demo-lead"><?= $escape($text) ?></p><?php endif; ?>
<?php if (($blogPosts ?? []) === []): ?>
    <p class="demo-muted">Noch keine veröffentlichten Beiträge.</p>
<?php else: ?>
    <ul class="demo-posts">
    <?php foreach ($blogPosts as $item): ?>
        <li><article class="demo-card">
            <h2><a href="<?= $escape($basePath . $websiteRouter->postUrl($pageKey, $item['slug'], $locale)) ?>"><?= $escape($item['title']) ?></a></h2>
            <p class="demo-muted"><time datetime="<?= $escape($item['publishedAt']) ?>"><?= $escape((new DateTimeImmutable($item['publishedAt']))->format('d.m.Y')) ?></time></p>
            <p><?= $escape(mb_strimwidth(trim(strip_tags($item['bodyHtml'])), 0, 180, '…')) ?></p>
        </article></li>
    <?php endforeach; ?>
    </ul>
<?php endif; ?>
