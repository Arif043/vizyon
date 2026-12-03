<?php

declare(strict_types=1);

use Doctrine\ORM\{EntityManagerInterface, Tools\SchemaTool};
use Vizyon\Feature\Auth\Model\{User, UserGroup};
use Vizyon\Feature\Auth\Service\{SessionStore, LoginRateLimiter};
use Vizyon\Feature\Blog\Model\{BlogComment, BlogPost, CommentInput};
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\Localization\Service\RoutingSnapshotStore;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$directory = sys_get_temp_dir() . '/vizyon-permissions-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
putenv('DATABASE_WRITE_URL=sqlite:///:memory:');
$app = authIsolateRuntime(require dirname(__DIR__) . '/bootstrap.php'); $container = $app->getContainer();
$session = new MemorySession(); $container->extend(SessionStore::class)->setConcrete($session);
$container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($directory . '/limits'));
$container->extend(RoutingSnapshotStore::class)->setConcrete(new RoutingSnapshotStore($directory . '/routing'));
$container->extend(ContentCatalog::class)->setConcrete(new ContentCatalog($directory . '/cms.json'));
$manager = $container->get(EntityManagerInterface::class);
(new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
$config = ['schemaVersion' => 1, 'revision' => 'permissions', 'general' => [], 'content' => [
    'journal' => ['label' => 'Journal', 'order' => 0, 'path' => '/journal', 'sections' => [
        'hero' => ['label' => 'Hero', 'order' => 0, 'elements' => []]], 'blog' => ['topic' => 'journal']],
    'home' => ['label' => 'Home', 'order' => 1, 'path' => '/', 'sections' => []],
], 'popups' => []];
file_put_contents($directory . '/cms.json', json_encode($config));
try {
    [, $initial] = authRequest($app, 'GET', '/api/v1/auth/session'); $csrf = ['X-CSRF-Token' => $initial['data']['csrfToken']];
    $admin = ['username' => 'permissions', 'password' => 'permissions-password', 'fullName' => 'Permission Admin'];
    authRequest($app, 'POST', '/api/v1/auth/setup', $admin, $csrf);
    [, $login] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf); $csrf = ['X-CSRF-Token' => $login['data']['csrfToken']];
    authRequest($app, 'POST', '/api/v1/admin/general/presentation', ['language' => 'de-DE', 'languages' => ['de-DE'], 'timezone' => '', 'dateFormat' => '', 'timeFormat' => ''], $csrf);
    [, $context] = authRequest($app, 'GET', '/api/v1/admin/content/journal'); $hash = $context['data']['schemaHash'];
    $blog = '/api/v1/posts'; $collection = $blog . '?pageKey=journal';
    [, $saved] = authRequest($app, 'POST', $collection, ['version' => 0, 'schemaHash' => $hash, 'body' => 'Private editorial draft'], $csrf);
    $id = $saved['data']['post']['id'];
    foreach (UserGroup::cases() as $group) {
        $actor = new User($group->value, 'unused', $group); $manager->persist($actor); $manager->flush();
        $session->set('user_id', $actor->getId()); $session->set('last_activity', time());
        authCheck(!$actor->can('unknown'), 'Unknown capabilities must default to denied.');
        [$status, $overview] = authRequest($app, 'GET', '/api/v1/admin/content');
        authCheck($status === 200 && count($overview['data']['pages']) === ($actor->isAdmin() ? 2 : 1), 'Only administrators browse non-blog pages.');
        [, $page] = authRequest($app, 'GET', '/api/v1/admin/content/journal');
        authCheck($page['data']['canEdit'] === $actor->isAdmin() && $page['data']['canEditPosts'] === ($group !== UserGroup::Moderator), 'Page and post capabilities must be independent.');
        if (!$actor->isAdmin()) authCheck($page['data']['sections'] === [] && $page['data']['media'] === [], 'Restricted navigation must not expose page drafts or media.');
        [, $post] = authRequest($app, 'GET', "$blog/$id");
        authCheck(isset($post['data']['post']['body']) === ($group !== UserGroup::Moderator), 'Moderators receive comment context, never editor bodies.');
        $adminPaths = ['/api/v1/admin/users', '/api/v1/admin/statistics', '/api/v1/admin/popups', '/api/v1/admin/general/content'];
        foreach ($adminPaths as $path) {
            [$status] = authRequest($app, 'GET', $path);
            authCheck($status === ($actor->isAdmin() ? 200 : 403), "$path must enforce administrator access for {$group->value}.");
        }
        if (!$actor->isAdmin()) {
            foreach (['/api/v1/admin/content/journal', '/api/v1/admin/content/journal/sections/hero', '/api/v1/admin/popups',
                '/api/v1/admin/general', '/api/v1/admin/general/seo', '/api/v1/admin/general/presentation', '/api/v1/admin/general/content', '/api/v1/admin/users'] as $path) {
                [$status] = authRequest($app, 'POST', $path, ['version' => 0], $csrf);
                authCheck($status === 403, "Forged writes to $path must fail for {$group->value}.");
            }
        }
        [$status, $created] = authRequest($app, 'POST', $collection, ['version' => 0, 'schemaHash' => $hash, 'body' => 'Role-specific post'], $csrf);
        authCheck($status === ($group === UserGroup::Moderator ? 403 : 201), 'Only administrators and editors may create posts.');
        if ($group !== UserGroup::Moderator) {
            $createdPost = $created['data']['post'];
            foreach (['publish', 'unpublish', 'delete'] as $action) {
                [$status, $transition] = authRequest($app, 'POST', "$blog/{$createdPost['id']}/$action", ['version' => $createdPost['version'], 'schemaHash' => $hash], $csrf);
                authCheck($status === 200, "{$group->value} must retain post $action permissions.");
                if ($action !== 'delete') $createdPost = $transition['data']['post'];
            }
        } else {
            foreach (['', '/publish', '/unpublish', '/delete'] as $action) {
                [$status] = authRequest($app, 'POST', "$blog/$id$action", ['version' => 1, 'schemaHash' => $hash], $csrf);
                authCheck($status === 403, 'Moderators cannot mutate or publish posts via direct requests.');
            }
        }
        $post = $manager->find(BlogPost::class, $id);
        $comment = new BlogComment($post, CommentInput::fromInput(['authorName' => 'Visitor', 'body' => 'Moderate me', 'requestId' => bin2hex(random_bytes(16))]));
        $manager->persist($comment); $manager->flush(); $commentId = $comment->toArray(true)['id'];
        $comments = "$blog/$id/comments";
        [, $queue] = authRequest($app, 'GET', $comments);
        authCheck($queue['data']['canConfigure'] === ($group !== UserGroup::Moderator), 'Moderation and configuration are separate capabilities.');
        [$status] = authRequest($app, 'POST', "$comments/$commentId/approve", ['version' => $comment->version(), 'schemaHash' => $hash], $csrf);
        authCheck($status === 200, "{$group->value} must be able to approve comments.");
        [$status] = authRequest($app, 'POST', "$comments/settings", ['version' => $post->version(), 'schemaHash' => $hash, 'commentMode' => 'moderated'], $csrf);
        authCheck($status === ($group === UserGroup::Moderator ? 403 : 200), 'Moderators cannot change comment acceptance settings.');
        if ($group === UserGroup::Editor) {
            $actor->changeGroup(UserGroup::Moderator); $manager->flush();
            [$status] = authRequest($app, 'POST', $collection, ['version' => 0, 'schemaHash' => $hash, 'body' => 'Denied after demotion'], $csrf);
            authCheck($status === 403, 'Existing sessions must lose editor rights immediately after demotion.');
        }
    }
    echo "Role capability matrix: administrator-only areas, editor posts, moderation, private drafts and immediate demotion passed.\n";
} finally {
    $manager->getConnection()->close();
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) { if ($file->isDir()) rmdir($file->getPathname()); else unlink($file->getPathname()); } rmdir($directory);
}
