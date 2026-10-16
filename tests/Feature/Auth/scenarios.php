<?php

declare(strict_types=1);

use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Auth\Service\LoginRateLimiter;
use Vizyon\Shared\Http\ApiException;

[$status, $body] = authRequest($app, 'GET', '/api/v1/auth/session');
authCheck($status === 200 && $body['data']['user'] === null, 'Session should start anonymous.');
authCheck($body['data']['registration']['setupAvailable'] === true && $body['data']['registration']['tablePrefix'] === '', 'First-admin registration must offer an optional prefix without additional configuration.');
$csrf = ['X-CSRF-Token' => $body['data']['csrfToken']];
$adminInput = ['fullName' => 'Ada Lovelace', 'username' => 'ADMIN', 'password' => 'correct-password-123', 'group' => 'moderator'];
[$status] = authRequest($app, 'GET', '/api/v1/dashboard');
authCheck($status === 401, 'Dashboard data must require authentication.');

[$status] = authRequest($app, 'POST', '/api/v1/auth/setup', $adminInput);
authCheck($status === 403, 'Setup requires CSRF protection.');
[$status] = authRequest($app, 'POST', '/api/v1/auth/setup', ['username' => [], 'password' => 'short'], $csrf);
authCheck($status === 422, 'Malformed credentials must be rejected.');
[$status, $body] = authRequest($app, 'POST', '/api/v1/auth/setup', $adminInput, $csrf);
authCheck($status === 201 && $body['data']['admin'] === true, 'First user must be admin.');
authCheck($body['data']['group'] === 'administrator', 'Public setup must always assign Administrator regardless of input.');
authCheck($body['data']['username'] === 'admin', 'Usernames must be normalized.');
authCheck(!array_key_exists('email', $body['data']), 'Account responses must no longer expose an email address.');
authCheck($body['data']['fullName'] === 'Ada Lovelace', 'Registration must persist the complete name.');
authCheck(!isset($body['data']['passwordHash']), 'Never expose password hashes.');
[$status, $body] = authRequest($app, 'GET', '/api/v1/auth/session');
authCheck(!$body['data']['registration']['setupAvailable'], 'Public registration must close after setup.');
[$status] = authRequest($app, 'POST', '/api/v1/auth/setup', $adminInput, $csrf);
authCheck($status === 409, 'Setup must be permanently closed.');
[$status] = authRequest($app, 'POST', '/api/v1/auth/login', $adminInput, $csrf);
authCheck($status === 200, 'Admin login failed.');
[$status, $dashboard] = authRequest($app, 'GET', '/api/v1/dashboard');
authCheck($status === 200 && $dashboard['data']['userCount'] === 1, 'Admin overview must show real ORM account counts.');
[$status, $body] = authRequest($app, 'GET', '/api/v1/auth/session');
authCheck($body['data']['user']['admin'] === true && $session->rotations === 1, 'Session must rotate on login.');
$freshCsrf = ['X-CSRF-Token' => $body['data']['csrfToken']];
authCheck($freshCsrf !== $csrf, 'Login must rotate the CSRF token.');
$regularInput = ['fullName' => 'Grace Hopper', 'username' => 'editor', 'password' => 'editor-password-123', 'admin' => true];
[$status] = authRequest($app, 'POST', '/api/v1/admin/users', $regularInput, $csrf);
authCheck($status === 403, 'Old CSRF tokens must fail after login.');
[$status, $body] = authRequest($app, 'POST', '/api/v1/admin/users', $regularInput, $freshCsrf);
authCheck($status === 201 && !$body['data']['admin'], 'Caller must not be able to grant admin rights.');
authCheck($body['data']['group'] === 'editor', 'New users default to the editor group.');
$user = $manager->find(User::class, $body['data']['id']);
authCheck($container->get(\Vizyon\Feature\Auth\Service\PasswordHasher::class)->verify($regularInput['password'], $user->getPasswordHash())
    && !password_verify($regularInput['password'], $user->getPasswordHash()), 'Passwords must require the installation pepper.');
[$status] = authRequest($app, 'POST', '/api/v1/auth/logout', [], $freshCsrf);
authCheck($status === 200 && $session->get('user_id') === null && $session->rotations === 2, 'Logout must invalidate identity.');
[$status, $body] = authRequest($app, 'GET', '/api/v1/auth/session');
$csrf = ['X-CSRF-Token' => $body['data']['csrfToken']];
[$status, $known] = authRequest($app, 'POST', '/api/v1/auth/login', ['username' => 'admin', 'password' => 'wrong'], $csrf);
authCheck($status === 401, 'Wrong passwords must fail.');
[$status, $unknown] = authRequest($app, 'POST', '/api/v1/auth/login', ['username' => 'unknown', 'password' => 'wrong'], $csrf);
authCheck($status === 401 && $known === $unknown, 'Login errors must not reveal existing usernames.');
[$status, $body] = authRequest($app, 'POST', '/api/v1/auth/login', $regularInput, $csrf);
authCheck($status === 200, 'Regular user login failed.');
[$status] = authRequest($app, 'GET', '/api/v1/admin/users');
authCheck($status === 403, 'Editors must not access the user list.');
[$status, $dashboard] = authRequest($app, 'GET', '/api/v1/dashboard');
authCheck($status === 200 && $dashboard['data']['userCount'] === null, 'Regular users must not see installation account counts.');
$csrf = ['X-CSRF-Token' => $body['data']['csrfToken']];
[$status] = authRequest($app, 'POST', '/api/v1/admin/users', $adminInput, $csrf);
authCheck($status === 403, 'Regular users must not access admin endpoints.');
authCheck($manager->getRepository(User::class)->count([]) === 2, 'Rejected requests must not create users.');
$session->set('last_activity', time() - 1801);
[$status, $body] = authRequest($app, 'GET', '/api/v1/auth/session');
authCheck($body['data']['user'] === null, 'Inactive sessions must expire server-side.');
$csrf = ['X-CSRF-Token' => $body['data']['csrfToken']];
[$status, $body] = authRequest($app, 'POST', '/api/v1/auth/login', $adminInput, $csrf);
authCheck($status === 200, 'Expired sessions must be able to authenticate again.');
$csrf = ['X-CSRF-Token' => $body['data']['csrfToken']];
[$status, $body] = authRequest($app, 'POST', '/api/v1/admin/users', [...$regularInput, 'username' => 'EDITOR'], $csrf);
authCheck($status === 409 && $body['error']['code'] === 'username_exists', 'Duplicate usernames must fail atomically regardless of case.');

$limiter = $container->get(LoginRateLimiter::class);
for ($attempt = 0; $attempt < 10; $attempt++) {
    $limiter->consume('rate-test-client');
}
try {
    $limiter->consume('rate-test-client');
    throw new RuntimeException('Rate limit must reject excess attempts.');
} catch (ApiException $error) {
    authCheck($error->status === 429, 'Rate limiter must return 429.');
}
