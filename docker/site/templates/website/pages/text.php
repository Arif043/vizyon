<?php declare(strict_types=1); ?>
<article class="site-prose">
    <h1><?= $escape($content->text('text', 'heading') ?? '') ?></h1>
    <?php foreach (preg_split('/\n\s*\n/', $content->text('text', 'body') ?? '') as $paragraph): ?>
        <?php if (trim($paragraph) !== ''): ?><p><?= nl2br($escape(trim($paragraph))) ?></p><?php endif; ?>
    <?php endforeach; ?>
</article>
