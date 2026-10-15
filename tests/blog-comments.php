<?php

declare(strict_types=1);

use Doctrine\ORM\{EntityManagerInterface, Tools\SchemaTool};
use Slim\Psr7\Factory\ServerRequestFactory;
use Vizyon\Feature\Auth\Service\{SessionStore, LoginRateLimiter};
use Vizyon\Feature\Blog\Model\BlogComment;
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\Localization\Service\RoutingSnapshotStore;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$directory = sys_get_temp_dir() . '/vizyon-comments-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
putenv('DATABASE_URL=sqlite:///:memory:'); putenv('COMMENT_LIMITS_DIRECTORY=' . $directory . '/limits');
$app = require dirname(__DIR__) . '/bootstrap.php'; $container = $app->getContainer();
$container->extend(SessionStore::class)->setConcrete(new MemorySession());
$container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($directory . '/auth'));
$container->extend(RoutingSnapshotStore::class)->setConcrete(new RoutingSnapshotStore($directory . '/routing'));
$container->extend(ContentCatalog::class)->setConcrete(new ContentCatalog($directory . '/cms.json'));
$manager = $container->get(EntityManagerInterface::class); (new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
$config = ['schemaVersion' => 1, 'revision' => 'comments', 'general' => [], 'content' => [
    'journal' => ['label' => 'Blog', 'order' => 0, 'path' => '/', 'sections' => [], 'blog' => ['topic' => 'garden', 'commentsEnabled' => true]],
    'other' => ['label' => 'Other', 'order' => 1, 'path' => '/other', 'sections' => [], 'blog' => ['topic' => 'garden']],
]];
file_put_contents($directory . '/cms.json', json_encode($config));
$send = static function (string $method, string $url, ?array $body = null, ?string $token = null, string $ip = '127.0.0.1') use ($app): array {
    $request = (new ServerRequestFactory())->createServerRequest($method, $url, ['REMOTE_ADDR' => $ip]);
    if ($body !== null) $request = $request->withParsedBody($body);
    if ($token !== null) $request = $request->withHeader('X-CSRF-Token', $token);
    $response = $app->handle($request); return [$response->getStatusCode(), json_decode((string) $response->getBody(), true), $response];
};
try {
    [, $session] = $send('GET', '/api/v1/auth/session'); $csrf = $session['data']['csrfToken'];
    $admin = ['email' => 'comment-admin@example.com', 'password' => 'comments-password', 'fullName' => 'Comment Admin'];
    $send('POST', '/api/v1/auth/setup', $admin, $csrf);
    [, $session] = $send('POST', '/api/v1/auth/login', $admin, $csrf); $csrf = $session['data']['csrfToken'];
    $send('POST', '/api/v1/admin/general/presentation', ['language' => 'de-DE', 'languages' => ['de-DE', 'en-GB'], 'timezone' => '', 'dateFormat' => '', 'timeFormat' => ''], $csrf);
    $base = '/api/v1/admin/content/journal/blog'; [, $context] = $send('GET', $base); $hash = $context['data']['schemaHash'];
    [, $saved] = $send('POST', $base, ['version' => 0, 'schemaHash' => $hash, 'body' => 'Published post'], $csrf); $post = $saved['data']['post'];
    $public = '/api/v1/content/journal/blog/' . $post['id'] . '/comments?locale=de-DE';
    $moderation = $base . '/' . $post['id'] . '/comments';
    [$status] = $send('GET', $public); authCheck($status === 404, 'Unpublished posts must not expose comment endpoints.');
    [, $saved] = $send('POST', $base . '/' . $post['id'] . '/publish', ['version' => $post['version'], 'schemaHash' => $hash], $csrf); $post = $saved['data']['post'];
    $moderator = [...$admin, 'email' => 'comment-mod@example.com', 'group' => 'moderator'];
    $send('POST', '/api/v1/admin/users', $moderator, $csrf);
    $send('POST', '/api/v1/auth/logout', [], $csrf);
    [$status, $listing, $response] = $send('GET', $public);
    authCheck($status === 200 && $listing['data']['comments'] === [] && $listing['data']['enabled'] && $response->getHeaderLine('Cache-Control') === 'no-store', 'Public list needs empty state, enable flag and uncacheable CSRF token.');
    $csrf = $listing['data']['csrfToken']; $input = ['authorName' => 'Besucher', 'body' => 'Mein Kommentar', 'requestId' => str_repeat('a', 32)];
    [$status] = $send('POST', $public, $input); authCheck($status === 403, 'Guest submissions need session-bound CSRF.');
    [$status, $error] = $send('POST', $public, [...$input, 'body' => '<script>alert(1)</script>'], $csrf);
    authCheck($status === 422 && isset($error['error']['fields']['body']), 'Invalid comment text requires field-addressable errors.');
    [$status, $receipt] = $send('POST', $public, $input, $csrf); authCheck($status === 200 && $receipt['data']['submitted'], 'Anonymous visitors may submit without CMS membership.');
    $send('POST', $public, $input, $csrf);
    authCheck($manager->getRepository(BlogComment::class)->count([]) === 1, 'Retried submissions must not create duplicate comments.');
    [, $listing] = $send('GET', $public); authCheck($listing['data']['comments'] === [], 'Pending comments must never become public.');
    [$status] = $send('GET', $moderation); authCheck($status === 401, 'Only CMS identities can read moderation queues.');
    [, $session] = $send('POST', '/api/v1/auth/login', $moderator, $csrf); $csrf = $session['data']['csrfToken'];
    [, $queue] = $send('GET', $moderation); $comment = $queue['data']['comments'][0]; $hash = $queue['data']['schemaHash'];
    [$status, $approved] = $send('POST', $moderation . '/' . $comment['id'] . '/approve', ['version' => $comment['version'], 'schemaHash' => $hash], $csrf);
    authCheck($status === 200, 'Moderators may approve comments independently of read-only blog editing.');
    [, $listing] = $send('GET', $public); $visible = $listing['data']['comments'][0];
    authCheck($visible['body'] === 'Mein Kommentar' && !isset($visible['version'], $visible['requestId'], $visible['status']), 'Public output contains approved display data only.');
    [$status] = $send('POST', $moderation . '/' . $comment['id'] . '/hide', ['version' => $comment['version'], 'schemaHash' => $hash], $csrf); authCheck($status === 409, 'Stale moderation cannot override newer actions.');
    [$status] = $send('GET', str_replace('journal', 'other', $public)); authCheck($status === 404, 'Comments cannot cross page/topic scopes.');
    [$status] = $send('GET', str_replace('de-DE', 'en-GB', $public)); authCheck($status === 404, 'Comments cannot cross locales.');
    $comment = $approved['data']['comment'];
    $send('POST', $moderation . '/' . $comment['id'] . '/hide', ['version' => $comment['version'], 'schemaHash' => $hash], $csrf);
    [, $listing] = $send('GET', $public); authCheck($listing['data']['comments'] === [], 'Hidden comments must disappear immediately.');
    [, $queue] = $send('GET', $moderation);
    authCheck($queue['data']['commentMode'] === 'moderated', 'Existing posts default to explicit moderation.');
    $settings = ['version' => $queue['data']['postVersion'], 'schemaHash' => $hash, 'commentMode' => 'direct'];
    [$status] = $send('POST', $moderation . '/settings', $settings);
    authCheck($status === 403, 'Changing comment acceptance requires CSRF.');
    [$status] = $send('POST', $moderation . '/settings', [...$settings, 'commentMode' => 'invalid'], $csrf);
    authCheck($status === 422, 'Unknown comment modes must be rejected.');
    [$status, $queue] = $send('POST', $moderation . '/settings', $settings, $csrf);
    authCheck($status === 200 && $queue['data']['commentMode'] === 'direct', 'Authorized moderators may change comment acceptance independently of editor permissions.');
    [$status] = $send('POST', $moderation . '/settings', $settings, $csrf);
    authCheck($status === 409, 'Stale post versions must not overwrite comment policies.');
    $direct = [...$input, 'body' => 'Direkter Kommentar', 'requestId' => str_repeat('d', 32)];
    [, $receipt] = $send('POST', $public, $direct, $csrf);
    authCheck($receipt['data']['published'], 'Direct-mode submissions must report actual publication.');
    [, $retryReceipt] = $send('POST', $public, $direct, $csrf);
    authCheck($retryReceipt['data']['published'] && $manager->getRepository(BlogComment::class)->count([]) === 2, 'Retries preserve publication receipt without duplicating direct comments.');
    [, $listing] = $send('GET', $public);
    authCheck(!$listing['data']['moderationRequired'] && $listing['data']['comments'][0]['body'] === 'Direkter Kommentar', 'Only new direct comments become immediately visible; hidden comments remain hidden.');
    $settings['version'] = $queue['data']['postVersion']; $settings['commentMode'] = 'disabled';
    [, $queue] = $send('POST', $moderation . '/settings', $settings, $csrf);
    [, $listing] = $send('GET', $public);
    authCheck(!$listing['data']['enabled'] && $listing['data']['comments'] === [], 'Per-post disable hides both the form and existing public comments.');
    [$status] = $send('POST', $public, [...$direct, 'requestId' => str_repeat('e', 32)], $csrf);
    authCheck($status === 403, 'Per-post disable also rejects direct forged submissions.');
    $reader = $container->get(\Vizyon\Feature\Blog\Service\PublishedBlog::class);
    authCheck(!$reader->post('journal', 'de-DE', $post['slug'])['commentsEnabled'], 'Website rendering must honor the per-post disable policy.');
    $settings['version'] = $queue['data']['postVersion']; $settings['commentMode'] = 'moderated';
    [, $queue] = $send('POST', $moderation . '/settings', $settings, $csrf);
    $post['version'] = $queue['data']['postVersion'];
    [, $listing] = $send('GET', $public);
    authCheck($listing['data']['moderationRequired'] && $listing['data']['total'] === 1, 'Re-enabling moderation preserves previously approved comments.');
    $directComment = array_values(array_filter($queue['data']['comments'], static fn ($item) => $item['body'] === 'Direkter Kommentar'))[0];
    $send('POST', $moderation . '/' . $directComment['id'] . '/delete', ['version' => $directComment['version'], 'schemaHash' => $hash], $csrf);
    $config['content']['journal']['blog']['commentsEnabled'] = false; file_put_contents($directory . '/cms.json', json_encode($config));
    [, $listing] = $send('GET', $public); authCheck(!$listing['data']['enabled'] && $listing['data']['comments'] === [], 'Disabling comments hides the feature without deleting stored data.');
    [$status] = $send('POST', $public, [...$input, 'requestId' => str_repeat('b', 32)], $csrf); authCheck($status === 403, 'Disabled comments must reject forged direct submissions.');
    [, $queue] = $send('GET', $moderation); authCheck($queue['data']['total'] === 1, 'Existing comments remain manageable when the feature is disabled.');
    $comment = $queue['data']['comments'][0];
    [$status] = $send('POST', $moderation . '/' . $comment['id'] . '/delete', ['version' => $comment['version'], 'schemaHash' => $queue['data']['schemaHash']], $csrf);
    authCheck($status === 200 && $manager->getRepository(BlogComment::class)->count([]) === 0, 'Comment deletion removes its stored text.');
    $config['content']['journal']['blog']['commentsEnabled'] = true; file_put_contents($directory . '/cms.json', json_encode($config));
    for ($number = 0; $number < 10; $number++) {
        [$status] = $send('POST', $public, [...$input, 'requestId' => sprintf('%032x', $number + 100)], $csrf, '203.0.113.10');
        authCheck($status === 200, 'The separate comment budget must allow ten submissions.');
    }
    [$status] = $send('POST', $public, [...$input, 'requestId' => str_repeat('c', 32)], $csrf, '203.0.113.10');
    authCheck($status === 429 && $manager->getRepository(BlogComment::class)->count([]) === 10, 'Over-budget submissions must not create comments.');
    [$status] = $send('POST', $public, [...$input, 'requestId' => sprintf('%032x', 100)], $csrf, '203.0.113.10');
    authCheck($status === 200, 'A lost-response retry must still work after the posting budget is exhausted.');
    [, $session] = $send('POST', '/api/v1/auth/login', $admin, $csrf); $csrf = $session['data']['csrfToken'];
    [, $context] = $send('GET', $base); $hash = $context['data']['schemaHash'];
    [$status, $saved] = $send('POST', $base . '/' . $post['id'] . '/unpublish', ['version' => $post['version'], 'schemaHash' => $hash], $csrf);
    authCheck($status === 200, 'Moderation must not silently change the blog draft version.'); $post = $saved['data']['post'];
    [$status] = $send('GET', $public); authCheck($status === 404, 'Withdrawing a post also hides its approved comments and form.');
    [$status] = $send('POST', $base . '/' . $post['id'] . '/delete', ['version' => $post['version'], 'schemaHash' => $hash], $csrf);
    authCheck($status === 200 && $manager->getRepository(BlogComment::class)->count([]) === 0, 'Deleting a post cascades to pending and managed comments without orphan text.');
    echo "Blog comments: optional config, guest CSRF, pending moderation, retries, roles, privacy, scopes, conflicts and deletion passed.\n";
} finally {
    $manager->getConnection()->close();
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) { if ($file->isDir()) rmdir($file->getPathname()); else unlink($file->getPathname()); } rmdir($directory);
}
