<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Appointment\Model\AppointmentBooking;
use Vizyon\Feature\Download\Service\DownloadFiles;
use Vizyon\Feature\Funnel\Service\{FollowUpSeries, FunnelAccess, FunnelCounter, FunnelGoals, PublicFunnels, SeriesMails, SeriesPlan};
use Vizyon\Feature\Mail\Service\MailOutbox;
use Vizyon\Shared\View\PhpRenderer;

/** Funnels of download offers: next step, origins, hooks, follow-up series with unsubscribe, booking goal and the report. */use Vizyon\Testing\FakeNewsletter;

require __DIR__ . '/Feature/Funnel/setup.php';

$directory = sys_get_temp_dir() . '/vizyon-funnel-funnel-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
mkdir("$directory/templates/website", 0700, true);
file_put_contents("$directory/templates/website/home.php", '<?php echo "home";');
mkdir("$directory/templates/website/funnel"); file_put_contents("$directory/templates/website/funnel/optin.php",
    '<?php echo "<h1>", $escape($page["values"]["heading"]), "</h1><p>", $escape($page["values"]["intro"]), "</p><i>", $escape($funnel["hook"]), "</i>";');
$sent = []; $app = funnelApp($directory, $sent); $container = $app->getContainer(); $manager = $container->get(EntityManagerInterface::class);
$container->extend('website.pages')->setConcrete(['home' => ['path' => '/', 'template' => 'website/home']]);
$container->extend(PhpRenderer::class)->setConcrete(new PhpRenderer(dirname(__DIR__) . '/templates', "$directory/templates"));
[$one, $two] = ['aaaaaaa1', 'bbbbbbb2']; $pick = $one;
$container->extend(Vizyon\Feature\Funnel\Service\PublicPages::class)->setConcrete(new Vizyon\Feature\Funnel\Service\PublicPages($manager,
    $container->get(Vizyon\Feature\Funnel\Service\FunnelPages::class), function () use (&$pick) { return $pick; }));
$clock = new DateTimeImmutable('now', new DateTimeZone('UTC')); $time = function () use (&$clock) { return $clock; };
$counter = $container->get(FunnelCounter::class);
$series = new FollowUpSeries($manager, $container->get(SeriesPlan::class), $container->get(SeriesMails::class), $container->get(MailOutbox::class), $counter, $container->get(FunnelAccess::class), $time);
$goals = new FunnelGoals($manager, $counter);
$url = '/api/v1/admin/funnels/settings';
$data = static function (array $response, int $status = 200): array { authCheck($response[0] === $status, "Expected $status: " . json_encode($response[1])); return $response[1]['data']; };
$fails = static function (array $response, int $status, string $message, ?string $field = null): void {
    authCheck($response[0] === $status && ($field === null || isset($response[1]['error']['fields'][$field])), $message . ' Got ' . json_encode($response[1]));
};
$get = static function (string $path) use ($app): string { return (string) $app->handle((new Slim\Psr7\Factory\ServerRequestFactory())->createServerRequest('GET', $path))->getBody(); };
$step = ['enabled' => true, 'heading' => 'Sollen wir uns deinen Ablauf ansehen?', 'text' => '30 Minuten, kostenlos.', 'label' => 'Erstgespräch buchen', 'url' => '/termin'];
$mails = [['day' => 0, 'subject' => 'Deine Checkliste: {title}', 'body' => "Hi,\n\nso nutzt du „{title}“ am besten.\nMehr: https://shop.example/blog?a=1&b=2. Oder „https://shop.example/a“."],
    ['day' => 2, 'subject' => 'Der häufigste Fehler', 'body' => 'Ein Konflikt, den du kennst.'], ['day' => 5, 'subject' => 'Sollen wir sprechen?', 'body' => 'Buche ein Erstgespräch.']];
$values = ['heading' => 'Automatisieren: ja oder nein?', 'intro' => 'Die Checkliste.'];
$hooks = [['id' => $one, 'name' => 'Standard'], ['id' => $two, 'name' => 'Woche']];
$draft = ['version' => 0, 'title' => 'Checkliste', 'description' => 'Eine Seite.', 'locale' => 'de-DE', 'requiresEmail' => true, 'published' => true,
    'consentText' => 'Wir senden dir den Link.', 'newsletterText' => 'Ja, ich möchte weitere E-Mails zur Checkliste.', 'hooks' => $hooks, 'hookRandom' => true,
    'nextStep' => $step, 'series' => ['enabled' => true, 'stopOnBooking' => true, 'mails' => $mails]];
$funnel = static fn (int $days = 30): array => $data(authRequest($app, 'GET', "/api/v1/admin/funnels?days=$days"));

try {
    $csrf = funnelAdmin($app);
    $mails = funnelMails($app, $mails, $csrf); $draft['series']['mails'] = $mails;
    $fails(funnelUpload($app, $url, [...$draft, 'nextStep' => [...$step, 'url' => 'javascript:alert(1)']], $csrf, ['a.pdf', samplePdf()]), 422, 'Next steps lead to a path or an https address only.', 'nextStep.url');
    $fails(funnelUpload($app, $url, [...$draft, 'nextStep' => [...$step, 'url' => '//evil.example']], $csrf, ['a.pdf', samplePdf()]), 422, 'Protocol-relative targets are refused.', 'nextStep.url');
    $fails(funnelUpload($app, $url, [...$draft, 'nextStep' => [...$step, 'label' => '']], $csrf, ['a.pdf', samplePdf()]), 422, 'A switched-on next step needs a button label.', 'nextStep.label');
    $fails(funnelUpload($app, $url, [...$draft, 'newsletterText' => ''], $csrf, ['a.pdf', samplePdf()]), 422, 'A series needs the consent to further e-mails.', 'series.enabled');
    $fails(funnelUpload($app, $url, [...$draft, 'series' => ['enabled' => true, 'mails' => []]], $csrf, ['a.pdf', samplePdf()]), 422, 'A switched-on series needs an e-mail.', 'series.mails');
    $fails(funnelUpload($app, $url, [...$draft, 'series' => ['enabled' => true, 'mails' => [$mails[1], $mails[0]]]], $csrf, ['a.pdf', samplePdf()]), 422, 'Series days ascend.', 'series.mails.1.day');
    $fails(funnelUpload($app, $url, [...$draft, 'series' => ['enabled' => true, 'mails' => [[...$mails[0], 'email' => str_repeat('0', 32)]]]], $csrf, ['a.pdf', samplePdf()]), 422, 'A series refers to existing e-mails.', 'series.mails.0.email');
    $fails(authRequest($app, 'POST', '/api/v1/admin/emails', ['subject' => 'Hallo {name}', 'body' => 'x'], $csrf), 422, 'Unknown placeholders are refused.', 'subject');
    $saved = $data(funnelUpload($app, $url, $draft, $csrf, ['liste.pdf', samplePdf()]))['funnels'][0]; $id = $saved['id'];
    authCheck($saved['nextStep'] === $step && count($saved['series']['mails']) === 3 && $saved['hooks'] == array_map(static fn (array $hook) => [...$hook, 'channelText' => '', 'temperature' => '', 'bridge' => false], $hooks) && $saved['hookRandom'] === true, 'Next step, series and hooks are saved.');
    $entry = funnelEntry($app, $id);
    authCheck(array_column($entry['pages'], 'path', 'role') === ['optin' => '/checkliste', 'thanks' => '/checkliste-danke'], 'A new funnel gets its pages with suggested addresses: ' . json_encode($entry['pages']));
    $data(funnelPageSave($app, $csrf, $id, 'optin', ['values' => $values, 'variants' => [$two => ['heading' => 'Welche Aufgabe frisst deine Woche?']]]));
    $public = json_decode(funnelRaw($app, 'GET', '/api/v1/funnels?locale=de-DE')[2], true)['data']['funnels'][0];
    authCheck($public['nextStep'] === null && !isset($public['series']), 'Gated offers show the next step only behind the e-mail link; the series never leaves the server.');

    authCheck(str_contains($get('/de/checkliste'), '<h1>Automatisieren: ja oder nein?</h1><p>Die Checkliste.</p><i>' . $one), 'A drawn standard hook shows the first heading.');
    $pick = $two;
    authCheck(str_contains($get('/de/checkliste'), '<h1>Welche Aufgabe frisst deine Woche?</h1><p>Die Checkliste.</p><i>' . $two), 'A drawn second hook swaps the heading and keeps texts it does not replace.');

    $views = "/api/v1/funnels/$id/views";
    foreach ([$one, $one, $one, $two, $two, 'x'] as $hook) authCheck(funnelRaw($app, 'POST', $views, json_encode(['hook' => $hook]))[0] === 204, 'Form views are counted quietly.');
    authCheck(authRequest($app, 'POST', '/api/v1/funnels/' . str_repeat('0', 32) . '/views', [])[0] === 404, 'Unknown offers count nothing.');
    $request = static function (string $email, bool $newsletter, int $round, array $origin = []) use ($app, $id, &$sent): string {
        authRequest($app, 'POST', "/api/v1/funnels/$id/requests", ['email' => $email, 'consent' => true, 'newsletter' => $newsletter,
            'requestId' => str_repeat(dechex($round), 32), 'website' => '', 'origin' => $origin]);
        preg_match('~#([A-Za-z0-9_-]{43})~', end($sent)->text, $match); return "/api/v1/funnels/links/{$match[1]}";
    };
    $anna = $request('anna@example.org', true, 1, ['source' => 'LinkedIn', 'campaign' => 'checkliste-q1', 'entryPath' => '/de/blog/automatisieren', 'hook' => $two]);
    $ben = $request('ben@example.org', false, 2, ['source' => '<script>', 'campaign' => str_repeat('x', 90), 'entryPath' => 'https://evil.example/', 'hook' => $one]);
    $cleo = $request('cleo@example.org', true, 3, ['source' => 'linkedin', 'entryPath' => '/de/checkliste', 'hook' => $one]);
    $request('anna@example.org', true, 4, ['source' => 'google', 'hook' => $one]); $anna = "/api/v1/funnels/links/" . (preg_match('~#([A-Za-z0-9_-]{43})~', end($sent)->text, $m) ? $m[1] : '');
    $contacts = array_column($data(authRequest($app, 'GET', "/api/v1/admin/funnels/contacts"))['contacts'], null, 'email');
    authCheck($contacts['anna@example.org']['source'] === 'linkedin' && $contacts['anna@example.org']['campaign'] === 'checkliste-q1' && $contacts['anna@example.org']['entryPath'] === '/de/blog/automatisieren' && $contacts['anna@example.org']['hook'] === $two, 'The first origin and hook of a contact stay.');
    authCheck($contacts['ben@example.org']['source'] === '' && $contacts['ben@example.org']['campaign'] === '' && $contacts['ben@example.org']['entryPath'] === '', 'Odd origins become empty instead of blocking the request.');

    $view = $data(authRequest($app, 'GET', $anna)); authCheck($view['nextStep'] === ['heading' => $step['heading'], 'text' => $step['text'], 'label' => $step['label'], 'url' => '/termin'], 'The link page learns the next step.');
    authCheck($series->run() === 'Follow-up: 0 e-mails queued, 0 series ended.', 'Unconfirmed contacts get no series e-mail.');
    funnelRaw($app, 'POST', $anna, '{}'); funnelRaw($app, 'POST', $ben, '{}'); $before = count($sent); $clock = $clock->modify('+1 minute');
    authCheck($data(authRequest($app, 'POST', "$anna/next", []))['counted'] === true && $data(authRequest($app, 'POST', "$anna/next", []))['counted'] === false, 'The next step counts once per contact.');

    authCheck($series->run() === 'Follow-up: 1 e-mails queued, 0 series ended.' && count($sent) === $before + 1, 'Only the confirmed contact with consent gets the first e-mail; Ben did not agree, Cleo did not confirm.');
    $first = end($sent);
    authCheck($first->purpose === 'funnel.followup' && $first->recipient === 'anna@example.org' && $first->subject === 'Deine Checkliste: Checkliste' && str_contains($first->text, 'so nutzt du „Checkliste“'), 'The e-mail fills {title}.');
    authCheck(preg_match('~https://shop\.example/funnels/unsubscribe#([A-Za-z0-9_-]{43})~', $first->text, $match) === 1 && str_contains($first->text, 'weiteren E-Mails zugestimmt'), 'Every series e-mail ends with the footer and the unsubscribe link.');
    authCheck(str_contains((string) $first->html, '<a href="https://shop.example/blog?a=1&amp;b=2">https://shop.example/blog?a=1&amp;b=2</a>.') && !str_contains((string) $first->html, '<script')
        && str_contains((string) $first->html, '„<a href="https://shop.example/a">https://shop.example/a</a>“'), 'Addresses become links without quotes around them, everything else stays text.');
    $unsubscribe = "/api/v1/funnels/unsubscribe/{$match[1]}";
    authCheck($series->run() === 'Follow-up: 0 e-mails queued, 0 series ended.', 'The second e-mail waits for its day.');
    $clock = $clock->modify('+2 days +1 minute'); $series->run(); authCheck(end($sent)->subject === 'Der häufigste Fehler' && str_contains(end($sent)->text, $match[0]), 'On day 2 the second e-mail goes out with the same unsubscribe link.');
    authCheck($data(authRequest($app, 'GET', $unsubscribe)) === ['title' => 'Checkliste', 'email' => 'a***@example.org', 'unsubscribed' => false], 'Opening the unsubscribe link changes nothing.');
    authCheck($data(authRequest($app, 'POST', $unsubscribe, []))['unsubscribed'] === true && $data(authRequest($app, 'GET', $unsubscribe))['unsubscribed'] === true, 'Confirming unsubscribes.');
    authRequest($app, 'POST', $unsubscribe, []);
    $clock = $clock->modify('+5 days'); $count = count($sent); $series->run(); authCheck(count($sent) === $count, 'After unsubscribing no further e-mail goes out.');
    authCheck(authRequest($app, 'GET', '/api/v1/funnels/unsubscribe/' . str_repeat('x', 43))[0] === 404, 'Unknown unsubscribe links are rejected.');
    $manager->clear(); $contact = array_column($data(authRequest($app, 'GET', "/api/v1/admin/funnels/contacts"))['contacts'], null, 'email')['anna@example.org'];
    authCheck($contact['series']['sent'] === 2 && $contact['unsubscribedAt'] !== null && $contact['newsletter'] === false && $contact['nextStepAt'] !== null, 'The contact shows its series state; the consent is withdrawn.');
    $reach = new FakeNewsletter();
    (new Vizyon\Feature\Funnel\Service\NewsletterSync($manager, $reach))->run(); authCheck($reach->added === [], 'Unsubscribed contacts no longer go to Reach.');

    authCheck(array_column($data(authRequest($app, 'GET', "/api/v1/admin/funnels/contacts?status=newsletter"))['contacts'], 'email') === [], 'Unsubscribed contacts leave the newsletter filter and its export.');
    $again = $request('anna@example.org', true, 5); $manager->clear();
    authCheck(array_column($data(authRequest($app, 'GET', "/api/v1/admin/funnels/contacts"))['contacts'], null, 'email')['anna@example.org']['unsubscribedAt'] !== null, 'A new request alone does not sign anybody up again.');
    funnelRaw($app, 'POST', $again, '{}'); $manager->clear(); $contact = array_column($data(authRequest($app, 'GET', "/api/v1/admin/funnels/contacts"))['contacts'], null, 'email')['anna@example.org'];
    authCheck($contact['unsubscribedAt'] === null && $contact['newsletter'] === true, 'Consent given again counts once the new link is confirmed.');
    $count = count($sent); $clock = $clock->modify('+30 days'); $series->run(); authCheck(count($sent) === $count, 'A series does not start a second time.');
    funnelRaw($app, 'POST', $cleo, '{}'); $clock = new DateTimeImmutable('+1 minute', new DateTimeZone('UTC')); $series->run();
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
    $manager->clear(); $booked = array_column($data(authRequest($app, 'GET', "/api/v1/admin/funnels/contacts"))['contacts'], null, 'email')['cleo@example.org']['bookedAt'];
    authCheck(abs(strtotime($booked) - (time() + 60)) < 5, 'The contact is booked at the time of the booking, not of the check.');
    $clock = $clock->modify('+3 days'); $count = count($sent); $series->run(); authCheck(count($sent) === $count, 'A series that stops on bookings ends for contacts who booked.');
    $late = $request('dora@example.org', false, 6); funnelRaw($app, 'POST', $late, '{}'); $manager->getConnection()->executeStatement("UPDATE " . $manager->getClassMetadata(Vizyon\Feature\Funnel\Model\Contact::class)->getTableName() . " SET confirmedAt = '2026-01-01 00:00:00' WHERE email = 'dora@example.org'");
    $late = $request('dora@example.org', true, 7); funnelRaw($app, 'POST', $late, '{}'); $clock = new DateTimeImmutable('+1 minute', new DateTimeZone('UTC')); $count = count($sent);
    $series->run(); $clock = $clock->modify('+1 minute'); $series->run(); $clock = $clock->modify('+1 minute'); $series->run();
    authCheck(count($sent) === $count + 1 && end($sent)->recipient === 'dora@example.org', 'A contact confirmed long ago gets the series one e-mail at a time, not all at once.');

    $report = $funnel(); $row = $report['funnels'][0];
    authCheck($report['days'] === 30 && $row['id'] === $id && $row['stats'] === ['other' => ['other' => 6, 'optin' => 6, 'welcome' => 0, 'confirm' => 4, 'thanks' => 4, 'goal' => 1, 'm0' => 3, 'm1' => 1]] && $row['booked'] === ['other' => 1], 'Without own sources every step counts under "other", once per contact: ' . json_encode([$row['stats'], $row['booked']]));
    $counts = static fn (int ...$n): array => array_combine(['views', 'requests', 'confirmations', 'nextSteps', 'bridgeViews', 'bridgeClicks'], [...$n, 0, 0]);
    authCheck($row['hookStats'] === ['other' => [$one => $counts(4, 3, 3, 0), $two => $counts(2, 1, 1, 1)]],
        'Every step counts for the hook of the contact; views with unknown hooks count for the standard one: ' . json_encode($row['hookStats']));
    $fails(authRequest($app, 'GET', '/api/v1/admin/funnels?days=13'), 422, 'Only the offered periods are reported.');

    $math = Vizyon\Feature\Funnel\Model\FunnelMath::class;
    $weak = ['views' => 400, 'requests' => 40, 'confirmations' => 30, 'nextSteps' => 1, 'bookings' => 0, 'mails' => 0, 'unsubscribes' => 0];
    authCheck($math::bottleneck($weak, true) === 'optin' && $math::bottleneck([...$weak, 'requests' => 100, 'confirmations' => 40], true) === 'confirmation'
        && $math::bottleneck([...$weak, 'requests' => 100, 'confirmations' => 80], true) === 'nextStep' && $math::bottleneck([...$weak, 'requests' => 100, 'confirmations' => 80], false) === null, 'The weakest step is the first one under its benchmark.');

    $changed = $data(authRequest($app, 'POST', "$url/$id", [...$draft, 'version' => $data(authRequest($app, 'GET', $url))['funnels'][0]['version'], 'published' => false], $csrf))['funnels'][0];
    $dan = null; authCheck(authRequest($app, 'POST', $views, [])[0] === 404, 'Unpublished offers count no views.');
    $older = $data(authRequest($app, 'POST', "$url/$id", ['version' => $changed['version'], 'title' => 'Checkliste', 'description' => '', 'locale' => 'de-DE', 'requiresEmail' => true, 'published' => true,
        'consentText' => 'Hinweis', 'newsletterText' => 'Newsletter'], $csrf))['funnels'][0];
    authCheck($older['nextStep'] === $step && count($older['series']['mails']) === 3, 'Clients that do not send next step and series keep the stored ones.');
    authCheck($data(authRequest($app, 'POST', "$url/$id/delete", ['version' => $older['version']], $csrf))['funnels'] === [] && $funnel()['funnels'] === [], 'Deleting the offer removes its funnel.');
    $clock = $clock->modify('+10 days'); authCheck(str_starts_with($series->run(), 'Follow-up: 0 e-mails queued'), 'Contacts of a deleted offer get no further e-mail.');
} finally {
    array_map('unlink', glob($directory . '/{files,visitor-limits,limits,routing,secrets,templates/website}/*', GLOB_BRACE) ?: []);
    @unlink($directory . '/cms.json');
    foreach (['files', 'visitor-limits', 'limits', 'routing', 'secrets', 'templates/website', 'templates'] as $folder) @rmdir($directory . '/' . $folder);
    @rmdir($directory);
}
echo "Download funnel: next step, origins, hooks, follow-up series, unsubscribe, booking goal, numbers per step and their arithmetic passed.\n";
