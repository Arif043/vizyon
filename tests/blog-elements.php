<?php

declare(strict_types=1);

use Doctrine\ORM\{EntityManagerInterface, Tools\SchemaTool};
use Vizyon\Feature\Auth\Service\{SessionStore, LoginRateLimiter};
use Vizyon\Feature\Blog\Model\{BlogPost, PostFields};
use Vizyon\Feature\Content\Model\SectionDefaults;
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\Localization\Service\RoutingSnapshotStore;
use Vizyon\Feature\Media\Model\Media;
use Vizyon\Feature\Media\Service\{MediaCleanup, MediaStorage};
use Slim\Psr7\{UploadedFile, Factory\ServerRequestFactory};

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$directory = sys_get_temp_dir() . '/vizyon-blog-fields-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
putenv('DATABASE_WRITE_URL=sqlite:///:memory:'); putenv('MEDIA_DIRECTORY=' . $directory . '/media');
$app = authIsolateRuntime(require dirname(__DIR__) . '/bootstrap.php'); $container = $app->getContainer();
$container->extend(SessionStore::class)->setConcrete(new MemorySession());
$container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($directory . '/limits'));
$container->extend(RoutingSnapshotStore::class)->setConcrete(new RoutingSnapshotStore($directory . '/routing'));
$container->extend(ContentCatalog::class)->setConcrete(new ContentCatalog($directory . '/cms.json'));
$manager = $container->get(EntityManagerInterface::class); (new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
$definitions = ['headline' => ['type' => 'text', 'label' => 'Überschrift', 'order' => 0],
    'price' => ['type' => 'number', 'label' => 'Preis', 'order' => 1], 'date' => ['type' => 'date', 'label' => 'Datum', 'order' => 2],
    'link' => ['type' => 'link', 'label' => 'Link', 'order' => 3], 'image' => ['type' => 'image', 'label' => 'Bild', 'order' => 4],
    'video' => ['type' => 'video', 'label' => 'Video', 'order' => 5], 'gallery' => ['type' => 'image_series', 'label' => 'Galerie', 'order' => 6],
    'container' => ['type' => 'container', 'label' => 'Details', 'order' => 7, 'elements' => ['nested' => ['type' => 'container', 'label' => 'Einträge', 'order' => 0,
        'repeatable' => true, 'allowAdd' => true, 'allowDelete' => true, 'sortable' => true, 'initialInstances' => ['first'],
        'elements' => ['text' => ['type' => 'text', 'label' => 'Notiz', 'order' => 0]]]]]];
$config = ['schemaVersion' => 1, 'revision' => 'fields', 'general' => [], 'content' => [
    'journal' => ['label' => 'Blog', 'order' => 0, 'path' => '/', 'sections' => [], 'blog' => ['topic' => 'garden', 'elements' => $definitions]],
    'minimal' => ['label' => 'Nur Editor', 'order' => 1, 'path' => '/minimal', 'sections' => [], 'blog' => ['topic' => 'plain']],
]];
file_put_contents($directory . '/cms.json', json_encode($config));
$url = '/api/v1/posts'; $collection = $url . '?pageKey=journal';
$upload = static function (string $name) use ($directory): UploadedFile {
    $file = $directory . '/' . $name; $image = imagecreatetruecolor(32, 32); imagepng($image, $file);
    return new UploadedFile($file, 'untrusted.php', 'application/x-php', filesize($file));
};
$send = static function (string $target, array $payload, array $files = []) use ($app, &$csrf): array {
    $request = (new ServerRequestFactory())->createServerRequest('POST', $target)
        ->withParsedBody(['payload' => json_encode($payload)])->withUploadedFiles($files)->withHeader('X-CSRF-Token', $csrf['X-CSRF-Token']);
    $response = $app->handle($request); return [$response->getStatusCode(), json_decode((string) $response->getBody(), true)];
};
try {
    [, $session] = authRequest($app, 'GET', '/api/v1/auth/session'); $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    $admin = ['username' => 'fields', 'password' => 'blog-fields-password', 'fullName' => 'Blog Fields'];
    authRequest($app, 'POST', '/api/v1/auth/setup', $admin, $csrf);
    [, $session] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf); $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    authRequest($app, 'POST', '/api/v1/admin/general/presentation', ['language' => 'de-DE', 'languages' => ['de-DE'], 'timezone' => '', 'dateFormat' => '', 'timeFormat' => ''], $csrf);
    [, $context] = authRequest($app, 'GET', $collection); $hash = $context['data']['schemaHash'];
    [$status, $minimal] = $send('/api/v1/posts?pageKey=minimal', ['version' => 0, 'schemaHash' => $hash, 'body' => 'Nur Inhalt']);
    authCheck($status === 201 && $minimal['data']['post']['elements'] === [], 'A post with only editor content must save without title or excerpt.');
    $values = SectionDefaults::values($definitions, 'new');
    $values = [...$values, 'headline' => 'Konfiguriert', 'price' => 0, 'date' => '2028-02-29', 'link' => ['url' => '/minimal', 'label' => 'Mehr'], 'image' => ['upload' => 'f0', 'alt' => 'Garten']];
    $values['container']['elements']['nested'][0]['elements']['text'] = 'Verschachtelt';
    $input = ['schemaHash' => $hash, 'version' => 0, 'bodyDelta' => ['ops' => [['insert' => "Inhalt\n"]]], 'elements' => $values];
    [$status, $saved] = $send($collection, $input, ['f0' => $upload('first.png')]);
    authCheck($status === 201, 'Configured fields and optimized media must save atomically: ' . json_encode($saved));
    $post = $saved['data']['post']; $id = $post['id']; $first = $post['elements']['image']['mediaId']; $storage = $container->get(MediaStorage::class);
    authCheck(is_file($storage->path($first, 'webp')) && !is_file($storage->path($first, 'source')), 'Blog uploads must keep only optimized files.');
    authCheck(array_is_list($post['media']) && $post['elements']['price'] === 0, 'Return list-shaped media and typed zero values.');
    $item = $manager->find(Media::class, $first); $container->get(MediaCleanup::class)->schedule($item); authCheck($item->ready(), 'Blog references must prevent media deletion.');
    $manager->clear(); [, $loaded] = authRequest($app, 'GET', $url . '/' . $id);
    authCheck($loaded['data']['post']['elements']['container']['elements']['nested'][0]['elements']['text'] === 'Verschachtelt', 'Nested fields must survive ORM reloads.');
    $input = [...$input, 'version' => $post['version'], 'elements' => $post['elements']]; $input['elements']['image'] = ['upload' => 'f0', 'alt' => 'Neu'];
    [$status, $saved] = $send($url . '/' . $id, $input, ['f0' => $upload('second.png')]); authCheck($status === 200, 'Blog media replacement failed.');
    authCheck(!is_file($storage->path($first, 'webp')), 'Overwritten blog media must be deleted completely.');
    $post = $saved['data']['post']; $second = $post['elements']['image']['mediaId'];
    [, $published] = $send($url . '/' . $id . '/publish', ['version' => $post['version'], 'schemaHash' => $hash]); $post = $published['data']['post'];
    $replacement = [...$input, 'version' => $post['version'], 'elements' => [...$post['elements'], 'image' => ['upload' => 'f0', 'alt' => 'Privater Ersatz']]];
    [$status, $saved] = $send($url . '/' . $id, $replacement, ['f0' => $upload('private-replacement.png')]); $post = $saved['data']['post'];
    authCheck($status === 200 && !is_file($storage->path($second, 'webp')), 'Saving replaces the live image and completely removes its predecessor.');
    $live = $container->get(Vizyon\Feature\Blog\Service\PublishedBlog::class)->posts('journal', 'de-DE')[0];
    authCheck($live['elements']['image']['mediaId'] === $post['elements']['image']['mediaId'] && count($live['media']) === 1, 'Website reads must expose the newly saved media immediately.');
    [, $withdrawn] = $send($url . '/' . $id . '/unpublish', ['version' => $post['version'], 'schemaHash' => $hash]); $post = $withdrawn['data']['post'];
    authCheck(!is_file($storage->path($second, 'webp')), 'Withdrawal must delete files referenced only by the removed live snapshot.');
    $second = $post['elements']['image']['mediaId'];
    $bad = [...$input, 'version' => $post['version'], 'elements' => [...$post['elements'], 'image' => ['upload' => 'f0', 'alt' => 'Rollback'], 'video' => ['upload' => 'f1']]];
    file_put_contents($directory . '/bad-video', 'invalid'); $before = glob($directory . '/media/*');
    [$status] = $send($url . '/' . $id, $bad, ['f0' => $upload('rollback.png'), 'f1' => new UploadedFile($directory . '/bad-video', 'bad.mp4', 'video/mp4', 7)]);
    authCheck($status === 422 && glob($directory . '/media/*') === $before, 'Failed optimization must leave all stored content/media unchanged.');
    $unknown = [...$input, 'version' => $post['version'], 'elements' => [...$post['elements'], 'not_configured' => 'Forbidden']];
    [$status] = $send($url . '/' . $id, $unknown); authCheck($status === 422, 'Unconfigured custom values must not be persisted.');
    $changed = $config; unset($changed['content']['journal']['blog']['elements']['headline']);
    file_put_contents($directory . '/cms.json', json_encode($changed));
    [, $newContext] = authRequest($app, 'GET', $collection);
    $removed = $post['elements']; unset($removed['headline']);
    [$status] = $send($url . '/' . $id, [...$input, 'version' => $post['version'], 'schemaHash' => $newContext['data']['schemaHash'], 'elements' => $removed]);
    authCheck($status === 409, 'Removing a configured field must not silently erase its saved values.');
    file_put_contents($directory . '/cms.json', json_encode($config));
    [, $published] = $send($url . '/' . $id . '/publish', ['version' => $post['version'], 'schemaHash' => $hash]); $post = $published['data']['post'];
    [$status] = $send($url . '/' . $id . '/delete', ['version' => $post['version'], 'schemaHash' => $hash]);
    authCheck($status === 200 && !is_file($storage->path($second, 'webp')), 'Deleting a post must remove its unshared optimized media.');
    $legacy = new BlogPost('journal', 'garden', 'de-DE'); $legacy->replace('Alter Titel', 'Alter Teaser', 'Alter Text');
    $legacyDefinitions = ['title' => ['type' => 'text'], 'excerpt' => ['type' => 'text']];
    authCheck(PostFields::values($legacy, $legacyDefinitions, 'legacy')['excerpt'] === 'Alter Teaser', 'Explicitly configured legacy metadata must be adopted without data loss.');
    $manager->getEventManager()->addEventListener(['onFlush'], new class {
        public function onFlush(): void { throw new RuntimeException('Injected blog rollback.'); }
    });
    $bad = [...$input, 'version' => 0, 'elements' => [...$values, 'image' => ['upload' => 'f0', 'alt' => 'Rollback']]];
    $before = glob($directory . '/media/*');
    [$status] = $send($collection, $bad, ['f0' => $upload('flush-rollback.png')]);
    authCheck($status === 500 && glob($directory . '/media/*') === $before, 'Failed Doctrine flush must discard all staged blog derivatives.');
    $reader = new Doctrine\ORM\EntityManager($manager->getConnection(), $manager->getConfiguration());
    authCheck($reader->getRepository(BlogPost::class)->count([]) === 1, 'A failed write must not create a partial post.');
    echo "Configurable blog fields: editor-only posts, nested types, optimized media, replacement, rollback, cleanup and legacy adoption passed.\n";
} finally {
    $manager->getConnection()->close();
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) { if ($file->isDir()) rmdir($file->getPathname()); else unlink($file->getPathname()); } rmdir($directory);
}
