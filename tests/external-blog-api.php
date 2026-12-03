<?php

declare(strict_types=1);

use Doctrine\ORM\{EntityManagerInterface, Tools\SchemaTool};
use Slim\Psr7\Factory\ServerRequestFactory;
use Vizyon\Feature\Auth\Service\{LoginRateLimiter, SessionStore};
use Vizyon\Feature\Blog\Model\BlogComment;
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\Localization\Service\RoutingSnapshotStore;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
$directory = sys_get_temp_dir() . '/vizyon-external-blog-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
putenv('DATABASE_WRITE_URL=sqlite:///:memory:');
putenv('COMMENT_LIMITS_DIRECTORY=' . $directory . '/limits');
$app = authIsolateRuntime(require dirname(__DIR__) . '/bootstrap.php');
$container = $app->getContainer();
$session = new class implements SessionStore {
    public int $starts = 0;
    private array $values = [];
    public function start(): void { $this->starts++; }
    public function close(): void {}
    public function get(string $key): mixed { return $this->values[$key] ?? null; }
    public function set(string $key, mixed $value): void { $this->values[$key] = $value; }
    public function regenerate(): void {}
    public function clear(): void { $this->values = []; }
};
$container->extend(SessionStore::class)->setConcrete($session);
$container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($directory . '/auth'));
$container->extend(RoutingSnapshotStore::class)->setConcrete(new RoutingSnapshotStore($directory . '/routing'));
$container->extend(ContentCatalog::class)->setConcrete(new ContentCatalog($directory . '/cms.json'));
$manager = $container->get(EntityManagerInterface::class);
(new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
$page = ['label' => 'Journal', 'order' => 0, 'path' => '/', 'sections' => [], 'blog' => ['topic' => 'journal',
    'elements' => ['title' => ['type' => 'text', 'label' => 'Titel', 'order' => 0]]]];
file_put_contents($directory . '/cms.json', json_encode(['schemaVersion' => 1, 'revision' => 'external', 'general' => [],
    'content' => ['journal' => $page, 'other' => [...$page, 'path' => '/other', 'order' => 1]]]));
$send = static function (string $method, string $path, ?array $body = null, array $headers = []) use ($app, $session): array {
    $request = (new ServerRequestFactory())->createServerRequest($method, 'https://cms.test' . $path, ['REMOTE_ADDR' => '127.0.0.1']);
    if ($body !== null) { $request = $request->withHeader('Content-Type', 'application/json'); $request->getBody()->write(json_encode($body)); }
    foreach ($headers as $key => $value) $request = $request->withHeader($key, $value);
    $starts = $session->starts; $identity = $session->get('user_id');
    $response = $app->handle($request);
    if (isset($headers['Authorization'])) authCheck($session->starts === $starts && $session->get('user_id') === $identity
        && !$response->hasHeader('Set-Cookie'), 'Token calls must never open or change browser sessions.');
    return [$response->getStatusCode(), json_decode((string) $response->getBody(), true), $response];
};
try {
    [, $data] = $send('GET', '/api/v1/auth/session'); $csrf = ['X-CSRF-Token' => $data['data']['csrfToken']];
    $credentials = ['username' => 'integration-admin', 'password' => 'integration-password-long', 'fullName' => 'Integration Admin'];
    $send('POST', '/api/v1/auth/setup', $credentials, $csrf);
    [, $data] = $send('POST', '/api/v1/auth/login', $credentials, $csrf); $csrf = ['X-CSRF-Token' => $data['data']['csrfToken']];
    $send('POST', '/api/v1/admin/general/presentation', ['language' => 'de-DE', 'languages' => ['de-DE', 'en-GB'], 'timezone' => '', 'dateFormat' => '', 'timeFormat' => ''], $csrf);
    $tokens = [];
    foreach (['administrator', 'editor', 'moderator'] as $group) {
        [, $user] = $send('POST', '/api/v1/admin/users', [...$credentials, 'username' => 'external-' . $group, 'group' => $group], $csrf);
        [, $token] = $send('POST', '/api/v1/admin/users/' . $user['data']['id'] . '/tokens', ['name' => 'External Blog'], $csrf);
        $tokens[$group] = ['Authorization' => 'Bearer ' . $token['data']['plainToken']];
    }
    $base = '/api/v1/posts'; $collection = $base . '?pageKey=journal';
    [$status, $context] = $send('GET', $collection, null, $tokens['editor']);
    authCheck($status === 200, 'Blog context unavailable: ' . json_encode($context['error'] ?? []));
    $hash = $context['data']['schemaHash'];
    $input = ['version' => 0, 'schemaHash' => $hash, 'body' => 'Text des Beitrags', 'elements' => ['title' => 'API Garten 100%']];
    [$status, $saved, $response] = $send('POST', $collection, $input, $tokens['editor']);
    authCheck($status === 201 && !$response->hasHeader('Set-Cookie') && $response->getHeaderLine('Cache-Control') === 'no-store', 'Editors create drafts with Bearer authentication, without cookies or CSRF.');
    $post = $saved['data']['post'];
    $send('POST', $base . '?pageKey=other', $input, $tokens['editor']);
    $send('POST', $collection . '&locale=en-GB', $input, $tokens['editor']);
    [, $draft] = $send('POST', $collection, [...$input, 'elements' => ['title' => 'Andere Nachricht']], $tokens['editor']);
    [, $results] = $send('GET', $collection . '&q=GARTEN', null, $tokens['editor']);
    authCheck($results['data']['total'] === 1 && $results['data']['posts'][0]['id'] === $post['id'], 'Title search must find scoped posts.');
    [, $results] = $send('GET', $collection . '&q=missing', null, $tokens['editor']);
    authCheck($results['data']['total'] === 0 && $results['data']['posts'] === [], 'Search must filter both count and rows.');
    [, $results] = $send('GET', $collection . '&q=%25&offset=1', null, $tokens['editor']);
    authCheck($results['data']['total'] === 1 && $results['data']['posts'] === [], 'Literal wildcard search and pagination must agree.');
    foreach (['_', '!', "' OR 1=1"] as $needle) {
        [, $results] = $send('GET', $collection . '&q=' . rawurlencode($needle), null, $tokens['editor']);
        authCheck($results['data']['total'] === 0, 'Wildcards and SQL-like input must be searched literally.');
    }
    foreach (['&q[]=x', '&q=' . str_repeat('x', 201)] as $query) {
        [$status] = $send('GET', $collection . $query, null, $tokens['editor']);
        authCheck($status === 422, 'Invalid searches need validation errors.');
    }
    [$status, $detail] = $send('GET', $base . '/' . $post['id'], null, $tokens['editor']);
    authCheck($status === 200 && $detail['data']['post']['body'] === $input['body'], 'Post details must be readable by the editor token.');
    [$status] = $send('POST', $collection, $input, $tokens['moderator']);
    authCheck($status === 403, 'Moderator tokens must not create posts.');
    [, $published] = $send('POST', $base . '/' . $post['id'] . '/publish', ['version' => $post['version'], 'schemaHash' => $hash], $tokens['editor']);
    $comments = $base . '/' . $post['id'] . '/comments';
    $hidden = $draft['data']['post'];
    $send('POST', $base . '/' . $hidden['id'] . '/unpublish', ['version' => $hidden['version'], 'schemaHash' => $hash], $tokens['editor']);
    [$status] = $send('POST', $base . '/' . $draft['data']['post']['id'] . '/comments',
        ['authorName' => 'External Author', 'body' => 'Not public', 'requestId' => bin2hex(random_bytes(16))], $tokens['editor']);
    authCheck($status === 404, 'Integrations cannot submit visitor comments to hidden posts.');
    foreach ($tokens as $group => $headers) {
        $comment = ['authorName' => 'External Author', 'body' => 'Kommentar ' . $group, 'requestId' => bin2hex(random_bytes(16))];
        [$status, $receipt] = $send('POST', $comments, $comment, $headers);
        authCheck($status === 200 && $receipt['data']['submitted'] && !$receipt['data']['published'], 'Token submissions must retain moderated policy.');
        $send('POST', $comments, $comment, $headers);
    }
    authCheck($manager->getRepository(BlogComment::class)->count([]) === 3, 'Comment request IDs must make token retries idempotent.');
    [$status, $queue] = $send('GET', $comments . '?status=pending', null, $tokens['moderator']);
    authCheck($status === 200 && $queue['data']['total'] === 3, 'Moderator tokens may read the pending comment queue.');
    $comment = ['authorName' => 'External Author', 'body' => 'Another comment', 'requestId' => bin2hex(random_bytes(16))];
    [$status] = $send('POST', $comments, $comment);
    authCheck($status === 403, 'Cookie requests must still require CSRF.');
    [$status] = $send('POST', '/api/v1/content/journal/blog/' . $post['id'] . '/comments', $comment, $tokens['editor']);
    authCheck($status === 401, 'Tokens must not bypass the public browser form boundary.');
    foreach (['other', 'journal'] as $key) {
        $url = $comments . '?pageKey=' . $key . '&locale=' . ($key === 'journal' ? 'en-GB' : 'de-DE');
        [$status] = $send('POST', $url, $comment, $tokens['editor']);
        authCheck($status === 404, 'Token comments must not cross page or language scopes.');
    }
    [, $queue] = $send('GET', $comments, null, $tokens['editor']);
    $send('POST', $comments . '/settings', ['commentMode' => 'disabled', 'version' => $queue['data']['postVersion'], 'schemaHash' => $hash], $tokens['editor']);
    [$status] = $send('POST', $comments, $comment, $tokens['editor']);
    authCheck($status === 403, 'Disabled comments also reject integrations.');
    [, $queue] = $send('GET', $comments, null, $tokens['editor']);
    $send('POST', $comments . '/settings', ['commentMode' => 'direct', 'version' => $queue['data']['postVersion'], 'schemaHash' => $hash], $tokens['editor']);
    [$status, $receipt] = $send('POST', $comments, $comment, $tokens['moderator']);
    authCheck($status === 200 && $receipt['data']['published'], 'Direct publishing policy must also apply to token comments.');
    require __DIR__ . '/Feature/ApiAccess/shared-blog.php';
} finally {
    $manager->getConnection()->close();
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) { if ($file->isDir()) rmdir($file->getPathname()); else unlink($file->getPathname()); } rmdir($directory);
}
echo "External blog API: token roles, drafts, search, reading, comments, moderation policy, retries, CSRF and scope isolation passed.\n";
