<?php

declare(strict_types=1);

use App\Migrations\{Version20261231100000, Version20270102120000, Version20270102130000};
use Doctrine\DBAL\{DriverManager, Schema\Schema};
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Psr\Log\NullLogger;
use Vizyon\Feature\Funnel\Model\{FunnelSetup, FunnelLinkDay};
use Vizyon\Feature\Email\Model\LinkTarget;
use Vizyon\Feature\Funnel\Service\VisitorLimiter;
use Vizyon\Feature\Mail\Model\NewsletterSnapshot;

/** Tracked links in e-mails: migration, saving, redirect, counting, budget, and the automation steps of a funnel. */
require __DIR__ . '/Feature/Funnel/setup.php';

$connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
$schema = new Schema(); $funnelTable = $schema->createTable('cms_funnels'); $funnelTable->addColumn('offerId', 'string', ['length' => 32]);
foreach (['layout', 'sources', 'loose'] as $column) $funnelTable->addColumn($column, 'json');
$funnelTable->setPrimaryKey(['offerId']);
$migration = new Version20261231100000($connection, new NullLogger()); $migration->up($schema);
$money = new Version20270102120000($connection, new NullLogger()); $money->up($schema);
$plan = new Version20270102130000($connection, new NullLogger()); $plan->up($schema);
$before = clone $schema; $migration->up($schema); $money->up($schema); $plan->up($schema);
$comparator = $connection->createSchemaManager()->createComparator();
authCheck($comparator->compareSchemas($before, $schema)->isEmpty(), 'The migration must resume safely.');

foreach (['/termin', '/de/angebot?x=1#a', 'https://example.org/a', 'http://example.org'] as $good) authCheck(LinkTarget::read($good) === $good, "Target $good is allowed.");
foreach (['', 'termin', '//evil.example', '/\\evil.example', 'javascript:alert(1)', "/a\r\nX: y", 'ftp://example.org', '/' . str_repeat('a', 500), null, ['/a']] as $bad) {
    authCheck(LinkTarget::read($bad) === '', 'Refused target: ' . json_encode($bad));
}

$directory = sys_get_temp_dir() . '/vizyon-funnel-links-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
$sent = []; $app = funnelApp($directory, $sent); $manager = $app->getContainer()->get(EntityManagerInterface::class);
$classes = array_map($manager->getClassMetadata(...), [FunnelSetup::class, FunnelLinkDay::class, NewsletterSnapshot::class]);
$schema->renameTable('cms_funnels', 'cms_funnel_setups'); // The later renaming of the table and its column.
foreach ($schema->toSql($connection->getDatabasePlatform()) as $sql) $connection->executeStatement(str_replace('offerId', 'funnelId', $sql));
$schema = $connection->createSchemaManager()->introspectSchema();
$diff = $comparator->compareSchemas($schema, (new SchemaTool($manager))->getSchemaFromMetadata($classes));
authCheck($diff->getAlteredTables() === [] && $diff->getCreatedTables() === [] && $diff->getDroppedTables() === [], 'The migration must match the mappings.');

$url = '/api/v1/admin/funnels';
$draft = ['version' => 0, 'title' => 'Checkliste', 'description' => '', 'locale' => 'de-DE', 'requiresEmail' => true, 'published' => true,
    'consentText' => 'Wir senden dir den Link.', 'newsletterText' => 'Ja, weitere E-Mails.'];
try {
    $csrf = funnelAdmin($app);
    $id = funnelUpload($app, '/api/v1/admin/funnels/settings', $draft, $csrf, ['liste.pdf', samplePdf()])[1]['data']['funnels'][0]['id'];
    $overview = static fn (int $days = 30): array => authRequest($app, 'GET', "$url?days=$days")[1]['data'];
    $funnel = static fn (): array => $overview()['funnels'][0];
    $save = static function (array $extra) use ($app, $url, $id, $csrf, $funnel): array {
        $current = $funnel(); $nodes = array_values(array_filter($current['nodes'], static fn (array $node) => !in_array($node['type'], ['link', 'reach', 'reachmail'], true)));
        $ids = array_column($nodes, 'id');
        $edges = array_values(array_filter($current['edges'], static fn (array $edge) => in_array($edge['from'], $ids, true) && in_array($edge['to'], $ids, true)));
        return authRequest($app, 'POST', "$url/$id", ['version' => $current['version'], 'nodes' => [...$nodes, ...$extra], 'edges' => $edges], $csrf);
    };
    $link = static fn (string $node, string $target, string $title = '') => ['id' => $node, 'type' => 'link', 'title' => $title, 'x' => 5, 'y' => 6, 'settings' => ['target' => $target]];
    $reach = static fn (string $automation, array $more = []) => ['id' => 'reach', 'type' => 'reach', 'title' => '', 'x' => 1, 'y' => 2, 'settings' => ['automation' => $automation, ...$more]];

    [$status, $body] = $save([$link('laaaaaaaa', 'javascript:alert(1)')]);
    authCheck($status === 422 && isset($body['error']['fields']['laaaaaaaa.target']), 'A script is no target.');
    authCheck($save([$link('laaaaaaaa', '')])[0] === 422, 'A link needs a target.');
    [$status, $body] = $save(array_map(static fn (int $n) => $link(sprintf('l%08x', $n), '/termin'), range(1, 21)));
    authCheck($status === 422 && str_contains($body['error']['message'], '20'), 'At most twenty links.');
    [$status, $body] = $save([$reach('not ok!')]);
    authCheck($status === 422 && isset($body['error']['fields']['reach.automation']), 'An automation id is a plain id.');
    authCheck($manager->find(FunnelSetup::class, $id) === null, 'A refused diagram stores nothing.');

    [$status, $body] = $save([$link('laaaaaaaa', '/termin', 'Termin'), $link('lbbbbbbbb', 'https://example.org/x?a=1&b=2')]);
    authCheck($status === 200, 'Links are saved: ' . json_encode($body));
    $links = array_values(array_filter($body['data']['funnel']['nodes'], static fn (array $node) => $node['type'] === 'link'));
    [$first, $second] = [substr($links[0]['id'], 1), substr($links[1]['id'], 1)];
    authCheck(preg_match('/\A[a-f0-9]{12}\z/', $first) === 1 && $first !== 'aaaaaaaa' && $links[0]['x'] === 5, 'The server gives the id and keeps the place.');
    authCheck($links[0]['settings'] === ['target' => '/termin', 'url' => "https://shop.example/go/$id/$first"] && $links[1]['title'] === 'https://example.org/x?a=1&b=2', 'The address comes from WEBSITE_ORIGIN.');
    authCheck(in_array(['from' => 'thanks', 'to' => "l$first"], $body['data']['funnel']['edges'], true), 'Without automation a link follows the thank-you page.');
    authCheck($save([$link("l$first", '/termin', 'Termin'), $link("l$second", 'https://example.org/x?a=1&b=2')])[1]['data']['funnel']['nodes'] == $body['data']['funnel']['nodes'], 'Known links keep their ids.');

    $go = static fn (string $path, string $method = 'GET') => funnelRaw($app, $method, "/go/$path");
    [$status, $headers, ] = $go("$id/$first?to=https://evil.example");
    authCheck($status === 302 && $headers['Location'] === ['/termin'] && $headers['Cache-Control'] === ['no-store'], 'The stored target wins over anything in the request.');
    authCheck($go("$id/$second")[1]['Location'] === ['https://example.org/x?a=1&b=2'], 'External targets stay as stored.');
    $go("$id/$first");
    authCheck($funnel()['clicks'] === ["l$first" => 2, "l$second" => 1], 'Clicks are counted per link: ' . json_encode($funnel()['clicks']));
    authCheck($overview(7)['funnels'][0]['clicks']["l$first"] === 2, 'Clicks follow the period.');
    $manager->getConnection()->executeStatement("UPDATE cms_funnel_link_days SET day = '2000-01-01' WHERE linkId = ?", [$second]);
    authCheck($overview(365)['funnels'][0]['clicks']["l$second"] === 0, 'Old clicks are outside the period.');
    foreach (["$id/ffffffffffff", str_repeat('0', 32) . "/$first"] as $unknown) authCheck($go($unknown)[0] === 404, "Unknown: $unknown");

    for ($n = 0; $n < VisitorLimiter::VIEWS; $n++) $go("$id/$first");
    authCheck($go("$id/$first")[0] === 302 && $funnel()['clicks']["l$first"] === VisitorLimiter::VIEWS - 1, 'Over the budget the link still redirects but no longer counts.');
    exec('rm -rf ' . escapeshellarg("$directory/visitor-limits")); $count = $funnel()['clicks']["l$first"];
    $manager->getConnection()->executeStatement('UPDATE cms_funnels SET published = 0'); $manager->clear();
    authCheck($go("$id/$first")[0] === 302 && $funnel()['clicks']["l$first"] === $count, 'A hidden offer redirects without counting.');

    $reports = $app->getContainer()->get(Vizyon\Feature\Mail\Service\NewsletterReports::class);
    authCheck(array_diff_key($overview()['newsletter'], ['service' => true]) === ['configured' => false, 'fetchedAt' => null, 'automations' => [], 'mails' => [], 'tags' => []], 'Without Reach the overview says so.');
    [$status, $body] = $save([$link("l$first", '/termin'), $reach('auto-1', ['mails' => ['old-1', 'old-2']])]);
    $saved = $body['data']['funnel']; $pairs = array_map(static fn (array $edge) => "{$edge['from']}>{$edge['to']}", $saved['edges']);
    authCheck($status === 200 && array_slice($pairs, -2) === ['thanks>reach', "reach>l$first"], 'The automation follows the thank-you page: ' . json_encode($pairs));
    $nodes = array_column($saved['nodes'], null, 'id');
    authCheck($nodes['reach']['settings'] === ['automation' => 'auto-1'] && $nodes['reach']['x'] === 1 && !isset($nodes['r0']), 'A list of e-mails from an older client is ignored.');
    $manager->getConnection()->executeStatement('UPDATE cms_funnel_setups SET reach = ?', [json_encode(['automation' => 'auto-1', 'mails' => ['old-1']])]); $manager->clear();
    authCheck(array_column($funnel()['nodes'], 'settings', 'id')['reach'] === ['automation' => 'auto-1'] && !in_array('r0', array_column($funnel()['nodes'], 'id'), true), 'A stored manual list is ignored.');

    $reports->configured = true; $reports->automation('auto-1', 'Willkommen', 9); $reports->mail('mail-2', 'Zweite zuerst', 8);
    $waits = ['mail-2' => 0, 'mail-1' => 1440];
    for ($n = 3; $n <= 12; $n++) $waits["mail-$n"] = 60;
    $reports->steps('auto-1', 'segment', $waits);
    $app->getContainer()->get(Vizyon\Feature\Mail\Service\NewsletterReportSync::class)->run();
    $current = $funnel(); $nodes = array_column($current['nodes'], null, 'id'); $pairs = array_map(static fn (array $edge) => "{$edge['from']}>{$edge['to']}", $current['edges']);
    authCheck($nodes['reach']['title'] === 'Willkommen' && $nodes['r0']['title'] === 'Zweite zuerst' && $nodes['r1']['title'] === 'E-Mail nicht im letzten Abruf', 'Titles come from the snapshot.');
    authCheck($nodes['r1']['settings'] === ['mail' => 'mail-1', 'wait' => 1440] && $nodes['r1']['fixed'] && isset($nodes['r9']) && !isset($nodes['r10']), 'The e-mails of the automation become steps, at most ten.');
    authCheck(in_array('reach>r0', $pairs, true) && in_array('r0>r1', $pairs, true), 'E-mails are chained in order.');
    authCheck($save([$link("l$first", '/termin'), $reach('auto-1')])[0] === 200 && isset(array_column($funnel()['nodes'], null, 'id')['r9']), 'Saving keeps the automatic e-mails.');
    $overviewData = $overview()['newsletter'];
    authCheck($overviewData['automations'][0]['started'] === 9 && count($overviewData['automations'][0]['emails']) === 12 && $overviewData['mails'][0]['sent'] === 8, 'The overview carries choices and numbers.');
    authCheck(!in_array('reach', array_column($save([])[1]['data']['funnel']['nodes'], 'id'), true), 'Removed steps are gone.');
} finally {
    exec('rm -rf ' . escapeshellarg($directory));
}
echo "Funnel links: migration, target rules, saving, redirect, counting, budget and automatic automation steps passed.\n";
