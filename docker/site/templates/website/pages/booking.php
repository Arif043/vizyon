<?php declare(strict_types=1); ?>
<h1><?= $escape($content->text('intro', 'heading') ?? 'Termin buchen') ?></h1>
<?php if ($text = $content->text('intro', 'text')): ?><p class="site-lead"><?= $escape($text) ?></p><?php endif; ?>
<?php require $vizyon . '/appointments.php'; ?>
<script type="module" src="<?= $escape($assets) ?>/js/appointments/public.js"></script>
