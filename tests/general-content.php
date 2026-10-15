<?php

declare(strict_types=1);

use Doctrine\ORM\{EntityManagerInterface, Tools\SchemaTool};
use Slim\Psr7\{UploadedFile, Factory\ServerRequestFactory};
use Vizyon\Feature\Auth\Service\{SessionStore, LoginRateLimiter};
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\General\Model\GeneralContent;
use Vizyon\Feature\General\Service\GeneralContentService;
use Vizyon\Feature\Localization\Service\RoutingSnapshotStore;
use Vizyon\Feature\Media\Model\Media;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$directory = sys_get_temp_dir() . '/vizyon-general-content-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
putenv('DATABASE_URL=sqlite:///:memory:'); putenv('MEDIA_DIRECTORY=' . $directory . '/media');
$app = require dirname(__DIR__) . '/bootstrap.php'; $container = $app->getContainer();
$container->extend(SessionStore::class)->setConcrete(new MemorySession());
$container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($directory . '/limits'));
$container->extend(RoutingSnapshotStore::class)->setConcrete(new RoutingSnapshotStore($directory . '/routing'));
$container->extend(ContentCatalog::class)->setConcrete(new ContentCatalog($directory . '/cms.json'));
$manager = $container->get(EntityManagerInterface::class); (new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
$definitions = ['contact' => ['type' => 'container', 'label' => 'Kontaktdaten', 'order' => 0, 'elements' => [
    'email' => ['type' => 'text', 'label' => 'E-Mail', 'order' => 0, 'validation' => ['format' => 'email']]]],
    'number' => ['type' => 'number', 'label' => 'Zahl', 'order' => 1, 'required' => true], 'date' => ['type' => 'date', 'label' => 'Datum', 'order' => 2],
    'link' => ['type' => 'link', 'label' => 'Link', 'order' => 3], 'image' => ['type' => 'image', 'label' => 'Bild', 'order' => 4],
    'video' => ['type' => 'video', 'label' => 'Video', 'order' => 5], 'gallery' => ['type' => 'image_series', 'label' => 'Galerie', 'order' => 6],
    'cards' => ['type' => 'container', 'label' => 'Karten', 'order' => 7, 'repeatable' => true, 'allowAdd' => true, 'allowDelete' => true, 'sortable' => true,
        'elements' => ['text' => ['type' => 'text', 'label' => 'Text', 'order' => 0]]]];
$config = ['schemaVersion' => 1, 'revision' => 'general-test', 'general' => $definitions, 'content' => []];
file_put_contents($directory . '/cms.json', json_encode($config));
$url = '/api/v1/admin/general/content?locale=de-DE';
$send = static function (array $body, array $files, array $headers) use ($app, $url): array {
    $request = (new ServerRequestFactory())->createServerRequest('POST', $url)->withParsedBody(['payload' => json_encode($body)])->withUploadedFiles($files);
    foreach ($headers as $name => $value) $request = $request->withHeader($name, $value);
    $response = $app->handle($request); return [$response->getStatusCode(), json_decode((string) $response->getBody(), true)];
};
$payload = static fn (array $data): array => ['version' => $data['values']['version'], 'schemaHash' => $data['schemaHash'], 'elements' => $data['elements']];
$upload = static function (string $name) use ($directory): UploadedFile {
    $file = $directory . '/' . $name; $image = imagecreatetruecolor(64, 32); imagepng($image, $file);
    return new UploadedFile($file, 'unsafe.php', 'application/x-php', filesize($file));
};
try {
    [$status] = authRequest($app, 'GET', $url); authCheck($status === 401, 'General editors require authentication.');
    [, $session] = authRequest($app, 'GET', '/api/v1/auth/session'); $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    $admin = ['email' => 'general@example.test', 'password' => 'general-password-123', 'fullName' => 'General Admin'];
    authRequest($app, 'POST', '/api/v1/auth/setup', $admin, $csrf);
    [, $session] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf); $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    authRequest($app, 'POST', '/api/v1/admin/general/presentation', ['language' => 'de-DE', 'languages' => ['de-DE', 'en-GB'], 'timezone' => '', 'dateFormat' => '', 'timeFormat' => ''], $csrf);
    [, $body] = authRequest($app, 'GET', $url); $input = $payload($body['data']);
    authCheck($body['data']['canEdit'] && count($body['data']['definitions']) === 8 && $manager->getRepository(GeneralContent::class)->count([]) === 0, 'GET must interpret all eight types without manufacturing saved values.');
    $input['elements']['contact']['elements']['email'] = 'kontakt@example.test';
    $input['elements']['number'] = 42; $input['elements']['date'] = '2026-10-15'; $input['elements']['link'] = ['url' => '/kontakt', 'label' => 'Kontakt'];
    $input['elements']['cards'] = [['id' => 'card1', 'elements' => ['text' => 'Erste Karte']]];
    [$status] = $send($input, [], []); authCheck($status === 403, 'CSRF is required for custom general content.');
    [$status, $required] = $send([...$input, 'elements' => [...$input['elements'], 'number' => null]], [], $csrf);
    authCheck($status === 422 && isset($required['error']['fields']['elements.number']), 'Immediately live general values must enforce configured required fields on save.');
    [$status, $invalid] = $send([...$input, 'elements' => [...$input['elements'], 'date' => '2026-02-30', 'image' => ['upload' => 'f0', 'alt' => 'Bild']]], ['f0' => $upload('invalid.png')], $csrf);
    authCheck($status === 422 && isset($invalid['error']['fields']['elements.date']) && $manager->getRepository(Media::class)->count([]) === 0, 'Invalid values must fail before optimizing or storing uploads.');
    $input['elements']['image'] = ['upload' => 'f0', 'alt' => 'Unser Team'];
    [$status, $saved] = $send($input, ['f0' => $upload('first.png')], $csrf);
    authCheck($status === 200 && $saved['data']['elements']['contact']['elements']['email'] === 'kontakt@example.test', 'Configured values and optimized media must save atomically.');
    $id = $saved['data']['elements']['image']['mediaId']; $media = $manager->find(Media::class, $id);
    authCheck($media->ready() && $manager->getRepository(GeneralContent::class)->count([]) === 1, 'General media must finish optimization before becoming referenced.');
    $container->get(\Vizyon\Feature\Media\Service\MediaCleanup::class)->schedule($media);
    authCheck($media->status() !== 'deleting', 'General media ownership must prevent premature cleanup.');
    $reader = $container->get(GeneralContentService::class);
    authCheck($reader->publicValues('de-DE')['elements']['contact']['elements']['email'] === 'kontakt@example.test', 'Website templates must receive saved general values.');
    authCheck($reader->publicValues('en-GB')['elements']['contact']['elements']['email'] === null, 'Custom general values must remain isolated by locale.');
    [$status] = $send($input, [], $csrf); authCheck($status === 409, 'Stale versions cannot overwrite saved general values.');
    $next = $payload($saved['data']); $next['elements']['image'] = ['upload' => 'f0', 'alt' => 'Neues Team'];
    [$status, $saved] = $send($next, ['f0' => $upload('replacement.png')], $csrf);
    authCheck($status === 200 && $manager->find(Media::class, $id) === null && !is_dir($directory . '/media/' . $id), 'Replaced media must be fully purged, while new references survive.');
    authCheck(array_is_list($saved['data']['media']), 'Media must remain a JSON list after replacing collection entries.');
    $config['general']['contact']['label'] = 'Kontakt'; file_put_contents($directory . '/cms.json', json_encode($config));
    [$status] = $send($payload($saved['data']), [], $csrf); authCheck($status === 409, 'Config changes require an explicit reload.');
    $editor = [...$admin, 'email' => 'editor@example.test', 'group' => 'editor'];
    [$status, $created] = authRequest($app, 'POST', '/api/v1/admin/users', $editor, $csrf);
    authCheck($status === 201, 'Editor fixture creation failed: ' . json_encode($created));
    [, $loggedOut] = authRequest($app, 'POST', '/api/v1/auth/logout', [], $csrf);
    [, $session] = authRequest($app, 'POST', '/api/v1/auth/login', $editor, ['X-CSRF-Token' => $loggedOut['data']['csrfToken']]);
    authCheck(isset($session['data']), 'Editor fixture login failed: ' . json_encode($session)); $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    [, $body] = authRequest($app, 'GET', $url); authCheck(!$body['data']['canEdit'], 'Non-admins must receive read-only controls.');
    [$status] = $send($payload($body['data']), [], $csrf); authCheck($status === 403, 'Backend permissions must also reject forged non-admin writes.');
    echo "General content: configured types, localized values, atomic optimized media, cleanup, versions, config conflicts, CSRF and roles passed.\n";
} finally {
    $manager->getConnection()->close();
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) { if ($file->isDir()) rmdir($file->getPathname()); else unlink($file->getPathname()); } rmdir($directory);
}
