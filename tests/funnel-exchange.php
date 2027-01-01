<?php

declare(strict_types=1);

/** A newsletter exchange: the file is the thanks for a newsletter sign-up, which visitors must give and confirm. */
require __DIR__ . '/Feature/Funnel/setup.php';

$directory = sys_get_temp_dir() . '/vizyon-funnel-exchange-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
$sent = []; $app = funnelApp($directory, $sent);
$url = '/api/v1/admin/funnels/settings';
$draft = ['version' => 0, 'title' => 'Ratgeber Garten', 'description' => '', 'locale' => 'de-DE', 'requiresEmail' => true, 'newsletterExchange' => true,
    'published' => true, 'consentText' => 'Wir nutzen deine Adresse für den Newsletter.', 'newsletterText' => 'Ja, ich melde mich zum Newsletter an und erhalte den Ratgeber als Dankeschön.'];
$field = static fn (array $response, string $name): bool => $response[0] === 422 && isset($response[1]['error']['fields'][$name]);

try {
    $csrf = funnelAdmin($app);
    authCheck($field(funnelUpload($app, $url, [...$draft, 'newsletterText' => ''], $csrf, ['r.pdf', samplePdf()]), 'newsletterText'), 'An exchange needs the sign-up text.');
    authCheck($field(funnelUpload($app, $url, [...$draft, 'requiresEmail' => false], $csrf, ['r.pdf', samplePdf()]), 'requiresEmail'), 'An exchange needs the e-mail form.');
    authCheck($field(funnelUpload($app, $url, [...$draft, 'newsletterExchange' => 'ja'], $csrf, ['r.pdf', samplePdf()]), 'newsletterExchange'), 'The flag must be a boolean.');
    $saved = funnelUpload($app, $url, $draft, $csrf, ['ratgeber.pdf', samplePdf()])[1]['data']['funnels'][0];
    authCheck($saved['newsletterExchange'] === true, 'The exchange is stored.');
    $public = json_decode(funnelRaw($app, 'GET', '/api/v1/funnels?locale=de-DE')[2], true)['data']['funnels'][0];
    authCheck($public['newsletterExchange'] === true, 'The website learns that the form is a newsletter sign-up.');

    authCheck($public['signUpByButton'] === false, 'An exchange keeps its checkbox unless the operator chooses the button.');
    authCheck($field(funnelUpload($app, $url, [...$draft, 'newsletterExchange' => false, 'signUpByButton' => true], $csrf, ['r.pdf', samplePdf()]), 'signUpByButton'), 'Signing up by button needs a newsletter exchange.');
    authCheck($field(funnelUpload($app, $url, [...$draft, 'signUpByButton' => 'ja'], $csrf, ['r.pdf', samplePdf()]), 'signUpByButton'), 'The button flag must be a boolean.');
    $edit = authRequest($app, 'POST', "$url/{$saved['id']}", [...$draft, 'version' => $saved['version'], 'signUpByButton' => true], $csrf);
    authCheck($edit[0] === 200, 'The operator can switch the exchange to the button.');
    $public = json_decode(funnelRaw($app, 'GET', '/api/v1/funnels?locale=de-DE')[2], true)['data']['funnels'][0];
    authCheck($public['signUpByButton'] === true, 'The website learns that the button is the sign-up.');
    $edit = authRequest($app, 'POST', "$url/{$saved['id']}", [...$draft, 'version' => $edit[1]['data']['offer']['version'] ?? $saved['version'] + 1], $csrf);
    authCheck(json_decode(funnelRaw($app, 'GET', '/api/v1/funnels?locale=de-DE')[2], true)['data']['funnels'][0]['signUpByButton'] === true, 'A client that does not send the flag keeps the stored choice.');

    $requests = "/api/v1/funnels/{$saved['id']}/requests";
    $visitor = ['email' => 'anna@example.org', 'newsletter' => false, 'requestId' => str_repeat('a', 32), 'website' => ''];
    authCheck($field(authRequest($app, 'POST', $requests, $visitor), 'newsletter') && $sent === [], 'Without the sign-up there is no file.');
    authCheck(authRequest($app, 'POST', $requests, [...$visitor, 'newsletter' => true])[0] === 202 && count($sent) === 1, 'The sign-up alone is enough, no separate privacy checkbox.');
    authCheck(str_contains($sent[0]->text, 'meldest du dich auch für unseren Newsletter an') && str_contains((string) $sent[0]->html, 'Newsletter'), 'The e-mail says that confirming signs up for the newsletter.');
    preg_match('~#([A-Za-z0-9_-]{43})~', $sent[0]->text, $match);
    funnelRaw($app, 'POST', "/api/v1/funnels/links/{$match[1]}", '{}');
    $contact = authRequest($app, 'GET', "/api/v1/admin/funnels/contacts?status=newsletter")[1]['data']['contacts'][0];
    authCheck($contact['newsletter'] && $contact['newsletterText'] === $draft['newsletterText'] && $contact['consentText'] === $draft['consentText'], 'The confirmed contact keeps both texts as proof.');

    $plain = funnelUpload($app, $url, [...$draft, 'title' => 'Checkliste', 'newsletterExchange' => false], $csrf, ['c.pdf', samplePdf()])[1]['data']['funnels'];
    $plain = array_values(array_filter($plain, fn ($item) => $item['title'] === 'Checkliste'))[0];
    authRequest($app, 'POST', "/api/v1/funnels/{$plain['id']}/requests", [...$visitor, 'email' => 'ben@example.org', 'consent' => true, 'requestId' => str_repeat('b', 32)]);
    authCheck(!str_contains(end($sent)->text, 'Newsletter'), 'Without a sign-up the e-mail does not mention the newsletter.');
    echo "Download newsletter exchange: validation, sign-up by checkbox or button, required sign-up, e-mail wording and proof passed.\n";
} finally {
    exec('rm -rf ' . escapeshellarg($directory));
}
