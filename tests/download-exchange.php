<?php

declare(strict_types=1);

/** A newsletter exchange: the file is the thanks for a newsletter sign-up, which visitors must give and confirm. */
require __DIR__ . '/Feature/Download/setup.php';

$directory = sys_get_temp_dir() . '/vizyon-download-exchange-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
$sent = []; $app = downloadApp($directory, $sent);
$url = '/api/v1/admin/downloads';
$offer = ['version' => 0, 'title' => 'Ratgeber Garten', 'description' => '', 'locale' => 'de-DE', 'requiresEmail' => true, 'newsletterExchange' => true,
    'published' => true, 'consentText' => 'Wir nutzen deine Adresse für den Newsletter.', 'newsletterText' => 'Ja, ich melde mich zum Newsletter an und erhalte den Ratgeber als Dankeschön.'];
$field = static fn (array $response, string $name): bool => $response[0] === 422 && isset($response[1]['error']['fields'][$name]);

try {
    $csrf = downloadAdmin($app);
    authCheck($field(downloadUpload($app, $url, [...$offer, 'newsletterText' => ''], $csrf, ['r.pdf', downloadPdf()]), 'newsletterText'), 'An exchange needs the sign-up text.');
    authCheck($field(downloadUpload($app, $url, [...$offer, 'requiresEmail' => false], $csrf, ['r.pdf', downloadPdf()]), 'requiresEmail'), 'An exchange needs the e-mail form.');
    authCheck($field(downloadUpload($app, $url, [...$offer, 'newsletterExchange' => 'ja'], $csrf, ['r.pdf', downloadPdf()]), 'newsletterExchange'), 'The flag must be a boolean.');
    $saved = downloadUpload($app, $url, $offer, $csrf, ['ratgeber.pdf', downloadPdf()])[1]['data']['offers'][0];
    authCheck($saved['newsletterExchange'] === true, 'The exchange is stored.');
    $public = json_decode(downloadRaw($app, 'GET', '/api/v1/downloads?locale=de-DE')[2], true)['data']['offers'][0];
    authCheck($public['newsletterExchange'] === true, 'The website learns that the form is a newsletter sign-up.');

    authCheck($public['signUpByButton'] === false, 'An exchange keeps its checkbox unless the operator chooses the button.');
    authCheck($field(downloadUpload($app, $url, [...$offer, 'newsletterExchange' => false, 'signUpByButton' => true], $csrf, ['r.pdf', downloadPdf()]), 'signUpByButton'), 'Signing up by button needs a newsletter exchange.');
    authCheck($field(downloadUpload($app, $url, [...$offer, 'signUpByButton' => 'ja'], $csrf, ['r.pdf', downloadPdf()]), 'signUpByButton'), 'The button flag must be a boolean.');
    $edit = authRequest($app, 'POST', "$url/{$saved['id']}", [...$offer, 'version' => $saved['version'], 'signUpByButton' => true], $csrf);
    authCheck($edit[0] === 200, 'The operator can switch the exchange to the button.');
    $public = json_decode(downloadRaw($app, 'GET', '/api/v1/downloads?locale=de-DE')[2], true)['data']['offers'][0];
    authCheck($public['signUpByButton'] === true, 'The website learns that the button is the sign-up.');
    $edit = authRequest($app, 'POST', "$url/{$saved['id']}", [...$offer, 'version' => $edit[1]['data']['offer']['version'] ?? $saved['version'] + 1], $csrf);
    authCheck(json_decode(downloadRaw($app, 'GET', '/api/v1/downloads?locale=de-DE')[2], true)['data']['offers'][0]['signUpByButton'] === true, 'A client that does not send the flag keeps the stored choice.');

    $requests = "/api/v1/downloads/{$saved['id']}/requests";
    $visitor = ['email' => 'anna@example.org', 'newsletter' => false, 'requestId' => str_repeat('a', 32), 'website' => ''];
    authCheck($field(authRequest($app, 'POST', $requests, $visitor), 'newsletter') && $sent === [], 'Without the sign-up there is no file.');
    authCheck(authRequest($app, 'POST', $requests, [...$visitor, 'newsletter' => true])[0] === 202 && count($sent) === 1, 'The sign-up alone is enough, no separate privacy checkbox.');
    authCheck(str_contains($sent[0]->text, 'meldest du dich auch für unseren Newsletter an') && str_contains((string) $sent[0]->html, 'Newsletter'), 'The e-mail says that confirming signs up for the newsletter.');
    preg_match('~#([A-Za-z0-9_-]{43})~', $sent[0]->text, $match);
    downloadRaw($app, 'POST', "/api/v1/downloads/links/{$match[1]}", '{}');
    $contact = authRequest($app, 'GET', "$url/contacts?status=newsletter")[1]['data']['contacts'][0];
    authCheck($contact['newsletter'] && $contact['newsletterText'] === $offer['newsletterText'] && $contact['consentText'] === $offer['consentText'], 'The confirmed contact keeps both texts as proof.');

    $plain = downloadUpload($app, $url, [...$offer, 'title' => 'Checkliste', 'newsletterExchange' => false], $csrf, ['c.pdf', downloadPdf()])[1]['data']['offers'];
    $plain = array_values(array_filter($plain, fn ($item) => $item['title'] === 'Checkliste'))[0];
    authRequest($app, 'POST', "/api/v1/downloads/{$plain['id']}/requests", [...$visitor, 'email' => 'ben@example.org', 'consent' => true, 'requestId' => str_repeat('b', 32)]);
    authCheck(!str_contains(end($sent)->text, 'Newsletter'), 'Without a sign-up the e-mail does not mention the newsletter.');
    echo "Download newsletter exchange: validation, sign-up by checkbox or button, required sign-up, e-mail wording and proof passed.\n";
} finally {
    exec('rm -rf ' . escapeshellarg($directory));
}
