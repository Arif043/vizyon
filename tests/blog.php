<?php

declare(strict_types=1);

use Doctrine\ORM\{EntityManagerInterface, Tools\SchemaTool};
use Vizyon\Feature\Auth\Service\{SessionStore, LoginRateLimiter};
use Vizyon\Feature\Blog\Model\{BlogDefinition, BlogPost};
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\Localization\Service\RoutingSnapshotStore;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$directory = sys_get_temp_dir() . '/vizyon-blog-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
putenv('DATABASE_WRITE_URL=sqlite:///:memory:');
$app = authIsolateRuntime(require dirname(__DIR__) . '/bootstrap.php'); $container = $app->getContainer();
$container->extend(SessionStore::class)->setConcrete(new MemorySession());
$container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($directory . '/limits'));
$container->extend(RoutingSnapshotStore::class)->setConcrete(new RoutingSnapshotStore($directory . '/routing'));
$container->extend(ContentCatalog::class)->setConcrete(new ContentCatalog($directory . '/cms.json'));
$manager = $container->get(EntityManagerInterface::class);
(new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
$config = ['schemaVersion' => 1, 'revision' => 'blog-test', 'general' => [], 'content' => [
    'journal' => ['label' => 'Journal', 'order' => 0, 'path' => '/journal', 'sections' => [], 'blog' => ['topic' => 'garden', 'label' => 'Gartenblog', 'elements' => [
        'title' => ['type' => 'text', 'label' => 'Titel', 'order' => 0, 'validation' => ['maxLength' => 200]],
        'excerpt' => ['type' => 'text', 'label' => 'Teaser', 'order' => 1, 'validation' => ['maxLength' => 500]],
    ]]],
    'child' => ['label' => 'Unterseite', 'order' => 1, 'path' => '/leistungen/pflege', 'sections' => [], 'blog' => ['topic' => 'garden']],
    'home' => ['label' => 'Startseite', 'order' => 2, 'path' => '/', 'sections' => []],
]];
$write = fn () => file_put_contents($directory . '/cms.json', json_encode($config));
$write();
$url = '/api/v1/posts'; $collection = $url . '?pageKey=journal';
try {
    [$status] = authRequest($app, 'GET', $collection); authCheck($status === 401, 'Anonymous draft reads must fail.');
    [, $session] = authRequest($app, 'GET', '/api/v1/auth/session'); $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    $admin = ['username' => 'blog', 'password' => 'blog-password-123', 'fullName' => 'Blog Admin'];
    authRequest($app, 'POST', '/api/v1/auth/setup', $admin, $csrf);
    [, $session] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf); $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    authRequest($app, 'POST', '/api/v1/admin/general/presentation', ['language' => 'de-DE', 'languages' => ['de-DE', 'en-GB'], 'timezone' => '', 'dateFormat' => '', 'timeFormat' => ''], $csrf);
    [$status, $body] = authRequest($app, 'GET', $collection);
    authCheck($status === 200 && $body['data']['posts'] === [] && $body['data']['total'] === 0, 'Empty blogs expose no invented posts.');
    [, $page] = authRequest($app, 'GET', '/api/v1/admin/content/journal');
    authCheck($page['data']['blog']['topic'] === 'garden' && $page['data']['sectionCount'] === 0, 'Blog is independent and must not count as a page section.');
    $input = ['schemaHash' => $body['data']['schemaHash'], 'version' => 0, 'elements' => ['title' => 'Gartenpflege', 'excerpt' => 'Einleitung'], 'body' => "Erster Absatz\n\nZweiter Absatz"];
    [$status] = authRequest($app, 'POST', $collection, $input); authCheck($status === 403, 'All post writes need CSRF.');
    foreach (['title' => str_repeat('a', 201), 'body' => '<script>alert(1)</script>', 'excerpt' => str_repeat('a', 501)] as $field => $value) {
        $bad = $field === 'body' ? [...$input, 'body' => $value] : [...$input, 'elements' => [...$input['elements'], $field => $value]];
        [$status, $error] = authRequest($app, 'POST', $collection, $bad, $csrf);
        authCheck($status === 422 && isset($error['error']['fields'][$field === 'body' ? $field : 'elements.' . $field]), 'Invalid post fields need linked errors.');
    }
    [$status] = authRequest($app, 'POST', $collection, [...$input, 'schemaHash' => 'outdated'], $csrf); authCheck($status === 409, 'Outdated config must fail before writing.');
    [$status, $saved] = authRequest($app, 'POST', $collection, $input, $csrf);
    authCheck($status === 201 && $saved['data']['post']['version'] === 1, 'Admin creates a scoped draft.');
    $id = $saved['data']['post']['id'];
    $manager->clear();
    [, $loaded] = authRequest($app, 'GET', $url . '/' . $id);
    authCheck($loaded['data']['post']['body'] === $input['body'], 'Draft text survives real ORM hydration.');
    [, $listing] = authRequest($app, 'GET', $collection);
    authCheck(count($listing['data']['posts']) === 1 && !isset($listing['data']['posts'][0]['body']), 'Lists never load full post bodies.');
    [, $english] = authRequest($app, 'GET', $collection . '&locale=en-GB'); authCheck($english['data']['posts'] === [], 'Language drafts remain isolated.');
    [, $next] = authRequest($app, 'GET', $collection . '&offset=50'); authCheck($next['data']['posts'] === [] && $next['data']['total'] === 1, 'Pagination must retain the scoped total.');
    [$status] = authRequest($app, 'GET', $collection . '&offset=-1'); authCheck($status === 422, 'Reject invalid pagination.');
    foreach ([$url . '/' . $id . '?locale=en-GB', $url . '/' . $id . '?pageKey=child', $url . '?pageKey=home'] as $path) {
        [$status] = authRequest($app, 'GET', $path); authCheck($status === 404, 'Page/topic/language boundaries must prevent access.');
    }
    $moderator = ['username' => 'blog-moderator', 'password' => 'blog-password-123', 'fullName' => 'Blog Moderator', 'group' => 'moderator'];
    $editor = [...$moderator, 'username' => 'blog-editor', 'group' => 'editor'];
    authRequest($app, 'POST', '/api/v1/admin/users', $moderator, $csrf); authRequest($app, 'POST', '/api/v1/admin/users', $editor, $csrf);
    [, $session] = authRequest($app, 'POST', '/api/v1/auth/login', $moderator, $csrf); $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    [$status, $read] = authRequest($app, 'GET', $collection); authCheck($status === 200 && !$read['data']['canEdit'], 'Moderators have read-only post access.');
    [$status] = authRequest($app, 'POST', $collection, $input, $csrf); authCheck($status === 403, 'Moderators cannot create posts.');
    [$status] = authRequest($app, 'POST', $url . '/' . $id, [...$input, 'version' => 1], $csrf); authCheck($status === 403, 'Moderators cannot update posts.');
    [$status] = authRequest($app, 'POST', $url . '/' . $id . '/delete', ['schemaHash' => $input['schemaHash'], 'version' => 1], $csrf); authCheck($status === 403, 'Moderators cannot delete posts.');
    [, $session] = authRequest($app, 'POST', '/api/v1/auth/login', $editor, $csrf); $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    $delta = ['ops' => [['insert' => 'Formatiert', 'attributes' => ['bold' => true]], ['insert' => "\n"]]];
    [$status, $saved] = authRequest($app, 'POST', $url . '/' . $id, [...$input, 'version' => 1, 'elements' => [...$input['elements'], 'title' => 'Aktualisiert'], 'bodyDelta' => $delta], $csrf);
    authCheck($status === 200 && $saved['data']['post']['version'] === 2, 'Editors update drafts with optimistic versions.');
    $manager->clear();
    [, $formatted] = authRequest($app, 'GET', $url . '/' . $id);
    authCheck($formatted['data']['post']['bodyDelta'] === $delta && $formatted['data']['post']['body'] === 'Formatiert', 'Rich formatting and derived plain text must survive a real ORM reload.');
    $config['content']['journal']['blog']['topic'] = 'renamed'; $write = fn () => file_put_contents($directory . '/cms.json', json_encode($config)); $write();
    [$status] = authRequest($app, 'GET', $url . '/' . $id); authCheck($status === 404, 'Renaming topics never reassigns old posts.');
    $config['content']['journal']['blog']['topic'] = 'garden'; file_put_contents($directory . '/cms.json', json_encode($config));
    [$status] = authRequest($app, 'POST', $url . '/' . $id . '/delete', ['schemaHash' => $input['schemaHash'], 'version' => 2], $csrf);
    authCheck($status === 200 && $manager->getRepository(BlogPost::class)->count([]) === 0, 'Editors explicitly delete a versioned post.');
    [$status, $saved] = authRequest($app, 'POST', $collection, $input, $csrf);
    [$status] = authRequest($app, 'POST', $url . '/' . $saved['data']['post']['id'], $input, $csrf);
    authCheck($status === 409, 'Stale post updates never overwrite saved content.');
    authCheck(BlogDefinition::forPage('legacy', ['posts' => ['enabled' => true]])['topic'] === 'legacy', 'Legacy posts config remains supported.');
    echo "Blog configuration, nested page paths, CRUD, locales, roles, CSRF and optimistic conflicts passed.\n";
} finally {
    $manager->getConnection()->close();
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) { if ($file->isDir()) rmdir($file->getPathname()); else unlink($file->getPathname()); } rmdir($directory);
}
