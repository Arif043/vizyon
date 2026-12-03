<?php declare(strict_types=1); ?>
<!doctype html>
<html lang="<?= $escape($locale) ?>">
<head><meta charset="utf-8"><title><?= $escape($content->text('hero', 'headline') ?? '') ?></title></head>
<body class="site">
<h1><?= $escape($content->text('hero', 'headline') ?? 'Kein Titel') ?></h1>
<?php foreach ($content->containers('hero', 'items') as $item): ?><li data-item="<?= $escape($item->id() ?? '') ?>"><?= $escape($item->text('name') ?? '') ?></li><?php endforeach; ?>
<?php if ($link = $content->link('hero', 'cta')): ?><a href="<?= $escape($link) ?>">Mehr</a><?php endif; ?>
<?php $price = $content->number('hero', 'price'); ?><p data-price><?= $escape($price === null ? '' : number_format($price, 2, ',', '.') . ' €') ?></p>
<?php $day = $content->date('hero', 'day'); ?><time data-day datetime="<?= $escape($day ?? '') ?>"><?= $escape($dates->date($day) ?? '') ?></time>
<p data-raw><?= $escape((string) ($content->value('hero', 'headline') ?? '')) ?></p>
<p data-token><?= bin2hex(random_bytes(4)) ?></p>
<p data-phone><?= $escape($content->generalText('contact', 'phone') ?? '') ?></p>
<?php if (!empty($analytics)): ?><span data-analytics></span><?php endif; ?>
</body>
</html>
