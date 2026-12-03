<?php

declare(strict_types=1);

use Doctrine\ORM\{EntityManagerInterface, Tools\SchemaTool};
use Vizyon\Feature\Auth\Service\{SessionStore, LoginRateLimiter};
use Vizyon\Feature\Blog\Service\PublishedBlog;
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\Localization\Service\RoutingSnapshotStore;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$directory = sys_get_temp_dir() . '/vizyon-publication-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
putenv('DATABASE_WRITE_URL=sqlite:///:memory:');
$app = authIsolateRuntime(require dirname(__DIR__) . '/bootstrap.php'); $container = $app->getContainer();
$container->extend(SessionStore::class)->setConcrete(new MemorySession());
$container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($directory . '/limits'));
$container->extend(RoutingSnapshotStore::class)->setConcrete(new RoutingSnapshotStore($directory . '/routing'));
$container->extend(ContentCatalog::class)->setConcrete(new ContentCatalog($directory . '/cms.json'));
$manager = $container->get(EntityManagerInterface::class);
(new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
$config = ['schemaVersion' => 1, 'revision' => 'publish', 'general' => [], 'content' => [
    'journal' => ['label' => 'Blog', 'order' => 0, 'path' => '/', 'sections' => [], 'blog' => ['topic' => 'garden', 'elements' => [
        'name' => ['type' => 'text', 'label' => 'Name', 'order' => 0, 'required' => true],
    ]]],
    'child' => ['label' => 'Child', 'order' => 1, 'path' => '/child', 'sections' => [], 'blog' => ['topic' => 'garden']],
]];
file_put_contents($directory . '/cms.json', json_encode($config));
$url = '/api/v1/posts'; $collection = $url . '?pageKey=journal';
$feed = $container->get(PublishedBlog::class);
try {
    [, $session] = authRequest($app, 'GET', '/api/v1/auth/session'); $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    $admin = ['username' => 'publish', 'password' => 'publication-password', 'fullName' => 'Publication Admin'];
    authRequest($app, 'POST', '/api/v1/auth/setup', $admin, $csrf);
    [, $session] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf); $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    authRequest($app, 'POST', '/api/v1/admin/general/presentation', ['language' => 'de-DE', 'languages' => ['de-DE', 'en-GB'], 'timezone' => '', 'dateFormat' => '', 'timeFormat' => ''], $csrf);
    [, $context] = authRequest($app, 'GET', $collection); $hash = $context['data']['schemaHash'];
    $input = ['version' => 0, 'schemaHash' => $hash, 'body' => '', 'elements' => ['name' => null]];
    [$status, $error] = authRequest($app, 'POST', $collection, $input, $csrf);
    authCheck($status === 422 && isset($error['error']['fields']['body'], $error['error']['fields']['elements.name']), 'Saving must validate required body and configured values.');
    [, $saved] = authRequest($app, 'POST', $collection, [...$input, 'body' => 'Original live text', 'elements' => ['name' => 'Live heading']], $csrf); $post = $saved['data']['post']; $id = $post['id'];
    $tokens = fn () => ['schemaHash' => $hash, 'version' => $post['version']];
    authCheck($post['status'] === 'published' && count($feed->posts('journal', 'de-DE')) === 1, 'Saving must immediately create the public post.');
    [$status] = authRequest($app, 'POST', $url . '/' . $id . '/publish', $tokens()); authCheck($status === 403, 'Publishing requires CSRF.');
    [$status, $error] = authRequest($app, 'POST', $url . '/' . $id . '/publish', $tokens(), $csrf);
    authCheck($status === 200, 'The compatibility publication endpoint remains supported.');
    $post = $error['data']['post'];
    $tokens = fn () => ['schemaHash' => $hash, 'version' => $post['version']];
    [, $saved] = authRequest($app, 'POST', $url . '/' . $id, [...$input, ...$tokens(), 'body' => 'Original live text', 'elements' => ['name' => 'Live heading']], $csrf);
    $post = $saved['data']['post']; $tokens = fn () => ['schemaHash' => $hash, 'version' => $post['version']];
    [$status] = authRequest($app, 'POST', $url . '/' . $id . '/publish', [...$tokens(), 'schemaHash' => 'old'], $csrf); authCheck($status === 409, 'Config tokens protect publication.');
    foreach ([$url . '/' . $id . '/publish?locale=en-GB', $url . '/' . $id . '/publish?pageKey=child'] as $target) {
        [$status] = authRequest($app, 'POST', $target, $tokens(), $csrf); authCheck($status === 404, 'Cannot publish another page or locale.');
    }
    [, $saved] = authRequest($app, 'POST', $url . '/' . $id . '/publish', $tokens(), $csrf); $post = $saved['data']['post'];
    authCheck($post['status'] === 'published' && !$post['hasUnpublishedChanges'], 'Publish reports the current live snapshot.');
    $live = $feed->posts('journal', 'de-DE');
    authCheck(count($live) === 1 && $live[0]['body'] === 'Original live text' && !isset($live[0]['version']), 'Website feed contains only live content.');
    authCheck($feed->posts('journal', 'en-GB') === [] && $feed->posts('child', 'de-DE') === [], 'Live reads remain locale and page isolated.');
    $tokens = fn () => ['schemaHash' => $hash, 'version' => $post['version']];
    [, $saved] = authRequest($app, 'POST', $url . '/' . $id, [...$input, ...$tokens(), 'body' => 'Private revision', 'elements' => ['name' => 'Private heading']], $csrf); $post = $saved['data']['post'];
    authCheck(!$post['hasUnpublishedChanges'] && $feed->posts('journal', 'de-DE')[0]['body'] === 'Private revision', 'Saving updates the public post without a second action.');
    [$status] = authRequest($app, 'POST', $url . '/' . $id . '/publish', ['schemaHash' => $hash, 'version' => 1], $csrf); authCheck($status === 409, 'Stale publications fail without overwriting live content.');
    $tokens = fn () => ['schemaHash' => $hash, 'version' => $post['version']];
    [, $saved] = authRequest($app, 'POST', $url . '/' . $id . '/publish', $tokens(), $csrf); $post = $saved['data']['post'];
    authCheck($feed->posts('journal', 'de-DE')[0]['body'] === 'Private revision', 'Explicit re-publication updates live content.');
    $tokens = fn () => ['schemaHash' => $hash, 'version' => $post['version']];
    [, $saved] = authRequest($app, 'POST', $url . '/' . $id . '/unpublish', $tokens(), $csrf); $post = $saved['data']['post'];
    authCheck($post['status'] === 'draft' && $post['body'] === 'Private revision' && $feed->posts('journal', 'de-DE') === [], 'Withdrawal hides live content without removing the draft.');
    $moderator = [...$admin, 'username' => 'publish-mod', 'group' => 'moderator'];
    authRequest($app, 'POST', '/api/v1/admin/users', $moderator, $csrf);
    [, $session] = authRequest($app, 'POST', '/api/v1/auth/login', $moderator, $csrf); $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    foreach (['publish', 'unpublish'] as $action) {
        [$status] = authRequest($app, 'POST', $url . '/' . $id . '/' . $action, ['schemaHash' => $hash, 'version' => $post['version']], $csrf);
        authCheck($status === 403, 'Moderators cannot change publication state.');
    }
    $rules = ['count' => ['type' => 'number', 'required' => true], 'items' => ['type' => 'container', 'repeatable' => true, 'minInstances' => 1,
        'elements' => ['text' => ['type' => 'text', 'required' => true]]], 'gallery' => ['type' => 'image_series', 'validation' => ['minItems' => 1]]];
    try {
        Vizyon\Feature\Blog\Model\PublicationRules::check($rules, ['count' => 0, 'items' => [['id' => 'row', 'elements' => ['text' => null]]], 'gallery' => []], 'Body');
        throw new RuntimeException('Nested publication requirements must reject empty content.');
    } catch (Vizyon\Shared\Http\ApiException $error) {
        authCheck(isset($error->fields['elements.items.row.elements.text'], $error->fields['elements.gallery']) && !isset($error->fields['elements.count']), 'Required nested fields and gallery minimums must be validated without rejecting numeric zero.');
    }
    echo "Blog publication: completeness, snapshots, updates, withdrawal, roles, CSRF, conflicts and isolated website feed passed.\n";
} finally {
    $manager->getConnection()->close();
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) { if ($file->isDir()) rmdir($file->getPathname()); else unlink($file->getPathname()); } rmdir($directory);
}
