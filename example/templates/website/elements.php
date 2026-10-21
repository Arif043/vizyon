<?php
declare(strict_types=1);
/** Recurses over presentation data only; all persistence lives in PreviewService. */
$renderElements = static function (array $items) use (&$renderElements, $escape): void {
    foreach ($items as $item): ?>
    <div class="element">
        <p class="element-label"><?= $escape($item['label']) ?></p>
        <?php if ($item['type'] === 'container'): ?>
            <ol class="instances">
            <?php foreach ($item['children'] as $children): ?>
                <li><?php $renderElements($children); ?></li>
            <?php endforeach; ?>
            </ol>
        <?php elseif ($item['type'] === 'image'): ?>
            <picture>
            <?php if ($item['mobileUrl'] ?? null): ?>
                <source media="(width < 48rem)" srcset="<?= $escape($item['mobileUrl']) ?>" type="image/webp">
            <?php endif; ?>
            <img src="<?= $escape($item['url']) ?>" alt="<?= $escape($item['alt']) ?>" loading="lazy" decoding="async">
            </picture>
        <?php elseif ($item['type'] === 'video'): ?>
            <video controls preload="metadata" aria-label="<?= $escape($item['label']) ?>">
                <?php if ($item['mobileUrl'] ?? null): ?>
                <source media="(width < 48rem)" src="<?= $escape($item['mobileUrl']) ?>" type="video/mp4">
                <?php endif; ?>
                <source src="<?= $escape($item['url']) ?>" type="video/mp4">
                Dein Browser unterstützt keine Videowiedergabe.
            </video>
        <?php elseif ($item['type'] === 'image_series'): ?>
            <div class="gallery">
            <?php foreach ($item['images'] as $image): ?>
                <picture>
                <?php if ($image['mobileUrl'] ?? null): ?>
                    <source media="(width < 48rem)" srcset="<?= $escape($image['mobileUrl']) ?>" type="image/webp">
                <?php endif; ?>
                <img src="<?= $escape($image['url']) ?>" alt="<?= $escape($image['alt']) ?>" loading="lazy" decoding="async">
                </picture>
            <?php endforeach; ?>
            </div>
        <?php elseif ($item['type'] === 'link'): ?>
            <a href="<?= $escape($item['url']) ?>"><?= $escape($item['text']) ?></a>
        <?php elseif ($item['type'] === 'date'): ?>
            <time datetime="<?= $escape($item['text']) ?>"><?= $escape($item['text']) ?></time>
        <?php else: ?>
            <p class="text"><?= $escape($item['text']) ?></p>
        <?php endif; ?>
    </div>
    <?php endforeach;
};
