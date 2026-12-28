<?php

declare(strict_types=1);

use Doctrine\ORM\{EntityManagerInterface, Tools\SchemaTool};
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\UploadedFile;
use Vizyon\Feature\Auth\Service\{LoginRateLimiter, SessionStore};
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\Download\Service\{DownloadFiles, DownloadRateLimiter};
use Vizyon\Feature\Localization\Service\RoutingSnapshotStore;
use Vizyon\Feature\Mail\Model\MailMessage;
use Vizyon\Feature\Mail\Service\{MailOutbox, MailTransport};

require dirname(__DIR__, 3) . '/vendor/autoload.php';
require dirname(__DIR__) . '/Auth/MemorySession.php';
require dirname(__DIR__) . '/Auth/helpers.php';

/** Boots an isolated app with an in-memory database, temporary storage and a recording mail transport. */
function downloadApp(string $directory, array &$sent, bool $mail = true): App
{
    putenv('DATABASE_WRITE_URL=sqlite:///:memory:');
    $app = authIsolateRuntime(require dirname(__DIR__, 3) . '/bootstrap.php'); $container = $app->getContainer();
    $settings = $container->get('settings'); $settings['website_origin'] = $mail ? 'https://shop.example' : '';
    $container->extend('settings')->setConcrete($settings);
    $container->extend(SessionStore::class)->setConcrete(new MemorySession());
    $container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($directory . '/limits'));
    $container->extend(RoutingSnapshotStore::class)->setConcrete(new RoutingSnapshotStore($directory . '/routing'));
    $container->extend(ContentCatalog::class)->setConcrete(new ContentCatalog($directory . '/cms.json'));
    $container->extend(DownloadFiles::class)->setConcrete(new DownloadFiles($directory . '/files'));
    $container->extend(DownloadRateLimiter::class)->setConcrete(new DownloadRateLimiter($directory . '/download-limits'));
    $container->extend(\Vizyon\Feature\Appointment\Service\CancelKey::class)->setConcrete(new \Vizyon\Feature\Appointment\Service\CancelKey($directory . '/secrets'));
    $transport = new class ($sent) implements MailTransport {
        public function __construct(private array &$sent) {}
        public function configured(): bool { return true; }
        public function send(MailMessage $message): void { $this->sent[] = $message; }
    };
    $manager = $container->get(EntityManagerInterface::class);
    $container->extend(MailTransport::class)->setConcrete($transport);
    $container->extend(MailOutbox::class)->setConcrete(new MailOutbox($manager, $transport));
    (new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
    file_put_contents($directory . '/cms.json', json_encode(['schemaVersion' => 1, 'revision' => 'r', 'general' => [],
        'content' => ['home' => ['label' => 'Home', 'order' => 0, 'path' => '/', 'sections' => []]]]));
    return $app;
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
