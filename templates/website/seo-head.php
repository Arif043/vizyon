<?php
declare(strict_types=1);
/** Embed inside the connected website's head; $headTags comes from /api/v1/general. */
foreach ($headTags as $tag):
    $attribute = isset($tag['property']) ? 'property' : 'name';
?>
<meta <?= $attribute ?>="<?= htmlspecialchars($tag[$attribute], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" content="<?= htmlspecialchars($tag['content'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
<?php endforeach; ?>
