<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Download\Model\DownloadLead;
use Vizyon\Feature\Download\Service\{FollowUpSeries, NewsletterSync};
use Vizyon\Feature\Mail\Service\NewsletterGateway;
use Vizyon\Testing\FakeNewsletter;

/** Funnels in a row: "Danach", buttons to another funnel, counted transitions, value ladder and their refusals. */
require __DIR__ . '/Feature/Download/setup.php';

$directory = sys_get_temp_dir() . '/vizyon-funnel-chaining-' . bin2hex(random_bytes(8)); mkdir("$directory/templates/website", 0700, true);
file_put_contents("$directory/templates/website/home.php", 'home');
$sent = []; $app = downloadApp($directory, $sent); $container = $app->getContainer();
$service = new FakeNewsletter(true, true); $container->extend(NewsletterGateway::class)->setConcrete($service);
$manager = $container->get(EntityManagerInterface::class);
$container->extend('website.pages')->setConcrete(['home' => ['path' => '/', 'template' => 'website/home']]);
$container->extend('download.pages')->setConcrete(true);
$downloads = '/api/v1/admin/downloads'; $url = '/api/v1/admin/funnels'; $public = '/api/v1/downloads';
$data = static function (array $response, int $status = 200): array { authCheck($response[0] === $status, "Expected $status: " . json_encode($response[1])); return $response[1]['data']; };
$fails = static function (array $response, string $field, string $message): void {
    authCheck($response[0] === 422 && isset($response[1]['error']['fields'][$field]), $message . ' Got ' . json_encode($response[1]));
};

try {
    $csrf = downloadAdmin($app);
    $create = static function (string $title, string $path) use ($app, $data, $downloads, $csrf): string {
        $offer = ['version' => 0, 'title' => $title, 'description' => '', 'locale' => 'de-DE', 'newsletterOnly' => true, 'published' => true, 'consentText' => 'Hinweis.', 'newsletterText' => 'Ja.',
            'series' => ['enabled' => true, 'stopOnBooking' => false, 'mails' => downloadMails($app, [['day' => 0, 'subject' => "$title eins", 'body' => 'Hallo.']], $csrf)],
            'page' => ['enabled' => true, 'path' => $path]];
        $offers = $data(downloadUpload($app, $downloads, $offer, $csrf))['offers'];
        return array_column($offers, 'id', 'title')[$title];
    };
    $first = $create('Erster', '/erster'); $second = $create('Zweiter', '/zweiter');
    $funnel = static fn (string $id): array => array_column($data(authRequest($app, 'GET', "$url?days=30"))['funnels'], null, 'id')[$id];
    $save = static function (string $id, array $extra = [], ?Closure $change = null) use ($app, $url, $csrf, $funnel): array {
        $now = $funnel($id); $nodes = $now['nodes'];
        if ($change !== null) $nodes = $change($nodes);
        return authRequest($app, 'POST', "$url/$id", ['version' => $now['version'], 'nodes' => $nodes, 'edges' => $now['edges'], ...$extra], $csrf);
    };

    authCheck($funnel($first)['ladder'] === ['stage' => 'lead', 'price' => null] && $funnel($first)['after']['kind'] === '', 'A funnel starts as a lead funnel with nothing after.');
    $saved = $data($save($first, ['ladder' => ['stage' => 'core', 'price' => '490,50'], 'after' => ['kind' => 'funnel', 'funnel' => $second]]))['funnel'];
    authCheck($saved['ladder'] === ['stage' => 'core', 'price' => 490.5] && $saved['after']['funnel'] === $second && $saved['transitions']['out'][0]['via'] === ['after'], 'Stage, price and next funnel are stored.');
    $fails($save($second, ['after' => ['kind' => 'funnel', 'funnel' => $first]]), 'after.funnel', 'No circle.');
    $fails($save($second, ['after' => ['kind' => 'funnel', 'funnel' => $second]]), 'after.funnel', 'Not itself.');
    $fails($save($second, ['after' => ['kind' => 'broadcast', 'tag' => '']]), 'after.tag', 'A tag needs a name.');
    $fails($save($second, ['ladder' => ['stage' => 'gold']]), 'ladder.stage', 'Only four stages.');

    $goal = static fn (string $target): Closure => static function (array $nodes) use ($target): array {
        foreach ($nodes as &$node) if ($node['type'] === 'welcome') $node['settings'] = [...$node['settings'], 'heading' => 'Weiter', 'label' => 'Los', 'url' => $target];
        return $nodes;
    };
    $fails($save($first, [], $goal('funnel:' . str_repeat('0', 32))), 'welcome.url', 'The other funnel must exist.');
    $data($save($first, [], $goal("funnel:$second")));

    $address = 'kette@example.org';
    $signUp = static function (string $id, string $email) use ($app, $public, $data, &$sent): array {
        $answer = $data(authRequest($app, 'POST', "$public/$id/requests", ['email' => $email, 'newsletter' => true, 'requestId' => bin2hex(random_bytes(16)), 'website' => '']), 202);
        preg_match('~#([A-Za-z0-9_-]{43})~', end($sent)->text, $match);
        $data(authRequest($app, 'POST', "$public/links/{$match[1]}", []));
        return $answer;
    };
    $answer = $signUp($first, $address);
    authCheck($answer['welcome']['url'] === "/zweiter?utm_source=funnel-$first" || str_ends_with($answer['welcome']['url'], "/zweiter?utm_source=funnel-$first"), 'The button leads to the first page of the other funnel: ' . json_encode($answer));
    downloadRaw($app, 'POST', "$public/$second/views", json_encode(['source' => "funnel-$first"]));

    $later = static fn (): DateTimeImmutable => new DateTimeImmutable('+30 days', new DateTimeZone('UTC'));
    $series = static function () use ($container, $later): string {
        $task = $container->get(FollowUpSeries::class);
        (new ReflectionProperty($task, 'clock'))->setValue($task, $later(...));
        return $task->run();
    };
    $contacts = static function (string $email) use ($manager): array { $manager->clear(); return array_map(static fn (DownloadLead $lead) => $lead->view(), $manager->getRepository(DownloadLead::class)->findBy(['email' => $email], ['id' => 'ASC'])); };
    $before = count($sent); $series();
    $both = $contacts($address);
    authCheck(count($sent) === $before + 1 && count($both) === 2 && $both[1]['offerId'] === $second && $both[1]['confirmed'] && $both[1]['series']['nextAt'] !== null, 'The contact moves on without form and confirmation: ' . json_encode($both));
    $way = $funnel($second)['transitions']['in'][0];
    authCheck($way['id'] === $first && $way['views'] === 1 && $way['handovers'] === 1 && $funnel($first)['transitions']['out'][0]['handovers'] === 1, 'Both funnels show the way: ' . json_encode($way));
    $series();
    authCheck(count($contacts($address)) === 2, 'Nobody enters a funnel twice.');

    $data($save($second, ['after' => ['kind' => 'broadcast', 'tag' => 'Rundbrief']]));
    $other = 'rund@example.org'; $signUp($second, $other); $service->configured = false; $series();
    authCheck($contacts($other)[0]['reach'] === 'pending', 'Without the service the contact waits.');
    $service->configured = true; $container->get(NewsletterSync::class)->run();
    authCheck(in_array(['Rundbrief'], array_column($service->added, 2), true), 'The tag reaches the newsletter service: ' . json_encode($service->added));

    // Unsubscribed contacts stay where they are.
    $gone = 'weg@example.org'; $signUp($first, $gone);
    $manager->clear(); $lead = $manager->getRepository(DownloadLead::class)->findOneBy(['email' => $gone]); $lead->unsubscribe($later()); $lead->startSeries($later(), 'seed', 'hash'); $manager->flush();
    $series();
    authCheck(count($contacts($gone)) === 1, 'Unsubscribed contacts do not move on.');
    echo "Funnel chaining: ladder, next funnel, circle and duplicate protection, buttons to funnels, transitions and ongoing e-mails passed.\n";
} finally {
    array_map('unlink', glob($directory . '/{files,download-limits,limits,routing,secrets,templates/website}/*', GLOB_BRACE) ?: []);
    @unlink($directory . '/cms.json');
    foreach (['files', 'download-limits', 'limits', 'routing', 'secrets', 'templates/website', 'templates'] as $folder) @rmdir($directory . '/' . $folder);
    @rmdir($directory);
}
