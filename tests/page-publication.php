<?php

declare(strict_types=1);

use Vizyon\Core\ApplicationFactory;
use Vizyon\Api\CmsReader;
use Vizyon\Feature\Auth\Service\SessionStore;
use Vizyon\Feature\Media\Service\MediaStorage;
use Doctrine\ORM\EntityManagerInterface;
use Slim\Psr7\{Factory\ServerRequestFactory, UploadedFile};

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
$directory = sys_get_temp_dir() . '/vizyon-page-live-' . bin2hex(random_bytes(8)); mkdir($directory . '/config', 0700, true);
putenv('DATABASE_WRITE_URL=sqlite:///' . $directory . '/db.sqlite'); putenv('DATABASE_READ_URL'); putenv('APP_BASE_PATH=');
$definitions = ['headline' => ['type' => 'text', 'label' => 'Überschrift', 'required' => true, 'order' => 0],
    'image' => ['type' => 'image', 'label' => 'Bild', 'order' => 1]];
$config = ['schemaVersion' => 1, 'revision' => 'live-1', 'general' => [], 'content' => ['home' => ['label' => 'Start', 'path' => '/', 'order' => 0,
    'title' => ['type' => 'text', 'label' => 'Titel', 'order' => 0], 'sections' => ['hero' => ['label' => 'Hero', 'order' => 0, 'elements' => $definitions]]]]];
file_put_contents($directory . '/config/cms.json', json_encode($config));
$session = new MemorySession(); $apps = [];
$boot = function () use ($directory, $session, &$apps) {
    $app = ApplicationFactory::create($directory); $app->getContainer()->extend(SessionStore::class)->setConcrete($session); $apps[] = $app; return $app;
};
$app = $boot(); $admin = ['username' => 'admin-live', 'password' => 'publication-password', 'fullName' => 'Live Admin'];
$detail = function () use (&$app): array { return authRequest($app, 'GET', '/api/v1/admin/content/home?locale=de-DE')[1]['data']; };
$tokens = static fn (array $page): array => ['version' => $page['values']['version'], 'schemaHash' => $page['schemaHash']];
$publish = function (array $page, bool $live = true, ?array $headers = null) use (&$app, &$csrf, $tokens): array {
    return authRequest($app, 'POST', '/api/v1/admin/content/home/' . ($live ? 'publish' : 'unpublish') . '?locale=de-DE', $tokens($page), $headers ?? $csrf);
};
$saveSection = function (array $page, array $elements, array $files = []) use (&$app, &$csrf, $tokens): array {
    $request = (new ServerRequestFactory())->createServerRequest('POST', '/api/v1/admin/content/home/sections/hero?locale=de-DE')
        ->withParsedBody(['payload' => json_encode([...$tokens($page), 'elements' => $elements])])->withUploadedFiles($files)->withHeader('X-CSRF-Token', $csrf['X-CSRF-Token']);
    $response = $app->handle($request); return [$response->getStatusCode(), json_decode((string) $response->getBody(), true)['data'] ?? null];
};
$upload = function (string $name) use ($directory): UploadedFile {
    $file = $directory . '/' . $name; $image = imagecreatetruecolor(16, 16); imagepng($image, $file);
    return new UploadedFile($file, $name, 'image/png', filesize($file));
};
$publicPage = function () use ($directory): ?array {
    $reader = ApplicationFactory::container($directory); $document = $reader->get(CmsReader::class)->page('home', 'de-DE');
    $connection = $reader->get(EntityManagerInterface::class)->getConnection();
    authCheck(!$connection->isConnectedToPrimary(), 'Public page reads must use the protected read-only connection.'); $connection->close(); return $document;
};
try {
    [, $data] = authRequest($app, 'GET', '/api/v1/auth/session'); $csrf = ['X-CSRF-Token' => $data['data']['csrfToken']];
    [$status] = authRequest($app, 'POST', '/api/v1/auth/setup', [...$admin, 'tablePrefix' => 'live_'], $csrf); authCheck($status === 201, 'Setup failed.');
    $app = $boot(); [, $data] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf); $csrf = ['X-CSRF-Token' => $data['data']['csrfToken']];
    authRequest($app, 'POST', '/api/v1/admin/general/presentation', ['language' => 'de-DE', 'languages' => ['de-DE', 'en-GB'], 'timezone' => '', 'dateFormat' => '', 'timeFormat' => ''], $csrf);
    $page = $detail(); authCheck($publicPage() === null, 'Unsaved pages must not be public.');
    [$status] = $publish($page, true, []); authCheck($status === 403, 'CSRF is required for publication.');
    [$status, $error] = $publish($page); authCheck($status === 422 && isset($error['error']['fields']['sections.hero.elements.headline']), 'An initial publication must validate default values, not require an artificial metadata save.');
    [$status, $data] = authRequest($app, 'POST', '/api/v1/admin/content/home?locale=de-DE', [...$tokens($page), 'title' => 'Live title', 'seo' => []], $csrf);
    authCheck($status === 200 && $publicPage()['title'] === 'Live title', 'Metadata must be visible immediately after saving.'); $page = $data['data'];
    [$status, $error] = $publish($page); authCheck($status === 422 && isset($error['error']['fields']['sections.hero.elements.headline']), 'Publication must validate required sections with addressable errors.');
    [$status, $page] = $saveSection($page, ['headline' => 'Visible', 'image' => ['upload' => 'f0', 'alt' => 'Garden', 'mobile' => ['upload' => 'f1', 'alt' => 'Garden mobile']]], ['f0' => $upload('desktop.png'), 'f1' => $upload('mobile.png')]);
    authCheck($status === 200, 'Section save failed.');
    $old = $page['sections'][0]['values']['image']; $oldVersion = $page;
    [$status, $data] = $publish($page); authCheck($status === 200 && $data['data']['status'] === 'published', 'Page publication failed.'); $page = $data['data'];
    authCheck($publicPage()['sections']['hero']['headline'] === 'Visible' && count($publicPage()['media']) === 2, 'Published snapshot must expose both responsive media variants.');
    [$status] = $publish($oldVersion); authCheck($status === 409, 'Stale publication requests must fail.');
    [$status, $page] = $saveSection($page, ['headline' => 'Private draft', 'image' => ['upload' => 'f0', 'alt' => 'New']], ['f0' => $upload('replacement.png')]);
    authCheck($status === 200 && !$page['hasUnpublishedChanges'], 'Saved edits must have no separate unpublished revision.');
    authCheck($publicPage()['sections']['hero']['headline'] === 'Private draft', 'Saving must immediately update the public section.');
    $storage = $app->getContainer()->get(MediaStorage::class);
    authCheck(!is_file($storage->path($old['mediaId'], 'webp')) && !is_file($storage->path($old['mobile']['mediaId'], 'webp')), 'Superseded desktop and mobile files must be removed on save.');
    $reader = ApplicationFactory::container($directory); authCheck($reader->get(CmsReader::class)->page('home', 'en-GB') === null, 'Publication must remain locale-scoped.'); $reader->get(EntityManagerInterface::class)->getConnection()->close();
    [$status, $data] = $publish($page); authCheck($status === 200 && $publicPage()['sections']['hero']['headline'] === 'Private draft', 'A saved newer snapshot must be publishable.'); $page = $data['data'];
    authCheck(!is_file($storage->path($old['mediaId'], 'webp')) && !is_file($storage->path($old['mobile']['mediaId'], 'webp')), 'Replaced live-only media must be fully removed after republishing.');
    authRequest($app, 'POST', '/api/v1/admin/users', ['username' => 'editor-live', 'password' => 'editor-test-password', 'fullName' => 'Editor', 'group' => 'editor'], $csrf);
    [, $data] = authRequest($app, 'POST', '/api/v1/auth/login', ['username' => 'editor-live', 'password' => 'editor-test-password'], $csrf); $csrf = ['X-CSRF-Token' => $data['data']['csrfToken']];
    [$status] = $publish($page); authCheck($status === 403, 'Editors cannot publish pages.');
    [, $data] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf); $csrf = ['X-CSRF-Token' => $data['data']['csrfToken']];
    [$status, $data] = $publish($page, false); authCheck($status === 200 && $publicPage() === null && $data['data']['sections'][0]['values']['headline'] === 'Private draft', 'Withdrawal removes public content but retains its draft.');
} finally {
    foreach ($apps as $instance) $instance->getContainer()->get(EntityManagerInterface::class)->getConnection()->close();
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $item) { if ($item->isDir()) rmdir($item->getPathname()); else unlink($item->getPathname()); } rmdir($directory);
}
echo "Page publication: required values, snapshots, responsive media retention/cleanup, readonly reads, locale, roles, CSRF and conflicts passed.\n";
