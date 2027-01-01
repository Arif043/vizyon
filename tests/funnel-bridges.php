<?php

declare(strict_types=1);

use Vizyon\Shared\View\PhpRenderer;

/** Hooks outside: channel text, temperature, the bridge page with its counters, validation and removal. */
require __DIR__ . '/Feature/Funnel/setup.php';

$directory = sys_get_temp_dir() . '/vizyon-funnel-bridges-' . bin2hex(random_bytes(8)); mkdir("$directory/templates/website", 0700, true);
file_put_contents("$directory/templates/website/home.php", '<?php echo "home";');
$sent = []; $app = funnelApp($directory, $sent); $container = $app->getContainer();
$container->extend('website.pages')->setConcrete(['home' => ['path' => '/', 'template' => 'website/home']]);
$container->extend(PhpRenderer::class)->setConcrete(new PhpRenderer(dirname(__DIR__) . '/templates', "$directory/templates"));
$settingsUrl = '/api/v1/admin/funnels/settings'; $url = '/api/v1/admin/funnels';
$data = static function (array $response, int $status = 200): array { authCheck($response[0] === $status, "Expected $status: " . json_encode($response[1])); return $response[1]['data']; };
$get = static function (string $path) use ($app): string {
    [$path, $query] = array_pad(explode('?', $path, 2), 2, ''); parse_str($query, $parameters);
    $request = (new Slim\Psr7\Factory\ServerRequestFactory())->createServerRequest('GET', $path . ($query === '' ? '' : "?$query"))->withQueryParams($parameters);
    return (string) $app->handle($request)->getBody();
};
try {
    $csrf = funnelAdmin($app);
    $draft = ['version' => 0, 'title' => 'Checkliste', 'description' => '', 'locale' => 'de-DE', 'requiresEmail' => true, 'published' => true, 'consentText' => 'Hinweis.', 'newsletterText' => 'Ja.'];
    $id = $data(funnelUpload($app, $settingsUrl, $draft, $csrf, ['a.pdf', samplePdf()]))['funnels'][0]['id'];
    $save = static function (array $hooks) use ($app, $url, $id, $csrf): array {
        $now = funnelEntry($app, $id);
        foreach ($now['nodes'] as &$node) if ($node['id'] === 'optin') $node['settings']['hooks'] = $hooks;
        return authRequest($app, 'POST', "$url/$id", ['version' => $now['version'], 'nodes' => $now['nodes'], 'edges' => $now['edges']], $csrf);
    };
    $hooks = static fn (): array => array_column(funnelEntry($app, $id)['nodes'], null, 'id')['optin']['settings']['hooks'];
    [$first] = $hooks();
    authCheck($first['temperature'] === '' && $first['channelText'] === '' && $first['bridge'] === false, 'A hook starts without outside settings.');
    $cold = ['name' => 'Kalt', 'channelText' => "Drei Fehler.\nLies nach.", 'temperature' => 'cold', 'bridge' => true];
    [$status, $body] = $save([$first, [...$cold, 'temperature' => 'lukewarm']]);
    authCheck($status === 422 && isset($body['error']['fields']['optin.hooks.1.temperature']), 'Only hot, warm and cold exist.');
    $data($save([$first, $cold]));
    $hook = $hooks()[1];
    authCheck($hook['url'] === "https://shop.example/de/checkliste?h={$hook['id']}", 'Without a bridge page the link leads to the form: ' . $hook['url']);

    $data(funnelPageSave($app, $csrf, $id, 'bridge', ['path' => '/artikel', 'values' => ['heading' => 'Fehlt dir Zeit?', 'button' => 'Zur Liste'], 'variants' => [$hook['id'] => ['heading' => 'Drei Fehler']]]));
    $hook = $hooks()[1];
    authCheck($hook['url'] === "https://shop.example/de/artikel?h={$hook['id']}" && $hook['formUrl'] === "https://shop.example/de/checkliste?h={$hook['id']}"
        && str_contains($hook['channelText'], 'Lies nach.'), 'The bridge page is the link of the hook: ' . json_encode($hook));
    $kept = $data($save([$first, array_intersect_key($hook, array_flip(['id', 'name']))]))['funnel'];
    authCheck($hooks()[1]['bridge'] === true && $hooks()[1]['temperature'] === 'cold', 'What a client does not send stays.');

    $html = $get('/de/artikel?h=' . $hook['id']);
    authCheck(str_contains($html, 'data-funnel-page="bridge"') && str_contains($html, "data-hook=\"{$hook['id']}\"") && str_contains($html, "href=\"/de/checkliste?h={$hook['id']}\"")
        && str_contains($html, 'Drei Fehler') && str_contains($html, 'Zur Liste'), "The bridge page shows the deviation and leads to the form: $html");
    authCheck(str_contains($get('/de/artikel'), 'Fehlt dir Zeit?'), 'Without a hook link the page itself shows.');
    foreach (['bridge', 'bridge', 'bridge-click'] as $step) authCheck(funnelRaw($app, 'POST', "/api/v1/funnels/$id/views", json_encode(['step' => $step, 'hook' => $hook['id']]))[0] === 204, 'Bridge views are counted.');
    $numbers = funnelEntry($app, $id)['hookStats']['other'][$hook['id']];
    authCheck($numbers['bridgeViews'] === 2 && $numbers['bridgeClicks'] === 1 && $numbers['views'] === 0, 'Bridge numbers stay apart from form views: ' . json_encode($numbers));

    $page = static fn (): array => array_column(funnelEntry($app, $id)['pages'], null, 'role');
    $data($save([$first]));
    authCheck(empty($page()['bridge']['variants']), 'A removed hook takes its deviations along.');
    $data(authRequest($app, 'POST', "$url/$id/pages/bridge/delete", ['version' => funnelEntry($app, $id)['version']], $csrf));
    authCheck(!isset($page()['bridge']) && !str_contains($get('/de/artikel'), 'data-funnel'), 'The optional bridge page can be removed.');
    echo "Funnel bridge checks passed.\n";
} finally {
    exec('rm -rf ' . escapeshellarg($directory));
}
