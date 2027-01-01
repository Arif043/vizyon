<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Blog\Model\{BlogPost, BlogPostPath};
use Vizyon\Shared\View\PhpRenderer;

/** Hooks outside: channel text, temperature, bridge page with its counters, validation and the download field with a hook. */
require __DIR__ . '/Feature/Download/setup.php';

$directory = sys_get_temp_dir() . '/vizyon-funnel-bridges-' . bin2hex(random_bytes(8)); mkdir($directory, 0700); mkdir("$directory/templates/website", 0700, true);
file_put_contents("$directory/templates/website/page.php", '<?php require ' . var_export(dirname(__DIR__) . '/templates/website/funnel-step.php', true) . ';');
$sent = []; $app = downloadApp($directory, $sent); $container = $app->getContainer();
$page = static fn (string $label, int $order, string $path): array => ['label' => $label, 'order' => $order, 'path' => $path, 'sections' => (object) []];
file_put_contents("$directory/cms.json", json_encode(['schemaVersion' => 1, 'revision' => 'bridges', 'general' => (object) [],
    'content' => ['home' => $page('Start', 0, '/'), 'signup' => $page('Anmeldung', 1, '/anmelden'), 'article' => $page('Artikel', 2, '/artikel')]]));
$routes = [];
foreach (['home' => '/', 'signup' => '/anmelden', 'article' => '/artikel'] as $key => $path) $routes[$key] = ['path' => $path, 'template' => 'website/page'];
$container->extend('website.pages')->setConcrete($routes);
$container->extend(PhpRenderer::class)->setConcrete(new PhpRenderer(dirname(__DIR__) . '/templates', "$directory/templates"));
$downloads = '/api/v1/admin/downloads'; $url = '/api/v1/admin/funnels';
$data = static function (array $response, int $status = 200): array { authCheck($response[0] === $status, "Expected $status: " . json_encode($response[1])); return $response[1]['data']; };
$get = static function (string $path) use ($app): string {
    [$path, $query] = array_pad(explode('?', $path, 2), 2, ''); parse_str($query, $parameters);
    $request = (new Slim\Psr7\Factory\ServerRequestFactory())->createServerRequest('GET', $path . ($query === '' ? '' : "?$query"))->withQueryParams($parameters);
    return (string) $app->handle($request)->getBody();
};
try {
    $csrf = downloadAdmin($app);
    $offer = ['version' => 0, 'title' => 'Checkliste', 'description' => '', 'locale' => 'de-DE', 'requiresEmail' => true, 'published' => true, 'consentText' => 'Hinweis.', 'newsletterText' => 'Ja.'];
    $id = $data(downloadUpload($app, $downloads, $offer, $csrf, ['a.pdf', downloadPdf()]))['offers'][0]['id'];
    $funnel = static fn (): array => array_column($data(authRequest($app, 'GET', $url))['funnels'], null, 'id')[$id];
    $save = static function (array $hooks, array $pages = []) use ($app, $url, $id, $csrf, $funnel): array {
        $now = $funnel();
        foreach ($now['nodes'] as &$node) {
            if ($node['id'] === 'optin') $node['settings']['hooks'] = $hooks;
            if (isset($pages[$node['id']])) $node['settings']['page'] = $pages[$node['id']];
        }
        return authRequest($app, 'POST', "$url/$id", ['version' => $now['version'], 'nodes' => $now['nodes'], 'edges' => $now['edges']], $csrf);
    };
    $settings = static fn (array $nodes): array => array_column($nodes, null, 'id')['optin']['settings'];
    $first = $settings($funnel()['nodes'])['hooks'][0];
    authCheck($first['temperature'] === '' && $first['channelText'] === '' && $first['bridge'] === '', 'A hook starts without outside settings.');
    $cold = ['name' => 'Kalt', 'heading' => 'Fehlt dir Zeit?', 'intro' => '', 'channelText' => "Drei Fehler.\nLies nach.", 'temperature' => 'cold', 'bridge' => 'article'];
    [$status, $body] = $save([$first, $cold]);
    authCheck($status === 422 && isset($body['error']['fields']['optin.hooks.1.bridge']), 'A bridge page needs a form to lead to.');
    [$status, $body] = $save([$first, [...$cold, 'temperature' => 'lukewarm']], ['optin' => 'signup']);
    authCheck($status === 422 && isset($body['error']['fields']['optin.hooks.1.temperature']), 'Only hot, warm and cold exist.');
    [$status, $body] = $save([$first, [...$cold, 'bridge' => 'signup']], ['optin' => 'signup']);
    authCheck($status === 422 && isset($body['error']['fields']['optin.hooks.1.bridge']), 'A step page cannot be the bridge page.');
    $saved = $data($save([$first, $cold], ['optin' => 'signup']))['funnel'];
    $hook = $settings($saved['nodes'])['hooks'][1];
    authCheck($hook['temperature'] === 'cold' && str_contains($hook['channelText'], 'Lies nach.') && $hook['url'] === "https://shop.example/de/artikel?h={$hook['id']}"
        && $hook['formUrl'] === "https://shop.example/de/anmelden?h={$hook['id']}", 'The bridge page is the link of the hook: ' . json_encode($hook));
    authCheck(in_array('article', array_column($saved['bridgeChoices'], 'key'), true), 'Pages can be chosen as bridge.');
    $kept = $settings($data($save([$first, array_intersect_key($hook, array_flip(['id', 'name', 'heading', 'intro']))]))['funnel']['nodes'])['hooks'][1];
    authCheck($kept['bridge'] === 'article' && $kept['temperature'] === 'cold', 'What a client does not send stays.');

    $html = $get('/de/artikel?h=' . $hook['id']);
    authCheck(str_contains($html, 'data-funnel-page="bridge"') && str_contains($html, "data-hook=\"{$hook['id']}\"") && str_contains($html, "href=\"/de/anmelden?h={$hook['id']}\""), "The bridge page leads to the form: $html");
    authCheck(str_contains($get('/de/artikel'), "data-hook=\"{$hook['id']}\""), 'Without a hook link the first hook of this page counts.');
    foreach (['bridge', 'bridge', 'bridge-click'] as $step) authCheck(downloadRaw($app, 'POST', "/api/v1/downloads/$id/views", json_encode(['step' => $step, 'hook' => $hook['id']]))[0] === 204, 'Bridge views are counted.');
    $numbers = $funnel()['hookStats']['other'][$hook['id']];
    authCheck($numbers['bridgeViews'] === 2 && $numbers['bridgeClicks'] === 1 && $numbers['views'] === 0, 'Bridge numbers stay apart from form views: ' . json_encode($numbers));

    // The download field of posts and sections can name a hook.
    $manager = $container->get(EntityManagerInterface::class);
    $choices = $funnel()['pageChoices'];
    authCheck(array_column($choices, 'key') === ['home', 'signup', 'article'], 'Steps still use pages only.');
    $value = ['download' => "$id:{$hook['id']}"];
    $errors = [];
    Vizyon\Feature\Content\Model\ContentText::value($value['download'], ['validation' => ['format' => 'download']], 'download', $errors);
    authCheck($errors === [], 'The download field accepts a hook.');
    $downloadOffer = $value['download']; $basePath = ''; $locale = 'de-DE'; $escape = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES);
    ob_start(); require dirname(__DIR__) . '/templates/website/downloads.php'; $block = ob_get_clean();
    authCheck(str_contains($block, "data-offer=\"$id\"") && str_contains($block, "data-hook=\"{$hook['id']}\""), 'The embedded form counts for the chosen hook.');
    echo "Funnel bridge checks passed.\n";
} finally {
    array_map('unlink', glob($directory . '/{files,download-limits,limits,routing,secrets,templates/website}/*', GLOB_BRACE) ?: []);
    @unlink($directory . '/cms.json');
    foreach (['files', 'download-limits', 'limits', 'routing', 'secrets', 'templates/website', 'templates'] as $folder) @rmdir($directory . '/' . $folder);
    @rmdir($directory);
}
