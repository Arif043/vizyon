<?php declare(strict_types=1); ?>
<article class="site-prose">
    <p class="site-muted"><a href="<?= $escape($urlOf($pageKey)) ?>">← Ratgeber</a></p>
    <h1><?= $escape($blogPost['title']) ?></h1>
    <div><?= $blogPost['bodyHtml'] ?></div>
</article>
<?php if ($downloadOffer = $postContent->text('download')): ?>
<section class="site-offer">
    <?php $downloadsHeading = 'Passend dazu'; require $vizyon . '/downloads.php'; ?>
</section>
<?php endif; ?>
