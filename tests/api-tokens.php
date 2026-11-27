<?php

declare(strict_types=1);

use Doctrine\ORM\{EntityManagerInterface, Tools\SchemaTool, Tools\SchemaValidator};
use Slim\Psr7\Factory\ServerRequestFactory;
use Vizyon\Feature\ApiAccess\Model\ApiToken;
use Vizyon\Feature\Auth\Model\{User, UserGroup};
use Vizyon\Feature\Blog\Model\{BlogPost, BlogComment, CommentInput};
use Vizyon\Feature\Auth\Service\{SessionStore, LoginRateLimiter, RequestIdentity};
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\Localization\Service\RoutingSnapshotStore;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$directory = sys_get_temp_dir() . '/vizyon-api-tokens-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
putenv('DATABASE_WRITE_URL=sqlite:///:memory:');
$app = authIsolateRuntime(require dirname(__DIR__) . '/bootstrap.php'); $container = $app->getContainer();
$session = new class implements SessionStore {
    public int $starts = 0; public int $closes = 0; private array $values = [];
    public function start(): void { $this->starts++; }
    public function close(): void { $this->closes++; }
    public function get(string $key): mixed { return $this->values[$key] ?? null; }
    public function set(string $key, mixed $value): void { $this->values[$key] = $value; }
    public function regenerate(): void {}
    public function clear(): void { $this->values = []; }
};
$container->extend(SessionStore::class)->setConcrete($session);
$container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($directory . '/limits'));
$container->extend(RoutingSnapshotStore::class)->setConcrete(new RoutingSnapshotStore($directory . '/routing'));
$container->extend(ContentCatalog::class)->setConcrete(new ContentCatalog($directory . '/cms.json'));
$manager = $container->get(EntityManagerInterface::class);
(new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
authCheck((new SchemaValidator($manager))->validateMapping() === [], 'Token entity mapping must be valid.');
file_put_contents($directory . '/cms.json', json_encode(['schemaVersion' => 1, 'revision' => 'api', 'general' => [], 'content' => [
    'journal' => ['label' => 'Journal', 'order' => 0, 'path' => '/journal', 'sections' => [], 'blog' => ['topic' => 'journal']],
]]));
$send = static function (string $method, string $path, ?array $body = null, array $headers = [], string $origin = 'https://cms.test') use ($app): array {
    $request = (new ServerRequestFactory())->createServerRequest($method, $origin . $path, ['REMOTE_ADDR' => '127.0.0.1']);
    if ($body !== null) $request = $request->withParsedBody($body);
    foreach ($headers as $key => $value) $request = $request->withHeader($key, $value);
    $response = $app->handle($request);
    return [$response->getStatusCode(), json_decode((string) $response->getBody(), true), $response];
};
try {
    [, $data] = $send('GET', '/api/v1/auth/session'); $csrf = ['X-CSRF-Token' => $data['data']['csrfToken']];
    $admin = ['username' => 'tokens', 'password' => 'tokens-test-password', 'fullName' => 'Token Admin'];
    $send('POST', '/api/v1/auth/setup', $admin, $csrf);
    [, $data] = $send('POST', '/api/v1/auth/login', $admin, $csrf); $csrf = ['X-CSRF-Token' => $data['data']['csrfToken']];
    $adminId = $data['data']['user']['id']; $tokenUrl = "/api/v1/admin/users/$adminId/tokens";
    $send('POST', '/api/v1/admin/general/presentation', ['language' => 'de-DE', 'languages' => ['de-DE'], 'timezone' => '', 'dateFormat' => '', 'timeFormat' => ''], $csrf);
    [$status] = $send('POST', $tokenUrl, ['name' => 'Integration']); authCheck($status === 403, 'Cookie provisioning requires CSRF.');
    foreach ([['name' => ''], ['name' => 'Integration', 'scopes' => ['admin']], ['name' => 'Integration', 'expiresAt' => '2026-02-30T10:00:00Z'], ['name' => 'Integration', 'expiresAt' => '2099-01-01T00:00:00Z']] as $bad) {
        [$status] = $send('POST', $tokenUrl, $bad, $csrf); authCheck($status === 422, 'Invalid input and separate scopes must be rejected.');
    }
    [$status, $created, $response] = $send('POST', $tokenUrl, ['name' => 'Integration'], $csrf);
    authCheck($status === 201 && $response->getHeaderLine('Cache-Control') === 'no-store', 'Provisioning returns a non-cacheable one-time secret.');
    $plain = $created['data']['plainToken']; $id = $created['data']['token']['id'];
    authCheck(preg_match('/\Avzy_[a-f0-9]{32}\.[a-f0-9]{64}\z/', $plain) === 1, 'Secrets need an independent 256-bit random portion.');
    $hash = $manager->getConnection()->createQueryBuilder()->select('secretHash')->from('auth_api_tokens')->where('id = :id')->setParameter('id', $id)->executeQuery()->fetchOne();
    authCheck($hash === hash('sha256', $plain) && $hash !== $plain, 'Only the one-way hash may reach the database.');
    [, $listing] = $send('GET', $tokenUrl); authCheck(!str_contains(json_encode($listing), $plain) && !str_contains(json_encode($listing), $hash), 'Listings must never reveal plaintext or stored hashes.');
    $bearer = ['Authorization' => 'Bearer ' . $plain]; $starts = $session->starts; $cookieUser = $session->get('user_id');
    [$status, $data, $response] = $send('GET', '/api/v1/dashboard', null, $bearer);
    authCheck($status === 200 && $data['data']['user']['id'] === $adminId && !$response->hasHeader('Set-Cookie'), 'Bearer authentication must resolve the owner without cookies.');
    authCheck($session->starts === $starts && $session->get('user_id') === $cookieUser && !$container->get(RequestIdentity::class)->bearer(), 'Bearer state must neither touch sessions nor survive the request.');
    [$status, $data] = $send('POST', '/api/v1/admin/general/social-profiles', ['profiles' => [['label' => 'Instagram', 'url' => 'https://www.instagram.com/x', 'visible' => false]]], $bearer);
    authCheck($status === 200 && $data['data']['socialProfiles'][0]['visible'] === false, 'Bearer writes accept social visibility without CSRF.');
    [$status, $data] = $send('GET', '/api/v1/admin/general/social-profiles', null, $bearer);
    authCheck($status === 200 && count($data['data']['socialProfiles']) === 1, 'Bearer reads include hidden social profiles.');
    [$status, $data] = $send('GET', '/api/v1/admin/users', null, $bearer);
    authCheck($status === 200 && isset($data['data']['groups'][0]['value'], $data['data']['groups'][0]['label'], $data['data']['groups'][0]['description']),
        'Bearer user listings keep group value/label and add descriptions.');
    [, $listing] = $send('GET', $tokenUrl); authCheck($listing['data']['tokens'][0]['lastUsedAt'] !== null, 'Successful authentication updates last use.');
    $wrong = substr($plain, 0, -1) . ($plain[-1] === 'a' ? 'b' : 'a');
    foreach (['Bearer ' . $wrong, 'Basic example', 'Bearer invalid', ''] as $authorization) {
        [$status, , $response] = $send('GET', '/api/v1/admin/users', null, ['Authorization' => $authorization]);
        authCheck($status === 401 && $response->hasHeader('WWW-Authenticate'), 'Invalid Bearer credentials must not fall back to an admin cookie.');
    }
    [$status] = $send('GET', '/api/v1/admin/users', null, ['Authorization' => ['Bearer ' . $plain, 'Bearer ' . $plain]]); authCheck($status === 401, 'Ambiguous authorization headers must fail.');
    [$status] = $send('GET', '/api/v1/dashboard', null, $bearer, 'http://cms.test'); authCheck($status === 400, 'Non-local cleartext transport must fail.');
    [$status] = $send('GET', '/api/v1/dashboard', null, $bearer, 'http://localhost'); authCheck($status === 200, 'Loopback-only development may use HTTP.');
    foreach (['/api/v1/auth/session', '/api/v1/auth/login', '/api/v1/auth/logout'] as $path) {
        [$status] = $send($path === '/api/v1/auth/session' ? 'GET' : 'POST', $path, null, $bearer);
        authCheck($status === 401, 'Bearer tokens must never mint browser sessions or logout a cookie user.');
    }
    foreach ([UserGroup::Editor, UserGroup::Moderator] as $group) {
        [, $user] = $send('POST', '/api/v1/admin/users', [...$admin, 'username' => $group->value . '', 'group' => $group->value], $csrf);
        $userId = $user['data']['id'];
        [, $issued] = $send('POST', "/api/v1/admin/users/$userId/tokens", ['name' => 'Role integration'], $csrf);
        $roleHeader = ['Authorization' => 'Bearer ' . $issued['data']['plainToken']];
        [$status] = $send('GET', '/api/v1/admin/users', null, $roleHeader); authCheck($status === 403, 'Role tokens cannot borrow the administrator cookie.');
        [$status] = $send('POST', $tokenUrl, ['name' => 'Privilege escalation'], $roleHeader); authCheck($status === 403, 'Non-admin tokens cannot provision more access.');
        [, $page] = $send('GET', '/api/v1/admin/content/journal', null, $roleHeader);
        [$status, $saved] = $send('POST', '/api/v1/admin/content/journal/blog', ['version' => 0, 'schemaHash' => $page['data']['schemaHash'], 'body' => 'API post'], $roleHeader);
        authCheck($status === ($group === UserGroup::Editor ? 200 : 403), 'Bearer mutations use the exact existing role policy without cookie CSRF.');
        if ($group === UserGroup::Editor) {
            $postId = $saved['data']['post']['id'];
            $actor = $manager->find(User::class, $userId); $actor->changeGroup(UserGroup::Moderator); $manager->flush();
            [$status] = $send('POST', '/api/v1/admin/content/journal/blog', ['version' => 0, 'schemaHash' => $page['data']['schemaHash'], 'body' => 'Denied'], $roleHeader);
            authCheck($status === 403, 'Demotion must immediately constrain existing tokens.');
        }
        $comment = new BlogComment($manager->find(BlogPost::class, $postId), CommentInput::fromInput(['authorName' => 'Visitor', 'body' => 'API moderation', 'requestId' => bin2hex(random_bytes(16))]));
        $manager->persist($comment); $manager->flush();
        [$status] = $send('POST', '/api/v1/admin/content/journal/blog/' . $postId . '/comments/' . $comment->toArray(true)['id'] . '/approve', ['version' => $comment->version(), 'schemaHash' => $page['data']['schemaHash']], $roleHeader);
        authCheck($status === 200, 'Both editorial and moderator API tokens can moderate comments without CSRF.');
        $manager->createQueryBuilder()->update(User::class, 'u')->set('u.active', ':active')->where('u.id = :id')->setParameter('id', $userId)->setParameter('active', false)->getQuery()->execute();
        [$status] = $send('GET', '/api/v1/dashboard', null, $roleHeader); authCheck($status === 401, 'Suspending an owner immediately invalidates its tokens.');
        $manager->createQueryBuilder()->update(User::class, 'u')->set('u.active', ':active')->where('u.id = :id')->setParameter('id', $userId)->setParameter('active', true)->getQuery()->execute();
        $send('POST', "/api/v1/admin/users/$userId/delete", [], $csrf);
        // Database cascades do not evict managed objects; a real PHP request starts a new unit of work.
        $manager->clear();
        [$status] = $send('GET', '/api/v1/dashboard', null, $roleHeader); authCheck($status === 401, 'Deleting the owner invalidates its tokens.');
    }
    [$status] = $send('POST', "$tokenUrl/$id/revoke", [], $csrf); authCheck($status === 200, 'Administrators can revoke credentials.');
    [$status] = $send('GET', '/api/v1/dashboard', null, $bearer); authCheck($status === 401, 'Revocation must apply on the next request.');
    $expiredId = bin2hex(random_bytes(16)); $expiredPlain = 'vzy_' . $expiredId . '.' . bin2hex(random_bytes(32));
    $expired = new ApiToken($expiredId, $manager->find(User::class, $adminId), 'Expired', hash('sha256', $expiredPlain), new DateTimeImmutable('-2 days'), new DateTimeImmutable('-1 day'));
    $manager->persist($expired); $manager->flush();
    [$status] = $send('GET', '/api/v1/dashboard', null, ['Authorization' => 'Bearer ' . $expiredPlain]); authCheck($status === 401, 'Expired credentials must fail.');
    $session->clear();
    [$status] = $send('GET', '/api/v1/dashboard?token=' . $plain); authCheck($status === 401, 'Query strings must not authenticate requests.');
    [$status] = $send('GET', '/api/v1/dashboard'); authCheck($status === 401, 'Bearer identity must never leak into the following anonymous request.');
    echo "API tokens: one-time secrets, hashed storage, same roles, CSRF/session isolation, expiry, revocation, deletion, transport and demotion passed.\n";
} finally {
    $manager->getConnection()->close();
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) { if ($file->isDir()) rmdir($file->getPathname()); else unlink($file->getPathname()); } rmdir($directory);
}
