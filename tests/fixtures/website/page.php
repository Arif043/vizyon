<?php declare(strict_types=1); ?>
<!DOCTYPE html>
<html lang="<?= $escape($locale) ?>">
<head><meta charset="utf-8"><title><?= $escape($general['defaultTitle']) ?></title></head>
<body><main data-page="<?= $escape($pageKey) ?>"><a href="<?= $escape($basePath . $websiteRouter->url('home', $locale)) ?>">Home</a></main></body>
</html>
