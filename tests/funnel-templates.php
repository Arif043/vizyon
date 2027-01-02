<?php

declare(strict_types=1);

use Vizyon\Feature\Funnel\Model\{FunnelTemplateException, PageTemplates};
use Vizyon\Shared\View\PhpRenderer;

/** Funnel templates: the config block, allowed stations, values and deviations per hook, fallback and the website. */
require __DIR__ . '/Feature/Funnel/setup.php';

$directory = sys_get_temp_dir() . '/vizyon-funnel-templates-' . bin2hex(random_bytes(8)); mkdir("$directory/templates/website/funnel", 0700, true);
file_put_contents("$directory/templates/website/home.php", '<?php echo "home";');
file_put_contents("$directory/templates/website/funnel/landing.php", '<?php echo json_encode($page["values"]); require $funnelStation;');
$sent = []; $app = funnelApp($directory, $sent); $container = $app->getContainer();
$text = static fn (string $label, array $extra = []): array => ['type' => 'text', 'label' => $label, ...$extra];
$elements = ['heading' => $text('Überschrift', ['required' => true]), 'intro' => $text('Einleitung', ['multiline' => true]),
    'button' => $text('Button', ['validation' => ['maxLength' => 10]]), 'link' => ['type' => 'link', 'label' => 'Link'],
    'points' => ['type' => 'container', 'label' => 'Punkte', 'repeatable' => true, 'allowAdd' => true, 'allowDelete' => true, 'elements' => ['text' => $text('Text', ['order' => 0])]]];
$write = static function (array $elements, string $key = 'landing') use ($directory): void {
    file_put_contents("$directory/cms.json", json_encode(['schemaVersion' => 1, 'revision' => 'templates' . count($elements) . $key, 'general' => (object) [], 'content' => (object) [],
        'funnelTemplates' => [$key => ['label' => 'Landingpage', 'for' => ['optin'], 'elements' => $elements]]]));
};
$write($elements);
$settings = $container->get('settings'); $settings['website_templates'] = "$directory/templates"; $container->extend('settings')->setConcrete($settings);
$container->extend('website.pages')->setConcrete(['home' => ['path' => '/', 'template' => 'website/home']]);
$container->extend(PhpRenderer::class)->setConcrete(new PhpRenderer(dirname(__DIR__) . '/templates', "$directory/templates"));
$data = static function (array $response, int $status = 200): array { authCheck($response[0] === $status, "Expected $status: " . json_encode($response[1])); return $response[1]['data']; };
$get = static function (string $query = '') use ($app): string {
    parse_str(ltrim($query, '?'), $params);
    $request = (new Slim\Psr7\Factory\ServerRequestFactory())->createServerRequest('GET', '/de/checkliste' . $query)->withQueryParams($params);
    return (string) $app->handle($request)->getBody();
};
try {
    foreach (['image', 'video', 'image_series'] as $type) {
        $read = PageTemplates::read(['x' => ['label' => 'X', 'for' => ['optin', 'sales'], 'elements' => ['photo' => ['type' => $type, 'label' => 'Bild']]]]);
        authCheck($read['x']['elements']['photo']['type'] === $type, "Media of type $type are allowed.");
    }
    foreach ([['x' => ['label' => 'X', 'elements' => $elements]], ['x' => ['label' => 'X', 'for' => ['shop'], 'elements' => $elements]], ['Bad' => []]] as $invalid) {
        try { PageTemplates::read($invalid); authCheck(false, 'Invalid templates are refused.'); } catch (FunnelTemplateException) {}
    }
    $csrf = funnelAdmin($app);
    $draft = ['version' => 0, 'title' => 'Checkliste', 'description' => '', 'locale' => 'de-DE', 'requiresEmail' => true, 'published' => true, 'consentText' => 'Hinweis.', 'newsletterText' => 'Ja.'];
    $id = $data(funnelUpload($app, '/api/v1/admin/funnels/settings', $draft, $csrf, ['a.pdf', samplePdf()]))['funnels'][0]['id'];
    $templates = $data(authRequest($app, 'GET', '/api/v1/admin/funnels'))['templates'];
    authCheck($templates['landing']['label'] === 'Landingpage' && isset($templates['optin'], $templates['thanks']) && $templates['landing']['elements']['button']['validation']['maxLength'] === 10, 'Built-in and website templates are named with their elements.');
    [$status, $body] = funnelPageSave($app, $csrf, $id, 'thanks', ['template' => 'landing']);
    authCheck($status === 422 && isset($body['error']['fields']['template']), 'A template serves its stations only: ' . json_encode($body));
    $one = funnelEntry($app, $id)['nodes']; $one = array_column($one, null, 'id')['optin']['settings']['hooks'][0];
    $current = funnelEntry($app, $id); foreach ($current['nodes'] as &$node) if ($node['id'] === 'optin') $node['settings']['hooks'] = [$one, ['name' => 'Zwei']];
    $data(authRequest($app, 'POST', "/api/v1/admin/funnels/$id", ['version' => $current['version'], 'nodes' => $current['nodes'], 'edges' => $current['edges']], $csrf));
    unset($node);
    $two = array_column(funnelEntry($app, $id)['nodes'], null, 'id')['optin']['settings']['hooks'][1]['id'];
    $values = ['heading' => 'Erste', 'intro' => 'Start', 'button' => 'Holen', 'link' => ['url' => '/x', 'label' => 'X'], 'points' => [['id' => 'p1', 'elements' => ['text' => 'Eins']]]];
    [$status, $body] = funnelPageSave($app, $csrf, $id, 'optin', ['template' => 'landing', 'values' => $values, 'variants' => [$two => ['button' => 'viel zu langer Text']]]);
    authCheck($status === 422 && isset($body['error']['fields']["variants.$two.button"]), 'Deviations follow the rules of the template: ' . json_encode($body));
    $data(funnelPageSave($app, $csrf, $id, 'optin', ['template' => 'landing', 'values' => $values, 'variants' => [$two => ['heading' => 'Andere']]]));
    $page = static fn (): array => array_column(funnelEntry($app, $id)['pages'], null, 'role')['optin'];
    authCheck($page()['template'] === 'landing' && $page()['variants'][$two] === ['heading' => 'Andere'], 'A hook keeps only what differs: ' . json_encode($page()));
    $html = $get("?h=$two");
    authCheck(str_contains($html, '"heading":"Andere"') && str_contains($html, '"button":"Holen"') && str_contains($html, '"text":"Eins"') && str_contains($html, "data-funnel=\"$id\""), 'A deviation lies over the page values: ' . $html);
    authCheck(str_contains($get(), '"heading":"Erste"'), 'Without a deviation the page values show.');
    $write(array_diff_key($elements, ['button' => 1]));
    authCheck(!str_contains($get(), '"button":') && $page()['values']['button'] === 'Holen', 'Fields removed from the config are not shown but stay until the page is saved.');
    $write($elements, 'other');
    authCheck($page()['template'] === 'optin', 'A removed template falls back to the built-in one of the station.');
    $data(funnelPageSave($app, $csrf, $id, 'thanks', ['variants' => [$two => ['heading' => 'Nur hier']]]));
    $thanks = array_column(funnelEntry($app, $id)['pages'], null, 'role')['thanks'];
    authCheck($thanks['variants'] === [], 'The thank-you page has no variants: ' . json_encode($thanks));
} finally {
    exec('rm -rf ' . escapeshellarg($directory));
}
echo "Funnel templates: config rules, stations, values and deviations, fallback and website passed.\n";
