<?php declare(strict_types=1);
/** Built-in pages of a sales funnel; `$part` names the file in sale/ and `$content` holds its values, there called `$data`. */
$data = $content;
$escape = static fn (?string $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$money = static fn (int $cents): string => number_format($cents / 100, 2, ',', '.') . ' €';
$link = static fn (string $url): string => str_starts_with($url, '/') ? $basePath . $url : $url;
$test = ($data['test'] ?? false) === true || $part === 'testpay';
?>
<!doctype html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="same-origin">
<?php if ($part === 'wait'): ?><meta http-equiv="refresh" content="4"><?php endif; ?>
<title><?= $escape($title) ?></title>
<link rel="stylesheet" href="<?= $escape($assetsPath) ?>/css/theme.css">
<link rel="stylesheet" href="<?= $escape($assetsPath) ?>/css/downloads.css">
</head>
<body class="download-confirm-page">
<main class="sale-page">
<?php if ($test): ?><p class="sale-test" role="note"><strong>TESTZAHLUNG</strong> – es wird kein Geld bewegt.</p><?php endif; ?>
<?php require __DIR__ . "/sale/{$part}.php"; ?>
</main>
</body>
</html>
