<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Download\Model\{DownloadLead, DownloadOffer};
use Vizyon\Feature\Download\Service\{FollowUpSeries, NewsletterSync};
use Vizyon\Feature\Mail\Service\{NewsletterGateway, NewsletterReports, NewsletterReportSync};
use Vizyon\Testing\{FakeNewsletter, FakeNewsletterReports};

/** Who sends the follow-ups of a funnel, the tags of its contacts in the newsletter service and the fetched tag list. */
require __DIR__ . '/Feature/Download/setup.php';

$directory = sys_get_temp_dir() . '/vizyon-funnel-followup-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
$sent = []; $app = downloadApp($directory, $sent); $container = $app->getContainer();
$service = new FakeNewsletter(false, false); $reports = new FakeNewsletterReports(true);
$container->extend(NewsletterGateway::class)->setConcrete($service);
$container->extend(NewsletterReports::class)->setConcrete($reports);
$manager = $container->get(EntityManagerInterface::class);
$downloads = '/api/v1/admin/downloads'; $url = '/api/v1/admin/funnels'; $public = '/api/v1/downloads';
$data = static function (array $response, int $status = 200): array { authCheck($response[0] === $status, "Expected $status: " . json_encode($response[1])); return $response[1]['data']; };
$fails = static function (array $response, string $field, string $message): void {
    authCheck($response[0] === 422 && isset($response[1]['error']['fields'][$field]), $message . ' Got ' . json_encode($response[1]));
};
$mails = [['day' => 0, 'subject' => 'Eins', 'body' => 'Hallo.'], ['day' => 2, 'subject' => 'Zwei', 'body' => 'Weiter.']];
$offer = ['version' => 0, 'title' => 'Wochenbrief', 'description' => '', 'locale' => 'de-DE', 'newsletterOnly' => true, 'published' => true,
    'consentText' => 'Hinweis.', 'newsletterText' => 'Ja.', 'series' => ['enabled' => true, 'stopOnBooking' => false, 'mails' => $mails]];
$overview = static fn (): array => $data(authRequest($app, 'GET', "$url?days=30"));
$funnel = static fn (string $id): array => array_column($overview()['funnels'], null, 'id')[$id];
$contact = static function (string $email) use ($manager): array { $manager->clear(); return $manager->getRepository(DownloadLead::class)->findOneBy(['email' => $email])->view(); };
$later = static fn (): DateTimeImmutable => new DateTimeImmutable('+30 days', new DateTimeZone('UTC'));
$series = static function () use ($container, $later): string {
    $task = $container->get(FollowUpSeries::class);
    (new ReflectionProperty($task, 'clock'))->setValue($task, $later(...));
    return $task->run();
};

try {
    $csrf = downloadAdmin($app);
    $offer['series']['mails'] = downloadMails($app, $mails, $csrf);
    $id = $data(downloadUpload($app, $downloads, $offer, $csrf))['offers'][0]['id'];
    $save = static function (?array $followUp) use ($app, $url, $id, $csrf, $funnel): array {
        $now = $funnel($id);
        return authRequest($app, 'POST', "$url/$id", ['version' => $now['version'], 'nodes' => $now['nodes'], 'edges' => $now['edges']] + ($followUp === null ? [] : ['followUp' => $followUp]), $csrf);
    };
    $signUp = static function (string $email, string $request) use ($app, $public, $id, &$sent, $data): string {
        $data(authRequest($app, 'POST', "$public/$id/requests", ['email' => $email, 'newsletter' => true, 'requestId' => str_repeat($request, 32), 'website' => '']), 202);
        preg_match('~#([A-Za-z0-9_-]{43})~', end($sent)->text, $match);
        $data(authRequest($app, 'POST', "$public/links/{$match[1]}", []));
        return "$public/links/{$match[1]}";
    };

    $now = $funnel($id);
    authCheck($now['followUp'] === ['sender' => 'vizyon', 'tags' => [], 'consent' => true] && $overview()['newsletter']['service'] === ['name' => 'Hostinger Reach', 'configured' => false, 'tags' => false], 'Vizyon sends by default: ' . json_encode($now['followUp']));
    $fails($save(['sender' => 'newsletter', 'tags' => []]), 'followUp.sender', 'A service that is not set up cannot take over.');
    $fails($save(['sender' => 'somebody']), 'followUp.sender', 'Only the two senders exist.');
    $fails($save(['sender' => 'vizyon', 'tags' => ['a,b']]), 'followUp.tags', 'A tag has no comma.');
    $fails($save(['sender' => 'vizyon', 'tags' => ['1', '2', '3', '4', '5', '6']]), 'followUp.tags', 'At most five tags.');
    authCheck($funnel($id)['version'] === $now['version'], 'A refused diagram changes nothing.');

    $service->configured = $service->tagsAvailable = true;
    $early = 'anna@example.org'; $signUp($early, 'a');
    authCheck($contact($early)['series']['nextAt'] !== null, 'Under Vizyon the series is scheduled.');

    $saved = $data($save(['sender' => 'newsletter', 'tags' => [' Wochenbrief ', 'wochenbrief']]))['funnel'];
    authCheck($saved['followUp'] === ['sender' => 'newsletter', 'tags' => ['Wochenbrief'], 'consent' => true], 'The sender and the tags are stored: ' . json_encode($saved['followUp']));
    authCheck(count(array_filter($saved['nodes'], static fn (array $node) => $node['type'] === 'mail')) === 2 && in_array(['from' => 'm0', 'to' => 'm1'], $saved['edges'], true), 'The e-mails stay as drafts in their order.');
    authCheck($contact($early)['series']['nextAt'] === null, 'Scheduled e-mails are not sent any more.');
    $late = 'ben@example.org'; $link = $signUp($late, 'b'); $before = count($sent);
    authCheck($contact($late)['series'] === ['sent' => 0, 'nextAt' => null], 'No series starts while the service sends.');
    authCheck($series() === 'Follow-up: 0 e-mails queued, 0 series ended.' && count($sent) === $before, 'Vizyon sends nothing of its own.');
    $container->get(NewsletterSync::class)->run();
    authCheck($service->added[0][2] === ['Wochenbrief'] && $service->emails() === [$early, $late], 'Contacts reach the service with the tag of the funnel: ' . json_encode($service->added));

    $data($save(null));
    authCheck($funnel($id)['followUp']['sender'] === 'newsletter', 'A client without the setting keeps it.');
    $service->configured = false;
    $data($save(['sender' => 'newsletter', 'tags' => ['Wochenbrief']]));
    authCheck($funnel($id)['followUp']['sender'] === 'newsletter', 'A chosen service stays when it is switched off later; the diagram flags it.');

    $data($save(['sender' => 'vizyon']));
    authCheck($funnel($id)['followUp'] === ['sender' => 'vizyon', 'tags' => ['Wochenbrief'], 'consent' => true], 'Switching back keeps the tags.');
    $data(authRequest($app, 'POST', $link, []));
    authCheck($contact($early)['series']['nextAt'] === null && $contact($late)['series']['nextAt'] === null, 'Handed over contacts do not come back to Vizyon\'s series.');
    $third = 'cem@example.org'; $signUp($third, 'c'); $series();
    authCheck($contact($third)['series']['sent'] === 1 && $contact($late)['series']['sent'] === 0, 'New contacts get the series again.');

    $reports->tag('t1', 'Wochenbrief'); $reports->tag('t2', 'Kunden');
    $reportSync = $container->get(NewsletterReportSync::class); $reportSync->run();
    authCheck($overview()['newsletter']['tags'] === ['Kunden', 'Wochenbrief'], 'Existing tags come from the last fetch.');
    $refetch = static function () use ($manager, $reports): string {
        $manager->clear();
        return (new NewsletterReportSync($manager, $reports, static fn () => new DateTimeImmutable('+1 hour', new DateTimeZone('UTC'))))->run();
    };
    $reports->tagFailure = new \Vizyon\Feature\Mail\Service\NewsletterFailed('keine Berechtigung');
    $reports->automation('a1', 'Willkommen', 1);
    authCheck($refetch() === 'Reach reports: 1 automations, 0 e-mails fetched. Tags not fetched: keine Berechtigung', 'A failing tag list is named.');
    authCheck($overview()['newsletter']['tags'] === ['Kunden', 'Wochenbrief'] && count($overview()['newsletter']['automations']) === 1, 'The stored tags stay, the other numbers are fresh.');
} finally {
    array_map('unlink', glob($directory . '/{files,download-limits,limits,routing,secrets}/*', GLOB_BRACE) ?: []);
    @unlink($directory . '/cms.json');
    foreach (['files', 'download-limits', 'limits', 'routing', 'secrets'] as $folder) @rmdir($directory . '/' . $folder);
    @rmdir($directory);
}
echo "Sender of the follow-ups, tags per funnel and the fetched tag list passed.\n";
