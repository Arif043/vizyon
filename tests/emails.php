<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Download\Service\FollowUpSeries;
use Vizyon\Feature\Mail\Model\{DeliveryEvent, MailSuppression};
use Vizyon\Feature\Mail\Service\Suppressions;

/** Reusable e-mails: save, copy, delete only unused ones, preview, measured link in a series, sending view and blocked addresses. */
require __DIR__ . '/Feature/Download/setup.php';

$directory = sys_get_temp_dir() . '/vizyon-emails-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
$sent = []; $app = downloadApp($directory, $sent); $container = $app->getContainer();
$manager = $container->get(EntityManagerInterface::class);
$url = '/api/v1/admin/emails'; $downloads = '/api/v1/admin/downloads';
$data = static function (array $response, int $status = 200): array { authCheck($response[0] === $status, "Expected $status: " . json_encode($response[1])); return $response[1]['data']; };
$fails = static function (array $response, int $status, string $message, ?string $field = null): void {
    authCheck($response[0] === $status && ($field === null || isset($response[1]['error']['fields'][$field])), $message . ' Got ' . json_encode($response[1]));
};
try {
    $fails(authRequest($app, 'GET', $url), 401, 'E-mails need a session.');
    $csrf = downloadAdmin($app);
    authCheck($data(authRequest($app, 'GET', $url))['emails'] === [], 'There are no e-mails yet.');
    $fails(authRequest($app, 'POST', $url, ['subject' => '', 'body' => ''], $csrf), 422, 'Subject and text are required.', 'subject');
    $fails(authRequest($app, 'POST', $url, ['subject' => 'A', 'body' => 'Hier: {link}'], $csrf), 422, '{link} needs a target.', 'link');
    $fails(authRequest($app, 'POST', $url, ['subject' => 'A', 'body' => 'B', 'link' => 'javascript:alert(1)'], $csrf), 422, 'Scripts are no target.', 'link');
    $saved = $data(authRequest($app, 'POST', $url, ['subject' => 'Deine {title}', 'body' => 'Buche hier: {link}', 'link' => '/termin'], $csrf));
    $id = $saved['id']; $email = $saved['emails'][0];
    authCheck($email['name'] === 'Deine {title}' && $email['link'] === '/termin' && $email['usedIn'] === [], 'Without a name the subject names the e-mail.');
    $fails(authRequest($app, 'POST', "$url/$id", [...$email, 'version' => 99], $csrf), 409, 'Stale versions are refused.');
    $email = $data(authRequest($app, 'POST', "$url/$id", [...$email, 'name' => 'Termin'], $csrf))['emails'][0];
    $copy = $data(authRequest($app, 'POST', "$url/$id/duplicate", [], $csrf));
    authCheck(count($copy['emails']) === 2 && array_column($copy['emails'], 'name', 'id')[$copy['id']] === 'Termin (Kopie)', 'A copy gets its own id and name.');
    $preview = $data(authRequest($app, 'POST', "$url/preview", [...$email, 'title' => 'Checkliste'], $csrf));
    authCheck($preview['subject'] === 'Deine Checkliste' && str_contains($preview['text'], 'Buche hier: https://shop.example/termin'), 'The preview fills the placeholders.');

    $offer = ['version' => 0, 'title' => 'Checkliste', 'description' => '', 'locale' => 'de-DE', 'requiresEmail' => true, 'published' => true,
        'consentText' => 'Hinweis.', 'newsletterText' => 'Ja.', 'series' => ['enabled' => true, 'stopOnBooking' => false, 'mails' => [['day' => 0, 'email' => $id]]]];
    $offerId = $data(downloadUpload($app, $downloads, $offer, $csrf, ['a.pdf', downloadPdf()]))['offers'][0]['id'];
    $used = array_column($data(authRequest($app, 'GET', $url))['emails'], 'usedIn', 'id');
    authCheck($used[$id] === [['id' => $offerId, 'name' => 'Checkliste', 'draft' => false]] && $used[$copy['id']] === [], '"Used in" names the funnels.');
    $fails(authRequest($app, 'POST', "$url/$id/delete", ['version' => $email['version']], $csrf), 422, 'Used e-mails stay.');
    authCheck(count($data(authRequest($app, 'POST', "$url/{$copy['id']}/delete", ['version' => 1], $csrf))['emails']) === 1, 'Unused e-mails can be deleted.');

    authRequest($app, 'POST', "/api/v1/downloads/$offerId/requests", ['email' => 'anna@example.org', 'consent' => true, 'newsletter' => true, 'requestId' => str_repeat('a', 32), 'website' => '']);
    preg_match('~#([A-Za-z0-9_-]{43})~', end($sent)->text, $match); downloadRaw($app, 'POST', "/api/v1/downloads/links/{$match[1]}", '{}');
    $series = $container->get(FollowUpSeries::class);
    (new ReflectionProperty($series, 'clock'))->setValue($series, static fn () => new DateTimeImmutable('+1 minute', new DateTimeZone('UTC')));
    $series->run();
    $link = "/go/$offerId/" . substr($id, 0, 12);
    authCheck(end($sent)->subject === 'Deine Checkliste' && str_contains(end($sent)->text, "https://shop.example$link"), 'The series sends the e-mail with its measured link: ' . end($sent)->text);
    [$status, $headers] = downloadRaw($app, 'GET', $link);
    authCheck($status === 302 && $headers['Location'][0] === '/termin', 'The measured link leads to the stored target.');
    authCheck($data(authRequest($app, 'GET', '/api/v1/admin/funnels'))['funnels'][0]['mailClicks'] === [$id => 1], 'Clicks are counted per e-mail and funnel.');

    $container->get(Suppressions::class)->record(new DeliveryEvent('weg@example.org', DeliveryEvent::BOUNCED, 'unknown user'));
    $view = $data(authRequest($app, 'GET', "$url/sending"));
    authCheck($view['counts']['sent'] === 2 && count($view['mails']) === 2 && !isset($view['mails'][0]['textBody']), 'The outbox lists e-mails without their texts.');
    authCheck($data(authRequest($app, 'GET', "$url/sending?state=failed"))['mails'] === [], 'The outbox filters by state.');
    authCheck($view['suppressions'][0]['hint'] === 'we…@example.org' && !str_contains(json_encode($view['suppressions']), 'weg@'), 'Blocked addresses are shown shortened.');
    $fails(authRequest($app, 'POST', "$url/sending/unblock", ['email' => 'niemand@example.org'], $csrf), 404, 'Unknown addresses are not on the list.', 'email');
    authCheck($data(authRequest($app, 'POST', "$url/sending/unblock", ['email' => 'Weg@example.org'], $csrf))['suppressions'] === [] && $manager->getRepository(MailSuppression::class)->findAll() === [], 'An address can be unblocked by typing it.');
} finally {
    array_map('unlink', glob($directory . '/{files,download-limits,limits,routing,secrets}/*', GLOB_BRACE) ?: []);
    @unlink($directory . '/cms.json');
    foreach (['files', 'download-limits', 'limits', 'routing', 'secrets'] as $folder) @rmdir($directory . '/' . $folder);
    @rmdir($directory);
}
echo "E-mails: validation, versions, copy, usage, delete, preview, measured link, outbox and blocked addresses passed.\n";
