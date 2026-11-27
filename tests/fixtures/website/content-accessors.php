<?php declare(strict_types=1); ?>
<!doctype html>
<html lang="<?= $escape($locale) ?>">
<head><meta charset="utf-8"><title>Content accessors</title></head>
<body>
<h1><?= $escape($content->text('hero', 'headline') ?? 'Fallback') ?></h1>
<p><?= $escape($content->generalText('contact', 'phone') ?? '') ?></p>
<p><?= $escape($postContent->text('author') ?? '') ?></p>
<?php if ($picture = $content->image('hero', 'image')): ?>
<img src="<?= $escape($picture['src']) ?>" alt="<?= $escape($picture['alt']) ?>">
<?php endif; ?>
<?php if (isset($blogPosts)): ?><ol data-posts><?php foreach ($blogPosts as $item): ?><li><?= $escape($item['title']) ?></li><?php endforeach; ?></ol><?php endif; ?>
<time data-date datetime="<?= $escape($dates->iso('2026-11-26T23:30:00+00:00')) ?>"><?= $escape($dates->dateTime('2026-11-26T23:30:00+00:00')) ?></time>
<span data-raw="<?= $escape($sections['hero']['headline'] ?? 'Raw fallback') ?>"></span>
</body>
</html>
