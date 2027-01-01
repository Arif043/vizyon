<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Vizyon\Feature\Download\Service\DownloadFiles;
use Vizyon\Feature\Funnel\Service\PublicFunnels;
use Vizyon\Shared\View\PhpRenderer;

/** Hooks of a funnel: own address per hook, fallback, distribution, numbers per hook and source, cap and removal. */
require __DIR__ . '/Feature/Funnel/setup.php';

$directory = sys_get_temp_dir() . '/vizyon-funnel-hooks-' . bin2hex(random_bytes(8)); mkdir("$directory/templates/website", 0700, true);
file_put_contents("$directory/templates/website/home.php", '<?php echo "home";');
file_put_contents("$directory/templates/website/download-page.php", '<?php echo "<h1>", $escape($downloadPage["page"]["heading"]), "</h1><p>", $escape($downloadPage["page"]["intro"]), "</p><i>", $escape($downloadPage["hook"]), "</i>";');
$sent = []; $app = funnelApp($directory, $sent); $container = $app->getContainer(); $manager = $container->get(EntityManagerInterface::class);
$container->extend('website.pages')->setConcrete(['home' => ['path' => '/', 'template' => 'website/home']]);
$container->extend('funnel.pages')->setConcrete(true);
$container->extend(PhpRenderer::class)->setConcrete(new PhpRenderer(dirname(__DIR__) . '/templates', "$directory/templates"));
$drawn = [];
$container->extend(PublicFunnels::class)->setConcrete(new PublicFunnels($manager, $container->get(DownloadFiles::class), function (array $ids) use (&$drawn) { $drawn[] = $ids; return $ids[count($ids) - 1]; }));

$settingsUrl = '/api/v1/admin/funnels/settings'; $url = '/api/v1/admin/funnels';
$data = static function (array $response, int $status = 200): array { authCheck($response[0] === $status, "Expected $status: " . json_encode($response[1])); return $response[1]['data']; };
$get = static fn (string $path) => $app->handle((new ServerRequestFactory())->createServerRequest('GET', $path));
$shows = static fn (string $path, string $heading) => authCheck(str_contains((string) $get($path)->getBody(), "<h1>$heading</h1>"), "$path shows „{$heading}“: " . $get($path)->getBody());
$draft = ['version' => 0, 'title' => 'Checkliste', 'description' => 'Eine Seite.', 'locale' => 'de-DE', 'requiresEmail' => true, 'published' => true,
    'consentText' => 'Wir senden dir den Link.', 'newsletterText' => '', 'nextStep' => ['enabled' => true, 'heading' => 'Reden?', 'text' => '', 'label' => 'Buchen', 'url' => '/termin'],
    'page' => ['enabled' => true, 'path' => '/checkliste', 'heading' => 'Zehn Punkte', 'intro' => 'Kurz.']];

try {
    $csrf = funnelAdmin($app);
    $saved = $data(funnelUpload($app, $settingsUrl, $draft, $csrf, ['a.pdf', samplePdf()]))['funnels'][0]; $id = $saved['id'];
    $first = $saved['hooks'][0];
    authCheck(count($saved['hooks']) === 1 && preg_match('/\A[a-f0-9]{8}\z/', $first['id']) === 1 && $first['heading'] === 'Zehn Punkte' && $first['name'] === 'Standard' && $saved['hookRandom'] === false, 'A new offer has its standard hook with the texts of the page.');

    $funnel = static fn (): array => array_column($data(authRequest($app, 'GET', $url))['funnels'], null, 'id')[$id];
    $save = static function (array $hooks, bool $random = false) use ($app, $url, $id, $csrf, $funnel): array {
        $current = $funnel(); $nodes = array_column($current['nodes'], null, 'id');
        $nodes['optin']['settings'] = [...$nodes['optin']['settings'], 'hooks' => $hooks, 'hookRandom' => $random];
        $nodes['s0000aaaa'] = ['id' => 's0000aaaa', 'type' => 'source', 'title' => 'LinkedIn', 'x' => 1, 'y' => 1, 'settings' => ['kind' => 'link', 'target' => 'linkedin']];
        $edges = [...$current['edges'], ['from' => 's0000aaaa', 'to' => 'optin']];
        return authRequest($app, 'POST', "$url/$id", ['version' => $current['version'], 'nodes' => array_values($nodes), 'edges' => array_values(array_unique($edges, SORT_REGULAR))], $csrf);
    };
    $more = static fn (int $count): array => array_map(static fn (int $number) => ['name' => "H$number", 'heading' => "Titel $number", 'intro' => ''], range(1, $count));
    $eleven = $save([$first, ...$more(10)]);
    authCheck($eleven[0] === 422 && isset($eleven[1]['error']['fields']['optin.hooks']), 'A funnel has at most ten hooks: ' . json_encode($eleven[1]));
    $long = $save([$first, ['name' => 'Lang', 'heading' => str_repeat('x', 161), 'intro' => '']]);
    authCheck($long[0] === 422 && isset($long[1]['error']['fields']['optin.hooks.1.heading']), 'Errors name the hook.');
    authCheck($save([])[0] === 422 && $save([$first, $first])[0] === 422, 'The list is never empty and ids are unique.');

    $settings = array_column($data($save([$first, ['name' => 'Postfach', 'heading' => 'Zwei Kollegen, ein Postfach', 'intro' => 'Wer antwortet?']]))['funnel']['nodes'], null, 'id')['optin']['settings'];
    [$one, $two] = array_column($settings['hooks'], 'id');
    authCheck($one === $first['id'] && $settings['hooks'][1]['url'] === "https://shop.example/de/checkliste?h=$two" && $settings['hooks'][0]['url'] === "https://shop.example/de/checkliste?h=$one", 'Every hook has its own address: ' . json_encode($settings['hooks']));
    $shows("/de/checkliste?h=$two", 'Zwei Kollegen, ein Postfach');
    $shows("/de/checkliste?utm_source=linkedin&h=$two", 'Zwei Kollegen, ein Postfach');
    $shows('/de/checkliste', 'Zehn Punkte');
    $shows('/de/checkliste?h=00000000', 'Zehn Punkte');
    $shows('/de/checkliste?h[]=x', 'Zehn Punkte');
    authCheck($drawn === [], 'Without the setting nothing is drawn.');
    $redirect = $get("/de/checkliste/?h=$two");
    authCheck($redirect->getStatusCode() === 301 && $redirect->getHeaderLine('Location') === "/de/checkliste?h=$two", 'The redirect keeps the hook.');
    $data($save($settings['hooks'], true));
    $shows('/de/checkliste', 'Zwei Kollegen, ein Postfach');
    $shows("/de/checkliste?h=$one", 'Zehn Punkte');
    $shows('/de/checkliste?h=00000000', 'Zehn Punkte');
    authCheck($drawn !== [] && $drawn[0] === [$one, $two], 'With the setting visitors without a hook link are spread over all hooks.');
    authCheck(!str_contains((string) funnelRaw($app, 'GET', '/api/v1/funnels?locale=de-DE')[2], 'Postfach'), 'Internal names and hooks stay on the server.');

    $view = static fn (array $origin) => authCheck(funnelRaw($app, 'POST', "/api/v1/funnels/$id/views", json_encode($origin))[0] === 204, 'Views count.');
    $view(['hook' => $two, 'source' => 'linkedin']); $view(['hook' => $two]); $view([]);
    $ask = static function (string $email, array $origin) use ($app, $id, &$sent): string {
        authRequest($app, 'POST', "/api/v1/funnels/$id/requests", ['email' => $email, 'consent' => true, 'requestId' => bin2hex(random_bytes(16)), 'website' => '', 'origin' => $origin]);
        preg_match('~#([A-Za-z0-9_-]{43})~', end($sent)->text, $match); return "/api/v1/funnels/links/{$match[1]}";
    };
    $ask('anna@example.org', ['hook' => $two, 'source' => 'linkedin']);
    $anna = $ask('anna@example.org', ['hook' => $one]);
    funnelRaw($app, 'POST', $anna, '{}'); authRequest($app, 'POST', "$anna/next", []);
    $ask('ben@example.org', []);
    $stats = $funnel()['hookStats'];
    $counts = static fn (int ...$n): array => array_combine(['views', 'requests', 'confirmations', 'nextSteps', 'bridgeViews', 'bridgeClicks'], [...$n, 0, 0]);
    authCheck($stats['s0000aaaa'] == [$two => $counts(1, 1, 1, 1)] && $stats['other'][$two] == $counts(1, 0, 0, 0)
        && $stats['other'][$one] == $counts(1, 1, 0, 0), 'Numbers are per source and hook; a contact keeps its first hook: ' . json_encode($stats));
    $contacts = array_column($data(authRequest($app, 'GET', "/api/v1/admin/funnels/contacts"))['contacts'], 'hook', 'email');
    authCheck($contacts === ['ben@example.org' => $one, 'anna@example.org' => $two] || ($contacts['anna@example.org'] === $two && $contacts['ben@example.org'] === $one), 'Contacts keep their hook.');
    authCheck(str_contains(funnelRaw($app, 'GET', "/api/v1/admin/funnels/contacts/export")[2], '"Postfach"'), 'The export names the hook.');

    $manager->clear(); $remaining = array_column($funnel()['nodes'], null, 'id')['optin']['settings']['hooks'];
    $data($save([$remaining[0]]));
    $stats = $funnel()['hookStats'];
    authCheck(array_map('strval', array_keys($stats['other'])) === [$one] && $stats['other'][$one]['views'] === 2 && $stats['s0000aaaa'][$one]['requests'] === 1, 'Numbers of a removed hook count for the standard hook: ' . json_encode($stats));
    $shows("/de/checkliste?h=$two", 'Zehn Punkte');

    $kept = $data(authRequest($app, 'POST', "$settingsUrl/$id", [...$draft, 'page' => [...$draft['page'], 'heading' => 'Neu'], 'version' => $funnel()['version']], $csrf))['funnels'][0];
    authCheck($kept['hooks'][0]['id'] === $one && $kept['hooks'][0]['heading'] === 'Neu', 'The page texts of the offer form are those of the standard hook.');
    $many = authRequest($app, 'POST', "$settingsUrl/$id", [...$draft, 'hooks' => $more(11), 'version' => $kept['version']], $csrf);
    authCheck($many[0] === 422 && isset($many[1]['error']['fields']['hooks']), 'The offer API has the same cap.');
} finally {
    array_map('unlink', glob($directory . '/{files,visitor-limits,limits,routing,secrets,templates/website}/*', GLOB_BRACE) ?: []);
    @unlink($directory . '/cms.json');
    foreach (['files', 'visitor-limits', 'limits', 'routing', 'secrets', 'templates/website', 'templates'] as $folder) @rmdir($directory . '/' . $folder);
    @rmdir($directory);
}
echo "Funnel hooks: address per hook, fallback, distribution, numbers per hook and source, cap and removal passed.\n";
