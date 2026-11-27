<?php declare(strict_types=1); ?>
<article class="demo-post">
    <p class="demo-muted"><a href="<?= $escape($basePath . $websiteRouter->url($pageKey, $locale)) ?>">← Gartenjournal</a></p>
    <h1><?= $escape($blogPost['title']) ?></h1>
    <?php if (($published = $dates->dateTime($blogPost['publishedAt'] ?? null)) !== null): ?>
        <p class="demo-muted"><time datetime="<?= $escape($dates->iso($blogPost['publishedAt'])) ?>"><?= $escape($published) ?></time></p>
    <?php endif; ?>
    <div class="demo-prose"><?= $blogPost['bodyHtml'] ?></div>
    <?php foreach (array_keys($blogPost['elements'] ?? []) as $field): ?>
        <?php $picture = $postContent->image($field); require __DIR__ . '/image.php'; ?>
    <?php endforeach; ?>
</article>
