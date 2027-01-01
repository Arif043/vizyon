<?php

declare(strict_types=1);

use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\UploadedFile;
use Vizyon\Testing\{FakeMailTransport, FakeNewsletter, FakeNewsletterReports, TestApp};

require dirname(__DIR__, 3) . '/vendor/autoload.php';
require dirname(__DIR__) . '/Auth/MemorySession.php';
require dirname(__DIR__) . '/Auth/helpers.php';

/** Boots an isolated app with an in-memory database, temporary storage and a recording mail transport. */
function downloadApp(string $directory, array &$sent, bool $mail = true): App
{
    putenv('DATABASE_WRITE_URL=sqlite:///:memory:');
    // Built on TestApp with the repository as website project; Reach stays unconfigured unless a test replaces it.
    $test = TestApp::create($directory, dirname(__DIR__, 3), ['website_origin' => $mail ? 'https://shop.example' : ''],
        new FakeMailTransport($sent), new FakeNewsletter(false, false), new FakeNewsletterReports(false));
    return authIsolateRuntime($test->app);
}

/** Signs in a fresh administrator and returns the CSRF header. */
function downloadAdmin(App $app): array
{
    [, $initial] = authRequest($app, 'GET', '/api/v1/auth/session'); $csrf = ['X-CSRF-Token' => $initial['data']['csrfToken']];
    $admin = ['username' => 'downloads', 'password' => 'download-password', 'fullName' => 'Download Admin'];
    authRequest($app, 'POST', '/api/v1/auth/setup', $admin, $csrf);
    [, $login] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf);
    $csrf = ['X-CSRF-Token' => $login['data']['csrfToken']];
    authRequest($app, 'POST', '/api/v1/admin/general/presentation', ['language' => 'de-DE', 'languages' => ['de-DE', 'en-GB'], 'timezone' => 'Europe/Berlin', 'dateFormat' => '', 'timeFormat' => ''], $csrf);
    return $csrf;
}

/** Sends a multipart save with the JSON field "payload" and an optional file. */
function downloadUpload(App $app, string $path, array $payload, array $headers, ?array $file = null): array
{
    $request = (new ServerRequestFactory())->createServerRequest('POST', $path)->withParsedBody(['payload' => json_encode($payload)]);
    foreach ($headers as $name => $value) $request = $request->withHeader($name, $value);
    if ($file !== null) {
        [$name, $contents] = $file; $temporary = tempnam(sys_get_temp_dir(), 'vizyon-upload'); file_put_contents($temporary, $contents);
        $request = $request->withUploadedFiles(['file' => new UploadedFile($temporary, $name, null, strlen($contents), UPLOAD_ERR_OK, false)]);
    }
    $response = $app->handle($request);
    return [$response->getStatusCode(), json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR)];
}

/** Sends a request and returns status, headers and the raw body, for files and CSV. */
function downloadRaw(App $app, string $method, string $path, string $body = '', string $type = 'application/json'): array
{
    $request = (new ServerRequestFactory())->createServerRequest($method, $path)->withHeader('Content-Type', $type);
    $request->getBody()->write($body);
    $response = $app->handle($request);
    return [$response->getStatusCode(), $response->getHeaders(), (string) $response->getBody()];
}

/** A minimal but real PDF document. */
function downloadPdf(): string
{
    return "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
}

/** Creates reusable e-mails and returns the series entries that refer to them. */
function downloadMails(App $app, array $mails, array $headers): array
{
    return array_map(static function (array $mail) use ($app, $headers): array {
        [$status, $body] = authRequest($app, 'POST', '/api/v1/admin/emails', ['subject' => $mail['subject'], 'body' => $mail['body'], 'link' => $mail['link'] ?? ''], $headers);
        authCheck($status === 200, 'E-mail is created: ' . json_encode($body));
        return ['day' => $mail['day'], 'email' => $body['data']['id']];
    }, $mails);
}
