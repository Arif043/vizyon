<?php

declare(strict_types=1);

use Doctrine\ORM\{EntityManagerInterface, Tools\SchemaTool};
use Vizyon\Feature\Auth\Service\{SessionStore, LoginRateLimiter};
use Vizyon\Feature\Blog\Model\RichText;
use Vizyon\Feature\Blog\Service\{PublishedBlog, RichTextRenderer};
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\Localization\Service\RoutingSnapshotStore;
use Vizyon\Feature\Media\Service\MediaStorage;
use Vizyon\Shared\Http\ApiException;
use Slim\Psr7\{UploadedFile, Factory\ServerRequestFactory};

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';

// Contract: an image block is {"figure": {...}} with a media reference, never a URL or attributes.
$id = str_repeat('a', 32);
$figure = static fn (array $value): array => ['ops' => [['insert' => "Text\n"], ['insert' => ['figure' => $value]], ['insert' => "Mehr\n"]]];
RichText::validate($figure(['mediaId' => $id, 'alt' => '', 'caption' => 'Unter <b>dem</b> Bild', 'size' => 'wide', 'width' => 800, 'height' => 600]));
RichText::validate($figure(['upload' => 'f3']));
$invalid = [['url' => 'https://evil.test/x.png'], ['mediaId' => $id, 'upload' => 'f0'], [], ['mediaId' => 'nicht-hex'], ['upload' => 'x1'],
    ['mediaId' => $id, 'size' => 'full'], ['mediaId' => $id, 'caption' => "Zeile\u{0007}"], ['mediaId' => $id, 'alt' => str_repeat('x', 301)],
    ['mediaId' => $id, 'width' => '800'], ['mediaId' => $id, 'src' => '/x']];
foreach ($invalid as $value) {
    try { RichText::validate($figure($value)); throw new RuntimeException('Invalid image block accepted: ' . json_encode($value)); }
    catch (ApiException $error) { authCheck($error->status === 422, 'Invalid image blocks must be rejected.'); }
}
$many = ['ops' => [...array_fill(0, 31, ['insert' => ['figure' => ['mediaId' => $id]]]), ['insert' => "\n"]]];
foreach ([$many, ['ops' => [['insert' => ['figure' => ['mediaId' => $id]], 'attributes' => ['bold' => true]], ['insert' => "\n"]]],
    ['ops' => [['insert' => ['image' => ['mediaId' => $id]]], ['insert' => "\n"]]]] as $value) {
    try { RichText::validate($value); throw new RuntimeException('Invalid image document accepted.'); }
    catch (ApiException $error) { authCheck($error->status === 422, 'Image limits and formatting must be enforced.'); }
}
authCheck(RichText::text($figure(['mediaId' => $id])) === "Text\nMehr", 'Images do not count as text.');

// Rendering: escaped figure with size, lazy loading and caption; unknown media are left out.
$list = ['ops' => [['insert' => 'Punkt'], ['insert' => "\n", 'attributes' => ['list' => 'bullet']],
    ['insert' => ['figure' => ['mediaId' => $id, 'alt' => 'A "Garten"', 'caption' => '<i>Foto</i>', 'size' => 'wide', 'width' => 800, 'height' => 600]]],
    ['insert' => ['figure' => ['mediaId' => str_repeat('b', 32)]]], ['insert' => "Ende\n"]]];
$html = RichTextRenderer::render($list, '', [$id => '/media/' . $id . '/file']);
authCheck(str_contains($html, '<ul><li>Punkt</li></ul><figure class="post-image post-image-wide"><img src="/media/' . $id . '/file" alt="A &quot;Garten&quot;" width="800" height="600" loading="lazy" decoding="async"><figcaption>&lt;i&gt;Foto&lt;/i&gt;</figcaption></figure><p>Ende</p>'),
    'Images render as closed, escaped figures between blocks: ' . $html);
authCheck(substr_count($html, '<figure') === 1, 'Images without a ready media file are left out.');
$last = RichTextRenderer::render(['ops' => [['insert' => "a\n\nb\n"], ['insert' => ['figure' => ['mediaId' => $id]]], ['insert' => "\n\n"]]], '', [$id => '/m']);
authCheck(str_starts_with($last, '<p>a</p><p><br></p><p>b</p>') && str_ends_with($last, '</figure>'), 'Only trailing empty lines are dropped: ' . $last);

// Saving: uploads become stored media with real pixel sizes, owned by the post and cleaned up on removal.
$directory = sys_get_temp_dir() . '/vizyon-blog-images-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
putenv('DATABASE_WRITE_URL=sqlite:///:memory:'); putenv('MEDIA_DIRECTORY=' . $directory . '/media');
$app = authIsolateRuntime(require dirname(__DIR__) . '/bootstrap.php'); $container = $app->getContainer();
$container->extend(SessionStore::class)->setConcrete(new MemorySession());
$container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($directory . '/limits'));
$container->extend(RoutingSnapshotStore::class)->setConcrete(new RoutingSnapshotStore($directory . '/routing'));
$container->extend(ContentCatalog::class)->setConcrete(new ContentCatalog($directory . '/cms.json'));
$manager = $container->get(EntityManagerInterface::class); (new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
file_put_contents($directory . '/cms.json', json_encode(['schemaVersion' => 1, 'revision' => 'images', 'general' => [], 'content' => [
    'journal' => ['label' => 'Blog', 'order' => 0, 'path' => '/', 'sections' => [], 'blog' => ['topic' => 'garden']]]]));
$upload = static function (string $name, int $width = 64, int $height = 48) use ($directory): UploadedFile {
    $file = $directory . '/' . $name; imagepng(imagecreatetruecolor($width, $height), $file);
    return new UploadedFile($file, 'photo.png', 'image/png', filesize($file));
};
$send = static function (string $target, array $payload, array $files = []) use ($app, &$csrf): array {
    $request = (new ServerRequestFactory())->createServerRequest('POST', $target)
        ->withParsedBody(['payload' => json_encode($payload)])->withUploadedFiles($files)->withHeader('X-CSRF-Token', $csrf['X-CSRF-Token']);
    $response = $app->handle($request); return [$response->getStatusCode(), json_decode((string) $response->getBody(), true)];
};
$images = static fn (array $post): array => array_values(array_map(static fn (array $op): array => $op['insert']['figure'],
    array_filter($post['bodyDelta']['ops'], static fn (array $op): bool => is_array($op['insert']))));
try {
    [, $session] = authRequest($app, 'GET', '/api/v1/auth/session'); $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    $admin = ['username' => 'images', 'password' => 'blog-images-password', 'fullName' => 'Blog Images'];
    authRequest($app, 'POST', '/api/v1/auth/setup', $admin, $csrf);
    [, $session] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf); $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    authRequest($app, 'POST', '/api/v1/admin/general/presentation', ['language' => 'de-DE', 'languages' => ['de-DE'], 'timezone' => '', 'dateFormat' => '', 'timeFormat' => ''], $csrf);
    [, $context] = authRequest($app, 'GET', '/api/v1/posts?pageKey=journal'); $hash = $context['data']['schemaHash'];
    $body = ['ops' => [['insert' => "Einleitung\n"], ['insert' => ['figure' => ['upload' => 'f0', 'caption' => ' Beet ', 'size' => 'wide', 'width' => 1]]],
        ['insert' => ['figure' => ['upload' => 'f1', 'alt' => 'Rose']]], ['insert' => "Schluss\n"]]];
    [$status, $saved] = $send('/api/v1/posts?pageKey=journal', ['version' => 0, 'schemaHash' => $hash, 'bodyDelta' => $body],
        ['f0' => $upload('one.png'), 'f1' => $upload('two.png', 40, 40)]);
    authCheck($status === 201, 'A post with body images must save: ' . json_encode($saved));
    $post = $saved['data']['post']; [$first, $second] = $images($post);
    $expected = ['mediaId' => $first['mediaId'], 'alt' => '', 'size' => 'wide', 'caption' => 'Beet', 'width' => 64, 'height' => 48]; ksort($expected); $actual = $first; ksort($actual);
    authCheck(!isset($first['upload']) && $actual === $expected,
        'Uploads resolve to media IDs with an optional empty alt text and the real size: ' . json_encode($first));
    authCheck(count($post['media']) === 2 && $second['width'] === 40, 'Body images belong to the post.');
    $live = $container->get(PublishedBlog::class)->posts('journal', 'de-DE')[0];
    authCheck(str_contains($live['bodyHtml'], 'src="/media/' . $first['mediaId'] . '/file"') && str_contains($live['bodyHtml'], '<figcaption>Beet</figcaption>'),
        'The website renders saved body images.');
    $storage = $container->get(MediaStorage::class);
    $kept = ['ops' => [['insert' => "Einleitung\n"], ['insert' => ['figure' => [...$second, 'alt' => 'Rose rot']]], ['insert' => "Schluss\n"]]];
    [$status, $saved] = $send('/api/v1/posts/' . $post['id'] . '?pageKey=journal', ['version' => $post['version'], 'schemaHash' => $hash, 'bodyDelta' => $kept]);
    authCheck($status === 200 && $images($saved['data']['post'])[0]['alt'] === 'Rose rot', 'Saved images keep their media and take new text.');
    authCheck(!is_file($storage->path($first['mediaId'], 'webp')) && is_file($storage->path($second['mediaId'], 'webp')), 'Removed body images are deleted, kept ones stay.');
    $post = $saved['data']['post'];
    $foreign = ['ops' => [['insert' => ['figure' => ['mediaId' => str_repeat('c', 32)]]], ['insert' => "Text\n"]]];
    [$status, $error] = $send('/api/v1/posts/' . $post['id'] . '?pageKey=journal', ['version' => $post['version'], 'schemaHash' => $hash, 'bodyDelta' => $foreign]);
    authCheck($status === 422 && isset($error['error']['fields']['body.images.0']), 'Images of other content cannot be referenced.');
    [$status] = $send('/api/v1/posts/' . $post['id'] . '/delete?pageKey=journal', ['version' => $post['version'], 'schemaHash' => $hash]);
    authCheck($status === 200 && !is_file($storage->path($second['mediaId'], 'webp')), 'Deleting a post deletes its body images.');
    echo "Blog images: block contract, limits, escaped figures, uploads, sizes, ownership, website output and cleanup passed.\n";
} finally {
    $manager->getConnection()->close();
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) { if ($file->isDir()) rmdir($file->getPathname()); else unlink($file->getPathname()); } rmdir($directory);
}
