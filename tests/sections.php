<?php

declare(strict_types=1);

use Doctrine\ORM\{EntityManagerInterface, Tools\SchemaTool};
use Vizyon\Feature\Auth\Service\{SessionStore, LoginRateLimiter};
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\Content\Model\PageDraft;
use Vizyon\Feature\Media\Model\Media;
use Vizyon\Feature\Media\Service\{MediaStorage, MediaCleanup};
use Vizyon\Feature\Localization\Service\RoutingSnapshotStore;
use Slim\Psr7\{UploadedFile, Factory\ServerRequestFactory};

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$directory = sys_get_temp_dir() . '/vizyon-sections-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
putenv('DATABASE_WRITE_URL=sqlite:///:memory:'); putenv('MEDIA_DIRECTORY=' . $directory . '/media');
$app = authIsolateRuntime(require dirname(__DIR__) . '/bootstrap.php'); $container = $app->getContainer();
$container->extend(SessionStore::class)->setConcrete(new MemorySession());
$container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($directory . '/limits'));
$container->extend(RoutingSnapshotStore::class)->setConcrete(new RoutingSnapshotStore($directory . '/routing'));
$container->extend(ContentCatalog::class)->setConcrete(new ContentCatalog($directory . '/cms.json'));
$manager = $container->get(EntityManagerInterface::class); (new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
$defs = ['text' => ['type' => 'text', 'label' => 'Text', 'order' => 0, 'validation' => ['maxLength' => 50]],
    'number' => ['type' => 'number', 'label' => 'Zahl', 'order' => 1, 'validation' => ['integer' => true, 'minimum' => 0]],
    'date' => ['type' => 'date', 'label' => 'Datum', 'order' => 2], 'link' => ['type' => 'link', 'label' => 'Link', 'order' => 3],
    'image' => ['type' => 'image', 'label' => 'Bild', 'order' => 4], 'video' => ['type' => 'video', 'label' => 'Video', 'order' => 5, 'validation' => ['maxDuration' => 3]],
    'gallery' => ['type' => 'image_series', 'label' => 'Galerie', 'order' => 6, 'validation' => ['maxItems' => 3]],
    'cards' => ['type' => 'container', 'label' => 'Karten', 'order' => 7, 'repeatable' => true, 'initialInstances' => ['first'],
        'elements' => ['text' => ['type' => 'text', 'label' => 'Name', 'order' => 0], 'upload' => ['type' => 'text', 'label' => 'Notiz', 'order' => 1]]]];
$config = ['schemaVersion' => 1, 'revision' => 'sections-test', 'general' => [], 'content' => ['home' => ['label' => 'Startseite', 'order' => 0, 'path' => '/',
    'sections' => ['hero' => ['label' => 'Hero', 'order' => 0, 'elements' => $defs]]]]];
file_put_contents($directory . '/cms.json', json_encode($config));
$url = '/api/v1/admin/content/home/sections/hero?locale=de-DE';
$send = static function (array $payload, array $files, array $headers) use ($app, $url): array {
    $request = (new ServerRequestFactory())->createServerRequest('POST', $url)->withParsedBody(['payload' => json_encode($payload)])->withUploadedFiles($files);
    foreach ($headers as $key => $value) $request = $request->withHeader($key, $value);
    $response = $app->handle($request); return [$response->getStatusCode(), json_decode((string) $response->getBody(), true)];
};
$upload = static function (string $name) use ($directory): UploadedFile {
    $file = $directory . '/' . $name; $image = imagecreatetruecolor(64, 32); imagepng($image, $file);
    return new UploadedFile($file, 'untrusted.php', 'application/x-php', filesize($file));
};
$payload = static fn (array $page): array => ['version' => $page['values']['version'], 'schemaHash' => $page['schemaHash'], 'elements' => $page['sections'][0]['values']];
try {
    [, $session] = authRequest($app, 'GET', '/api/v1/auth/session'); $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    [$status] = $send([], [], $csrf); authCheck($status === 401, 'Anonymous section writes with valid CSRF must still fail authentication.');
    $admin = ['username' => 'sections', 'password' => 'sections-password-123', 'fullName' => 'Sections Admin'];
    authRequest($app, 'POST', '/api/v1/auth/setup', $admin, $csrf);
    [, $login] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf); $csrf = ['X-CSRF-Token' => $login['data']['csrfToken']];
    authRequest($app, 'POST', '/api/v1/admin/general/presentation', ['language' => 'de-DE', 'languages' => ['de-DE', 'en-GB'], 'timezone' => '', 'dateFormat' => '', 'timeFormat' => ''], $csrf);
    [, $body] = authRequest($app, 'GET', '/api/v1/admin/content/home?locale=de-DE'); $input = $payload($body['data']);
    authCheck($manager->getRepository(PageDraft::class)->count([]) === 0, 'Defaults must not write rows.');
    [$status] = $send($input, [], []); authCheck($status === 403, 'CSRF required.');
    foreach (['text' => '<script>', 'number' => '2', 'date' => '2026-02-30', 'link' => ['url' => 'javascript:alert(1)', 'label' => 'Bad'], 'cards' => []] as $key => $bad) {
        [$status, $error] = $send([...$input, 'elements' => [...$input['elements'], $key => $bad]], [], $csrf);
        authCheck($status === 422 && $error['error']['fields'], 'Invalid scalar values and forbidden deletion must have field errors.');
    }
    $input['elements']['text'] = 'Hallo'; $input['elements']['number'] = 0; $input['elements']['date'] = '2028-02-29';
    $input['elements']['link'] = ['url' => '/kontakt', 'label' => 'Kontakt'];
    [$status, $body] = $send($input, [], $csrf); authCheck($status === 200, 'Typed section save failed: ' . json_encode($body));
    $input = $payload($body['data']); authCheck($input['version'] === 1 && $input['elements']['number'] === 0, 'Numbers and version must persist.');
    $manager->clear();
    [, $english] = authRequest($app, 'GET', '/api/v1/admin/content/home?locale=en-GB');
    authCheck($english['data']['sections'][0]['values']['text'] === null, 'Locale drafts must be isolated.');
    $input['elements']['image'] = ['upload' => 'f0', 'alt' => 'Garten'];
    $input['elements']['cards'][0]['elements']['upload'] = 'f0';
    [$status, $body] = $send($input, ['f0' => $upload('first.png')], $csrf); authCheck($status === 200, 'Image save failed: ' . json_encode($body));
    $input = $payload($body['data']); $first = $input['elements']['image']['mediaId']; $storage = $container->get(MediaStorage::class);
    authCheck($input['elements']['cards'][0]['elements']['upload'] === 'f0', 'Text fields named upload must never be mistaken for media placeholders.');
    authCheck(!is_file($storage->path($first, 'source')) && is_file($storage->path($first, 'webp')), 'Only optimized derivatives may remain.');
    $item = $manager->find(Media::class, $first); $container->get(MediaCleanup::class)->schedule($item);
    authCheck($item->ready(), 'Media referenced by drafts must never be scheduled for deletion.');
    [$status] = $send([...$input, 'elements' => [...$input['elements'], 'image' => ['mediaId' => str_repeat('a', 32), 'alt' => 'Forged']]], [], $csrf);
    authCheck($status === 422, 'Arbitrary existing media cannot be attached.');
    $input['elements']['image'] = ['upload' => 'f0', 'alt' => 'Neuer Garten'];
    [$status, $body] = $send($input, ['f0' => $upload('second.png')], $csrf); authCheck($status === 200, 'Image replacement failed.');
    authCheck(array_is_list($body['data']['media']), 'Replacing media must return a JSON list, not an object with sparse collection keys.');
    authCheck(!is_file($storage->path($first, 'webp')) && $manager->find(Media::class, $first) === null, 'Replaced media must be removed after commit.');
    $input = $payload($body['data']); $image = $input['elements']['image'];
    $input['elements']['gallery'] = [['id' => 'gallery-one', ...$image]];
    [$status, $body] = $send($input, [], $csrf); authCheck($status === 200, 'A current-section image may also be referenced by its gallery.');
    $input = $payload($body['data']); $input['elements']['image'] = null;
    [$status, $body] = $send($input, [], $csrf); authCheck($status === 200 && is_file($storage->path($image['mediaId'], 'webp')), 'Shared references must protect media.');
    $input = $payload($body['data']); $input['elements']['gallery'] = [];
    [$status, $body] = $send($input, [], $csrf); authCheck($status === 200 && !is_file($storage->path($image['mediaId'], 'webp')), 'Last reference removal must delete media.');
    $input = $payload($body['data']);
    require __DIR__ . '/Feature/Content/responsive-media.php';
    $beforeFiles = glob($directory . '/media/*') ?: [];
    $bad = [...$input, 'elements' => [...$input['elements'], 'image' => ['upload' => 'f0', 'alt' => ''], 'video' => ['upload' => 'f1']]];
    file_put_contents($directory . '/bad-video', 'not a video');
    [$status] = $send($bad, ['f0' => $upload('rollback.png'), 'f1' => new UploadedFile($directory . '/bad-video', 'bad.mp4', 'video/mp4', 11)], $csrf);
    authCheck($status === 422 && (glob($directory . '/media/*') ?: []) === $beforeFiles, 'Failed batches must discard all staged files.');
    $videoFile = $directory . '/video.mp4';
    exec(escapeshellarg($container->get('settings')['ffmpeg_binary']) . ' -nostdin -v error -y -f lavfi -i color=c=red:s=32x32:d=0.2 -an -c:v libx264 ' . escapeshellarg($videoFile), $out, $exit);
    authCheck($exit === 0, 'Video fixture generation failed.');
    $mobileVideo = $directory . '/mobile.mp4'; copy($videoFile, $mobileVideo);
    $input['elements']['video'] = ['upload' => 'f0', 'mobile' => ['upload' => 'f1']];
    [$status, $body] = $send($input, ['f0' => new UploadedFile($videoFile, 'video.mp4', 'video/mp4', filesize($videoFile)),
        'f1' => new UploadedFile($mobileVideo, 'mobile.mp4', 'video/mp4', filesize($mobileVideo))], $csrf);
    authCheck($status === 200, 'Video must be optimized synchronously: ' . json_encode($body));
    $input = $payload($body['data']); $video = $input['elements']['video']['mediaId'];
    authCheck(!is_file($storage->path($video, 'source')) && is_file($storage->path($video, 'mp4')), 'Video originals must be removed before content commit.');
    $mobileId = $input['elements']['video']['mobile']['mediaId'];
    authCheck($video !== $mobileId && is_file($storage->path($mobileId, 'mp4')) && !is_file($storage->path($mobileId, 'source')), 'Both video variants must be optimized before commit.');
    [$status] = $send([...$input, 'version' => 0], [], $csrf); authCheck($status === 409, 'Stale writes must fail before staging.');
    $moderator = ['username' => 'moderator-sections', 'password' => 'sections-password-123', 'fullName' => 'Moderator', 'group' => 'moderator'];
    $editor = [...$moderator, 'username' => 'editor-sections', 'group' => 'editor'];
    authRequest($app, 'POST', '/api/v1/admin/users', $moderator, $csrf); authRequest($app, 'POST', '/api/v1/admin/users', $editor, $csrf);
    [, $login] = authRequest($app, 'POST', '/api/v1/auth/login', $moderator, $csrf); $csrf = ['X-CSRF-Token' => $login['data']['csrfToken']];
    [$status] = $send($input, [], $csrf); authCheck($status === 403, 'Moderators must never mutate sections.');
    [, $login] = authRequest($app, 'POST', '/api/v1/auth/login', $editor, $csrf); $csrf = ['X-CSRF-Token' => $login['data']['csrfToken']];
    [$status] = $send($input, [], $csrf); authCheck($status === 403, 'Editors cannot change page sections.');
    [, $login] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf); $csrf = ['X-CSRF-Token' => $login['data']['csrfToken']];
    $input['elements']['text'] = 'Redaktion';
    [$status, $body] = $send($input, [], $csrf); authCheck($status === 200, 'Administrators retain access to section editing.');
    $input = $payload($body['data']); $beforeFiles = glob($directory . '/media/*') ?: [];
    $manager->getEventManager()->addEventListener(['onFlush'], new class {
        public function onFlush(): void { throw new RuntimeException('Injected section rollback.'); }
    });
    $bad = [...$input, 'elements' => [...$input['elements'], 'text' => 'Must roll back', 'image' => ['upload' => 'f0', 'alt' => 'Rollback']]];
    [$status] = $send($bad, ['f0' => $upload('flush-rollback.png')], $csrf);
    authCheck($status === 500 && (glob($directory . '/media/*') ?: []) === $beforeFiles, 'Database rollback must discard staged derivatives.');
    $reader = new Doctrine\ORM\EntityManager($manager->getConnection(), $manager->getConfiguration());
    authCheck($reader->find(PageDraft::class, PageDraft::identity('home', 'de-DE'))->sections()['hero']['text'] === 'Redaktion', 'Flush failure must leave the previous draft untouched.');
    echo "Section typed persistence, languages, permissions, media replacement, rollback, references and video checks passed.\n";
} finally {
    $manager->getConnection()->close();
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $file) { if ($file->isDir()) rmdir($file->getPathname()); else unlink($file->getPathname()); } rmdir($directory);
}
