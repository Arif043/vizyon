<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Funnel\Model\FunnelSetup;

/** Funnels as diagrams: derived from a download offer, saved back into it, checked by rules, counted per source. */
require __DIR__ . '/Feature/Funnel/setup.php';

$directory = sys_get_temp_dir() . '/vizyon-funnel-graph-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
$sent = []; $app = funnelApp($directory, $sent); $manager = $app->getContainer()->get(EntityManagerInterface::class);
$settingsUrl = '/api/v1/admin/funnels/settings'; $url = '/api/v1/admin/funnels';
$data = static function (array $response, int $status = 200): array { authCheck($response[0] === $status, "Expected $status: " . json_encode($response[1])); return $response[1]['data']; };
$fails = static function (array $response, int $status, string $message, ?string $field = null): void {
    authCheck($response[0] === $status && ($field === null || isset($response[1]['error']['fields'][$field])), $message . ' Got ' . json_encode($response[1]));
};
$step = ['enabled' => true, 'heading' => 'Sollen wir sprechen?', 'text' => '30 Minuten.', 'label' => 'Erstgespräch buchen', 'url' => '/termin'];
$mails = [['day' => 0, 'subject' => 'Deine Checkliste', 'body' => 'Hallo.'], ['day' => 2, 'subject' => 'Der häufigste Fehler', 'body' => 'Ein Konflikt.'], ['day' => 5, 'subject' => 'Sollen wir sprechen?', 'body' => 'Buche.']];
$draftInput = ['version' => 0, 'title' => 'Checkliste', 'description' => 'Eine Seite.', 'locale' => 'de-DE', 'requiresEmail' => true, 'published' => true,
    'consentText' => 'Wir senden dir den Link.', 'newsletterText' => 'Ja, weitere E-Mails.', 'nextStep' => $step, 'series' => ['enabled' => true, 'stopOnBooking' => false, 'mails' => $mails]];
$funnels = static fn (int $days = 30): array => $data(authRequest($app, 'GET', "$url?days=$days"))['funnels'];
$ids = static fn (array $funnel): array => array_column($funnel['nodes'], 'id');
$pairs = static fn (array $funnel): array => array_map(static fn (array $edge) => "{$edge['from']}>{$edge['to']}", $funnel['edges']);
$node = static fn (array $funnel, string $id): ?array => array_column($funnel['nodes'], null, 'id')[$id] ?? null;
$stored = static fn () => $data(authRequest($app, 'GET', $settingsUrl))['funnels'];

try {
    $csrf = funnelAdmin($app);
    authCheck($funnels() === [], 'Without offers there is no funnel.');
    $subjects = array_column($mails, 'subject'); $mails = funnelMails($app, $mails, $csrf); $draftInput['series']['mails'] = $mails;
    $names = array_combine(array_column($mails, 'email'), $subjects);
    $open = funnelMails($app, [['day' => 0, 'subject' => 'Noch offen', 'body' => 'Bald.']], $csrf)[0]['email'];
    $data(funnelUpload($app, $settingsUrl, $draftInput, $csrf, ['liste.pdf', samplePdf()]));
    $data(funnelUpload($app, $settingsUrl, [...$draftInput, 'title' => 'Preisliste', 'requiresEmail' => false, 'newsletterText' => '', 'series' => ['enabled' => false, 'mails' => []]], $csrf, ['preise.pdf', samplePdf()]));
    $draft = $data(funnelUpload($app, $settingsUrl, [...$draftInput, 'title' => 'Leitfaden', 'nextStep' => [...$step, 'enabled' => false, 'url' => ''], 'series' => ['enabled' => false, 'mails' => [$mails[0]]]], $csrf, ['leitfaden.pdf', samplePdf()]))['funnels'];
    $id = array_column($draft, 'id', 'title')['Checkliste']; $draft = array_column($draft, 'id', 'title')['Leitfaden'];
    $all = array_column($funnels(), null, 'id'); $funnel = $all[$id];
    authCheck(count($all) === 2 && $funnel['name'] === 'Checkliste' && $funnel['published'] && $funnel['locale'] === 'de-DE' && $funnel['hookStats'] === [] && $funnel['stats'] === [] && $funnel['booked'] === [], 'Every offer behind an e-mail address is a funnel; free files are none.');
    authCheck($ids($funnel) === ['other', 'magnet', 'optin', 'welcome', 'confirm', 'thanks', 'goal', 'm0', 'm1', 'm2']
        && $pairs($funnel) === ['other>optin', 'magnet>optin', 'optin>welcome', 'optin>confirm', 'confirm>thanks', 'thanks>goal', 'thanks>m0', 'm0>m1', 'm1>m2'], 'The diagram follows the offer: ' . json_encode($pairs($funnel)));
    authCheck($node($funnel, 'magnet') === ['id' => 'magnet', 'type' => 'magnet', 'title' => 'liste.pdf', 'x' => 400, 'y' => 40, 'settings' => ['file' => 'liste.pdf'], 'fixed' => true]
        && $node($funnel, 'thanks')['settings'] === ['heading' => $step['heading'], 'text' => $step['text'], 'label' => $step['label'], 'page' => '', 'pagePath' => ''] && $node($funnel, 'goal')['settings'] === ['url' => '/termin']
        && $node($funnel, 'm1') === ['id' => 'm1', 'type' => 'mail', 'title' => 'Tag 2: Der häufigste Fehler', 'x' => 1840, 'y' => 360, 'settings' => $mails[1], 'fixed' => false]
        && $node($funnel, 'optin')['title'] === 'Eintragungsseite' && $node($funnel, 'other')['settings'] === ['kind' => 'other'], 'Steps carry the texts of the offer and standard places.');
    authCheck($ids($all[$draft]) === ['other', 'magnet', 'optin', 'welcome', 'confirm', 'thanks', 'm0'] && $pairs($all[$draft]) === ['other>optin', 'magnet>optin', 'optin>welcome', 'optin>confirm', 'confirm>thanks'], 'A switched-off series shows its e-mails unconnected; without a next step there is no goal: ' . json_encode([$ids($all[$draft]), $pairs($all[$draft])]));

    $linked = 's' . bin2hex(random_bytes(4)); $post = 's' . bin2hex(random_bytes(4));
    $nodes = array_column($funnel['nodes'], null, 'id');
    $nodes[$linked] = ['id' => $linked, 'type' => 'source', 'title' => 'LinkedIn', 'x' => 40, 'y' => 230, 'settings' => ['kind' => 'link', 'target' => 'LinkedIn']];
    $nodes[$post] = ['id' => $post, 'type' => 'source', 'title' => '', 'x' => 40, 'y' => 400, 'settings' => ['kind' => 'page', 'target' => '/de/blog/automatisieren/']];
    $standard = $nodes['optin']['settings']['hooks'][0];
    $nodes['optin']['settings']['hooks'] = [[...$standard, 'heading' => 'Automatisieren?'], ['name' => 'Woche', 'heading' => 'Was frisst deine Woche?', 'intro' => '']];
    $nodes['thanks']['x'] = 1200.4; $nodes['goal']['title'] = 'Erstgespräch'; $nodes['goal']['settings']['url'] = 'https://termin.example/buchen';
    $nodes['m7'] = ['id' => 'm7', 'type' => 'mail', 'title' => 'x', 'x' => 9, 'y' => 9, 'settings' => ['day' => '', 'email' => $open]];
    $fixed = [['other', 'optin'], [$linked, 'optin'], [$post, 'optin'], ['magnet', 'optin'], ['optin', 'confirm'], ['confirm', 'thanks']];
    $body = static fn (array $nodes, array $edges, ?int $version = null): array => ['version' => $version, 'nodes' => array_values($nodes), 'edges' => array_map(static fn (array $edge) => ['from' => $edge[0], 'to' => $edge[1]], $edges)];
    $version = static fn (): int => array_column($stored(), null, 'id')[$id]['version'];
    $save = static fn (array $nodes, array $edges, ?int $with = null, string $target = '') => authRequest($app, 'POST', "$url/" . ($target ?: $id), $body($nodes, $edges, $with ?? $version()), $csrf);
    $reordered = [...$fixed, ['thanks', 'goal'], ['thanks', 'm2'], ['m2', 'm0']];

    $fails($save($nodes, $reordered), 422, 'E-mails in a new order still need ascending days, named by their step.', 'm0.day');
    $fails($save($nodes, [...$fixed, ['thanks', 'goal'], ['thanks', 'm0'], ['thanks', 'm1']]), 422, 'The thank-you page starts one series only.', 'graph');
    $fails($save($nodes, [...$fixed, ['m0', 'goal']]), 422, 'E-mails do not lead to the goal.', 'graph');
    $fails($save($nodes, [...$fixed, ['m0', 'm1'], ['m1', 'm0']]), 422, 'E-mails must not form a circle.', 'graph');
    $fails($save($nodes, array_slice($fixed, 1)), 422, 'Every source leads to the opt-in page.', 'graph');
    $fails($save(array_diff_key($nodes, ['optin' => 1]), []), 422, 'A funnel needs its opt-in page.', 'graph');
    $fails($save([...$nodes, 'x' => ['id' => 'x', 'type' => 'mail']], $fixed), 422, 'Unknown step ids are refused.', 'graph');
    $fails($save([...$nodes, 'goal' => [...$nodes['goal'], 'settings' => ['url' => 'javascript:alert(1)']]], [...$fixed, ['thanks', 'goal']]), 422, 'The goal is a path or an https address.', 'goal.url');
    $fails($save([...$nodes, 'thanks' => [...$nodes['thanks'], 'settings' => ['heading' => 'A', 'text' => '', 'label' => '']]], [...$fixed, ['thanks', 'goal']]), 422, 'An offer on the thank-you page needs a button.', 'thanks.label');
    $fails($save([...$nodes, $post => [...$nodes[$post], 'settings' => ['kind' => 'page', 'target' => ' ']]], $fixed), 422, 'A source needs something to count by.', "$post.target");
    $fails($save([...$nodes, $post => [...$nodes[$post], 'settings' => ['kind' => 'link', 'target' => 'linkedin']]], $fixed), 422, 'A source exists once per funnel.', "$post.target");
    $fails($save($nodes, $fixed, $version() - 1), 409, 'An outdated diagram is not saved.');
    $fails($save($nodes, $fixed, null, str_repeat('0', 32)), 404, 'Unknown funnels are not saved.');
    authCheck($manager->find(FunnelSetup::class, $id) === null && array_column($stored(), null, 'id')[$id]['nextStep'] === $step, 'A refused diagram changes nothing.');

    $nodes['m2']['settings']['day'] = '0'; $nodes['m0']['settings']['day'] = 3;
    $saved = $data($save($nodes, $reordered))['funnel']; $view = array_column($stored(), null, 'id')[$id];
    authCheck(array_map(static fn (array $mail) => $names[$mail['email']], $view['series']['mails']) === ['Sollen wir sprechen?', 'Deine Checkliste'] && array_column($view['series']['mails'], 'day') === [0, 3] && $view['series']['enabled'] && $view['series']['stopOnBooking'] === false, 'The connected e-mails are the series, in the order of the diagram; its other settings stay.');
    authCheck($view['nextStep'] === [...$step, 'url' => 'https://termin.example/buchen'] && $view['page']['heading'] === 'Automatisieren?' && $view['hooks'][0]['id'] === $standard['id'] && $view['hooks'][1]['heading'] === 'Was frisst deine Woche?' && $view['hookRandom'] === false && $view['page']['enabled'] === false && $saved['version'] === $view['version'], 'Texts go into the offer; the page itself stays as it was.');
    authCheck($ids($saved) === ['other', $linked, $post, 'magnet', 'optin', 'welcome', 'confirm', 'thanks', 'goal', 'm0', 'm1', 'm2', 'm3'] && $pairs($saved) === ['other>optin', "$linked>optin", "$post>optin", 'magnet>optin', 'optin>welcome', 'optin>confirm', 'confirm>thanks', 'thanks>goal', 'thanks>m0', 'm0>m1'], 'Sent e-mails are renumbered in their order, unconnected ones follow: ' . json_encode($pairs($saved)));
    authCheck($node($saved, 'm0')['title'] === 'Tag 0: Sollen wir sprechen?' && $node($saved, 'm0')['x'] === 2200 && $node($saved, 'm2')['settings'] === $mails[1] && $node($saved, 'm3')['title'] === 'Tag 0: Noch offen' && $node($saved, 'm3')['x'] === 9
        && $node($saved, 'thanks')['x'] === 1200 && $node($saved, 'goal')['title'] === 'Erstgespräch' && $node($saved, $linked) === ['id' => $linked, 'type' => 'source', 'title' => 'LinkedIn', 'x' => 40, 'y' => 230, 'settings' => ['kind' => 'link', 'target' => 'linkedin'], 'fixed' => false]
        && $node($saved, $post)['title'] === '/de/blog/automatisieren' && $node($saved, $post)['settings']['target'] === '/de/blog/automatisieren', 'Places, titles, sources and unfinished e-mails survive a save.');
    authCheck(array_column($funnels(), null, 'id')[$id] == $saved, 'The list shows what the save returned.');

    $view = static fn (array $origin) => funnelRaw($app, 'POST', "/api/v1/funnels/$id/views", json_encode($origin));
    foreach ([['source' => 'linkedin', 'entryPath' => '/de/blog/automatisieren'], ['source' => 'LinkedIn'], ['entryPath' => '/de/blog/automatisieren/'], ['source' => 'google', 'entryPath' => '/de'], [], ['hook' => 'nonsense']] as $origin) authCheck($view($origin)[0] === 204, 'Views are counted quietly.');
    $request = static function (string $email, int $round, array $origin) use ($app, $id, &$sent): string {
        authRequest($app, 'POST', "/api/v1/funnels/$id/requests", ['email' => $email, 'consent' => true, 'newsletter' => true, 'requestId' => str_repeat(dechex($round), 32), 'website' => '', 'origin' => $origin]);
        preg_match('~#([A-Za-z0-9_-]{43})~', end($sent)->text, $match); return "/api/v1/funnels/links/{$match[1]}";
    };
    $anna = $request('anna@example.org', 1, ['source' => 'linkedin']); $ben = $request('ben@example.org', 2, ['entryPath' => '/de/blog/automatisieren']); $request('cleo@example.org', 3, ['source' => 'google']);
    $request('anna@example.org', 4, ['entryPath' => '/de/blog/automatisieren']); $anna = '/api/v1/funnels/links/' . (preg_match('~#([A-Za-z0-9_-]{43})~', end($sent)->text, $m) ? $m[1] : '');
    funnelRaw($app, 'POST', $anna, '{}'); funnelRaw($app, 'POST', $ben, '{}'); authRequest($app, 'POST', "$anna/next", []);
    $app->getContainer()->get(Vizyon\Feature\Funnel\Service\FollowUpSeries::class)->run();
    $counted = array_column($funnels(), null, 'id')[$id];
    authCheck($counted['stats'] == [$linked => [$linked => 2, 'optin' => 2, 'welcome' => 0, 'confirm' => 1, 'thanks' => 1, 'goal' => 1, 'm0' => 1], $post => [$post => 1, 'optin' => 1, 'welcome' => 0, 'confirm' => 1, 'thanks' => 1, 'goal' => 0, 'm0' => 1],
        'other' => ['other' => 3, 'optin' => 3, 'welcome' => 0, 'confirm' => 1, 'thanks' => 0, 'goal' => 0]] && $counted['booked'] === [], 'Every step counts for the source the visitor came through; a campaign link wins over the page, a contact keeps its first source: ' . json_encode($counted['stats']));
    $fails(authRequest($app, 'GET', "$url?days=13"), 422, 'Only the offered periods are reported.');

    $nodes = array_column($counted['nodes'], null, 'id'); unset($nodes[$post], $nodes['m3']);
    $loose = $data($save($nodes, [['other', 'optin'], [$linked, 'optin'], ['magnet', 'optin'], ['optin', 'confirm'], ['confirm', 'thanks']]))['funnel']; $view = array_column($stored(), null, 'id')[$id];
    authCheck($view['nextStep']['enabled'] === false && $view['nextStep']['url'] === 'https://termin.example/buchen' && $view['series'] === ['enabled' => false, 'stopOnBooking' => false, 'mails' => []], 'Without connections nothing is offered and nothing is sent.');
    authCheck($ids($loose) === ['other', $linked, 'magnet', 'optin', 'welcome', 'confirm', 'thanks', 'goal', 'm0', 'm1', 'm2'] && array_slice($pairs($loose), 3) === ['optin>welcome', 'optin>confirm', 'confirm>thanks'] && $names[$node($loose, 'm1')['settings']['email']] === 'Deine Checkliste' && $node($loose, 'goal')['title'] === 'Erstgespräch', 'Unconnected steps stay in the diagram with their texts.');
    authCheck($loose['stats']['other']['other'] === 4 && $loose['stats']['other']['confirm'] === 2 && !isset($loose['stats'][$post]) && !isset($loose['stats']['other']['m0']), 'Numbers of a removed source count as "other"; e-mails that are not sent show no numbers.');
    $nodes = array_column($loose['nodes'], null, 'id'); unset($nodes['goal']);
    authCheck(!in_array('goal', $ids($data($save($nodes, [['other', 'optin'], [$linked, 'optin'], ['magnet', 'optin'], ['optin', 'confirm'], ['confirm', 'thanks']]))['funnel']), true) && array_column($stored(), null, 'id')[$id]['nextStep']['url'] === '', 'A removed goal is gone.');

    $data(authRequest($app, 'POST', "$settingsUrl/$id/delete", ['version' => $version()], $csrf)); $manager->clear();
    authCheck($manager->find(FunnelSetup::class, $id) === null && count($funnels()) === 1, 'Deleting the offer removes its diagram.');
} finally {
    array_map('unlink', glob($directory . '/{files,visitor-limits,limits,routing,secrets}/*', GLOB_BRACE) ?: []);
    @unlink($directory . '/cms.json');
    foreach (['files', 'visitor-limits', 'limits', 'routing', 'secrets'] as $folder) @rmdir($directory . '/' . $folder);
    @rmdir($directory);
}
echo "Funnel diagram: derived from the offer, rules, saving into offer and funnel, unconnected steps, numbers per source and deletion passed.\n";
