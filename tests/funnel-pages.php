<?php

declare(strict_types=1);

use Vizyon\Shared\View\PhpRenderer;

/** Content pages as steps of a funnel: choosing, conflicts, the website block, redirects, the e-mail link and view counts. */
require __DIR__ . '/Feature/Download/setup.php';

$directory = sys_get_temp_dir() . '/vizyon-funnel-pages-' . bin2hex(random_bytes(8)); mkdir($directory, 0700); mkdir("$directory/templates/website", 0700, true);
file_put_contents("$directory/templates/website/page.php", '<?php require ' . var_export(dirname(__DIR__) . '/templates/website/funnel-step.php', true) . ';');
$sent = []; $app = downloadApp($directory, $sent); $container = $app->getContainer();
$page = static fn (string $label, int $order, string $path): array => ['label' => $label, 'order' => $order, 'path' => $path, 'sections' => (object) []];
file_put_contents("$directory/cms.json", json_encode(['schemaVersion' => 1, 'revision' => 'pages', 'general' => (object) [],
    'content' => ['home' => $page('Start', 0, '/'), 'signup' => $page('Anmeldung', 1, '/anmelden'), 'check' => $page('Postfach', 2, '/postfach'), 'ready' => $page('Danke', 3, '/danke'), 'hidden' => $page('Ohne Route', 4, '/ohne')]]));
$routes = [];
foreach (['home' => '/', 'signup' => '/anmelden', 'check' => '/postfach', 'ready' => '/danke'] as $key => $path) $routes[$key] = ['path' => $path, 'template' => 'website/page'];
$container->extend('website.pages')->setConcrete($routes);
$container->extend(PhpRenderer::class)->setConcrete(new PhpRenderer(dirname(__DIR__) . '/templates', "$directory/templates"));
$downloads = '/api/v1/admin/downloads'; $url = '/api/v1/admin/funnels';
$data = static function (array $response, int $status = 200): array { authCheck($response[0] === $status, "Expected $status: " . json_encode($response[1])); return $response[1]['data']; };
$get = static function (string $path) use ($app): string { return (string) $app->handle((new Slim\Psr7\Factory\ServerRequestFactory())->createServerRequest('GET', $path))->getBody(); };
try {
    $csrf = downloadAdmin($app);
    $offer = ['version' => 0, 'title' => 'Checkliste', 'description' => '', 'locale' => 'de-DE', 'requiresEmail' => true, 'published' => true, 'consentText' => 'Hinweis.', 'newsletterText' => 'Ja.'];
    $id = $data(downloadUpload($app, $downloads, $offer, $csrf, ['a.pdf', downloadPdf()]))['offers'][0]['id'];
    $other = array_column($data(downloadUpload($app, $downloads, [...$offer, 'title' => 'Zweite'], $csrf, ['b.pdf', downloadPdf()]))['offers'], 'id', 'title')['Zweite'];
    $funnel = static fn (string $which): array => array_column($data(authRequest($app, 'GET', $url))['funnels'], null, 'id')[$which];
    authCheck(array_column($funnel($id)['pageChoices'], 'key') === ['home', 'signup', 'check', 'ready'], 'Only pages with a route can be chosen.');
    $save = static function (string $which, array $pages) use ($app, $url, $csrf, $funnel): array {
        $now = $funnel($which);
        foreach ($now['nodes'] as &$node) if (isset($pages[$node['id']])) $node['settings']['page'] = $pages[$node['id']];
        return authRequest($app, 'POST', "$url/$which", ['version' => $now['version'], 'nodes' => $now['nodes'], 'edges' => $now['edges']], $csrf);
    };
    [$status, $body] = $save($id, ['optin' => 'hidden']);
    authCheck($status === 422 && isset($body['error']['fields']['optin.page']), 'A page without route is refused.');
    [$status, $body] = $save($id, ['optin' => 'signup', 'thanks' => 'signup']);
    authCheck($status === 422 && isset($body['error']['fields']['thanks.page']), 'Every step needs its own page.');
    $nodes = array_column($data($save($id, ['optin' => 'signup', 'welcome' => 'check', 'thanks' => 'ready']))['funnel']['nodes'], null, 'id');
    authCheck($nodes['optin']['settings']['pagePath'] === '/de/anmelden' && $nodes['thanks']['settings']['page'] === 'ready' && str_starts_with($nodes['optin']['settings']['hooks'][0]['url'], 'https://shop.example/de/anmelden?h='), 'Steps know their page and hook address.');
    [$status, $body] = $save($other, ['optin' => 'signup']);
    authCheck($status === 422 && str_contains($body['error']['fields']['optin.page'], 'Checkliste'), 'A page belongs to one funnel only.');
    $content = $data(authRequest($app, 'GET', '/api/v1/admin/content?locale=de-DE'));
    authCheck(array_column($content['pages'], 'funnels', 'key')['signup'][0]['id'] === $id, 'Content pages name their funnel.');

    authCheck(str_contains($get('/de/anmelden'), "data-offer=\"$id\"") && str_contains($get('/de/postfach'), 'data-funnel-page="welcome"') && str_contains($get('/de/danke'), 'data-download-confirm') && !str_contains($get('/de'), 'funnel-step'), 'The website shows the block of each step.');
    $answer = $data(authRequest($app, 'POST', "/api/v1/downloads/$id/requests", ['email' => 'anna@example.org', 'consent' => true, 'newsletter' => true, 'requestId' => str_repeat('a', 32), 'website' => '']), 202);
    authCheck($answer['redirect'] === '/de/postfach' && str_contains(end($sent)->text, 'https://shop.example/de/danke#'), 'The form leads to the next page and the e-mail to the thank-you page.');
    foreach (['optin' => [], 'welcome' => ['step' => 'welcome'], 'thanks' => ['step' => 'thanks']] as $view) authCheck(downloadRaw($app, 'POST', "/api/v1/downloads/$id/views", json_encode((object) $view))[0] === 204, 'Views are counted.');
    $stats = $funnel($id)['stats']['other'];
    authCheck($stats['optin'] === 1 && $stats['welcomePage'] === 1 && $stats['thanksPage'] === 1, 'Page views count for their step: ' . json_encode($stats));
    $data($save($id, ['optin' => '', 'welcome' => '', 'thanks' => '']));
    authCheck(!str_contains($get('/de/anmelden'), 'data-offer'), 'Without the choice the page shows no block.');
} finally {
    array_map('unlink', glob($directory . '/{files,download-limits,limits,routing,secrets,templates/website}/*', GLOB_BRACE) ?: []);
    @unlink($directory . '/cms.json');
    foreach (['files', 'download-limits', 'limits', 'routing', 'secrets', 'templates/website', 'templates'] as $folder) @rmdir($directory . '/' . $folder);
    @rmdir($directory);
}
echo "Funnel pages: choice, conflicts, website blocks, redirect, thank-you link and view counts passed.\n";
