<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Appointment\Model\AppointmentBooking;
use Vizyon\Feature\Download\Service\{DownloadAccess, DownloadFiles, FollowUpSeries, FunnelCounter, FunnelGoals, PublicDownloads, ReachGateway, SeriesMails, SeriesPlan};
use Vizyon\Feature\Mail\Service\MailOutbox;
use Vizyon\Shared\View\PhpRenderer;

/** Funnels of download offers: next step, origins, split test, follow-up series with unsubscribe, booking goal and the report. */
require __DIR__ . '/Feature/Download/setup.php';

$directory = sys_get_temp_dir() . '/vizyon-download-funnel-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
mkdir("$directory/templates/website", 0700, true);
file_put_contents("$directory/templates/website/home.php", '<?php echo "home";');
file_put_contents("$directory/templates/website/download-page.php", '<?php echo "<h1>", $escape($downloadPage["page"]["heading"]), "</h1><p>", $escape($downloadPage["page"]["intro"]), "</p><i>", $escape((string) $downloadPage["variant"]), "</i>";');
$sent = []; $app = downloadApp($directory, $sent); $container = $app->getContainer(); $manager = $container->get(EntityManagerInterface::class);
$container->extend('website.pages')->setConcrete(['home' => ['path' => '/', 'template' => 'website/home']]);
$container->extend('download.pages')->setConcrete(true);
$container->extend(PhpRenderer::class)->setConcrete(new PhpRenderer(dirname(__DIR__) . '/templates', "$directory/templates"));
$pick = 'a';
$container->extend(PublicDownloads::class)->setConcrete(new PublicDownloads($manager, $container->get(DownloadFiles::class), function () use (&$pick) { return $pick; }));
$clock = new DateTimeImmutable('now', new DateTimeZone('UTC')); $time = function () use (&$clock) { return $clock; };
$counter = $container->get(FunnelCounter::class);
$series = new FollowUpSeries($manager, $container->get(SeriesPlan::class), $container->get(SeriesMails::class), $container->get(MailOutbox::class), $counter, $container->get(DownloadAccess::class), $time);
$goals = new FunnelGoals($manager, $counter);
$url = '/api/v1/admin/downloads';
$data = static function (array $response, int $status = 200): array { authCheck($response[0] === $status, "Expected $status: " . json_encode($response[1])); return $response[1]['data']; };
$fails = static function (array $response, int $status, string $message, ?string $field = null): void {
    authCheck($response[0] === $status && ($field === null || isset($response[1]['error']['fields'][$field])), $message . ' Got ' . json_encode($response[1]));
};
$get = static function (string $path) use ($app): string { return (string) $app->handle((new Slim\Psr7\Factory\ServerRequestFactory())->createServerRequest('GET', $path))->getBody(); };
$step = ['enabled' => true, 'heading' => 'Sollen wir uns deinen Ablauf ansehen?', 'text' => '30 Minuten, kostenlos.', 'label' => 'Erstgespräch buchen', 'url' => '/termin'];
$mails = [['day' => 0, 'subject' => 'Deine Checkliste: {title}', 'body' => "Hi,\n\nso nutzt du „{title}“ am besten.\nMehr: https://shop.example/blog?a=1&b=2. Oder „https://shop.example/a“."],
    ['day' => 2, 'subject' => 'Der häufigste Fehler', 'body' => 'Ein Konflikt, den du kennst.'], ['day' => 5, 'subject' => 'Sollen wir sprechen?', 'body' => 'Buche ein Erstgespräch.']];
$page = ['enabled' => true, 'path' => '/checkliste', 'eyebrow' => '', 'heading' => 'Automatisieren: ja oder nein?', 'intro' => 'Die Checkliste.', 'contents' => '', 'facts' => '',
    'title' => '', 'description' => '', 'headingB' => 'Welche Aufgabe frisst deine Woche?', 'introB' => ''];
$offer = ['version' => 0, 'title' => 'Checkliste', 'description' => 'Eine Seite.', 'locale' => 'de-DE', 'requiresEmail' => true, 'published' => true,
    'consentText' => 'Wir senden dir den Link.', 'newsletterText' => 'Ja, ich möchte weitere E-Mails zur Checkliste.', 'page' => $page,
    'nextStep' => $step, 'series' => ['enabled' => true, 'stopOnBooking' => true, 'mails' => $mails]];
$funnel = static fn (int $days = 30): array => $data(authRequest($app, 'GET', "$url/funnel?days=$days"));

try {
    $csrf = downloadAdmin($app);
    $fails(downloadUpload($app, $url, [...$offer, 'nextStep' => [...$step, 'url' => 'javascript:alert(1)']], $csrf, ['a.pdf', downloadPdf()]), 422, 'Next steps lead to a path or an https address only.', 'nextStep.url');
    $fails(downloadUpload($app, $url, [...$offer, 'nextStep' => [...$step, 'url' => '//evil.example']], $csrf, ['a.pdf', downloadPdf()]), 422, 'Protocol-relative targets are refused.', 'nextStep.url');
    $fails(downloadUpload($app, $url, [...$offer, 'nextStep' => [...$step, 'label' => '']], $csrf, ['a.pdf', downloadPdf()]), 422, 'A switched-on next step needs a button label.', 'nextStep.label');
    $fails(downloadUpload($app, $url, [...$offer, 'newsletterText' => ''], $csrf, ['a.pdf', downloadPdf()]), 422, 'A series needs the consent to further e-mails.', 'series.enabled');
    $fails(downloadUpload($app, $url, [...$offer, 'series' => ['enabled' => true, 'mails' => []]], $csrf, ['a.pdf', downloadPdf()]), 422, 'A switched-on series needs an e-mail.', 'series.mails');
    $fails(downloadUpload($app, $url, [...$offer, 'series' => ['enabled' => true, 'mails' => [$mails[1], $mails[0]]]], $csrf, ['a.pdf', downloadPdf()]), 422, 'Series days ascend.', 'series.mails.1.day');
    $fails(downloadUpload($app, $url, [...$offer, 'series' => ['enabled' => true, 'mails' => [[...$mails[0], 'body' => 'Hallo {name}']]]], $csrf, ['a.pdf', downloadPdf()]), 422, 'Unknown placeholders are refused.', 'series.mails.0.body');
    $saved = $data(downloadUpload($app, $url, $offer, $csrf, ['liste.pdf', downloadPdf()]))['offers'][0]; $id = $saved['id'];
    authCheck($saved['nextStep'] === $step && count($saved['series']['mails']) === 3 && $saved['page']['headingB'] === $page['headingB'] && $saved['page']['testSince'] === gmdate('Y-m-d'), 'Next step, series and the second heading are saved; the split test starts today.');
    $public = json_decode(downloadRaw($app, 'GET', '/api/v1/downloads?locale=de-DE')[2], true)['data']['offers'][0];
    authCheck($public['nextStep'] === null && !isset($public['series']), 'Gated offers show the next step only behind the e-mail link; the series never leaves the server.');

    authCheck(str_contains($get('/de/checkliste'), '<h1>Automatisieren: ja oder nein?</h1><p>Die Checkliste.</p><i>a</i>'), 'Variant A shows the first heading.');
    $pick = 'b';
    authCheck(str_contains($get('/de/checkliste'), '<h1>Welche Aufgabe frisst deine Woche?</h1><p>Die Checkliste.</p><i>b</i>'), 'Variant B swaps the heading and keeps texts it does not replace.');

    $views = "/api/v1/downloads/$id/views";
    foreach (['a', 'a', 'a', 'b', 'b', 'x'] as $variant) authCheck(downloadRaw($app, 'POST', $views, json_encode(['variant' => $variant]))[0] === 204, 'Form views are counted quietly.');
    authCheck(authRequest($app, 'POST', '/api/v1/downloads/' . str_repeat('0', 32) . '/views', [])[0] === 404, 'Unknown offers count nothing.');
    $request = static function (string $email, bool $newsletter, int $round, array $origin = []) use ($app, $id, &$sent): string {
        authRequest($app, 'POST', "/api/v1/downloads/$id/requests", ['email' => $email, 'consent' => true, 'newsletter' => $newsletter,
            'requestId' => str_repeat(dechex($round), 32), 'website' => '', 'origin' => $origin]);
        preg_match('~#([A-Za-z0-9_-]{43})~', end($sent)->text, $match); return "/api/v1/downloads/links/{$match[1]}";
    };
    $anna = $request('anna@example.org', true, 1, ['source' => 'LinkedIn', 'campaign' => 'checkliste-q1', 'entryPath' => '/de/blog/automatisieren', 'variant' => 'b']);
    $ben = $request('ben@example.org', false, 2, ['source' => '<script>', 'campaign' => str_repeat('x', 90), 'entryPath' => 'https://evil.example/', 'variant' => 'a']);
    $cleo = $request('cleo@example.org', true, 3, ['source' => 'linkedin', 'entryPath' => '/de/checkliste', 'variant' => 'a']);
    $request('anna@example.org', true, 4, ['source' => 'google', 'variant' => 'a']); $anna = "/api/v1/downloads/links/" . (preg_match('~#([A-Za-z0-9_-]{43})~', end($sent)->text, $m) ? $m[1] : '');
    $contacts = array_column($data(authRequest($app, 'GET', "$url/contacts"))['contacts'], null, 'email');
    authCheck($contacts['anna@example.org']['source'] === 'linkedin' && $contacts['anna@example.org']['campaign'] === 'checkliste-q1' && $contacts['anna@example.org']['entryPath'] === '/de/blog/automatisieren' && $contacts['anna@example.org']['variant'] === 'b', 'The first origin and variant of a contact stay.');
    authCheck($contacts['ben@example.org']['source'] === '' && $contacts['ben@example.org']['campaign'] === '' && $contacts['ben@example.org']['entryPath'] === '', 'Odd origins become empty instead of blocking the request.');

    $view = $data(authRequest($app, 'GET', $anna)); authCheck($view['nextStep'] === ['heading' => $step['heading'], 'text' => $step['text'], 'label' => $step['label'], 'url' => '/termin'], 'The link page learns the next step.');
    authCheck($series->run() === 'Follow-up: 0 e-mails queued, 0 series ended.', 'Unconfirmed contacts get no series e-mail.');
    downloadRaw($app, 'POST', $anna, '{}'); downloadRaw($app, 'POST', $ben, '{}'); $before = count($sent); $clock = $clock->modify('+1 minute');
    authCheck($data(authRequest($app, 'POST', "$anna/next", []))['counted'] === true && $data(authRequest($app, 'POST', "$anna/next", []))['counted'] === false, 'The next step counts once per contact.');

    authCheck($series->run() === 'Follow-up: 1 e-mails queued, 0 series ended.' && count($sent) === $before + 1, 'Only the confirmed contact with consent gets the first e-mail; Ben did not agree, Cleo did not confirm.');
    $first = end($sent);
    authCheck($first->purpose === 'download.followup' && $first->recipient === 'anna@example.org' && $first->subject === 'Deine Checkliste: Checkliste' && str_contains($first->text, 'so nutzt du „Checkliste“'), 'The e-mail fills {title}.');
    authCheck(preg_match('~https://shop\.example/downloads/unsubscribe#([A-Za-z0-9_-]{43})~', $first->text, $match) === 1 && str_contains($first->text, 'weiteren E-Mails zugestimmt'), 'Every series e-mail ends with the footer and the unsubscribe link.');
    authCheck(str_contains((string) $first->html, '<a href="https://shop.example/blog?a=1&amp;b=2">https://shop.example/blog?a=1&amp;b=2</a>.') && !str_contains((string) $first->html, '<script')
        && str_contains((string) $first->html, '„<a href="https://shop.example/a">https://shop.example/a</a>“'), 'Addresses become links without quotes around them, everything else stays text.');
    $unsubscribe = "/api/v1/downloads/unsubscribe/{$match[1]}";
    authCheck($series->run() === 'Follow-up: 0 e-mails queued, 0 series ended.', 'The second e-mail waits for its day.');
    $clock = $clock->modify('+2 days +1 minute'); $series->run(); authCheck(end($sent)->subject === 'Der häufigste Fehler' && str_contains(end($sent)->text, $match[0]), 'On day 2 the second e-mail goes out with the same unsubscribe link.');
    authCheck($data(authRequest($app, 'GET', $unsubscribe)) === ['title' => 'Checkliste', 'email' => 'a***@example.org', 'unsubscribed' => false], 'Opening the unsubscribe link changes nothing.');
    authCheck($data(authRequest($app, 'POST', $unsubscribe, []))['unsubscribed'] === true && $data(authRequest($app, 'GET', $unsubscribe))['unsubscribed'] === true, 'Confirming unsubscribes.');
    authRequest($app, 'POST', $unsubscribe, []);
    $clock = $clock->modify('+5 days'); $count = count($sent); $series->run(); authCheck(count($sent) === $count, 'After unsubscribing no further e-mail goes out.');
    authCheck(authRequest($app, 'GET', '/api/v1/downloads/unsubscribe/' . str_repeat('x', 43))[0] === 404, 'Unknown unsubscribe links are rejected.');
    $manager->clear(); $contact = array_column($data(authRequest($app, 'GET', "$url/contacts"))['contacts'], null, 'email')['anna@example.org'];
    authCheck($contact['series']['sent'] === 2 && $contact['unsubscribedAt'] !== null && $contact['newsletter'] === false && $contact['nextStepAt'] !== null, 'The contact shows its series state; the consent is withdrawn.');
    $reach = new class implements ReachGateway { public array $added = []; public function configured(): bool { return true; } public function tagsAvailable(): bool { return true; }
        public function subscribe(string $email, string $note, array $tags = []): void { $this->added[] = $email; } };
    (new Vizyon\Feature\Download\Service\ReachSync($manager, $reach))->run(); authCheck($reach->added === [], 'Unsubscribed contacts no longer go to Reach.');

    authCheck(array_column($data(authRequest($app, 'GET', "$url/contacts?status=newsletter"))['contacts'], 'email') === [], 'Unsubscribed contacts leave the newsletter filter and its export.');
    $again = $request('anna@example.org', true, 5); $manager->clear();
    authCheck(array_column($data(authRequest($app, 'GET', "$url/contacts"))['contacts'], null, 'email')['anna@example.org']['unsubscribedAt'] !== null, 'A new request alone does not sign anybody up again.');
    downloadRaw($app, 'POST', $again, '{}'); $manager->clear(); $contact = array_column($data(authRequest($app, 'GET', "$url/contacts"))['contacts'], null, 'email')['anna@example.org'];
    authCheck($contact['unsubscribedAt'] === null && $contact['newsletter'] === true, 'Consent given again counts once the new link is confirmed.');
    $count = count($sent); $clock = $clock->modify('+30 days'); $series->run(); authCheck(count($sent) === $count, 'A series does not start a second time.');
    downloadRaw($app, 'POST', $cleo, '{}'); $clock = new DateTimeImmutable('+1 minute', new DateTimeZone('UTC')); $series->run();
    authCheck(end($sent)->recipient === 'cleo@example.org' && end($sent)->subject === 'Deine Checkliste: Checkliste', 'Cleo confirms later and starts her own series.');
    $connection = $manager->getConnection(); $table = $manager->getClassMetadata(AppointmentBooking::class)->getTableName(); $row = [];
    foreach ($connection->createSchemaManager()->listTableColumns($table) as $column) {
        if ($column->getAutoincrement() || !$column->getNotnull()) continue;
        $type = Doctrine\DBAL\Types\Type::lookupName($column->getType());
        $row[$column->getName()] = match (true) { str_contains($type, 'date') => gmdate('Y-m-d H:i:s', time() + 60), in_array($type, ['integer', 'boolean', 'smallint'], true) => 1, $type === 'json' => '[]', default => 'x' };
    }
    $connection->insert($table, [...$row, 'email' => 'ben@example.org', 'requestId' => null, 'status' => 'cancelled_by_staff']);
    authCheck($goals->run() === 'Funnel: 0 contacts booked an appointment.', 'A cancelled booking is no goal.');
    $connection->insert($table, [...$row, 'email' => 'Cleo@Example.org', 'requestId' => null, 'cancelHash' => 'y']);
    authCheck($goals->run() === 'Funnel: 1 contacts booked an appointment.' && $goals->run() === 'Funnel: 0 contacts booked an appointment.', 'A booking with the same address is the goal, counted once.');
    $manager->clear(); $booked = array_column($data(authRequest($app, 'GET', "$url/contacts"))['contacts'], null, 'email')['cleo@example.org']['bookedAt'];
    authCheck(abs(strtotime($booked) - (time() + 60)) < 5, 'The contact is booked at the time of the booking, not of the check.');
    $clock = $clock->modify('+3 days'); $count = count($sent); $series->run(); authCheck(count($sent) === $count, 'A series that stops on bookings ends for contacts who booked.');
    $late = $request('dora@example.org', false, 6); downloadRaw($app, 'POST', $late, '{}'); $manager->getConnection()->executeStatement("UPDATE " . $manager->getClassMetadata(Vizyon\Feature\Download\Model\DownloadLead::class)->getTableName() . " SET confirmedAt = '2026-01-01 00:00:00' WHERE email = 'dora@example.org'");
    $late = $request('dora@example.org', true, 7); downloadRaw($app, 'POST', $late, '{}'); $clock = new DateTimeImmutable('+1 minute', new DateTimeZone('UTC')); $count = count($sent);
    $series->run(); $clock = $clock->modify('+1 minute'); $series->run(); $clock = $clock->modify('+1 minute'); $series->run();
    authCheck(count($sent) === $count + 1 && end($sent)->recipient === 'dora@example.org', 'A contact confirmed long ago gets the series one e-mail at a time, not all at once.');

    $report = $funnel(); $row = $report['offers'][0];
    authCheck($report['days'] === 30 && $report['benchmarks']['optin'] === 20 && $row['totals'] === ['views' => 6, 'requests' => 4, 'confirmations' => 4, 'nextSteps' => 1, 'bookings' => 1, 'mails' => 4, 'unsubscribes' => 1], 'The report counts every step once per contact: ' . json_encode($row['totals']));
    authCheck($row['rates'] == ['optin' => 66.7, 'confirmation' => 100, 'nextStep' => 25, 'booking' => 25] && $row['bottleneck'] === null && $row['hasNextStep'] && $row['hasSeries'] && $row['seriesMails'] === 3, 'Rates are shares of the step before; few people give no bottleneck.');
    authCheck($row['test']['since'] === gmdate('Y-m-d') && $row['test']['a']['views'] === 3 && $row['test']['a']['requests'] === 2 && $row['test']['b']['views'] === 2 && $row['test']['b']['requests'] === 1
        && $row['test']['leader'] === 'a' && $row['test']['enough'] === false && $row['test']['significant'] === false, 'The split test compares both variants and waits for enough views: ' . json_encode($row['test']));
    $sources = array_column($row['sources'], null, 'name'); $entries = array_column($row['entries'], null, 'name');
    authCheck($sources['linkedin'] === ['name' => 'linkedin', 'contacts' => 2, 'confirmed' => 2, 'booked' => 1] && $sources['']['contacts'] === 2 && $entries['/de/blog/automatisieren']['contacts'] === 1, 'Origins list contacts, confirmed and booked per source and entry page.');
    $fails(authRequest($app, 'GET', "$url/funnel?days=13"), 422, 'Only the offered periods are reported.');

    $math = Vizyon\Feature\Download\Model\FunnelMath::class;
    $weak = ['views' => 400, 'requests' => 40, 'confirmations' => 30, 'nextSteps' => 1, 'bookings' => 0, 'mails' => 0, 'unsubscribes' => 0];
    authCheck($math::bottleneck($weak, true) === 'optin' && $math::bottleneck([...$weak, 'requests' => 100, 'confirmations' => 40], true) === 'confirmation'
        && $math::bottleneck([...$weak, 'requests' => 100, 'confirmations' => 80], true) === 'nextStep' && $math::bottleneck([...$weak, 'requests' => 100, 'confirmations' => 80], false) === null, 'The weakest step is the first one under its benchmark.');
    $test = $math::test(['views' => 400, 'requests' => 60], ['views' => 400, 'requests' => 100]);
    authCheck($test['leader'] === 'b' && $test['enough'] && $test['significant'] && !$math::test(['views' => 400, 'requests' => 60], ['views' => 400, 'requests' => 64])['significant'], 'A clear gap with enough views is significant, a small one is not.');

    $changed = $data(authRequest($app, 'POST', "$url/$id", [...$offer, 'version' => $data(authRequest($app, 'GET', $url))['offers'][0]['version'], 'published' => false], $csrf))['offers'][0];
    $dan = null; authCheck(authRequest($app, 'POST', $views, [])[0] === 404, 'Unpublished offers count no views.');
    $older = $data(authRequest($app, 'POST', "$url/$id", ['version' => $changed['version'], 'title' => 'Checkliste', 'description' => '', 'locale' => 'de-DE', 'requiresEmail' => true, 'published' => true,
        'consentText' => 'Hinweis', 'newsletterText' => 'Newsletter'], $csrf))['offers'][0];
    authCheck($older['nextStep'] === $step && count($older['series']['mails']) === 3, 'Clients that do not send next step and series keep the stored ones.');
    authCheck($data(authRequest($app, 'POST', "$url/$id/delete", ['version' => $older['version']], $csrf))['offers'] === [] && $funnel()['offers'] === [], 'Deleting the offer removes it from the report.');
    $clock = $clock->modify('+10 days'); authCheck(str_starts_with($series->run(), 'Follow-up: 0 e-mails queued'), 'Contacts of a deleted offer get no further e-mail.');
} finally {
    array_map('unlink', glob($directory . '/{files,download-limits,limits,routing,secrets,templates/website}/*', GLOB_BRACE) ?: []);
    @unlink($directory . '/cms.json');
    foreach (['files', 'download-limits', 'limits', 'routing', 'secrets', 'templates/website', 'templates'] as $folder) @rmdir($directory . '/' . $folder);
    @rmdir($directory);
}
echo "Download funnel: next step, origins, split test, follow-up series, unsubscribe, booking goal, report and its arithmetic passed.\n";
