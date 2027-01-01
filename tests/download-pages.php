<?php

declare(strict_types=1);

use Vizyon\Feature\Content\Model\ContentText;
use Vizyon\Shared\View\PhpRenderer;

/** Download offers get an own website page at a chosen path; posts choose an offer by its ID from a list. */
require __DIR__ . '/Feature/Download/setup.php';

$directory = sys_get_temp_dir() . '/vizyon-download-pages-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
mkdir("$directory/templates/website", 0700, true);
file_put_contents("$directory/templates/website/home.php", '<?php echo "home";');
file_put_contents("$directory/templates/website/download-page.php", '<?php $p = $downloadPage["page"]; echo "<title>", $escape($seoTitle), "</title><h1>", $escape($p["heading"]), "</h1><p data-id=\"", $escape($downloadPage["id"]), "\">", $escape(implode("|", $p["contents"])), "</p>";');
$sent = []; $app = downloadApp($directory, $sent);
$container = $app->getContainer();
$container->extend('website.pages')->setConcrete(['home' => ['path' => '/', 'template' => 'website/home'], 'about' => ['path' => '/ueber-mich', 'template' => 'website/home']]);
$container->extend('download.pages')->setConcrete(true);
$container->extend(PhpRenderer::class)->setConcrete(new PhpRenderer(dirname(__DIR__) . '/templates', "$directory/templates"));

$url = '/api/v1/admin/downloads';
$page = ['enabled' => true, 'path' => '/checkliste-umzug', 'eyebrow' => 'Kostenlose Checkliste', 'heading' => "Umzug planen –\nohne Chaos", 'intro' => '',
    'contents' => "Was vorher zu tun ist\n\nWas am Tag selbst zählt", 'facts' => '3 Seiten', 'title' => 'Checkliste Umzug', 'description' => 'Kostenlos für deinen Umzug.'];
$offer = ['version' => 0, 'title' => 'Umzugs-Checkliste', 'description' => 'Alles für den Umzug.', 'locale' => 'de-DE', 'requiresEmail' => true, 'published' => true,
    'consentText' => 'Wir senden dir den Link.', 'newsletterText' => '', 'page' => $page];
$get = static function (string $path) use ($app): array {
    $response = $app->handle((new Slim\Psr7\Factory\ServerRequestFactory())->createServerRequest('GET', $path));
    return [$response->getStatusCode(), $response->getHeaderLine('Location'), (string) $response->getBody()];
};
try {
    $csrf = downloadAdmin($app);
    [$status, $body] = downloadUpload($app, $url, $offer, $csrf, ['liste.pdf', downloadPdf()]);
    $saved = $body['data']['offers'][0] ?? [];
    authCheck($status === 200 && $saved['page']['path'] === '/checkliste-umzug' && $saved['page']['contents'] === ['Was vorher zu tun ist', 'Was am Tag selbst zählt'], 'The page is saved with its path and one point per line.');
    authCheck($body['data']['pages']['available'] === true, 'The dashboard learns that the website can show download pages.');

    [$status, , $html] = $get('/de/checkliste-umzug');
    authCheck($status === 200 && str_contains($html, '<title>Checkliste Umzug') && str_contains($html, "Umzug planen –\nohne Chaos") && str_contains($html, 'data-id="' . $saved['id'] . '"'), 'The page renders with its texts in the website template.');
    authCheck(str_contains($html, 'Was vorher zu tun ist|Was am Tag selbst zählt'), 'The template gets the points as a list.');
    [$status, $location] = $get('/de/checkliste-umzug/');
    authCheck($status === 301 && $location === '/de/checkliste-umzug', 'A trailing slash redirects to the canonical path.');
    authCheck($get('/en/checkliste-umzug')[0] === 404 && $get('/checkliste-umzug')[0] === 404, 'The page exists only in the offer\'s language.');

    $version = static fn (): int => authRequest($app, 'GET', $url)[1]['data']['offers'][0]['version'];
    $second = ['page' => ['path' => '/checkliste-umzug'] + $page, 'title' => 'Zweite'] + $offer;
    [$status, $body] = downloadUpload($app, $url, $second, $csrf, ['zweite.pdf', downloadPdf()]);
    authCheck($status === 422 && str_contains($body['error']['fields']['page.path'] ?? '', 'Umzugs-Checkliste'), 'Two offers of one language cannot share a path.');
    foreach (['/ueber-mich' => 'Seite der Website', '/admin/x' => 'CMS', '/downloads/confirm' => 'CMS', 'Gross/Pfad' => 'Kleinbuchstaben', '/' => 'Kleinbuchstaben'] as $path => $part) {
        [$status, $body] = downloadUpload($app, $url, ['page' => ['path' => $path] + $page] + $second, $csrf, ['zweite.pdf', downloadPdf()]);
        authCheck($status === 422 && str_contains($body['error']['fields']['page.path'] ?? '', $part), "The path $path is refused.");
    }
    [$status, $body] = downloadUpload($app, $url, ['page' => ['contents' => implode("\n", range(1, 13))] + $page] + $second, $csrf, ['zweite.pdf', downloadPdf()]);
    authCheck($status === 422 && isset($body['error']['fields']['page.contents']), 'At most 12 points.');
    authCheck(authRequest($app, 'GET', $url)[1]['data']['offers'][0]['title'] === 'Umzugs-Checkliste' && count(authRequest($app, 'GET', $url)[1]['data']['offers']) === 1, 'Refused saves leave no offer behind.');

    $id = $saved['id']; $kept = $offer; unset($kept['page']);
    downloadUpload($app, "$url/$id", ['version' => $version()] + $kept, $csrf);
    authCheck($get('/de/checkliste-umzug')[0] === 200, 'Saving without page fields keeps the page.');
    downloadUpload($app, "$url/$id", ['version' => $version(), 'page' => ['enabled' => false] + $page] + $offer, $csrf);
    $view = authRequest($app, 'GET', $url)[1]['data']['offers'][0]['page'];
    authCheck($get('/de/checkliste-umzug')[0] === 404 && $view['enabled'] === false && $view['heading'] === "Umzug planen –\nohne Chaos", 'Switching the page off hides it and keeps its texts.');
    downloadUpload($app, "$url/$id", ['version' => $version(), 'published' => false] + $offer, $csrf);
    authCheck($get('/de/checkliste-umzug')[0] === 404, 'A draft has no page.');
    downloadUpload($app, "$url/$id", ['version' => $version()] + $offer, $csrf);
    authCheck($get('/de/checkliste-umzug')[0] === 200, 'Publishing with the page shows it again.');

    $settings = $container->get('settings'); $settings['website_origin'] = 'https://shop.example'; $container->extend('settings')->setConcrete($settings);
    [, , $sitemap] = $get('/sitemap.xml');
    authCheck(str_contains($sitemap, '<loc>https://shop.example/de/checkliste-umzug</loc>'), 'The sitemap lists the page.');

    [$status, $body] = authRequest($app, 'GET', "$url/choices");
    authCheck($status === 200 && $body['data']['offers'] === [['id' => $id, 'title' => 'Umzugs-Checkliste', 'locale' => 'de-DE', 'published' => true, 'newsletterOnly' => false, 'hooks' => array_map(static fn (array $hook) => ['id' => $hook['id'], 'name' => $hook['name']], $body['data']['offers'][0]['hooks'])]] && count($body['data']['offers'][0]['hooks']) === 1, 'Editors get title, language and state of every offer.');

    $definition = ['type' => 'text', 'label' => 'Download', 'validation' => ['format' => 'download']]; ContentText::definition($definition);
    $errors = []; ContentText::value($id, $definition, 'download', $errors); ContentText::value('', $definition, 'empty', $errors);
    ContentText::value('kein-download', $definition, 'wrong', $errors);
    authCheck(array_keys($errors) === ['wrong'], 'A download field takes an offer ID or nothing.');
    $container->get(Doctrine\ORM\EntityManagerInterface::class)->getConnection()->executeStatement('ALTER TABLE cms_download_offers RENAME TO cms_download_offers_gone');
    authCheck($get('/de/checkliste-umzug')[0] === 404 && $get('/de/ganz-unbekannt')[0] === 404, 'Without the table (before the migration) unknown paths stay 404 instead of failing.');
    echo "Download pages: path rules, conflicts, rendering, language, redirect, keep, switch off, draft, sitemap, choices, the download field and a missing table passed.\n";
} finally {
    exec('rm -rf ' . escapeshellarg($directory));
}
