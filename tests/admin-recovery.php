<?php

declare(strict_types=1);

use Vizyon\Core\ApplicationFactory;
use Vizyon\Feature\Auth\Service\{SessionStore, AdminRecovery};
use Vizyon\Feature\ApiAccess\Model\ApiToken;
use Doctrine\ORM\EntityManagerInterface;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
$root = dirname(__DIR__); $directory = sys_get_temp_dir() . '/vizyon-recovery-' . bin2hex(random_bytes(8)); mkdir($directory, 0700);
putenv('DATABASE_WRITE_URL=sqlite:///' . $directory . '/db.sqlite'); putenv('DATABASE_READ_URL'); putenv('APP_BASE_PATH=');
file_put_contents($directory . '/.env', 'DATABASE_WRITE_URL=sqlite:///' . $directory . "/db.sqlite\nAUTH_COOKIE_SECURE=false\n");
$app = ApplicationFactory::create($directory); $container = $app->getContainer();
$session = new MemorySession(); $container->extend(SessionStore::class)->setConcrete($session);
$admin = ['username' => 'operator', 'fullName' => 'Operator', 'password' => 'original-password-123'];
$manager = null;
try {
    [, $data] = authRequest($app, 'GET', '/api/v1/auth/session'); $csrf = ['X-CSRF-Token' => $data['data']['csrfToken']];
    [$status] = authRequest($app, 'POST', '/api/v1/auth/setup', [...$admin, 'tablePrefix' => 'recovery_'], $csrf); authCheck($status === 201, 'Fixture setup failed.');
    // Reboot against the chosen namespace, exactly like the browser after setup.
    $app = ApplicationFactory::create($directory); $container = $app->getContainer(); $container->extend(SessionStore::class)->setConcrete($session);
    [, $data] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf); $csrf = ['X-CSRF-Token' => $data['data']['csrfToken']];
    $manager = $container->get(EntityManagerInterface::class);
    $user = $manager->getRepository(\Vizyon\Feature\Auth\Model\User::class)->findByUsername('operator');
    $token = new ApiToken(bin2hex(random_bytes(16)), $user, 'Recovery test', hash('sha256', 'test-only-token'), new DateTimeImmutable(), new DateTimeImmutable('+1 day'));
    $manager->persist($token); $manager->flush();
    try { $container->get(AdminRecovery::class)->recover('missing-user', 'new-test-password-123'); throw new LogicException('Unknown account adopted.'); } catch (RuntimeException) {}
    $oldHash = $user->getPasswordHash();
    try { $container->get(AdminRecovery::class)->recover('operator', 'short'); throw new LogicException('Short password accepted.'); } catch (\Vizyon\Shared\Http\ApiException) {}
    authCheck($oldHash === $user->getPasswordHash(), 'Rejected recovery must leave credentials unchanged.');
    $pipes = [];
    $process = proc_open([PHP_BINARY, $root . '/bin/vizyon', 'admin:recover', 'operator', '--password-stdin'],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $directory);
    fwrite($pipes[0], "new-test-password-123\n"); fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]); $errors = stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
    authCheck(proc_close($process) === 0 && !str_contains($output . $errors, 'new-test-password'), 'CLI recovery failed or leaked its password: ' . $errors);
    $manager->clear();
    [, $data] = authRequest($app, 'GET', '/api/v1/auth/session'); authCheck($data['data']['user'] === null, 'Recovery must invalidate the old session.');
    authCheck(!$manager->getRepository(ApiToken::class)->find($token->view(new DateTimeImmutable())['id'])->accepts('test-only-token', new DateTimeImmutable()), 'Recovery must revoke existing tokens.');
    $csrf = ['X-CSRF-Token' => $data['data']['csrfToken']];
    [$status] = authRequest($app, 'POST', '/api/v1/auth/login', $admin, $csrf); authCheck($status === 401, 'The previous password must fail.');
    [$status] = authRequest($app, 'POST', '/api/v1/auth/login', [...$admin, 'password' => 'new-test-password-123'], $csrf); authCheck($status === 200, 'Recovered admin must be able to log in.');
} finally {
    $manager?->getConnection()->close();
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $item) { if ($item->isDir()) rmdir($item->getPathname()); else unlink($item->getPathname()); } rmdir($directory);
}
echo "Admin recovery CLI, password policy, namespace isolation, session/token revocation and login passed.\n";
