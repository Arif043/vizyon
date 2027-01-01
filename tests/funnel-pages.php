<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Content\Model\ContentText;
use Vizyon\Shared\View\PhpRenderer;

/** Pages of funnels: created with addresses, address rules, publishing, drafts, sitemap, view counts and the download field. */
require __DIR__ . '/Feature/Funnel/setup.php';

$directory = sys_get_temp_dir() . '/vizyon-funnel-pages-' . bin2hex(random_bytes(8)); mkdir("$directory/templates/website/funnel", 0700, true);
file_put_contents("$directory/templates/website/home.php", '<?php echo "home";');
file_put_contents("$directory/templates/website/funnel/optin.php", '<?php echo "<title>", $escape($seoTitle), "</title><h1>", $escape($page["values"]["heading"]), "</h1><p data-id=\"", $escape($funnel["id"]), "\">", $escape($page["values"]["contents"]), "</p>"; require $funnelStation;');
$sent = []; $app = funnelApp($directory, $sent); $container = $app->getContainer();
$container->extend('website.pages')->setConcrete(['home' => ['path' => '/', 'template' => 'website/home'], 'about' => ['path' => '/ueber-mich', 'template' => 'website/home']]);
$container->extend(PhpRenderer::class)->setConcrete(new PhpRenderer(dirname(__DIR__) . '/templates', "$directory/templates"));
$url = '/api/v1/admin/funnels/settings';
$draft = ['version' => 0, 'title' => 'Umzugs-Checkliste', 'description' => 'Alles für den Umzug.', 'locale' => 'de-DE', 'requiresEmail' => true, 'published' => false,
    'consentText' => 'Wir senden dir den Link.', 'newsletterText' => ''];
$data = static function (array $response, int $status = 200): array { authCheck($response[0] === $status, "Expected $status: " . json_encode($response[1])); return $response[1]['data']; };
$get = static function (string $path) use ($app): array {
    $response = $app->handle((new Slim\Psr7\Factory\ServerRequestFactory())->createServerRequest('GET', $path));
    return [$response->getStatusCode(), $response->getHeaderLine('Location'), (string) $response->getBody()];
};
try {
    $csrf = funnelAdmin($app);
    $id = $data(funnelUpload($app, $url, $draft, $csrf, ['liste.pdf', samplePdf()]))['funnels'][0]['id'];
    $entry = funnelEntry($app, $id);
    authCheck(array_column($entry['pages'], 'path', 'role') === ['optin' => '/umzugs-checkliste', 'thanks' => '/umzugs-checkliste-danke'] && $entry['roles'] === ['required' => ['optin', 'thanks'], 'optional' => ['bridge']], 'A funnel starts with its pages and addresses: ' . json_encode($entry['pages']));
    authCheck($get('/de/umzugs-checkliste')[0] === 404 && $get('/de/umzugs-checkliste-danke')[0] === 200, 'A draft is private; its thank-you page answers sent links.');

    $values = ['eyebrow' => 'Kostenlos', 'heading' => "Umzug planen –\nohne Chaos", 'contents' => "Vorher\nAm Tag selbst"];
    $data(funnelPageSave($app, $csrf, $id, 'optin', ['path' => '/checkliste-umzug', 'values' => $values, 'seoTitle' => 'Checkliste Umzug']));
    [$status] = authRequest($app, 'POST', "/api/v1/admin/funnels/$id/pages/optin", ['version' => 0, 'values' => $values], $csrf);
    authCheck($status === 409, 'An old version is refused.');
    authCheck(authRequest($app, 'POST', "/api/v1/admin/funnels/$id/pages/optin", ['version' => 1])[0] === 403, 'Saving needs the CSRF token.');
    authCheck(funnelPageSave($app, $csrf, $id, 'sales', [])[0] === 404, 'A file funnel has no sales page.');
    [$status, $body] = authRequest($app, 'POST', "/api/v1/admin/funnels/$id/pages/thanks/delete", ['version' => funnelEntry($app, $id)['version']], $csrf);
    authCheck($status === 422 && $body['error']['code'] === 'page_required', 'Required pages stay.');

    $second = $data(funnelUpload($app, $url, [...$draft, 'title' => 'Zweite'], $csrf, ['zweite.pdf', samplePdf()]))['funnels'];
    $other = array_column($second, 'id', 'title')['Zweite'];
    foreach (['/checkliste-umzug' => 'Umzugs-Checkliste', '/ueber-mich' => 'Seite der Website', '/admin/x' => 'CMS', '/funnels/x' => 'CMS', 'Gross/Pfad' => 'Kleinbuchstaben', '/' => 'Kleinbuchstaben'] as $path => $part) {
        [$status, $body] = funnelPageSave($app, $csrf, $other, 'optin', ['path' => $path]);
        authCheck($status === 422 && str_contains($body['error']['fields']['path'] ?? '', $part), "The path $path is refused: " . json_encode($body));
    }
    [$status, $body] = funnelPageSave($app, $csrf, $other, 'thanks', ['path' => '']);
    authCheck($status === 422 && isset($body['error']['fields']['path']), 'A thank-you page always has an address.');

    $data(funnelPageSave($app, $csrf, $other, 'optin', ['path' => '']));
    authCheck(funnelEntry($app, $other)['pages'][0]['missing'] !== [] , 'What is missing is named.');
    $publish = static fn (string $which, bool $published, string $title) => funnelUpload($app, "$url/$which", [...$draft, 'title' => $title, 'published' => $published, 'version' => funnelEntry($app, $which)['version']], $csrf);
    [$status, $body] = $publish($other, true, 'Zweite');
    authCheck($status === 422 && str_contains($body['error']['fields']['published'] ?? '', 'Adresse fehlt') && !funnelEntry($app, $other)['published'], 'Publishing names what is missing: ' . json_encode($body));
    $data($publish($id, true, 'Umzugs-Checkliste'));
    [$status, $body] = funnelPageSave($app, $csrf, $id, 'optin', ['values' => ['heading' => '']]);
    authCheck($status === 422 && isset($body['error']['fields']['values.heading']), 'A published page keeps its required fields: ' . json_encode($body));

    [$status, , $html] = $get('/de/checkliste-umzug');
    authCheck($status === 200 && str_contains($html, '<title>Checkliste Umzug') && str_contains($html, "Umzug planen –\nohne Chaos") && str_contains($html, "data-funnel=\"$id\""), "The page renders its values and the form: $html");
    [$status, $location] = $get('/de/checkliste-umzug/');
    authCheck($status === 301 && $location === '/de/checkliste-umzug', 'A trailing slash redirects to the canonical path.');
    authCheck($get('/en/checkliste-umzug')[0] === 404 && $get('/checkliste-umzug')[0] === 404, 'The page exists only in the funnel\'s language.');
    foreach (['optin' => [], 'thanks' => ['step' => 'thanks']] as $view) authCheck(funnelRaw($app, 'POST', "/api/v1/funnels/$id/views", json_encode((object) $view))[0] === 204, 'Views are counted.');
    $stats = funnelEntry($app, $id)['stats']['other'];
    authCheck($stats['optin'] === 1 && $stats['thanksPage'] === 1, 'Page views count for their station: ' . json_encode($stats));

    $settings = $container->get('settings'); $settings['website_origin'] = 'https://shop.example'; $container->extend('settings')->setConcrete($settings);
    [, , $sitemap] = $get('/sitemap.xml');
    authCheck(str_contains($sitemap, '<loc>https://shop.example/de/checkliste-umzug</loc>') && !str_contains($sitemap, '-danke'), 'The sitemap lists the entry pages.');
    [$status, $body] = authRequest($app, 'GET', '/api/v1/admin/funnels/choices');
    authCheck($status === 200 && array_column($body['data']['funnels'], 'id') === [$id, $other], 'Editors choose among all funnels.');

    $definition = ['type' => 'text', 'label' => 'Download', 'validation' => ['format' => 'download']]; ContentText::definition($definition);
    $errors = []; ContentText::value($id, $definition, 'download', $errors); ContentText::value('', $definition, 'empty', $errors);
    ContentText::value('kein-download', $definition, 'wrong', $errors);
    authCheck(array_keys($errors) === ['wrong'], 'A download field takes a funnel ID or nothing.');
    $funnelId = $id; $basePath = ''; $locale = 'de-DE'; $escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES);
    ob_start(); require dirname(__DIR__) . '/templates/website/funnels.php';
    authCheck(str_contains((string) ob_get_clean(), "data-funnel=\"$id\""), 'Posts and pages can embed the form.');
    $container->get(EntityManagerInterface::class)->getConnection()->executeStatement('ALTER TABLE cms_funnel_pages RENAME TO cms_funnel_pages_gone');
    authCheck($get('/de/checkliste-umzug')[0] === 404 && $get('/de/ganz-unbekannt')[0] === 404, 'Without the table (before the migration) unknown paths stay 404 instead of failing.');
    echo "Funnel pages: addresses, rules, drafts, publishing, rendering, views, sitemap, choices, the embedded form and a missing table passed.\n";
} finally {
    exec('rm -rf ' . escapeshellarg($directory));
}
