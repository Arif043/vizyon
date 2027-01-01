<?php declare(strict_types=1); ?>
<article class="site-prose">
    <p class="site-muted"><a href="<?= $escape($urlOf($pageKey)) ?>">← Ratgeber</a></p>
    <h1><?= $escape($blogPost['title']) ?></h1>
    <div><?= $blogPost['bodyHtml'] ?></div>
</article>
<?php if ($funnelId = $postContent->text('download')): ?>
<section class="site-funnel">
    <?php $funnelsHeading = 'Passend dazu'; require $vizyon . '/funnels.php'; ?>
</section>
<?php endif; ?>
