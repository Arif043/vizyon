<?php

declare(strict_types=1);

use Vizyon\Feature\Auth\Service\{LoginRateLimiter, SessionStore};
use Vizyon\Feature\General\Model\WebsiteSettings;
use Vizyon\Feature\Media\Service\{MediaService, MediaStorage, MediaWorker};
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\UploadedFile;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$directory = sys_get_temp_dir() . '/vizyon-media-test-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
putenv('DATABASE_WRITE_URL=sqlite:///:memory:');
putenv('MEDIA_DIRECTORY=' . $directory . '/storage');
$app = authIsolateRuntime(require dirname(__DIR__) . '/bootstrap.php');
$container = $app->getContainer();
$container->extend(SessionStore::class)->setConcrete(new MemorySession());
$container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($directory . '/limits'));
$manager = $container->get(EntityManagerInterface::class);
(new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());

/** Sends real PSR-7 multipart uploads through authorization and CSRF middleware. */
function mediaRequest($app, string $path, array $data, array $files, array $headers): array
{
    $request = (new ServerRequestFactory())->createServerRequest('POST', $path)->withParsedBody($data)->withUploadedFiles($files);
    foreach ($headers as $name => $value) $request = $request->withHeader($name, $value);
    $response = $app->handle($request);
    return [$response->getStatusCode(), json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR)];
}

/** Generates an actual transparent PNG, rather than mocking image conversion. */
function fixtureImage(string $path): UploadedFile
{
    $image = imagecreatetruecolor(512, 512);
    imagealphablending($image, false);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, imagecolorallocatealpha($image, 255, 0, 0, 80));
    imagepng($image, $path);
    return new UploadedFile($path, '../../icon.php', 'application/x-php', filesize($path));
}

try {
    [, $session] = authRequest($app, 'GET', '/api/v1/auth/session');
    $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    [$status] = authRequest($app, 'POST', '/api/v1/admin/general', ['defaultTitle' => 'Test'], $csrf);
    authCheck($status === 401, 'Anonymous clients must not mutate settings.');
    $admin = ['username' => 'admin', 'password' => 'media-password-123', 'fullName' => 'Media Admin'];
    authRequest($app, 'POST', '/api/v1/auth/setup', $admin, $csrf);
    [, $login] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf);
    $csrf = ['X-CSRF-Token' => $login['data']['csrfToken']];
    [$status, $body] = authRequest($app, 'GET', '/api/v1/general');
    authCheck($status === 200 && $body['data']['defaultTitle'] === '' && $body['data']['favicon'] === null
        && $body['data']['headTags'] === [] && !array_filter($body['data']['seo']), 'Unconfigured settings must be honest empty defaults.');
    foreach (['', [], str_repeat('a', 201), "Bad\0Title"] as $title) {
        [$status] = authRequest($app, 'POST', '/api/v1/admin/general', ['defaultTitle' => $title], $csrf);
        authCheck($status === 422, 'Invalid titles must fail before persistence.');
    }
    [$status] = authRequest($app, 'POST', '/api/v1/admin/general', ['defaultTitle' => 'Test']);
    authCheck($status === 403, 'Settings require CSRF.');
    [$status, $body] = mediaRequest($app, '/api/v1/admin/general', ['defaultTitle' => '  Website Titel  '],
        ['favicon' => fixtureImage($directory . '/icon.png')], $csrf);
    authCheck($status === 200 && $body['data']['defaultTitle'] === 'Website Titel', 'Title and favicon save failed.');
    $media = $body['data']['favicon'];
    $storage = $container->get(MediaStorage::class);
    authCheck(!is_file($storage->path($media['id'], 'source')), 'Image originals must be deleted before settings are published.');
    authCheck(!is_file($storage->path($media['id'], 'webp')) && $media['faviconSet'], 'Favicons must use a complete PNG/ICO set, not WebP.');
    $icon = getimagesize($storage->path($media['id'], 'png'));
    authCheck($icon[0] === 32 && $icon[1] === 32, 'Favicon must be a square compatibility PNG.');
    require __DIR__ . '/Feature/Media/favicon-scenarios.php';
    $settings = $manager->find(WebsiteSettings::class, 1);
    authCheck($settings->titleFor(null) === 'Website Titel' && $settings->titleFor('Eigene Seite') === 'Eigene Seite', 'Page titles must override defaults.');
    $response = $app->handle((new ServerRequestFactory())->createServerRequest('GET', $media['faviconUrl']));
    authCheck($response->getStatusCode() === 200 && $response->getHeaderLine('Content-Type') === 'image/png', 'Icon delivery failed.');
    $response = $app->handle((new ServerRequestFactory())->createServerRequest('GET', $media['url'])->withHeader('Range', 'bytes=0-9'));
    authCheck($response->getStatusCode() === 206 && strlen((string) $response->getBody()) === 10, 'Partial delivery must obey range length.');
    file_put_contents($directory . '/unsafe.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
    [$status] = mediaRequest($app, '/api/v1/admin/general', ['defaultTitle' => 'Must not replace'],
        ['favicon' => new UploadedFile($directory . '/unsafe.svg', 'icon.png', 'image/png', filesize($directory . '/unsafe.svg'))], $csrf);
    authCheck($status === 422 && $settings->titleFor(null) === 'Website Titel', 'Spoofed SVG must fail without changing settings.');
    require __DIR__ . '/Feature/Media/replacement-scenarios.php';
    [$status, $body] = authRequest($app, 'POST', '/api/v1/admin/general', ['defaultTitle' => 'Website Titel', 'removeFavicon' => true], $csrf);
    authCheck($status === 200 && $body['data']['favicon'] === null, 'Explicit favicon removal failed.');
    authCheck($manager->find(\Vizyon\Feature\Media\Model\Media::class, $media['id']) === null
        && !is_file($storage->path($media['id'], 'webp')) && !is_file($storage->path($media['id'], 'png')),
        'Removing an icon must delete metadata and every derivative.');
    foreach ($storage::extensions() as $extension) authCheck(!file_exists($storage->path($media['id'], $extension)), 'Removal must clean the entire icon family.');
    require __DIR__ . '/Feature/Media/video-scenarios.php';
    $editor = ['username' => 'editor', 'password' => 'media-password-123', 'fullName' => 'Test Editor'];
    authRequest($app, 'POST', '/api/v1/admin/users', $editor, $csrf);
    [, $login] = authRequest($app, 'POST', '/api/v1/auth/login', $editor, $csrf);
    [$status] = authRequest($app, 'POST', '/api/v1/admin/general', ['defaultTitle' => 'Forbidden'], ['X-CSRF-Token' => $login['data']['csrfToken']]);
    authCheck($status === 403, 'Editors must not change website-wide settings.');
    require __DIR__ . '/Feature/Media/rollback-scenarios.php';
} finally {
    $manager->getConnection()->close();
    foreach ([$directory . '/storage', $directory . '/limits', $directory] as $folder) {
        foreach (glob($folder . '/*') ?: [] as $file) if (is_file($file)) unlink($file);
        if (is_dir($folder)) rmdir($folder);
    }
}
echo "Website settings and actual image/video processing checks passed.\n";
