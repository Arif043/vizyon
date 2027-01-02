<?php

declare(strict_types=1);

use Vizyon\Shared\View\PhpRenderer;

/** Hooks outside: channel text, temperature, the link to the landing page and forms embedded elsewhere for a hook. */
require __DIR__ . '/Feature/Funnel/setup.php';

$directory = sys_get_temp_dir() . '/vizyon-funnel-outside-' . bin2hex(random_bytes(8)); mkdir("$directory/templates/website", 0700, true);
file_put_contents("$directory/templates/website/home.php", '<?php echo "home";');
$sent = []; $app = funnelApp($directory, $sent); $container = $app->getContainer();
$container->extend('website.pages')->setConcrete(['home' => ['path' => '/', 'template' => 'website/home']]);
$container->extend(PhpRenderer::class)->setConcrete(new PhpRenderer(dirname(__DIR__) . '/templates', "$directory/templates"));
$settingsUrl = '/api/v1/admin/funnels/settings'; $url = '/api/v1/admin/funnels';
$data = static function (array $response, int $status = 200): array { authCheck($response[0] === $status, "Expected $status: " . json_encode($response[1])); return $response[1]['data']; };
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
    authCheck($first['temperature'] === '' && $first['channelText'] === '', 'A hook starts without outside settings.');
    $cold = ['name' => 'Kalt', 'channelText' => "Drei Fehler.\nLies nach.", 'temperature' => 'cold'];
    [$status, $body] = $save([$first, [...$cold, 'temperature' => 'lukewarm']]);
    authCheck($status === 422 && isset($body['error']['fields']['optin.hooks.1.temperature']), 'Only hot, warm and cold exist.');
    $data($save([$first, $cold]));
    $hook = $hooks()[1];
    authCheck($hook['url'] === "https://shop.example/de/checkliste?h={$hook['id']}", 'The link of a hook leads to the landing page: ' . $hook['url']);
    $data($save([$first, array_intersect_key($hook, array_flip(['id', 'name']))]));
    authCheck($hooks()[1]['temperature'] === 'cold' && str_contains($hooks()[1]['channelText'], 'Lies nach.'), 'What a client does not send stays.');
    authCheck(!in_array('bridge', funnelEntry($app, $id)['roles']['optional'], true), 'There is no bridge page.');

    // A post embeds the form with the value of its download field; views and sign-ups count for that hook.
    $partial = (static function (string $funnelId): string {
        $basePath = ''; $locale = 'de-DE'; $escape = static fn (string $value): string => htmlspecialchars($value);
        ob_start(); require dirname(__DIR__) . '/templates/website/funnels.php'; return (string) ob_get_clean();
    })("$id:{$hook['id']}");
    authCheck(str_contains($partial, "data-funnel=\"$id\"") && str_contains($partial, "data-hook=\"{$hook['id']}\""), 'The embedded form names its hook.');
    authCheck(funnelRaw($app, 'POST', "/api/v1/funnels/$id/views", json_encode(['hook' => $hook['id']]))[0] === 204, 'The view is counted.');
    $data(authRequest($app, 'POST', "/api/v1/funnels/$id/requests", ['email' => 'anna@example.org', 'consent' => true, 'newsletter' => false,
        'requestId' => bin2hex(random_bytes(16)), 'website' => '', 'origin' => ['hook' => $hook['id']]]), 202);
    $numbers = funnelEntry($app, $id)['hookStats']['other'][$hook['id']];
    authCheck($numbers['views'] === 1 && $numbers['requests'] === 1, 'The embedded form counts for its hook: ' . json_encode($numbers));
    echo "Funnel outside checks passed.\n";
} finally {
    exec('rm -rf ' . escapeshellarg($directory));
}
