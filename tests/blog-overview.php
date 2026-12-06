<?php

declare(strict_types=1);

use Doctrine\ORM\{EntityManagerInterface, Tools\SchemaTool};
use Vizyon\Feature\Auth\Service\{SessionStore, LoginRateLimiter};
use Vizyon\Feature\Blog\Model\{BlogComment, BlogPost, CommentInput};
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\Localization\Service\RoutingSnapshotStore;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$directory = sys_get_temp_dir() . '/vizyon-blog-overview-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
putenv('DATABASE_WRITE_URL=sqlite:///:memory:');
$app = authIsolateRuntime(require dirname(__DIR__) . '/bootstrap.php'); $container = $app->getContainer();
$container->extend(SessionStore::class)->setConcrete(new MemorySession());
$container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($directory . '/limits'));
$container->extend(RoutingSnapshotStore::class)->setConcrete(new RoutingSnapshotStore($directory . '/routing'));
$container->extend(ContentCatalog::class)->setConcrete(new ContentCatalog($directory . '/cms.json'));
$manager = $container->get(EntityManagerInterface::class);
(new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
$title = ['title' => ['type' => 'text', 'label' => 'Titel', 'order' => 0]];
file_put_contents($directory . '/cms.json', json_encode(['schemaVersion' => 1, 'revision' => 'overview', 'general' => [], 'content' => [
    'journal' => ['label' => 'Journal', 'order' => 0, 'path' => '/journal', 'sections' => [], 'blog' => ['topic' => 'garden', 'label' => 'Gartenblog', 'elements' => $title]],
    'news' => ['label' => 'Aktuelles', 'order' => 1, 'path' => '/aktuelles', 'sections' => [], 'blog' => ['topic' => 'news', 'label' => 'Neuigkeiten', 'elements' => $title]],
    'home' => ['label' => 'Startseite', 'order' => 2, 'path' => '/', 'sections' => []],
]]));
$url = '/api/v1/blogs/overview';
try {
    [$status] = authRequest($app, 'GET', $url); authCheck($status === 401, 'Anonymous overview reads must fail.');
    [, $session] = authRequest($app, 'GET', '/api/v1/auth/session'); $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    $admin = ['username' => 'overview', 'password' => 'overview-password-123', 'fullName' => 'Overview Admin'];
    authRequest($app, 'POST', '/api/v1/auth/setup', $admin, $csrf);
    [, $session] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf); $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    authRequest($app, 'POST', '/api/v1/admin/general/presentation', ['language' => 'de-DE', 'languages' => ['de-DE', 'en-GB'], 'timezone' => '', 'dateFormat' => '', 'timeFormat' => ''], $csrf);
    [$status, $empty] = authRequest($app, 'GET', $url);
    authCheck($status === 200 && count($empty['data']['blogs']) === 2 && $empty['data']['recent'] === [], 'Only pages with a blog appear, without invented posts.');
    authCheck($empty['data']['blogs'][0]['total'] === 0 && $empty['data']['blogs'][0]['updatedAt'] === null && $empty['data']['blogs'][0]['pendingComments'] === 0, 'Empty blogs report zero counts.');
    [, $page] = authRequest($app, 'GET', '/api/v1/posts?pageKey=journal'); $hash = $page['data']['schemaHash'];
    $create = fn (string $key, string $name) => authRequest($app, 'POST', '/api/v1/posts?pageKey=' . $key, ['schemaHash' => $hash, 'version' => 0, 'elements' => ['title' => $name], 'body' => 'Text'], $csrf)[1]['data']['post'];
    $first = $create('journal', 'Rosen schneiden'); $create('journal', 'Rasen säen'); $create('news', 'Neue Öffnungszeiten');
    authRequest($app, 'POST', '/api/v1/posts/' . $first['id'] . '/unpublish', [], $csrf);
    authRequest($app, 'POST', '/api/v1/posts?pageKey=journal&locale=en-GB', ['schemaHash' => $hash, 'version' => 0, 'elements' => ['title' => 'Roses'], 'body' => 'Text'], $csrf);
    $post = $manager->find(BlogPost::class, $first['id']);
    $manager->persist(new BlogComment($post, CommentInput::fromInput(['authorName' => 'Anna', 'body' => 'Danke!', 'requestId' => str_repeat('b', 32)])));
    $manager->flush(); $manager->clear();
    [$status, $body] = authRequest($app, 'GET', $url); $blogs = array_column($body['data']['blogs'], null, 'pageKey');
    authCheck($status === 200 && $body['data']['locale'] === 'de-DE', 'Overview reports its content language.');
    authCheck($blogs['journal']['total'] === 2 && $blogs['journal']['published'] === 1 && $blogs['news']['total'] === 1, 'Counts are per blog and language.');
    authCheck($blogs['journal']['pendingComments'] === 1 && $blogs['news']['pendingComments'] === 0, 'Pending comments are counted per blog.');
    authCheck($blogs['journal']['label'] === 'Gartenblog' && $blogs['journal']['pageLabel'] === 'Journal' && $blogs['journal']['path'] === '/journal' && $blogs['journal']['canCreatePosts'], 'Blogs carry their page context.');
    authCheck(count($body['data']['recent']) === 3 && !isset($body['data']['recent'][0]['body']), 'Recent posts span all blogs and never load bodies.');
    $dates = array_column($body['data']['recent'], 'updatedAt'); $sorted = $dates; rsort($sorted);
    authCheck($dates === $sorted && in_array('draft', array_column($body['data']['recent'], 'status'), true), 'Most recently changed posts come first, hidden ones included.');
    [, $english] = authRequest($app, 'GET', $url . '?locale=en-GB'); $blogs = array_column($english['data']['blogs'], null, 'pageKey');
    authCheck($blogs['journal']['total'] === 1 && $blogs['news']['total'] === 0 && $blogs['journal']['pendingComments'] === 0, 'Languages stay isolated.');
    [$status] = authRequest($app, 'GET', $url . '?locale=../x'); authCheck($status === 422, 'Reject invalid locales.');
    $moderator = ['username' => 'overview-moderator', 'password' => 'overview-password-123', 'fullName' => 'Moderator', 'group' => 'moderator'];
    authRequest($app, 'POST', '/api/v1/admin/users', $moderator, $csrf);
    [, $session] = authRequest($app, 'POST', '/api/v1/auth/login', $moderator, $csrf);
    [$status, $read] = authRequest($app, 'GET', $url); $blogs = array_column($read['data']['blogs'], null, 'pageKey');
    authCheck($status === 200 && !$blogs['journal']['canCreatePosts'] && $blogs['journal']['pendingComments'] === 1, 'Moderators see counts but cannot create posts.');
    echo "Blog overview counts, recent posts, comments, languages and roles passed.\n";
} finally {
    $manager->getConnection()->close();
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) { if ($file->isDir()) rmdir($file->getPathname()); else unlink($file->getPathname()); } rmdir($directory);
}
