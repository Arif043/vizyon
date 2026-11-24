<?php declare(strict_types=1); ?>
<h1><?= $escape($content->text('intro', 'headline') ?? 'Gartenjournal') ?></h1>
<?php if ($text = $content->text('intro', 'text')): ?><p class="demo-lead"><?= $escape($text) ?></p><?php endif; ?>
<p class="demo-muted">Beiträge öffnen sich unter <?= $escape($basePath . $websiteRouter->url('journal', $locale)) ?>/&lt;beitrag&gt;.</p>
