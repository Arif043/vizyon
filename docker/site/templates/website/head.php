<?php declare(strict_types=1);
/** Head of every page of the example website; expects $escape, $basePath and the head values of Vizyon. */
$vizyon = \Vizyon\Core\ApplicationFactory::directory() . '/templates/website';
$assets = $basePath . '/assets/vizyon';
?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php require $vizyon . '/seo-head.php'; ?>
<link rel="stylesheet" href="<?= $escape($assets) ?>/css/theme.css">
<link rel="stylesheet" href="<?= $escape($assets) ?>/css/downloads.css">
<link rel="stylesheet" href="<?= $escape($assets) ?>/css/appointment-booking.css">
<link rel="stylesheet" href="<?= $escape($basePath) ?>/css/site.css">
<script type="module" src="<?= $escape($assets) ?>/js/downloads/public.js"></script>
