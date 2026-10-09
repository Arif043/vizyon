<?php

declare(strict_types=1);

use Vizyon\Feature\Auth\Model\User;
use Doctrine\ORM\EntityManager;

[$status] = authRequest($app, 'GET', '/api/v1/admin/users');
authCheck($status === 401, 'Anonymous users must not access memberships.');
[$status, $body] = authRequest($app, 'GET', '/api/v1/auth/session');
[$status, $body] = authRequest($app, 'POST', '/api/v1/auth/login', ['email' => 'admin@example.com', 'password' => $password], ['X-CSRF-Token' => $body['data']['csrfToken']]);
$csrf = ['X-CSRF-Token' => $body['data']['csrfToken']];
foreach (['invalid', '', null, [], 1] as $group) {
    [$status] = authRequest($app, 'POST', '/api/v1/admin/users', ['fullName' => 'Test User', 'email' => 'invalid@example.com', 'password' => $password, 'group' => $group], $csrf);
    authCheck($status === 422, 'Unknown groups must be rejected.');
}
[$status, $body] = authRequest($app, 'POST', '/api/v1/admin/users', ['fullName' => 'Test Moderator', 'email' => 'moderator@example.com', 'password' => $password, 'group' => 'moderator'], $csrf);
authCheck($status === 201 && $body['data']['groupLabel'] === 'Moderator' && !$body['data']['admin'], 'Moderator creation failed.');
$moderatorId = $body['data']['id'];
[$status, $body] = authRequest($app, 'POST', '/api/v1/admin/users', ['fullName' => 'Backup Admin', 'email' => 'backup@example.com', 'password' => $password, 'group' => 'administrator'], $csrf);
authCheck($status === 201 && $body['data']['admin'], 'An administrator may explicitly create another administrator.');
$backupId = $body['data']['id'];
[$status] = authRequest($app, 'POST', '/api/v1/admin/users/' . $backupId . '/group', ['group' => 'editor'], $csrf);
authCheck($status === 200, 'A redundant administrator may be demoted.');
[$status, $body] = authRequest($app, 'GET', '/api/v1/admin/users');
authCheck($status === 200 && $body['data']['total'] === 4 && count($body['data']['groups']) === 3, 'Group list must include all fixed groups.');
foreach ($body['data']['users'] as $user) authCheck(!isset($user['passwordHash']), 'List must not expose password hashes.');
[$status] = authRequest($app, 'GET', '/api/v1/admin/users?page=0');
authCheck($status === 422, 'Invalid pagination must fail.');
[$status, $body] = authRequest($app, 'GET', '/api/v1/admin/users?page=2');
authCheck($status === 200 && $body['data']['users'] === [], 'Out-of-range list should expose an empty page.');
[$status] = authRequest($app, 'POST', '/api/v1/admin/users/' . $editor->getId() . '/group', ['group' => 'administrator']);
authCheck($status === 403, 'Assignments must require CSRF.');
[$status] = authRequest($app, 'POST', '/api/v1/admin/users/' . $editor->getId() . '/group', ['group' => 'invalid'], $csrf);
authCheck($status === 422, 'Assignments must validate group values.');
[$status, $body] = authRequest($app, 'POST', '/api/v1/admin/users/' . $editor->getId() . '/group', ['group' => 'administrator'], $csrf);
authCheck($status === 200 && $body['data']['admin'], 'Admin must be able to promote an editor.');
[$status, $body] = authRequest($app, 'POST', '/api/v1/admin/users/' . $admin->getId() . '/group', ['group' => 'moderator'], $csrf);
authCheck($status === 200 && !$body['data']['admin'], 'Self-demotion is allowed if another active admin remains.');
[$status] = authRequest($app, 'GET', '/api/v1/admin/users');
authCheck($status === 403, 'Demotion must remove administrative access immediately.');
[$status] = authRequest($app, 'POST', '/api/v1/admin/users/' . $moderatorId . '/group', ['group' => 'administrator'], $csrf);
authCheck($status === 403, 'Moderators cannot assign groups.');
[$status, $body] = authRequest($app, 'POST', '/api/v1/auth/login', ['email' => 'editor@example.com', 'password' => $password], $csrf);
$csrf = ['X-CSRF-Token' => $body['data']['csrfToken']];
[$status, $body] = authRequest($app, 'POST', '/api/v1/admin/users/' . $editor->getId() . '/group', ['group' => 'editor'], $csrf);
authCheck($status === 409 && $body['error']['code'] === 'last_administrator', 'The last active administrator must not be demoted.');
$verifier = new EntityManager($manager->getConnection(), $manager->getConfiguration());
authCheck($verifier->find(User::class, $editor->getId())->isAdmin(), 'Failed demotion must not persist.');
