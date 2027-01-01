<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Download\Model\DownloadLead;

/** A newsletter sign-up without a file, and the offer shown right after sending the form (also for file funnels). */
require __DIR__ . '/Feature/Download/setup.php';

$directory = sys_get_temp_dir() . '/vizyon-newsletter-funnel-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
$sent = []; $app = downloadApp($directory, $sent); $manager = $app->getContainer()->get(EntityManagerInterface::class);
$downloads = '/api/v1/admin/downloads'; $url = '/api/v1/admin/funnels'; $public = '/api/v1/downloads';
$data = static function (array $response, int $status = 200): array { authCheck($response[0] === $status, "Expected $status: " . json_encode($response[1])); return $response[1]['data']; };
$fails = static function (array $response, string $message, string $field, int $status = 422): void {
    authCheck($response[0] === $status && isset($response[1]['error']['fields'][$field]), $message . ' Got ' . json_encode($response[1]));
};
$offer = ['version' => 0, 'title' => 'Wochenbrief', 'description' => 'Alle zwei Wochen.', 'locale' => 'de-DE', 'newsletterOnly' => true, 'published' => true,
    'consentText' => 'Wir senden dir den Newsletter.', 'newsletterText' => 'Ja, ich melde mich an.'];
$funnel = static fn (string $id): array => array_column($data(authRequest($app, 'GET', "$url?days=30"))['funnels'], null, 'id')[$id];
$stored = static fn (string $id): array => array_column($data(authRequest($app, 'GET', $downloads))['offers'], null, 'id')[$id];
$welcome = ['heading' => 'Noch zwei Minuten?', 'text' => '', 'label' => 'Ansehen', 'url' => '/angebot'];

try {
    $csrf = downloadAdmin($app);
    $fails(downloadUpload($app, $downloads, $offer, $csrf, ['liste.pdf', downloadPdf()]), 'A sign-up takes no file.', 'file');
    $fails(downloadUpload($app, $downloads, [...$offer, 'newsletterText' => ''], $csrf), 'A sign-up needs its consent text.', 'newsletterText');
    $fails(downloadUpload($app, $downloads, [...$offer, 'welcome' => [...$welcome, 'url' => '//evil.example']], $csrf), 'The offer after signing up is a path or an https address.', 'welcome.url');
    $id = $data(downloadUpload($app, $downloads, $offer, $csrf))['offers'][0]['id'];
    $view = $stored($id);
    authCheck($view['newsletterOnly'] && $view['requiresEmail'] && $view['newsletterExchange'] && $view['file'] === null && $view['welcome'] === ['heading' => '', 'text' => '', 'label' => '', 'url' => ''], 'A sign-up asks for address and newsletter and has no file.');
    $fails(downloadUpload($app, "$downloads/$id", [...$offer, 'version' => $view['version'], 'newsletterOnly' => false, 'requiresEmail' => true], $csrf), 'The kind never changes.', 'newsletterOnly');
    $listed = $data(authRequest($app, 'GET', "$public?locale=de-DE"))['offers'][0];
    authCheck($listed['newsletterOnly'] === true && $listed['file'] === null, 'The website API names the sign-up.');
    authCheck(downloadRaw($app, 'GET', "$public/$id/file")[0] === 404, 'There is no file to fetch.');

    $diagram = $funnel($id); $pairs = static fn (array $funnel): array => array_map(static fn (array $edge) => "{$edge['from']}>{$edge['to']}", $funnel['edges']);
    authCheck($diagram['newsletterOnly'] && array_column($diagram['nodes'], 'id') === ['other', 'optin', 'welcome', 'confirm', 'thanks'] && $pairs($diagram) === ['other>optin', 'optin>welcome', 'optin>confirm', 'confirm>thanks'], 'No lead magnet step: ' . json_encode($pairs($diagram)));
    $save = static function (array $nodes, array $edges) use ($app, $url, $id, $csrf, $stored): array {
        return authRequest($app, 'POST', "$url/$id", ['version' => $stored($id)['version'], 'nodes' => array_values($nodes), 'edges' => $edges], $csrf);
    };
    $nodes = array_column($diagram['nodes'], null, 'id');
    $magnet = ['id' => 'magnet', 'type' => 'magnet', 'title' => 'x', 'x' => 1, 'y' => 1, 'settings' => []];
    $fails($save([...$nodes, 'magnet' => $magnet], $diagram['edges']), 'A sign-up takes no lead magnet.', 'graph');
    $nodes['welcome']['settings'] = [...$welcome, 'label' => ''];
    $fails($save($nodes, $diagram['edges']), 'A half-filled offer needs its button.', 'welcome.label');
    $nodes['welcome']['settings'] = [...$welcome, 'url' => 'javascript:alert(1)'];
    $fails($save($nodes, $diagram['edges']), 'Scripts are no target.', 'welcome.url');
    $nodes['welcome']['settings'] = $welcome; $source = 's0a1b2c3d';
    $nodes[$source] = ['id' => $source, 'type' => 'source', 'title' => 'LinkedIn', 'x' => 40, 'y' => 230, 'settings' => ['kind' => 'link', 'target' => 'linkedin']];
    $saved = $data($save($nodes, [...$diagram['edges'], ['from' => $source, 'to' => 'optin']]))['funnel'];
    authCheck(array_column($saved['nodes'], null, 'id')['welcome']['settings'] === [...$welcome, 'page' => '', 'pagePath' => ''] && $stored($id)['welcome'] === $welcome, 'The offer after signing up is stored with the funnel.');
    unset($nodes['welcome']);
    $data($save($nodes, [['from' => 'other', 'to' => 'optin'], ['from' => $source, 'to' => 'optin']]));
    authCheck($stored($id)['welcome'] === $welcome, 'A client without the step keeps what is stored.');

    $form = ['email' => 'anna@example.org', 'newsletter' => true, 'requestId' => str_repeat('a', 32), 'website' => '', 'origin' => ['source' => 'linkedin']];
    $fails(authRequest($app, 'POST', "$public/$id/requests", [...$form, 'newsletter' => false]), 'The consent is the purpose of the form.', 'newsletter');
    $answer = $data(authRequest($app, 'POST', "$public/$id/requests", $form), 202);
    authCheck($answer === ['sent' => true, 'welcome' => $welcome], 'The offer is shown right after sending: ' . json_encode($answer));
    $mail = end($sent); preg_match('~#([A-Za-z0-9_-]{43})~', $mail->text, $match); $link = "$public/links/{$match[1]}";
    authCheck(str_contains($mail->subject, 'Anmeldung') && !preg_match('/Datei|Download|herunter/i', $mail->subject . str_replace('/downloads/confirm', '', $mail->text)), 'The e-mail speaks of no file: ' . $mail->text);
    $click = static fn (string $offerId, array $origin): int => downloadRaw($app, 'POST', "$public/$offerId/welcome", json_encode($origin))[0];
    authCheck($click($id, ['source' => 'linkedin']) === 204 && $click($id, []) === 204, 'Clicks are counted quietly.');
    $lead = $data(authRequest($app, 'GET', $link));
    authCheck($lead['newsletterOnly'] === true && $lead['file'] === null, 'The link page knows there is no file.');
    authCheck($data(authRequest($app, 'POST', $link, [])) === ['confirmed' => true] && $data(authRequest($app, 'POST', $link, [])) === ['confirmed' => true], 'The click confirms.');
    $contact = $manager->getRepository(DownloadLead::class)->findOneBy(['email' => 'anna@example.org'])->view();
    authCheck($contact['confirmed'] && $contact['newsletter'] && $contact['newsletterText'] === 'Ja, ich melde mich an.' && $contact['consentText'] === 'Wir senden dir den Newsletter.', 'Consent texts are recorded.');
    $counted = $funnel($id);
    authCheck($counted['stats'][$source]['welcome'] === 1 && $counted['stats']['other']['welcome'] === 1 && $counted['stats'][$source]['confirm'] === 1 && $counted['stats'][$source]['thanks'] === 1 && $stored($id)['downloads'] === 1, 'Every step counts per source: ' . json_encode($counted['stats']));

    $file = $data(downloadUpload($app, $downloads, ['version' => 0, 'title' => 'Checkliste', 'description' => '', 'locale' => 'de-DE', 'requiresEmail' => true, 'published' => true,
        'consentText' => 'Hinweis.', 'newsletterText' => '', 'welcome' => $welcome], $csrf, ['liste.pdf', downloadPdf()]))['offers'];
    $file = array_column($file, 'id', 'title')['Checkliste'];
    $answer = $data(authRequest($app, 'POST', "$public/$file/requests", ['email' => 'ben@example.org', 'consent' => true, 'requestId' => str_repeat('b', 32)]), 202);
    authCheck($answer['welcome'] === $welcome && $click($file, []) === 204 && $funnel($file)['stats']['other']['welcome'] === 1, 'File funnels show and count the offer too.');

    $data(authRequest($app, 'POST', "$downloads/$id/delete", ['version' => $stored($id)['version']], $csrf));
    authCheck(count($data(authRequest($app, 'GET', $downloads))['offers']) === 1, 'A sign-up can be deleted.');
} finally {
    array_map('unlink', glob($directory . '/{files,download-limits,limits,routing,secrets}/*', GLOB_BRACE) ?: []);
    @unlink($directory . '/cms.json');
    foreach (['files', 'download-limits', 'limits', 'routing', 'secrets'] as $folder) @rmdir($directory . '/' . $folder);
    @rmdir($directory);
}
echo "Newsletter funnel without a file and the offer right after signing up passed.\n";
