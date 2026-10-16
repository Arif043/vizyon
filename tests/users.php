<?php

declare(strict_types=1);

use Vizyon\Feature\Auth\Model\FullName;
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Auth\Service\LoginRateLimiter;
use Vizyon\Feature\Auth\Service\SessionStore;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';
putenv('DATABASE_WRITE_URL=sqlite:///:memory:');

/** Runs each scenario with independent persistence, sessions and rate limits. */
function userScenario(callable $scenario): void
{
    $app = authIsolateRuntime(require dirname(__DIR__) . '/bootstrap.php');
    $container = $app->getContainer();
    $container->extend(SessionStore::class)->setConcrete(new MemorySession());
    $directory = sys_get_temp_dir() . '/vizyon-users-test-' . bin2hex(random_bytes(8));
    $container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($directory));
    $manager = $container->get(EntityManagerInterface::class);
    (new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
    try {
        $scenario($app, $manager);
    } finally {
        $manager->getConnection()->close();
        foreach (glob($directory . '/*') ?: [] as $file) unlink($file);
        if (is_dir($directory)) rmdir($directory);
    }
}

/** Creates and authenticates a named first administrator. */
function firstAdmin($app): array
{
    [, $session] = authRequest($app, 'GET', '/api/v1/auth/session');
    $input = ['username' => 'admin', 'password' => 'profile-password-123', 'fullName' => 'Ada Lovelace'];
    [$status, $created] = authRequest($app, 'POST', '/api/v1/auth/setup', $input, ['X-CSRF-Token' => $session['data']['csrfToken']]);
    authCheck($status === 201, 'Named administrator setup failed.');
    unset($input['fullName']);
    [$status, $login] = authRequest($app, 'POST', '/api/v1/auth/login', $input, ['X-CSRF-Token' => $session['data']['csrfToken']]);
    authCheck($status === 200, 'Login must not require a name.');
    return [$created['data']['id'], ['X-CSRF-Token' => $login['data']['csrfToken']]];
}

userScenario(function ($app): void {
    [, $session] = authRequest($app, 'GET', '/api/v1/auth/session');
    $csrf = ['X-CSRF-Token' => $session['data']['csrfToken']];
    $input = ['username' => 'admin', 'password' => 'profile-password-123'];
    foreach ([null, '', '   ', [], 123, str_repeat('é', 201), "Jane\0Doe", "Jane\nDoe"] as $name) {
        [$status, $body] = authRequest($app, 'POST', '/api/v1/auth/setup', $input + ['fullName' => $name], $csrf);
        authCheck($status === 422 && $body['error']['code'] === 'invalid_full_name', 'Invalid registration names must fail.');
    }
    authCheck(FullName::fromInput(['fullName' => '  李 小龍  '])->value === '李 小龍', 'Names must preserve Unicode and trim outer spaces.');
    authCheck(FullName::fromInput(['fullName' => str_repeat('é', 200)])->value === str_repeat('é', 200), 'Length counts Unicode characters.');
});

userScenario(function ($app, $manager): void {
    [$adminId, $csrf] = firstAdmin($app);
    $input = ['username' => 'editor', 'password' => 'profile-password-123', 'fullName' => 'Grace Hopper'];
    [$status] = authRequest($app, 'POST', '/api/v1/admin/users', array_diff_key($input, ['fullName' => true]), $csrf);
    authCheck($status === 422, 'Administrator provisioning also requires a complete name.');
    [$status, $body] = authRequest($app, 'POST', '/api/v1/admin/users', $input, $csrf);
    authCheck($status === 201 && $body['data']['fullName'] === 'Grace Hopper', 'Admin creation must store the name.');
    $id = $body['data']['id'];
    $edit = ['fullName' => '  Katherine Johnson  ', 'group' => 'moderator'];
    [$status] = authRequest($app, 'POST', '/api/v1/admin/users/' . $id, $edit);
    authCheck($status === 403, 'Name changes require CSRF.');
    [$status] = authRequest($app, 'POST', '/api/v1/admin/users/' . $id, ['fullName' => '', 'group' => 'editor'], $csrf);
    authCheck($status === 422, 'Empty edited names must fail.');
    [$status, $body] = authRequest($app, 'POST', '/api/v1/admin/users/' . $id, $edit, $csrf);
    authCheck($status === 200 && $body['data']['fullName'] === 'Katherine Johnson' && $body['data']['group'] === 'moderator', 'Name and group must update together.');
    [$status] = authRequest($app, 'POST', '/api/v1/admin/users/' . $id . '/delete');
    authCheck($status === 403, 'Deletion requires CSRF.');
    // Simulate an existing authenticated session for the account being removed.
    $otherSession = new MemorySession();
    $otherSession->set('user_id', $id);
    $otherSession->set('last_activity', time());
    $otherAuth = new Vizyon\Feature\Auth\Service\AuthService($manager->getRepository(User::class),
        $app->getContainer()->get(Vizyon\Feature\Auth\Service\PasswordHasher::class), $otherSession, $manager,
        $app->getContainer()->get(Vizyon\Feature\Auth\Service\InstallationSchema::class));
    [$status] = authRequest($app, 'POST', '/api/v1/admin/users/' . $id . '/delete', [], $csrf);
    authCheck($status === 200 && $manager->find(User::class, $id) === null, 'Deletion must remove the ORM entity.');
    authCheck($otherAuth->currentUser() === null, 'Deleted accounts must lose existing session access.');
    authCheck($manager->find(User::class, $adminId) !== null, 'Unrelated accounts must remain.');
});

foreach (['editor', 'moderator'] as $group) {
    userScenario(function ($app) use ($group): void {
        [$id, $csrf] = firstAdmin($app);
        $input = ['username' => 'user', 'password' => 'profile-password-123', 'fullName' => 'Test User', 'group' => $group];
        authRequest($app, 'POST', '/api/v1/admin/users', $input, $csrf);
        [, $login] = authRequest($app, 'POST', '/api/v1/auth/login', $input, $csrf);
        $csrf = ['X-CSRF-Token' => $login['data']['csrfToken']];
        foreach (['', '/delete'] as $suffix) {
            [$status] = authRequest($app, 'POST', '/api/v1/admin/users/' . $id . $suffix,
                ['fullName' => 'Unauthorized Change', 'group' => 'editor'], $csrf);
            authCheck($status === 403, 'Only admins may rename or delete accounts.');
        }
    });
}

userScenario(function ($app, $manager): void {
    [$id, $csrf] = firstAdmin($app);
    [$status, $body] = authRequest($app, 'POST', '/api/v1/admin/users/' . $id . '/delete', [], $csrf);
    authCheck($status === 409 && $body['error']['code'] === 'last_administrator', 'The final admin must not be deleted.');
    $verifier = new EntityManager($manager->getConnection(), $manager->getConfiguration());
    authCheck($verifier->find(User::class, $id)?->isAdmin() === true, 'Rejected deletion must roll back.');
});

userScenario(function ($app): void {
    [, $csrf] = firstAdmin($app);
    [$status, $body] = authRequest($app, 'POST', '/api/v1/admin/users/999/delete', [], $csrf);
    authCheck($status === 404 && $body['error']['code'] === 'user_not_found', 'Unknown accounts must return 404.');
});

userScenario(function ($app, $manager): void {
    [$id, $csrf] = firstAdmin($app);
    $input = ['username' => 'backup', 'password' => 'profile-password-123', 'fullName' => 'Backup Admin', 'group' => 'administrator'];
    [$status] = authRequest($app, 'POST', '/api/v1/admin/users', $input, $csrf);
    authCheck($status === 201, 'Backup administrator creation failed.');
    [$status] = authRequest($app, 'POST', '/api/v1/admin/users/' . $id . '/delete', [], $csrf);
    authCheck($status === 200 && $manager->find(User::class, $id) === null, 'Self-deletion is allowed with another active admin.');
    [, $session] = authRequest($app, 'GET', '/api/v1/auth/session');
    authCheck($session['data']['user'] === null && !$session['data']['registration']['setupAvailable'], 'Self-deletion revokes access without reopening setup.');
});

echo "User name and deletion integration checks passed.\n";
