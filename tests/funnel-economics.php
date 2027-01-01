<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Download\Model\DownloadFunnelDay;
use Vizyon\Feature\Funnel\Model\{EconomicsMath, Revenue, RevenueQuery};
use Vizyon\Feature\Funnel\Service\{FunnelEconomics, FunnelStats, RevenueSource};

/** Cost and revenue of a funnel: pro-rated costs, estimate, verdicts, validation and a real revenue source. */
require __DIR__ . '/Feature/Download/setup.php';

$directory = sys_get_temp_dir() . '/vizyon-funnel-economics-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
$sent = []; $app = downloadApp($directory, $sent); $container = $app->getContainer(); $manager = $container->get(EntityManagerInterface::class);
$downloads = '/api/v1/admin/downloads'; $url = '/api/v1/admin/funnels';
$data = static function (array $response, int $status = 200): array { authCheck($response[0] === $status, "Expected $status: " . json_encode($response[1])); return $response[1]['data']; };
try {
    $csrf = downloadAdmin($app);
    $offer = ['version' => 0, 'title' => 'Checkliste', 'description' => '', 'locale' => 'de-DE', 'requiresEmail' => true, 'published' => true, 'consentText' => 'Hinweis.', 'newsletterText' => 'Ja.'];
    $id = $data(downloadUpload($app, $downloads, $offer, $csrf, ['a.pdf', downloadPdf()]))['offers'][0]['id'];
    $funnel = static fn (): array => array_column($data(authRequest($app, 'GET', $url))['funnels'], null, 'id')[$id];
    $source = 's' . bin2hex(random_bytes(4));
    $now = $funnel(); $nodes = $now['nodes'];
    $nodes[] = ['id' => $source, 'type' => 'source', 'title' => 'Anzeige', 'x' => 0, 'y' => 0, 'settings' => ['kind' => 'link', 'target' => 'anzeige']];
    $data(authRequest($app, 'POST', "$url/$id", ['version' => $now['version'], 'nodes' => $nodes, 'edges' => [...$now['edges'], ['from' => $source, 'to' => 'optin']]], $csrf));
    $empty = $funnel()['economics'];
    authCheck($empty['summary']['verdict'] === 'nocost' && $empty['revision'] === 0 && $empty['costs'] === [] && $empty['currency'] === 'EUR' && $empty['estimated'], 'A funnel without costs says so.');

    $hook = $funnel()['economics']['hooks']; $hook = (string) array_key_first($hook); // An id of digits only is an integer key in PHP.
    $today = new DateTimeImmutable('now', new DateTimeZone('UTC')); $day = static fn (int $back): string => $today->modify("-$back days")->format('Y-m-d');
    $counters = new DownloadFunnelDay();
    foreach (['offerId' => $id, 'day' => $day(1), 'hook' => $hook, 'origin' => $source, 'requests' => 40, 'confirmations' => 30, 'bookings' => 10, 'nextSteps' => 2] as $field => $value) {
        (new ReflectionProperty($counters, $field))->setValue($counters, $value);
    }
    $manager->persist($counters); $manager->flush();

    $spend = static fn (array $input, int $revision = 0) => authRequest($app, 'POST', "$url/$id/economics?days=30", ['revision' => $revision, ...$input], $csrf);
    $cost = ['source' => $source, 'hook' => $hook, 'amount' => '1.200,00', 'from' => $day(59), 'to' => $day(0), 'note' => 'Anzeigen'];
    $bad = $spend(['value' => 'viel', 'rate' => 101, 'costs' => [[...$cost, 'amount' => 0, 'to' => $day(60), 'source' => 'szzz']]]);
    authCheck($bad[0] === 422 && !array_diff(['value', 'rate', 'costs.0.amount', 'costs.0.to', 'costs.0.source'], array_keys($bad[1]['error']['fields'])), 'Unusable entries are named: ' . json_encode($bad[1]));
    $economics = $data($spend(['basis' => 'booking', 'value' => 1000, 'rate' => 20, 'costs' => [$cost]]))['economics'];
    $summary = $economics['summary'];
    authCheck($summary['cost'] == 600 && $summary['contacts'] === 40 && $summary['goals'] === 10 && $summary['customers'] == 2 && $summary['revenue'] == 2000
        && $summary['perContact'] == 15 && $summary['perConfirmed'] == 20 && $summary['perGoal'] == 60 && $summary['cpa'] == 300 && $summary['aov'] == 1000
        && $summary['verdict'] === 'pays' && $summary['goalOk'] === true, 'Half of a 60-day cost falls into 30 days: ' . json_encode($summary));
    authCheck($economics['sources'][$source]['verdict'] === 'pays' && $economics['sources']['other']['verdict'] === 'nocost' && $economics['hooks'][$hook]['cost'] == 600
        && $economics['revision'] === 1 && $economics['costs'][0]['amount'] == 1200 && $economics['settings'] == ['basis' => 'booking', 'value' => 1000, 'rate' => 20], 'Numbers per source and hook.');
    authCheck($spend(['costs' => []])[0] === 409, 'An outdated form does not overwrite costs.');
    $clicks = $data($spend(['basis' => 'click', 'value' => 100, 'rate' => 20, 'costs' => [$cost]], 1))['economics']['summary'];
    authCheck($clicks['goals'] === 2 && $clicks['verdict'] === 'loses' && $clicks['goalOk'] === false, 'Clicks can be the goal: ' . json_encode($clicks));
    $unknown = $data($spend(['costs' => [$cost]], 2))['economics']['summary'];
    authCheck($unknown['verdict'] === 'novalue' && $unknown['cpa'] === null, 'Without a value there is no verdict.');

    authCheck(EconomicsMath::row(100, ['contacts' => 1, 'confirmed' => 1, 'goals' => 1], 1, 500, true)['verdict'] === 'few', 'Few people give no verdict.');
    $real = new class implements RevenueSource {
        public function revenue(RevenueQuery $query): ?Revenue
        {
            return new Revenue([['source' => $query->source('gone'), 'hook' => $query->hook('gone'), 'customers' => 3.0, 'revenue' => 900000]], false);
        }
    };
    $entity = $container->get(EntityManagerInterface::class);
    $stored = $entity->find(Vizyon\Feature\Funnel\Model\Funnel::class, $id);
    $view = (new FunnelEconomics([$real]))->of($entity->find(Vizyon\Feature\Download\Model\DownloadOffer::class, $id), $stored, $container->get(FunnelStats::class)->load(30));
    authCheck(!$view['estimated'] && $view['summary']['revenue'] == 9000 && $view['summary']['aov'] == 3000 && $view['summary']['verdict'] === 'pays' && $view['sources']->other['customers'] == 3, 'A funnel type can report real orders.');
} finally {
    array_map('unlink', glob($directory . '/{files,download-limits,limits,routing,secrets}/*', GLOB_BRACE) ?: []);
    @unlink($directory . '/cms.json');
    foreach (['files', 'download-limits', 'limits', 'routing', 'secrets'] as $folder) @rmdir($directory . '/' . $folder);
    @rmdir($directory);
}
echo "Funnel economics: pro-rated costs, estimate, verdicts, validation, revision and real revenue passed.\n";
