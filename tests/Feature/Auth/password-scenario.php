<?php

declare(strict_types=1);

use Doctrine\ORM\{EntityManagerInterface, Tools\SchemaTool};
use Vizyon\Feature\Auth\Service\{LoginRateLimiter, SessionStore};

/** Runs password scenarios against isolated ORM data, credentials and sessions. */
function passwordScenario(callable $scenario): void
{
    $directory = sys_get_temp_dir() . '/vizyon-password-change-' . bin2hex(random_bytes(8));
    putenv('DATABASE_WRITE_URL=sqlite:///:memory:');
    $app = authIsolateRuntime(require dirname(__DIR__, 3) . '/bootstrap.php'); $container = $app->getContainer();
    $session = new MemorySession(); $container->extend(SessionStore::class)->setConcrete($session);
    $container->extend(LoginRateLimiter::class)->setConcrete(new LoginRateLimiter($directory));
    $manager = $container->get(EntityManagerInterface::class);
    (new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
    try { $scenario($app, $manager, $session); }
    finally {
        $manager->getConnection()->close();
        foreach (glob($directory . '/*') ?: [] as $file) unlink($file);
        if (is_dir($directory)) rmdir($directory);
    }
}

/** Creates one administrator and signs in through the real credential endpoints. */
function passwordAdmin($app): array
{
    [, $session] = authRequest($app, 'GET', '/api/v1/auth/session');
    $input = ['username' => 'password-admin', 'password' => 'old-password<&>123', 'fullName' => 'Password Admin'];
    [$status, $user] = authRequest($app, 'POST', '/api/v1/auth/setup', $input, ['X-CSRF-Token' => $session['data']['csrfToken']]);
    authCheck($status === 201, 'Password test administrator setup failed.');
    [, $login] = authRequest($app, 'POST', '/api/v1/auth/login', $input, ['X-CSRF-Token' => $session['data']['csrfToken']]);
    return [$user['data']['id'], ['X-CSRF-Token' => $login['data']['csrfToken']]];
}
