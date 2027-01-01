<?php

declare(strict_types=1);

use Vizyon\Feature\Funnel\Model\FunnelTemplate;
use Vizyon\Shared\View\PhpRenderer;

/** Funnel templates: the config block, contents per hook, validation, fallback, kept values and the website. */
require __DIR__ . '/Feature/Download/setup.php';

$directory = sys_get_temp_dir() . '/vizyon-funnel-templates-' . bin2hex(random_bytes(8)); mkdir($directory, 0700); mkdir("$directory/templates/website", 0700, true);
file_put_contents("$directory/templates/website/page.php", '<?php $values = $funnelHook["values"] ?? []; echo json_encode($values); require ' . var_export(dirname(__DIR__) . '/templates/website/funnel-step.php', true) . ';');
$sent = []; $app = downloadApp($directory, $sent); $container = $app->getContainer();
$text = static fn (string $label, int $order, array $extra = []): array => ['type' => 'text', 'label' => $label, 'order' => $order, ...$extra];
$elements = ['heading' => $text('Überschrift', 0, ['required' => true]), 'intro' => $text('Einleitung', 1, ['multiline' => true]),
    'button' => $text('Button', 2, ['validation' => ['maxLength' => 10]]), 'link' => ['type' => 'link', 'label' => 'Link', 'order' => 3],
    'points' => ['type' => 'container', 'label' => 'Punkte', 'order' => 4, 'repeatable' => true, 'allowAdd' => true, 'allowDelete' => true, 'elements' => ['text' => $text('Text', 0)]]];
$page = static fn (string $label, int $order, string $path): array => ['label' => $label, 'order' => $order, 'path' => $path, 'sections' => (object) []];
$write = static function (array $template) use ($directory, $page): void {
    file_put_contents("$directory/cms.json", json_encode(['schemaVersion' => 1, 'revision' => 'templates', 'general' => (object) [],
        'content' => ['landing' => [...$page('Landing', 0, '/landing'), 'funnel' => ['label' => 'Landingpage', 'elements' => $template]], 'signup' => $page('Anmeldung', 1, '/anmelden')]]));
};
$write($elements);
$routes = ['landing' => ['path' => '/landing', 'template' => 'website/page'], 'signup' => ['path' => '/anmelden', 'template' => 'website/page']];
$container->extend('website.pages')->setConcrete($routes);
$container->extend(PhpRenderer::class)->setConcrete(new PhpRenderer(dirname(__DIR__) . '/templates', "$directory/templates"));
$url = '/api/v1/admin/funnels';
$data = static function (array $response, int $status = 200): array { authCheck($response[0] === $status, "Expected $status: " . json_encode($response[1])); return $response[1]['data']; };
$get = static function (string $path, string $query = '') use ($app): string {
    $request = (new Slim\Psr7\Factory\ServerRequestFactory())->createServerRequest('GET', $path . $query);
    parse_str(ltrim($query, '?'), $params);
    return (string) $app->handle($request->withQueryParams($params))->getBody();
};
try {
    foreach (['image', 'video', 'image_series'] as $type) {
        $media = ['label' => 'X', 'elements' => ['box' => ['type' => 'container', 'label' => 'B', 'order' => 0, 'elements' => ['photo' => ['type' => $type, 'label' => 'Bild', 'order' => 0]]]]];
        authCheck(FunnelTemplate::forPage(['funnel' => $media])['elements']['box']['elements']['photo']['type'] === $type, "Media of type $type are allowed.");
    }
    authCheck(FunnelTemplate::forPage([]) === null, 'A page without block is no template.');
    $csrf = downloadAdmin($app);
    $offer = ['version' => 0, 'title' => 'Checkliste', 'description' => '', 'locale' => 'de-DE', 'requiresEmail' => true, 'published' => true, 'consentText' => 'Hinweis.', 'newsletterText' => 'Ja.'];
    $id = $data(downloadUpload($app, '/api/v1/admin/downloads', $offer, $csrf, ['a.pdf', downloadPdf()]))['offers'][0]['id'];
    $funnel = static fn (): array => $data(authRequest($app, 'GET', $url))['funnels'][0];
    $choices = array_column($funnel()['pageChoices'], 'funnel', 'key');
    authCheck($choices['signup'] === null && $choices['landing']['label'] === 'Landingpage' && $choices['landing']['elements']['heading']['validation']['maxLength'] === 160, 'Templates are named with their elements.');
    $save = static function (array $hooks, string $template = 'landing') use ($app, $url, $csrf, $funnel, $id): array {
        $now = $funnel();
        foreach ($now['nodes'] as &$node) if ($node['id'] === 'optin') $node['settings'] = [...$node['settings'], 'page' => $template, 'hooks' => $hooks];
        return authRequest($app, 'POST', "$url/$id", ['version' => $now['version'], 'nodes' => $now['nodes'], 'edges' => $now['edges']], $csrf);
    };
    $hooksOf = static fn (): array => array_column($funnel()['nodes'], null, 'id')['optin']['settings']['hooks'];
    $point = ['id' => 'p1', 'elements' => ['text' => 'Eins']];
    [$first] = $hooksOf();
    $first = [...$first, 'heading' => 'Erste', 'intro' => 'Start', 'content' => ['landing' => ['button' => 'Holen', 'link' => ['url' => '/x', 'label' => 'X'], 'points' => [$point]]]];
    $second = ['name' => 'Zwei', 'heading' => 'Andere', 'intro' => '', 'content' => ['landing' => ['button' => 'viel zu langer Text']]];
    [$status, $body] = $save([$first, $second]);
    authCheck($status === 422 && isset($body['error']['fields']['optin.hooks.1.values.button']), 'Values follow the rules of the template: ' . json_encode($body));
    $second['content']['landing'] = ['button' => null];
    $data($save([$first, $second]));
    [$one, $two] = $hooksOf();
    authCheck($one['content']['landing']['button'] === 'Holen' && $one['heading'] === 'Erste' && !isset($one['content']['landing']['heading']), 'Values are stored per hook, heading stays on it.');
    $html = $get('/de/landing', "?h={$two['id']}");
    authCheck(str_contains($html, '"heading":"Andere"') && str_contains($html, '"button":"Holen"') && str_contains($html, '"intro":"Start"') && str_contains($html, '"text":"Eins"'), 'A later hook falls back to the first: ' . $html);
    authCheck(!str_contains($html, 'funnel-step-heading') && str_contains($html, "data-offer=\"$id\""), 'The block leaves the texts to the template and adds the form.');

    // A client that sends no contents keeps them, as does another page and a smaller template.
    $data($save([array_diff_key($one, ['content' => 1]), $two]));
    authCheck($hooksOf()[0]['content']['landing']['button'] === 'Holen', 'Unsent contents stay.');
    $data($save($hooksOf(), 'signup'));
    authCheck($hooksOf()[0]['content']['landing']['button'] === 'Holen' && str_contains($get('/de/anmelden'), 'funnel-step-heading'), 'Standard pages keep the block texts and the stored contents.');
    $write(array_diff_key($elements, ['button' => 1]));
    $data($save($hooksOf()));
    authCheck($hooksOf()[0]['content']['landing']['button'] === 'Holen', 'Elements removed from the config are not deleted.');
} finally {
    array_map('unlink', glob($directory . '/{files,download-limits,limits,routing,secrets,templates/website}/*', GLOB_BRACE) ?: []);
    @unlink($directory . '/cms.json');
    foreach (['files', 'download-limits', 'limits', 'routing', 'secrets', 'templates/website', 'templates'] as $folder) @rmdir($directory . '/' . $folder);
    @rmdir($directory);
}
echo "Funnel templates: config rules, contents per hook, fallback, kept values and website passed.\n";
