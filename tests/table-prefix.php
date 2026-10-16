<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Core\ApplicationFactory;
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Auth\Service\SessionStore;
use Vizyon\Feature\General\Model\WebsiteSettings;
use Vizyon\Shared\Http\ApiException;
use Vizyon\Shared\Persistence\{EntityManagerFactory, MigrationFactory, PrefixStore, TablePrefix};

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/MemorySession.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$directory = sys_get_temp_dir() . '/vizyon-prefix-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
putenv('DATABASE_WRITE_URL=' . (getenv('TABLE_PREFIX_TEST_DATABASE_URL') ?: 'sqlite:///' . $directory . '/test.sqlite'));
putenv('DATABASE_READ_URL');
putenv('DATABASE_TABLE_PREFIX');
putenv('APP_BASE_PATH');
$session = new MemorySession();
$apps = [];
$create = function () use ($directory, $session, &$apps) {
    $app = authIsolateRuntime(ApplicationFactory::create($directory));
    $app->getContainer()->extend(SessionStore::class)->setConcrete($session);
    $apps[] = $app;
    return $app;
};
$app = $create();
$manager = $app->getContainer()->get(EntityManagerInterface::class);
$body = ['username' => 'prefix-admin', 'password' => 'prefix-password-long', 'fullName' => 'Prefix Admin'];

try {
    MigrationFactory::migrate($manager);
    $settings = new WebsiteSettings(); $settings->title('Legacy data');
    $manager->persist($settings); $manager->flush();
    [, $data] = authRequest($app, 'GET', '/api/v1/auth/session');
    $csrf = ['X-CSRF-Token' => $data['data']['csrfToken']];
    authCheck($data['data']['registration']['tablePrefix'] === '', 'Legacy installation starts without an extra prefix.');
    foreach (['bad-prefix', 'SQL;DROP', '1bad', str_repeat('x', 17), ['array']] as $invalid) {
        [$status, $error] = authRequest($app, 'POST', '/api/v1/auth/setup', [...$body, 'tablePrefix' => $invalid], $csrf);
        authCheck($status === 422 && isset($error['error']['fields']['tablePrefix']), 'Unsafe identifiers need field-specific errors.');
    }
    // An existing namespace is never overwritten or adopted, even when it is empty.
    $collision = EntityManagerFactory::create([...$app->getContainer()->get('settings'), 'table_prefix' => 'taken_']);
    MigrationFactory::migrate($collision);
    [$status] = authRequest($app, 'POST', '/api/v1/auth/setup', [...$body, 'tablePrefix' => 'taken_'], $csrf);
    authCheck($status === 409 && !file_exists($directory . '/var/database/prefix.json'), 'Collisions must not change installation configuration.');
    $collision->getConnection()->close();
    [$status, $data] = authRequest($app, 'POST', '/api/v1/auth/setup', [...$body, 'tablePrefix' => 'site_'], $csrf);
    authCheck($status === 201 && $data['data']['admin'], 'First registration provisions a complete prefixed schema and administrator.');
    authCheck(PrefixStore::configured($directory) === 'site_', 'The prefix survives a new bootstrap without a database lookup.');
    authCheck($manager->getRepository(User::class)->count([]) === 0, 'Namespaced setup must not create a legacy account.');
    [$status] = authRequest($app, 'POST', '/api/v1/auth/setup', $body, $csrf);
    authCheck($status === 409, 'An already-started legacy request cannot create another admin after namespace activation.');
    $app = $create();
    $prefixed = $app->getContainer()->get(EntityManagerInterface::class);
    authCheck($prefixed->getClassMetadata(User::class)->getTableName() === 'site_auth_users', 'ORM uses the saved namespace.');
    [$status, $data] = authRequest($app, 'POST', '/api/v1/auth/login', $body, $csrf);
    authCheck($status === 200 && $data['data']['user']['admin'], 'Login after a fresh bootstrap uses the prefixed users table.');
    $csrf = ['X-CSRF-Token' => $data['data']['csrfToken']];
    [$status, $data] = authRequest($app, 'GET', '/api/v1/auth/session');
    authCheck(!$data['data']['registration']['setupAvailable'] && $data['data']['registration']['tablePrefixLocked'], 'Completed setup locks the prefix.');
    [$status] = authRequest($app, 'POST', '/api/v1/auth/setup', [...$body, 'tablePrefix' => 'other_'], $csrf);
    authCheck($status === 409 && PrefixStore::configured($directory) === 'site_', 'Prefix changes are rejected after installation.');
    [$status] = authRequest($app, 'POST', '/api/v1/admin/general', ['defaultTitle' => 'Prefixed website'], $csrf);
    authCheck($status === 200, 'Other features write through the same prefixed ORM mapping.');
    $manager->clear();
    authCheck($manager->find(WebsiteSettings::class, 1)->titleFor(null) === 'Legacy data', 'Existing unprefixed data must remain untouched.');
    MigrationFactory::migrate($prefixed);
    $names = $prefixed->getConnection()->createSchemaManager()->listTableNames();
    foreach (['site_auth_users', 'site_auth_setup_claim', 'site_cms_page_draft_media', 'site_cms_blog_post_media', 'site_doctrine_migration_versions'] as $name) {
        authCheck(in_array($name, $names, true), 'Entity, join and migration history tables all need prefixes: ' . $name);
    }
    foreach ($prefixed->getMetadataFactory()->getAllMetadata() as $metadata) {
        authCheck(str_starts_with($metadata->getTableName(), 'site_'), 'Every entity is namespaced.');
        foreach ($metadata->associationMappings as $mapping) {
            if ($mapping instanceof Doctrine\ORM\Mapping\ManyToManyOwningSideMapping) authCheck(str_starts_with($mapping->joinTable->name, 'site_'), 'Association mappings are namespaced.');
        }
    }
    putenv('DATABASE_TABLE_PREFIX=conflict_');
    try { PrefixStore::configured($directory); throw new LogicException('A conflicting environment was accepted.'); }
    catch (RuntimeException $error) { authCheck(str_contains($error->getMessage(), 'conflicts'), 'Configuration conflicts must fail closed.'); }
    putenv('DATABASE_TABLE_PREFIX');
    foreach (['', 'a', 'test_123'] as $value) authCheck((new TablePrefix($value))->value === $value, 'Portable prefixes are valid.');
} finally {
    foreach ($apps as $instance) $instance->getContainer()->get(EntityManagerInterface::class)->getConnection()->close();
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $item) { if ($item->isDir()) rmdir($item->getPathname()); else unlink($item->getPathname()); }
    rmdir($directory);
}
echo "Table prefix: migrations, collisions, setup, restart/login, ORM associations, namespace isolation and locking passed.\n";
