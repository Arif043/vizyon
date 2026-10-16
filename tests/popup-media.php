<?php

declare(strict_types=1);

use Doctrine\ORM\{EntityManagerInterface, EntityManager, Tools\SchemaTool};
use Slim\Psr7\{UploadedFile, Factory\ServerRequestFactory};
use Vizyon\Feature\Auth\Service\{SessionStore, LoginRateLimiter};
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\Localization\Service\RoutingSnapshotStore;
use Vizyon\Feature\Media\{Model\Media, Service\MediaStorage, Service\MediaCleanup};
use Vizyon\Feature\Popup\{Model\PopupCampaign, Service\CampaignService};
use Vizyon\Feature\Auth\Model\User;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php'; require __DIR__ . '/Feature/Auth/helpers.php';
$directory = sys_get_temp_dir() . '/vizyon-popup-media-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
putenv('DATABASE_WRITE_URL=sqlite:///:memory:'); putenv('MEDIA_DIRECTORY=' . $directory . '/media');
$app = authIsolateRuntime(require dirname(__DIR__) . '/bootstrap.php'); $container = $app->getContainer();
$container->extend(SessionStore::class)->setConcrete(new MemorySession());
$container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($directory . '/limits'));
$container->extend(RoutingSnapshotStore::class)->setConcrete(new RoutingSnapshotStore($directory . '/routing'));
$container->extend(ContentCatalog::class)->setConcrete(new ContentCatalog($directory . '/cms.json'));
$manager = $container->get(EntityManagerInterface::class); (new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
$config = ['schemaVersion' => 1, 'revision' => 'media', 'general' => [], 'content' => [], 'popups' => ['photo' => ['label' => 'Foto', 'order' => 0,
    'elements' => ['image' => ['type' => 'image', 'label' => 'Bild', 'order' => 0, 'required' => true], 'date' => ['type' => 'date', 'label' => 'Datum', 'order' => 1]]]]];
file_put_contents($directory . '/cms.json', json_encode($config)); $url = '/api/v1/admin/popups';
$upload = static function (string $name) use ($directory): UploadedFile {
    $file = $directory . '/' . $name; $image = imagecreatetruecolor(32, 16); imagepng($image, $file);
    return new UploadedFile($file, 'untrusted.php', 'application/x-php', filesize($file));
};
$send = static function (string $target, array $input, array $files, array $csrf) use ($app): array {
    $request = (new ServerRequestFactory())->createServerRequest('POST', $target)->withParsedBody(['payload' => json_encode($input)])->withUploadedFiles($files);
    foreach ($csrf as $name => $value) $request = $request->withHeader($name, $value);
    $response = $app->handle($request); return [$response->getStatusCode(), json_decode((string) $response->getBody(), true)];
};
try {
    [, $session] = authRequest($app, 'GET', '/api/v1/auth/session'); $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    $admin = ['username' => 'popup-media', 'password' => 'popup-media-password', 'fullName' => 'Media Admin'];
    authRequest($app, 'POST', '/api/v1/auth/setup', $admin, $csrf);
    [, $session] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf); $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    authRequest($app, 'POST', '/api/v1/admin/general/presentation', ['language' => 'de-DE', 'languages' => ['de-DE'], 'timezone' => '', 'dateFormat' => '', 'timeFormat' => ''], $csrf);
    [, $context] = authRequest($app, 'GET', $url); $hash = $context['data']['schemaHash'];
    $input = ['schemaHash' => $hash, 'version' => 0, 'template' => 'photo', 'name' => 'Photo campaign', 'pageKeys' => [], 'startsAt' => null, 'endsAt' => null, 'priority' => 0, 'delay' => 0,
        'elements' => ['image' => ['upload' => 'f0', 'alt' => 'Picture'], 'date' => null]];
    [$status, $data] = $send($url, $input, ['f0' => $upload('first.png')], $csrf); authCheck($status === 200, json_encode($data));
    $campaign = $data['data']['campaign']; $id = $campaign['id']; $first = $campaign['elements']['image']['mediaId'];
    $token = static function () use (&$campaign, $hash): array { return ['schemaHash' => $hash, 'version' => $campaign['version']]; };
    $storage = $container->get(MediaStorage::class);
    authCheck(!file_exists($storage->path($first, 'source')) && is_file($storage->path($first, 'webp')), 'Only optimized images are retained.');
    [, $data] = authRequest($app, 'POST', "$url/$id/publish", $token(), $csrf); $campaign = $data['data']['campaign'];
    [$status, $data] = $send("$url/$id", [...$input, ...$token()], ['f0' => $upload('second.png')], $csrf); authCheck($status === 200, json_encode($data)); $campaign = $data['data']['campaign'];
    $second = $campaign['elements']['image']['mediaId']; $cleanup = $container->get(MediaCleanup::class); $old = $manager->find(Media::class, $first); $cleanup->schedule($old);
    authCheck($old->ready() && is_file($storage->path($first, 'webp')), 'Published image survives draft replacement and cleanup.');
    [, $data] = authRequest($app, 'POST', "$url/$id/publish", $token(), $csrf); $campaign = $data['data']['campaign'];
    authCheck($manager->find(Media::class, $first) === null && !is_dir($directory . '/media/' . $first), 'Superseded publication media is completely removed.');
    $before = glob($directory . '/media/*');
    [$status] = $send("$url/$id", [...$input, ...$token(), 'elements' => [...$input['elements'], 'date' => '2026-02-30']], ['f0' => $upload('invalid.png')], $csrf);
    authCheck($status === 422 && glob($directory . '/media/*') === $before, 'Invalid values do not optimize uploads or mutate accepted media.');
    [$status] = authRequest($app, 'POST', "$url/$id/delete", $token(), $csrf);
    authCheck($status === 200 && $manager->find(Media::class, $second) === null && !is_dir($directory . '/media/' . $second), 'Campaign deletion purges unreferenced media.');
    $actor = $manager->getRepository(User::class)->findOneBy(['username' => $admin['username']]);
    $before = glob($directory . '/media/*'); $listener = new class { public function onFlush(): void { throw new RuntimeException('Injected popup rollback'); } };
    $manager->getEventManager()->addEventListener(['onFlush'], $listener);
    try {
        $container->get(CampaignService::class)->save($actor, 'de-DE', null, $input, ['f0' => $upload('rollback.png')]);
        throw new LogicException('Failed transaction must not succeed.');
    } catch (RuntimeException $error) { authCheck($error->getMessage() === 'Injected popup rollback', $error->getMessage()); }
    authCheck(glob($directory . '/media/*') === $before, 'Rollback discards every staged output.');
    $verifier = new EntityManager($manager->getConnection(), $manager->getConfiguration());
    authCheck($verifier->getRepository(PopupCampaign::class)->count([]) === 0 && $verifier->getRepository(Media::class)->count([]) === 0, 'Rollback leaves no campaign or media metadata.');
    echo "Popup media: original removal, draft/live ownership, replacement cleanup, validation-first uploads, deletion and transaction rollback passed.\n";
} finally {
    $manager->getConnection()->close();
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) { if ($file->isDir()) rmdir($file->getPathname()); else unlink($file->getPathname()); } rmdir($directory);
}
