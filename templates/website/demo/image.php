<?php declare(strict_types=1); /** Expects $picture from Content::image(). */ ?>
<?php if ($picture): ?>
<picture>
    <?php if ($picture['mobile']): ?><source media="(width < 48rem)" srcset="<?= $escape($picture['mobile']['src']) ?>"><?php endif; ?>
    <img src="<?= $escape($picture['src']) ?>" alt="<?= $escape($picture['alt']) ?>">
</picture>
<?php endif; ?>
