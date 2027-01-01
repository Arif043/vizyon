<?php

declare(strict_types=1);

use Slim\Psr7\Response;
use Vizyon\Shared\View\PhpRenderer;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';

// A website project with its own templates still gets the pages the core ships under website/.
$website = sys_get_temp_dir() . '/vizyon-renderer-' . bin2hex(random_bytes(6));
mkdir($website . '/website', 0700, true);
$renderer = new PhpRenderer(dirname(__DIR__) . '/templates', $website);
$render = static fn (string $template, array $data = []): string => (string) $renderer->render(new Response(), $template, $data + ['basePath' => '', 'assetsPath' => '/assets', 'locale' => 'de-DE', 'title' => 'Test'])->getBody();
try {
    authCheck(str_contains($render('website/appointment-cancel'), 'data-appointment-cancel'), 'The core cancel page renders beside website templates.');
    authCheck(str_contains($render('website/funnel-confirm-page'), 'data-funnel-confirm'), 'The core confirm page renders beside website templates.');
    file_put_contents($website . '/website/appointment-cancel.php', 'Eigene Absageseite');
    authCheck($render('website/appointment-cancel') === 'Eigene Absageseite', 'A website template overrides the core page.');
    file_put_contents($website . '/website/home.php', 'Startseite');
    authCheck($render('website/home') === 'Startseite', 'Website templates come from the website project.');
    try { $render('website/missing'); authCheck(false, 'A missing template fails.'); } catch (Throwable) { /* Expected: neither directory has it. */ }
} finally {
    foreach (glob($website . '/website/*') ?: [] as $file) unlink($file);
    rmdir($website . '/website'); rmdir($website);
}
echo "PHP renderer: website templates, core pages beside them and overrides passed.\n";
