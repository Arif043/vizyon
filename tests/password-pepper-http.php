<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Vizyon\Core\ApplicationFactory;
use Vizyon\Feature\Auth\Model\{Credentials, FullName, SetupClaim, User, UserGroup};
use Vizyon\Feature\Auth\Service\{PasswordHasher, SessionStore};

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
$directory = sys_get_temp_dir() . '/vizyon-pepper-http-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
putenv('DATABASE_WRITE_URL=sqlite:///:memory:');
putenv('DATABASE_READ_URL');
putenv('DATABASE_TABLE_PREFIX');
putenv('AUTH_PEPPER_DIRECTORY=' . $directory . '/secrets');
$app = authIsolateRuntime(ApplicationFactory::create($directory));
$container = $app->getContainer();
$session = new MemorySession();
$container->extend(SessionStore::class)->setConcrete($session);
$manager = $container->get(EntityManagerInterface::class);
(new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
$credentials = ['username' => 'legacy-admin', 'password' => 'legacy-password-long'];
$legacyHash = password_hash(Credentials::fromInput($credentials)->password, PASSWORD_DEFAULT);
$user = new User('legacy-admin', $legacyHash, UserGroup::Administrator, FullName::fromInput(['fullName' => 'Legacy Admin']));
$other = new User('legacy-other', $legacyHash, UserGroup::Editor, FullName::fromInput(['fullName' => 'Legacy Other']));
$manager->persist(new SetupClaim()); $manager->persist($user); $manager->persist($other); $manager->flush();
$file = $directory . '/secrets/password-pepper';

try {
    [, $data] = authRequest($app, 'GET', '/api/v1/auth/session');
    $csrf = ['X-CSRF-Token' => $data['data']['csrfToken']];
    [$status] = authRequest($app, 'POST', '/api/v1/auth/login', [...$credentials, 'password' => 'wrong'], $csrf);
    authCheck($status === 401 && !file_exists($file), 'Failed login must not generate secrets or change legacy hashes.');
    [$status, $data] = authRequest($app, 'POST', '/api/v1/auth/login', $credentials, $csrf);
    authCheck($status === 200 && str_starts_with($user->getPasswordHash(), PasswordHasher::FORMAT), 'Successful legacy login transparently upgrades its hash.');
    authCheck(!isset($data['data']['user']['passwordHash']), 'Never expose the pepper envelope or fingerprint.');
    $csrf = ['X-CSRF-Token' => $data['data']['csrfToken']];
    $hash = $user->getPasswordHash();
    $secret = file_get_contents($file);
    [$status] = authRequest($app, 'POST', '/api/v1/auth/login', $credentials, $csrf);
    authCheck($status === 200 && $user->getPasswordHash() === $hash, 'A current hash is not rewritten on every login.');
    [, $data] = authRequest($app, 'GET', '/api/v1/auth/session');
    $csrf = ['X-CSRF-Token' => $data['data']['csrfToken']];
    unlink($file);
    [$status, $data] = authRequest($app, 'POST', '/api/v1/admin/users', ['username' => 'new-editor', 'password' => 'new-editor-password', 'fullName' => 'New Editor'], $csrf);
    authCheck($status === 503 && $data['error']['code'] === 'password_pepper_unavailable' && !file_exists($file), 'Missing used keys block user creation instead of silently regenerating.');
    [, $data] = authRequest($app, 'POST', '/api/v1/auth/logout', [], $csrf);
    $csrf = ['X-CSRF-Token' => $data['data']['csrfToken']];
    [$status, $data] = authRequest($app, 'POST', '/api/v1/auth/login', $credentials, $csrf);
    authCheck($status === 503 && $session->get('user_id') === null, 'Missing pepper must not authenticate a peppered account.');
    [$status] = authRequest($app, 'POST', '/api/v1/auth/login', [...$credentials, 'username' => 'legacy-other'], $csrf);
    authCheck($status === 503 && $other->getPasswordHash() === $legacyHash && !file_exists($file), 'Legacy accounts cannot generate a replacement key when another account already requires it.');
    file_put_contents($file, random_bytes(32)); chmod($file, 0600);
    [$status] = authRequest($app, 'POST', '/api/v1/auth/login', $credentials, $csrf);
    authCheck($status === 503, 'A wrong installation key is a configuration error, not an invalid-password error.');
    file_put_contents($file, $secret); chmod($file, 0600);
    [$status] = authRequest($app, 'POST', '/api/v1/auth/login', $credentials, $csrf);
    authCheck($status === 200 && $user->getPasswordHash() === $hash, 'Restoring the original key recovers login without changing credentials.');
} finally {
    $manager->getConnection()->close();
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $item) { if ($item->isDir()) rmdir($item->getPathname()); else unlink($item->getPathname()); }
    rmdir($directory);
}
echo "Pepper HTTP legacy migration, failed-login safety, missing-key creation guard, session safety and backup recovery passed.\n";
