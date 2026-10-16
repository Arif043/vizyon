<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Core\ApplicationFactory;
use Vizyon\Feature\Auth\Service\SessionStore;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';

$directory = sys_get_temp_dir() . '/vizyon-fresh-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
putenv('DATABASE_WRITE_URL=sqlite:///' . $directory . '/test.sqlite');
putenv('DATABASE_READ_URL');
putenv('APP_BASE_PATH');
$session = new MemorySession();
$apps = [];
$create = function () use ($directory, $session, &$apps) {
    $app = authIsolateRuntime(ApplicationFactory::create($directory));
    $app->getContainer()->extend(SessionStore::class)->setConcrete($session);
    $apps[] = $app;
    return $app;
};
$body = ['username' => 'fresh-admin', 'password' => 'fresh-password-long', 'fullName' => 'Fresh Admin'];

try {
    foreach ([[null, 'chosen_'], ['site_', 'site_'], ['', '']] as [$configured, $prefix]) {
        putenv($configured === null ? 'DATABASE_TABLE_PREFIX' : 'DATABASE_TABLE_PREFIX=' . $configured);
        putenv('DATABASE_TABLE_PREFIX_DEFAULT=suggested_');
        $app = $create();
        $manager = $app->getContainer()->get(EntityManagerInterface::class);
        $before = $manager->getConnection()->createSchemaManager()->listTableNames();
        $session->set('user_id', 999);
        $session->set('last_activity', time());
        [$status, $data] = authRequest($app, 'GET', '/api/v1/auth/session');
        authCheck($status === 200 && $data['data']['user'] === null && $data['data']['registration']['setupAvailable'], 'Fresh installations must expose setup without querying absent tables.');
        authCheck($data['data']['registration']['tablePrefixLocked'] === ($configured !== null), 'Only explicit configuration may lock the initial selection.');
        authCheck($data['data']['registration']['tablePrefix'] === ($configured ?? 'suggested_'), 'Editable defaults must be prefilled without being enforced.');
        authCheck($before === $manager->getConnection()->createSchemaManager()->listTableNames(), 'GET session must not create tables.');
        $csrf = ['X-CSRF-Token' => $data['data']['csrfToken']];
        [$status] = authRequest($app, 'POST', '/api/v1/auth/setup', [...$body, 'password' => 'short', 'tablePrefix' => $prefix], $csrf);
        authCheck($status === 422 && $before === $manager->getConnection()->createSchemaManager()->listTableNames(), 'Invalid registration must not provision tables.');
        [$status] = authRequest($app, 'POST', '/api/v1/auth/setup', [...$body, 'tablePrefix' => $prefix]);
        authCheck($status === 403 && $before === $manager->getConnection()->createSchemaManager()->listTableNames(), 'CSRF must be checked before provisioning.');
        [$status] = authRequest($app, 'POST', '/api/v1/auth/setup', [...$body, 'tablePrefix' => $prefix], $csrf);
        authCheck($status === 201, 'First registration must migrate the chosen namespace and create its administrator.');
        $app = $create();
        [$status, $data] = authRequest($app, 'POST', '/api/v1/auth/login', $body, $csrf);
        authCheck($status === 200 && $data['data']['user']['admin'], 'The new administrator must be able to log in.');
        $session->clear();
        // A new project directory shares this database, but not the previous prefix manifest.
        foreach (['prefix.json', 'setup.lock'] as $file) if (is_file($directory . '/var/database/' . $file)) unlink($directory . '/var/database/' . $file);
    }
    // A partial schema is not a new installation: fail closed instead of exposing setup.
    $app = $create();
    $manager = $app->getContainer()->get(EntityManagerInterface::class);
    $manager->getConnection()->executeStatement('DROP TABLE auth_setup_claim');
    $response = $app->handle((new \Slim\Psr7\Factory\ServerRequestFactory())->createServerRequest('GET', '/api/v1/auth/session'));
    $status = $response->getStatusCode();
    authCheck($status === 500, 'Missing tables in an existing installation must not reopen registration.');
    putenv('DATABASE_TABLE_PREFIX=lost_');
    (new \Vizyon\Shared\Persistence\PrefixStore($directory . '/var/database'))->write(new \Vizyon\Shared\Persistence\TablePrefix('lost_'), 'ready');
    $app = $create();
    $response = $app->handle((new \Slim\Psr7\Factory\ServerRequestFactory())->createServerRequest('GET', '/api/v1/auth/session'));
    authCheck($response->getStatusCode() === 500, 'A saved installation must never reopen registration after losing all its tables.');
} finally {
    foreach ($apps as $app) $app->getContainer()->get(EntityManagerInterface::class)->getConnection()->close();
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $item) { if ($item->isDir()) rmdir($item->getPathname()); else unlink($item->getPathname()); }
    rmdir($directory);
    putenv('DATABASE_TABLE_PREFIX');
    putenv('DATABASE_TABLE_PREFIX_DEFAULT');
}
echo "Fresh installation: read-only detection, stale sessions, validation, CSRF, migration, login and partial-schema protection passed.\n";
