<?php declare(strict_types=1); ?>
<!doctype html>
<html lang="<?= $escape($locale) ?>">
<head><meta charset="utf-8"><title><?= $escape($seoTitle ?? '') ?></title></head>
<body class="site">
<h1><?= $escape($content->text('hero', 'headline') ?? 'Kein Titel') ?></h1>
<?php if ($picture = $content->image('hero', 'image')): ?><img src="<?= $escape($picture['src']) ?>" alt="<?= $escape($picture['alt']) ?>"><?php endif; ?>
<p data-phone><?= $escape($content->generalText('contact', 'phone') ?? '') ?></p>
<?php if (!empty($blogPost)): ?><article data-post="<?= $escape($blogPost['slug']) ?>"><?= $blogPost['bodyHtml'] ?></article><?php endif; ?>
<?php if (!empty($analytics)): ?><span data-analytics></span><?php endif; ?>
<?php if (!empty($popupContext['preview'])): ?><span data-popup-preview="<?= $escape(json_encode($popupContext['preview'])) ?>"></span><?php endif; ?>
</body>
</html>
