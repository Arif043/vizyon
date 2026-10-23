<?php

declare(strict_types=1);

use Doctrine\ORM\{EntityManagerInterface, Tools\SchemaTool};
use Slim\Psr7\Factory\ServerRequestFactory;
use Vizyon\Api\CmsReader;
use Vizyon\Feature\Auth\Service\{SessionStore, LoginRateLimiter};
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\Localization\Service\RoutingSnapshotStore;
use Vizyon\Feature\Popup\Service\PublishedPopups;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$directory = sys_get_temp_dir() . '/vizyon-long-text-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
putenv('DATABASE_WRITE_URL=sqlite:///:memory:');
$app = authIsolateRuntime(require dirname(__DIR__) . '/bootstrap.php'); $container = $app->getContainer();
$container->extend(SessionStore::class)->setConcrete(new MemorySession());
$container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($directory . '/limits'));
$container->extend(RoutingSnapshotStore::class)->setConcrete(new RoutingSnapshotStore($directory . '/routing'));
$container->extend(ContentCatalog::class)->setConcrete(new ContentCatalog($directory . '/cms.json'));
$manager = $container->get(EntityManagerInterface::class);
(new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
$field = ['type' => 'text', 'label' => 'Long text', 'order' => 0, 'multiline' => true, 'validation' => ['maxLength' => 500000]];
$config = ['schemaVersion' => 1, 'revision' => 'long-text', 'general' => ['text' => $field], 'content' => [
    'home' => ['label' => 'Home', 'order' => 0, 'path' => '/', 'title' => $field,
        'sections' => ['hero' => ['label' => 'Hero', 'order' => 0, 'elements' => ['text' => $field]]],
        'blog' => ['topic' => 'long_text', 'elements' => ['text' => $field]]],
], 'popups' => ['notice' => ['label' => 'Notice', 'order' => 0, 'elements' => ['text' => $field]]]];
file_put_contents($directory . '/cms.json', json_encode($config, JSON_THROW_ON_ERROR));
$text = str_repeat('😀', 500000);
$send = static function (string $url, array $body, array $headers) use ($app): array {
    $request = (new ServerRequestFactory())->createServerRequest('POST', $url)
        ->withParsedBody(['payload' => json_encode($body, JSON_THROW_ON_ERROR)]);
    foreach ($headers as $name => $value) $request = $request->withHeader($name, $value);
    $response = $app->handle($request);
    return [$response->getStatusCode(), json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR)];
};
try {
    [, $session] = authRequest($app, 'GET', '/api/v1/auth/session'); $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    $admin = ['username' => 'long-text', 'password' => 'long-text-test-password', 'fullName' => 'Long Text'];
    authRequest($app, 'POST', '/api/v1/auth/setup', $admin, $csrf);
    [, $session] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf); $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    authRequest($app, 'POST', '/api/v1/admin/general/presentation', ['language' => 'de-DE', 'languages' => ['de-DE'], 'timezone' => '', 'dateFormat' => '', 'timeFormat' => ''], $csrf);
    [$status, $page] = authRequest($app, 'GET', '/api/v1/admin/content/home');
    authCheck($status === 200, 'Large text config must load: ' . json_encode($page));
    $hash = $page['data']['schemaHash']; $tokens = ['version' => 0, 'schemaHash' => $hash];
    $section = '/api/v1/admin/content/home/sections/hero';
    [$status] = $send($section, [...$tokens, 'elements' => ['text' => $text]], $csrf);
    authCheck($status === 200, 'Multipart sections must accept escaped 500,000-character Unicode text.');
    $reader = $container->get(CmsReader::class);
    authCheck($reader->page('home', 'de-DE')['sections']['hero']['text'] === $text, 'Section text must be immediately public without truncation.');
    [$status, $page] = authRequest($app, 'GET', '/api/v1/admin/content/home');
    [$status] = authRequest($app, 'POST', '/api/v1/admin/content/home', [...$tokens, 'version' => $page['data']['values']['version'], 'title' => $text, 'seo' => []], $csrf);
    authCheck($status === 200 && $reader->page('home', 'de-DE')['title'] === $text, 'Long metadata must survive saving.');
    [$status] = $send('/api/v1/admin/general/content', [...$tokens, 'elements' => ['text' => $text]], $csrf);
    authCheck($status === 200 && $reader->generalContent('de-DE')['elements']['text'] === $text, 'Long general content must save and read unchanged.');
    [$status, $post] = $send('/api/v1/admin/content/home/blog', [...$tokens, 'body' => 'Post body', 'elements' => ['text' => $text]], $csrf);
    authCheck($status === 200 && $post['data']['post']['elements']['text'] === $text, 'Configured blog fields must accept long text independently of the editor limit.');
    [$status, $campaign] = $send('/api/v1/admin/popups', [...$tokens, 'template' => 'notice', 'name' => 'Notice', 'pageKeys' => ['home'],
        'startsAt' => null, 'endsAt' => null, 'priority' => 0, 'delay' => 0, 'elements' => ['text' => $text]], $csrf);
    authCheck($status === 200 && $campaign['data']['campaign']['elements']['text'] === $text, 'Long popup fields must save without truncation.');
    $popupElements = (array) $container->get(PublishedPopups::class)->forPage('home', 'de-DE')['elements'];
    authCheck($popupElements['text'] === $text, 'Long popup text must be immediately public.');
    [, $page] = authRequest($app, 'GET', '/api/v1/admin/content/home');
    $tokens['version'] = $page['data']['values']['version'];
    [$status, $error] = $send($section, [...$tokens, 'elements' => ['text' => $text . 'a']], $csrf);
    authCheck($status === 422 && isset($error['error']['fields']['elements.text']), 'Over-limit text must return an exact field error.');
    $manager->clear();
    authCheck($reader->page('home', 'de-DE')['sections']['hero']['text'] === $text, 'Rejected oversized text must not overwrite persisted public content.');
    [$status] = $send($section, [...$tokens, 'elements' => ['text' => str_repeat('a', 8388609)]], $csrf);
    authCheck($status === 422, 'Multipart content must remain bounded at 8 MiB.');
    echo "Long-text HTTP: 500,000 emojis in sections, metadata, general, blog fields and popups; public reads, field errors and payload bounds passed.\n";
} finally {
    $manager->getConnection()->close();
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) { if ($file->isDir()) rmdir($file->getPathname()); else unlink($file->getPathname()); } rmdir($directory);
}
