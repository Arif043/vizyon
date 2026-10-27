<?php

declare(strict_types=1);

use Slim\Psr7\Factory\ServerRequestFactory;
use Vizyon\Feature\Auth\Model\{PasswordChangeInput, User, UserGroup};
use Vizyon\Feature\Auth\Service\PasswordChangeService;
use Vizyon\Feature\ApiAccess\Service\TokenService;
use Vizyon\Shared\Http\ApiException;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';
require __DIR__ . '/Feature/Auth/password-scenario.php';

/** Exercises HTTPS token authentication without cookie sessions or CSRF. */
function passwordTokenRequest($app, string $path, string $token, array $input): array
{
    $request = (new ServerRequestFactory())->createServerRequest('POST', 'https://cms.test' . $app->getBasePath() . $path)
        ->withHeader('Authorization', 'Bearer ' . $token)->withHeader('Content-Type', 'application/json');
    $request->getBody()->write(json_encode($input, JSON_THROW_ON_ERROR));
    $response = $app->handle($request);
    authCheck($response->getHeaderLine('Cache-Control') === 'no-store', 'Password responses must not be cached.');
    return [$response->getStatusCode(), json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR)];
}

passwordScenario(function ($app, $manager, $session): void {
    [$id, $csrf] = passwordAdmin($app); $user = $manager->find(User::class, $id);
    $tokens = $app->getContainer()->get(TokenService::class); $plain = $tokens->create($user, $id, ['name' => 'self-service'])['plainToken'];
    $rotations = $session->rotations;
    [$status, $error] = passwordTokenRequest($app, '/api/v1/admin/account/password', $plain, ['password' => 'new-password-123']);
    authCheck($status === 422 && isset($error['error']['fields']['currentPassword']), 'Bearer self-service also requires the current password.');
    [$status, $body] = passwordTokenRequest($app, '/api/v1/admin/account/password', $plain,
        ['password' => 'new-password-123', 'currentPassword' => 'old-password<&>123']);
    authCheck($status === 200 && $body['data']['csrfToken'] === null && $session->rotations === $rotations, 'Bearer password changes must not refresh a browser session.');
    [$status] = passwordTokenRequest($app, '/api/v1/admin/account/password', $plain,
        ['password' => 'another-password-123', 'currentPassword' => 'new-password-123']);
    authCheck($status === 401, 'The initiating token must itself be revoked after success.');
    [, $body] = authRequest($app, 'GET', '/api/v1/auth/session');
    authCheck($body['data']['user'] === null, 'A pre-existing cookie session must not survive a token-initiated password change.');
});

passwordScenario(function ($app, $manager, $session): void {
    [$id, $csrf] = passwordAdmin($app); $admin = $manager->find(User::class, $id);
    [, $created] = authRequest($app, 'POST', '/api/v1/admin/users', ['username' => 'api-target', 'password' => 'target-password-123', 'fullName' => 'Target', 'group' => 'moderator'], $csrf);
    $target = $created['data']['id']; $tokens = $app->getContainer()->get(TokenService::class);
    $plain = $tokens->create($admin, $id, ['name' => 'admin integration'])['plainToken'];
    $rotations = $session->rotations;
    [$status] = passwordTokenRequest($app, "/api/v1/admin/users/$target/password", $plain, ['password' => 'new-target-password']);
    authCheck($status === 200 && $session->rotations === $rotations && $tokens->authenticate($plain)->getId() === $id,
        'Admin integrations may reset other accounts without revoking unrelated admin credentials.');
});

passwordScenario(function ($app, $manager): void {
    [$id, $csrf] = passwordAdmin($app); $admin = $manager->find(User::class, $id);
    [, $created] = authRequest($app, 'POST', '/api/v1/admin/users', ['username' => 'race-target', 'password' => 'target-password-123', 'fullName' => 'Target'], $csrf);
    $target = $created['data']['id']; $hash = $manager->find(User::class, $target)->getPasswordHash();
    $writer = new Doctrine\ORM\EntityManager($manager->getConnection(), $manager->getConfiguration());
    $writer->find(User::class, $id)->changeGroup(UserGroup::Editor); $writer->flush();
    try {
        $app->getContainer()->get(PasswordChangeService::class)->change($admin, $target, PasswordChangeInput::fromInput(['password' => 'unauthorized-new-password'], false));
        throw new LogicException('Stale administrator permissions were accepted.');
    } catch (ApiException $error) { authCheck($error->status === 403, 'Permission changes must be checked again under the write lock.'); }
    $reader = new Doctrine\ORM\EntityManager($manager->getConnection(), $manager->getConfiguration());
    authCheck($reader->find(User::class, $target)->getPasswordHash() === $hash, 'Rejected stale authorization must preserve the target credentials.');
});

passwordScenario(function ($app, $manager): void {
    [$id] = passwordAdmin($app); $actor = $manager->find(User::class, $id);
    $writer = new Doctrine\ORM\EntityManager($manager->getConnection(), $manager->getConfiguration());
    $writer->find(User::class, $id)->resetPassword($actor->getPasswordHash()); $writer->flush();
    try {
        $app->getContainer()->get(PasswordChangeService::class)->change($actor, $id,
            PasswordChangeInput::fromInput(['password' => 'stale-new-password', 'currentPassword' => 'old-password<&>123'], true));
        throw new LogicException('A stale credential version was accepted.');
    } catch (ApiException $error) { authCheck($error->status === 401, 'Credentials revoked while awaiting the lock must require reauthentication.'); }
});

passwordScenario(function ($app): void {
    [, $csrf] = passwordAdmin($app);
    [$status] = authRequest($app, 'POST', '/api/v1/admin/users/999/password', ['password' => 'new-password-123'], $csrf);
    authCheck($status === 404, 'Administrators receive an explicit missing-target response.');
});

echo "Password API: bearer/cookie isolation, owner-token revocation, administrator resets, missing users and stale authorization/credential guards passed.\n";
