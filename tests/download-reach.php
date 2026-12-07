<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Download\Service\{ReachFailed, ReachGateway, ReachSync};

/** Confirmed download contacts with newsletter consent reach Hostinger Reach once; others never do. */
require __DIR__ . '/Feature/Download/setup.php';

$directory = sys_get_temp_dir() . '/vizyon-download-reach-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
$sent = []; $app = downloadApp($directory, $sent);
$reach = new class implements ReachGateway {
    public array $added = []; public ?ReachFailed $failure = null; public array $refused = []; public bool $ready = true;
    public function configured(): bool { return $this->ready; }
    public function tagsAvailable(): bool { return $this->ready; }
    public function subscribe(string $email, string $note, array $tags = []): void
    {
        if ($this->failure !== null) throw $this->failure;
        if (in_array($email, $this->refused, true)) throw new ReachFailed('Reach lehnt die Adresse ab: invalid', true);
        $this->added[] = $tags === [] ? [$email, $note] : [$email, $note, $tags];
    }
};
$app->getContainer()->extend(ReachGateway::class)->setConcrete($reach);
$sync = new ReachSync($app->getContainer()->get(EntityManagerInterface::class), $reach);
$url = '/api/v1/admin/downloads';
$offer = ['version' => 0, 'title' => 'Ratgeber Garten', 'description' => '', 'locale' => 'de-DE', 'requiresEmail' => true, 'published' => true,
    'consentText' => 'Wir senden dir den Link.', 'newsletterText' => 'Ja, ich möchte den Newsletter.'];

try {
    $csrf = downloadAdmin($app);
    $id = downloadUpload($app, $url, $offer, $csrf, ['ratgeber.pdf', downloadPdf()])[1]['data']['offers'][0]['id'];
    $request = static function (string $email, bool $newsletter, int $round) use ($app, $id, &$sent): string {
        authRequest($app, 'POST', "/api/v1/downloads/$id/requests", ['email' => $email, 'consent' => true, 'newsletter' => $newsletter,
            'requestId' => str_repeat(dechex($round), 32), 'website' => '']);
        preg_match('~#([A-Za-z0-9_-]{43})~', end($sent)->text, $match); return "/api/v1/downloads/links/{$match[1]}";
    };
    $anna = $request('anna@example.org', true, 1); $ben = $request('ben@example.org', false, 2); $cleo = $request('cleo@example.org', true, 3);
    $reach->ready = false; authCheck($sync->run() === 'Reach: not configured.' && $reach->added === [], 'Without a token nothing is transferred.');
    $reach->ready = true;
    authCheck(str_contains($sync->run(), '0 contacts added') , 'Unconfirmed contacts are never transferred.');
    foreach ([$anna, $ben] as $link) downloadRaw($app, 'POST', $link, '{}');
    $reach->failure = new ReachFailed('Hostinger Reach antwortet mit 401: Unauthenticated');
    authCheck(str_contains($sync->run(), 'Paused: Hostinger Reach antwortet mit 401'), 'A service error pauses the run.');
    $reach->failure = null;
    authCheck(str_contains($sync->run(), '1 contacts added') && $reach->added === [['anna@example.org', 'Download: Ratgeber Garten']], 'Only confirmed newsletter contacts are added, after a pause too.');
    authCheck(str_contains($sync->run(), '0 contacts added') && count($reach->added) === 1, 'A contact is transferred once.');
    $reach->refused = ['cleo@example.org']; downloadRaw($app, 'POST', $cleo, '{}');
    authCheck(str_contains($sync->run(), '1 rejected') && str_contains($sync->run(), '0 rejected'), 'A refused address is not retried.');
    $states = array_column(authRequest($app, 'GET', "$url/contacts")[1]['data']['contacts'], 'reach', 'email');
    authCheck($states === ['cleo@example.org' => 'rejected', 'ben@example.org' => null, 'anna@example.org' => 'synced'], 'The dashboard sees each transfer state. Got ' . json_encode($states));
    $reach->refused = []; $request('cleo@example.org', true, 4);
    authCheck(str_contains($sync->run(), '1 contacts added'), 'A new newsletter request retries a refused address.');
    [$status, $body] = authRequest($app, 'POST', $url, ['reachTags' => ['Thema KI', str_repeat('x', 51)]] + $offer, $csrf);
    authCheck($status === 422 && isset($body['error']['fields']['reachTags']), 'Too long tag names are refused.');
    [$status, $body] = authRequest($app, 'POST', $url, ['reachTags' => ['a', 'b', 'c', 'd', 'e', 'f']] + $offer, $csrf);
    authCheck($status === 422 && isset($body['error']['fields']['reachTags']), 'More than five tags are refused.');
    $current = static fn (array $offers): array => array_values(array_filter($offers, static fn (array $item) => $item['id'] === $id))[0];
    $version = $current(authRequest($app, 'GET', $url)[1]['data']['offers'])['version'];
    $saved = authRequest($app, 'POST', "$url/$id", ['version' => $version, 'reachTags' => [' Thema KI ', 'thema ki', 'Ratgeber']] + $offer, $csrf)[1]['data'];
    $view = $current($saved['offers']);
    authCheck($view['reachTags'] === ['Thema KI', 'Ratgeber'] && $saved['reach'] === ['configured' => true, 'tags' => true], 'Tags are trimmed, kept once and shown with the Reach state.');
    $kept = authRequest($app, 'POST', "$url/$id", ['version' => $view['version']] + $offer, $csrf)[1]['data']['offers'];
    authCheck($current($kept)['reachTags'] === ['Thema KI', 'Ratgeber'], 'Clients without the field keep the tags.');
    $request('dora@example.org', true, 5); downloadRaw($app, 'POST', $request('dora@example.org', true, 6), '{}');
    authCheck(str_contains($sync->run(), '1 contacts added') && end($reach->added) === ['dora@example.org', 'Download: Ratgeber Garten', ['Thema KI', 'Ratgeber']], 'Newsletter contacts get the tags of their download.');
    echo "Download Reach transfer: consent, confirmation, pause, once only and refusals passed.\n";
} finally {
    exec('rm -rf ' . escapeshellarg($directory));
}
