<?php
declare(strict_types=1);
/** Embed inside the connected website's head; $headTags comes from /api/v1/general. */
if (isset($seoTitle)): ?>
<title><?= htmlspecialchars($seoTitle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></title>
<?php endif;
foreach ($headTags as $tag):
    $attribute = isset($tag['property']) ? 'property' : 'name';
?>
<meta <?= $attribute ?>="<?= htmlspecialchars($tag[$attribute], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" content="<?= htmlspecialchars($tag['content'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
<?php endforeach; ?>
<?php foreach ($headLinks ?? [] as $link): ?>
<link<?php foreach ($link as $key => $value): ?> <?= $key ?>="<?= htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"<?php endforeach; ?>>
<?php endforeach; ?>
<?php foreach ($structuredData ?? [] as $data): ?>
<script type="application/ld+json"><?= json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) ?></script>
<?php endforeach; ?>
