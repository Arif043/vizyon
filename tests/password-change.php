<?php

declare(strict_types=1);

use Vizyon\Feature\Auth\Model\{User, UserGroup};
use Vizyon\Feature\Auth\Service\{AuthService, InstallationSchema, PasswordHasher};
use Vizyon\Feature\ApiAccess\Service\TokenService;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';
require __DIR__ . '/Feature/Auth/password-scenario.php';
$own = '/api/v1/admin/account/password';

passwordScenario(function ($app) use ($own): void {
    [, $session] = authRequest($app, 'GET', '/api/v1/auth/session');
    [$status] = authRequest($app, 'POST', $own, ['password' => 'new-password-123'], ['X-CSRF-Token' => $session['data']['csrfToken']]);
    authCheck($status === 401, 'Anonymous password changes must require authentication.');
});

foreach (UserGroup::cases() as $group) passwordScenario(function ($app, $manager, $session) use ($group, $own): void {
    [$id, $csrf] = passwordAdmin($app); $container = $app->getContainer();
    $user = $manager->find(User::class, $id);
    $tokens = $container->get(TokenService::class); $plain = $tokens->create($user, $id, ['name' => 'old access'])['plainToken'];
    $user->changeGroup($group); $manager->flush();
    $other = new MemorySession();
    foreach (['user_id' => $id, 'last_activity' => time(), 'credential_version' => $user->credentialVersion()] as $key => $value) $other->set($key, $value);
    $otherAuth = new AuthService($manager->getRepository(User::class), $container->get(PasswordHasher::class), $other, $manager, $container->get(InstallationSchema::class));
    $input = ['currentPassword' => 'old-password<&>123', 'password' => 'new-password<&>456'];
    $before = $user->getPasswordHash();
    [$status] = authRequest($app, 'POST', $own, $input);
    authCheck($status === 403 && $user->getPasswordHash() === $before, 'Password changes require CSRF.');
    foreach ([['password' => 'short'], ['password' => str_repeat('😀', 19)], ['password' => "invalid\0password"], ['currentPassword' => 'wrong'], ['currentPassword' => '']] as $bad) {
        [$status, $error] = authRequest($app, 'POST', $own, [...$input, ...$bad], $csrf);
        authCheck($status === 422 && $error['error']['fields'] && $user->getPasswordHash() === $before, 'Invalid passwords need field errors and must preserve credentials.');
    }
    $rotation = $session->rotations;
    [$status, $body] = authRequest($app, 'POST', $own, $input, $csrf);
    authCheck($status === 200 && $body['data']['changed'] && $body['data']['userId'] === $id, 'Every active role may change its own password.');
    authCheck($body['data']['csrfToken'] !== $csrf['X-CSRF-Token'] && $session->rotations > $rotation, 'Current browser must rotate its session and CSRF token.');
    authCheck($container->get(AuthService::class)->currentUser()?->getId() === $id && $otherAuth->currentUser() === null, 'Only the initiating browser session may remain valid.');
    [$staleStatus] = authRequest($app, 'POST', $own, $input, $csrf);
    authCheck($staleStatus === 403, 'The old browser CSRF token must no longer authorize writes.');
    authCheck(!$container->get(PasswordHasher::class)->verify('old-password<&>123', $user->getPasswordHash())
        && $container->get(PasswordHasher::class)->verify($input['password'], $user->getPasswordHash())
        && str_starts_with($user->getPasswordHash(), PasswordHasher::FORMAT), 'New hashes must use the exact password bytes, including special characters.');
    try { $tokens->authenticate($plain); throw new LogicException('Old API token survived a password change.'); }
    catch (Vizyon\Shared\Http\ApiException $error) { authCheck($error->status === 401, 'Password changes must revoke API tokens.'); }
    [$status, $login] = authRequest($app, 'POST', '/api/v1/auth/login', ['username' => 'password-admin', 'password' => $input['password']], ['X-CSRF-Token' => $body['data']['csrfToken']]);
    authCheck($status === 200 && $login['data']['user']['group'] === $group->value, 'New passwords must work without changing membership.');
});

foreach (UserGroup::cases() as $targetGroup) passwordScenario(function ($app, $manager, $session) use ($targetGroup): void {
    [$admin, $csrf] = passwordAdmin($app);
    [$status, $target] = authRequest($app, 'POST', '/api/v1/admin/users', ['username' => 'target', 'fullName' => 'Target User',
        'password' => 'target-old-password', 'group' => $targetGroup->value], $csrf);
    authCheck($status === 201, 'Target fixture failed.'); $id = $target['data']['id'];
    $tokens = $app->getContainer()->get(TokenService::class);
    $plain = $tokens->create($manager->find(User::class, $admin), $id, ['name' => 'target access'])['plainToken'];
    $other = new MemorySession(); $other->set('user_id', $id); $other->set('last_activity', time()); $other->set('credential_version', 1);
    $otherAuth = new AuthService($manager->getRepository(User::class), $app->getContainer()->get(PasswordHasher::class), $other, $manager, $app->getContainer()->get(InstallationSchema::class));
    [$status, $body] = authRequest($app, 'POST', "/api/v1/admin/users/$id/password", ['password' => 'target-new-password'], $csrf);
    authCheck($status === 200 && $body['data']['csrfToken'] === null && $session->get('user_id') === $admin, 'Admins may reset every group without assuming the target identity.');
    authCheck($manager->find(User::class, $id)->getGroup() === $targetGroup && $otherAuth->currentUser() === null, 'Admin resets revoke target sessions without changing roles.');
    try { $tokens->authenticate($plain); throw new LogicException('Target token survived.'); }
    catch (Vizyon\Shared\Http\ApiException $error) { authCheck($error->status === 401, 'Target tokens must be revoked.'); }
    [$status] = authRequest($app, 'POST', '/api/v1/auth/login', ['username' => 'target', 'password' => 'target-new-password'], $csrf);
    authCheck($status === 200, 'Administrator-supplied passwords must work.');
});

foreach ([UserGroup::Editor, UserGroup::Moderator] as $group) passwordScenario(function ($app, $manager) use ($group): void {
    [$id, $csrf] = passwordAdmin($app); $user = $manager->find(User::class, $id); $before = $user->getPasswordHash();
    $user->changeGroup($group); $manager->flush();
    [$status] = authRequest($app, 'POST', '/api/v1/admin/users/999/password', ['password' => 'new-password-123'], $csrf);
    authCheck($status === 403 && $user->getPasswordHash() === $before, 'Non-admins cannot change another account, including missing IDs.');
});

passwordScenario(function ($app, $manager) use ($own): void {
    [$id, $csrf] = passwordAdmin($app); $user = $manager->find(User::class, $id); $before = $user->getPasswordHash();
    [$status, $error] = authRequest($app, 'POST', "/api/v1/admin/users/$id/password", ['password' => 'new-password-123'], $csrf);
    authCheck($status === 422 && isset($error['error']['fields']['currentPassword']), 'The administrator route cannot bypass self-service reauthentication.');
    [$status] = authRequest($app, 'POST', $own, ['password' => 'new-password-123', 'currentPassword' => 'old-password<&>123', 'userId' => 999], $csrf);
    authCheck($status === 422 && $user->getPasswordHash() === $before, 'Self-service cannot select a different target.');
    for ($attempt = 0; $attempt < 8; $attempt++) authRequest($app, 'POST', $own, ['password' => 'short'], $csrf);
    [$status] = authRequest($app, 'POST', $own, ['password' => 'new-password-123', 'currentPassword' => 'old-password<&>123'], $csrf);
    authCheck($status === 429 && $user->getPasswordHash() === $before, 'Password changes have an independent ten-attempt account budget.');
});

passwordScenario(function ($app, $manager) use ($own): void {
    [$id, $csrf] = passwordAdmin($app); $hash = $manager->find(User::class, $id)->getPasswordHash();
    $tokens = $app->getContainer()->get(TokenService::class); $plain = $tokens->create($manager->find(User::class, $id), $id, ['name' => 'rollback access'])['plainToken'];
    $manager->getEventManager()->addEventListener(['onFlush'], new class { public function onFlush(): void { throw new RuntimeException('Injected password rollback.'); } });
    try {
        $app->getContainer()->get(\Vizyon\Feature\Auth\Service\PasswordChangeService::class)->change($manager->find(User::class, $id), $id,
            \Vizyon\Feature\Auth\Model\PasswordChangeInput::fromInput(['password' => 'new-password-123', 'currentPassword' => 'old-password<&>123'], true));
        throw new LogicException('Injected flush failure did not fail.');
    } catch (RuntimeException $error) { authCheck($error->getMessage() === 'Injected password rollback.', 'Unexpected rollback failure.'); }
    $reader = new Doctrine\ORM\EntityManager($manager->getConnection(), $manager->getConfiguration());
    $user = $reader->find(User::class, $id);
    authCheck($user->getPasswordHash() === $hash && $user->credentialVersion() === 1, 'Failed commits must preserve password and session validity.');
    authCheck((new TokenService($reader))->authenticate($plain)->getId() === $id, 'Failed password changes must not revoke existing tokens.');
});

echo "Password changes: roles, reauthentication, CSRF, special characters, session rotation/revocation, API tokens, rate limits and rollback passed.\n";
