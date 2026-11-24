<?php declare(strict_types=1); ?>
<h1><?= $escape($title ?? '') ?: 'Kontakt' ?></h1>
<?php if ($address = $content->text('address', 'address')): ?><address><?= nl2br($escape($address)) ?></address><?php endif; ?>
<?php if ($directions = $content->link('address', 'directions')): ?>
    <p><a href="<?= $escape($directions) ?>"><?= $escape($content->text('address', 'directions', 'label') ?? 'Anfahrt') ?></a></p>
<?php endif; ?>
