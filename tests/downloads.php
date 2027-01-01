<?php

declare(strict_types=1);

use Vizyon\Feature\Download\Service\DownloadRetention;
use Vizyon\Feature\Mail\Service\MailOutbox;
use Doctrine\ORM\EntityManagerInterface;

require __DIR__ . '/Feature/Download/setup.php';
// Live servers often run in a local zone; stored UTC times must still come back as UTC.
date_default_timezone_set('Europe/Berlin');

$directory = sys_get_temp_dir() . '/vizyon-downloads-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
$sent = []; $app = downloadApp($directory, $sent);
$url = '/api/v1/admin/downloads';
$data = static function (array $response, int $status = 200): array { authCheck($response[0] === $status, "Expected $status: " . json_encode($response[1])); return $response[1]['data']; };
$fails = static function (array $response, int $status, string $message, ?string $field = null): void {
    authCheck($response[0] === $status && ($field === null || isset($response[1]['error']['fields'][$field])), $message . ' Got ' . json_encode($response[1]));
};
$offer = ['version' => 0, 'title' => 'Checkliste Umzug', 'description' => "Alles für den Umzug\nauf einer Seite.", 'locale' => 'de-DE', 'requiresEmail' => true,
    'published' => true, 'consentText' => 'Wir nutzen deine Adresse, um dir den Link zu senden.', 'newsletterText' => 'Ja, ich möchte den Newsletter.'];

try {
    $fails(authRequest($app, 'GET', $url), 401, 'The download area requires a session.');
    $csrf = downloadAdmin($app);
    $overview = $data(authRequest($app, 'GET', $url));
    authCheck($overview['offers'] === [] && $overview['locales'] === ['de-DE', 'en-GB'] && $overview['mail'] === ['configured' => true, 'origin' => true], 'The area starts empty with languages and mail state.');
    authCheck(downloadUpload($app, $url, $offer, [], ['a.pdf', downloadPdf()])[0] === 403, 'Writes require CSRF.');
    $fails(downloadUpload($app, $url, $offer, $csrf), 422, 'A new offer needs a file.', 'file');
    $fails(downloadUpload($app, $url, $offer, $csrf, ['setup.exe', 'MZ']), 422, 'Unknown file types are rejected.', 'file');
    $fails(downloadUpload($app, $url, $offer, $csrf, ['fake.pdf', '<html><script>x</script></html>']), 422, 'Content must match the extension.', 'file');
    $fails(downloadUpload($app, $url, [...$offer, 'consentText' => ''], $csrf, ['a.pdf', downloadPdf()]), 422, 'E-mail offers need a privacy notice.', 'consentText');
    $fails(downloadUpload($app, $url, [...$offer, 'locale' => 'fr-FR'], $csrf, ['a.pdf', downloadPdf()]), 422, 'Only website languages are accepted.', 'locale');
    authCheck(count(glob($directory . '/files/*') ?: []) === 0, 'Rejected uploads leave no files behind.');
    $overview = $data(downloadUpload($app, $url, $offer, $csrf, ['../Checkliste "Umzug".pdf', downloadPdf()]));
    $gated = $overview['offers'][0];
    authCheck($gated['file']['name'] === 'Checkliste Umzug.pdf' && $gated['file']['type'] === 'application/pdf' && !isset($gated['storageName']), 'Names are cleaned, storage names stay private.');
    $overview = $data(downloadUpload($app, $url, [...$offer, 'title' => 'Preisliste', 'requiresEmail' => false, 'consentText' => '', 'newsletterText' => ''], $csrf, ['preise.txt', "Preise 2027\n"]));
    $free = array_values(array_filter($overview['offers'], fn ($item) => $item['title'] === 'Preisliste'))[0]; authCheck( count($overview['offers']) === 2, 'A free offer can be created.');

    [, , $body] = downloadRaw($app, 'GET', '/api/v1/downloads?locale=de-DE'); $public = json_decode($body, true)['data']['offers'];
    authCheck(count($public) === 2 && !isset($public[0]['downloads']) && !isset($public[0]['version']), 'Visitors see published offers without counters.');
    authCheck(json_decode(downloadRaw($app, 'GET', '/api/v1/downloads?locale=en-GB')[2], true)['data']['offers'] === [], 'Offers are separated by language.');
    [$status, $headers, $body] = downloadRaw($app, 'GET', "/api/v1/downloads/{$free['id']}/file");
    authCheck($status === 200 && $body === "Preise 2027\n" && str_starts_with($headers['Content-Disposition'][0], 'attachment;') && $headers['Cache-Control'][0] === 'no-store', 'Free files download directly.');
    authCheck(downloadRaw($app, 'GET', "/api/v1/downloads/{$gated['id']}/file")[0] === 404, 'Gated files are never served directly.');

    $requests = "/api/v1/downloads/{$gated['id']}/requests";
    $visitor = ['email' => 'Anna@Example.org ', 'consent' => true, 'newsletter' => true, 'requestId' => str_repeat('a', 32), 'website' => ''];
    authCheck(downloadRaw($app, 'POST', $requests, json_encode($visitor), 'application/x-www-form-urlencoded')[0] === 415, 'Plain cross-site forms cannot send e-mails.');
    $fails(authRequest($app, 'POST', $requests, [...$visitor, 'consent' => false]), 422, 'The privacy notice must be accepted.', 'consent');
    $fails(authRequest($app, 'POST', $requests, [...$visitor, 'email' => "a@example.org\r\nBcc: b@example.org"]), 422, 'Header injection is rejected.', 'email');
    authCheck(authRequest($app, 'POST', $requests, [...$visitor, 'website' => 'spam'])[0] === 202 && $sent === [], 'Bots get a quiet success without e-mail.');
    $fails(authRequest($app, 'POST', "/api/v1/downloads/{$free['id']}/requests", $visitor), 422, 'Free offers need no request.');
    authCheck($data(authRequest($app, 'POST', $requests, $visitor), 202)['sent'] === true && count($sent) === 1, 'A request sends one e-mail.');
    authCheck(authRequest($app, 'POST', $requests, $visitor)[0] === 202 && count($sent) === 1, 'A repeated requestId sends nothing new.');
    $mail = $sent[0]; authCheck($mail->recipient === 'anna@example.org' && $mail->purpose === 'download.confirm' && str_contains($mail->subject, 'Checkliste Umzug'), 'The e-mail goes to the normalized address.');
    authCheck(preg_match('~https://shop\.example/downloads/confirm#([A-Za-z0-9_-]{43})~', $mail->text, $match) === 1 && str_contains((string) $mail->html, $match[0]), 'The link carries the token in the fragment.');
    $link = "/api/v1/downloads/links/{$match[1]}";

    $app->getContainer()->get(EntityManagerInterface::class)->clear();
    $contacts = $data(authRequest($app, 'GET', "$url/contacts"));
    $requested = new DateTimeImmutable((string) $contacts['contacts'][0]['requestedAt']);
    authCheck(abs($requested->getTimestamp() - time()) < 120, 'Request times read back from the database keep their UTC instant: ' . $contacts['contacts'][0]['requestedAt']);
    authCheck($contacts['total'] === 1 && !$contacts['contacts'][0]['confirmed'] && !$contacts['contacts'][0]['newsletter'] && $contacts['contacts'][0]['newsletterRequested'], 'Before the link is used, nothing is confirmed.');
    $view = $data(authRequest($app, 'GET', $link)); authCheck($view['title'] === 'Checkliste Umzug' && $view['file']['name'] === 'Checkliste Umzug.pdf', 'Opening the link shows the offer.');
    authCheck(!$data(authRequest($app, 'GET', "$url/contacts"))['contacts'][0]['confirmed'], 'Merely opening the link (e.g. by a mail scanner) confirms nothing.');
    [$status, $headers, $body] = downloadRaw($app, 'POST', $link, '{}');
    authCheck($status === 200 && $body === downloadPdf() && $headers['Content-Type'][0] === 'application/pdf' && $headers['Referrer-Policy'][0] === 'no-referrer', 'The link delivers the file.');
    $contact = $data(authRequest($app, 'GET', "$url/contacts?status=newsletter"))['contacts'][0];
    authCheck($contact['confirmed'] && $contact['newsletter'] && $contact['consentText'] === $offer['consentText'] && $contact['downloads'] === 1, 'The download confirms the address and the newsletter consent.');
    authCheck(downloadRaw($app, 'POST', '/api/v1/downloads/links/' . str_repeat('x', 43), '{}')[0] === 404, 'Unknown tokens are rejected.');

    $second = [...$visitor, 'email' => '=cmd@example.org', 'newsletter' => false];
    foreach ([1, 2, 3] as $round) authRequest($app, 'POST', $requests, [...$second, 'requestId' => str_repeat((string) $round, 32)]);
    $fails(authRequest($app, 'POST', $requests, [...$second, 'requestId' => str_repeat('4', 32)]), 429, 'One recipient gets at most three e-mails per hour.');
    authCheck(count($sent) === 4 && $data(authRequest($app, 'GET', "$url/contacts"))['total'] === 2, 'Repeated requests reuse one contact per offer and address.');
    preg_match('~#([A-Za-z0-9_-]{43})~', $sent[1]->text, $old); preg_match('~#([A-Za-z0-9_-]{43})~', $sent[3]->text, $new);
    authCheck(authRequest($app, 'GET', "/api/v1/downloads/links/{$old[1]}")[0] === 404 && authRequest($app, 'GET', "/api/v1/downloads/links/{$new[1]}")[0] === 200, 'Only the newest link works.');

    [$status, $headers, $csv] = downloadRaw($app, 'GET', "$url/contacts/export");
    authCheck($status === 200 && str_starts_with($csv, "\u{FEFF}\"E-Mail\"") && str_contains($csv, '"\'=cmd@example.org"') && str_contains($headers['Content-Disposition'][0], '.csv'), 'The export is CSV and defuses formulas.');
    authCheck(substr_count(downloadRaw($app, 'GET', "$url/contacts/export?status=confirmed")[2], "\r\n") === 2, 'The export follows the filter.');
    $of = $data(authRequest($app, 'GET', "$url/contacts"))['contacts'][0]['offerId'];
    authCheck($data(authRequest($app, 'GET', "$url/contacts?offer=$of"))['total'] === 2 && $data(authRequest($app, 'GET', "$url/contacts?offer=" . str_repeat('f', 32)))['total'] === 0
        && substr_count(downloadRaw($app, 'GET', "$url/contacts/export?offer=" . str_repeat('f', 32))[2], "\r\n") === 1, 'Contacts and export can be limited to one offer.');
    $fails(authRequest($app, 'GET', "$url/contacts?offer=x"), 422, 'An offer filter must be an offer id.');

    $fails(downloadUpload($app, "$url/{$gated['id']}", [...$offer, 'version' => 0], $csrf), 409, 'A stale version never overwrites an offer.');
    $current = $data(authRequest($app, 'GET', $url))['offers']; $gated = array_values(array_filter($current, fn ($item) => $item['id'] === $gated['id']))[0];
    $files = glob($directory . '/files/*');
    $gated = array_values(array_filter($data(downloadUpload($app, "$url/{$gated['id']}", [...$offer, 'version' => $gated['version'], 'published' => false], $csrf, ['neu.pdf', downloadPdf() . "%neu\n"]))['offers'], fn ($item) => $item['id'] === $gated['id']))[0];
    authCheck($gated['file']['name'] === 'neu.pdf' && !$gated['published'] && count(glob($directory . '/files/*')) === count($files), 'A new file replaces the old one on disk.');
    authCheck(authRequest($app, 'GET', "/api/v1/downloads/links/{$new[1]}")[0] === 404, 'Unpublishing stops links.');

    $manager = $app->getContainer()->get(EntityManagerInterface::class);
    $retention = new DownloadRetention($manager, $app->getContainer()->get(MailOutbox::class), fn () => new DateTimeImmutable('+8 days'));
    authCheck(str_contains($retention->run(), '1 unconfirmed contacts deleted'), 'Unconfirmed addresses are deleted after the link expired.');
    $data(authRequest($app, 'POST', "$url/{$gated['id']}/delete", ['version' => $gated['version']], $csrf));
    $kept = $data(authRequest($app, 'GET', "$url/contacts"))['contacts'];
    authCheck(count($kept) === 1 && $kept[0]['offerId'] === null && $kept[0]['offerTitle'] === 'Checkliste Umzug' && count(glob($directory . '/files/*')) === 1, 'Deleting an offer removes its file and keeps confirmed contacts.');
    $data(authRequest($app, 'POST', "$url/contacts/{$kept[0]['id']}/delete", [], $csrf));
    authCheck($data(authRequest($app, 'GET', "$url/contacts"))['total'] === 0, 'Contacts can be deleted.');

    $editor = ['username' => 'download-editor', 'password' => 'download-password', 'fullName' => 'Editor', 'group' => 'editor'];
    authRequest($app, 'POST', '/api/v1/admin/users', $editor, $csrf);
    [, $session] = authRequest($app, 'POST', '/api/v1/auth/login', $editor, $csrf);
    $fails(authRequest($app, 'GET', "$url/contacts"), 403, 'Editors cannot read contacts.');
    echo "Downloads: auth/CSRF, file checks, free and gated delivery, double opt-in, rate limits, export, retention and deletion passed.\n";
} finally {
    exec('rm -rf ' . escapeshellarg($directory));
}
