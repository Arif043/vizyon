<?php

declare(strict_types=1);

use Vizyon\Feature\Auth\Model\{Credentials, User};
use Vizyon\Feature\Auth\Service\{AccountService, PasswordHasher, PrefixSetup};
use Vizyon\Feature\Content\Model\PageDraft;
use Vizyon\Feature\Auth\Model\PasswordChangeInput;
use Vizyon\Feature\Auth\Service\PasswordChangeService;
use Vizyon\Shared\Persistence\{EntityManagerFactory, MigrationFactory, NamespaceLock, PrefixStore, TablePrefix};

require dirname(__DIR__) . '/vendor/autoload.php';
$settings = require dirname(__DIR__) . '/config/settings.php';
$prefix = 'test_' . bin2hex(random_bytes(4)) . '_';
$settings['table_prefix'] = $prefix;
$manager = EntityManagerFactory::create($settings);
$connection = $manager->getConnection();
$connection->ensureConnectedToPrimary();
if (!$connection->getDatabasePlatform() instanceof Doctrine\DBAL\Platforms\AbstractMySQLPlatform) {
    throw new RuntimeException('This integration test requires a MariaDB/MySQL connection.');
}
$schema = $connection->createSchemaManager();
foreach ($schema->listTableNames() as $name) {
    if (str_starts_with($name, $prefix)) throw new RuntimeException('Test namespace collision; no changes were made.');
}
$directory = sys_get_temp_dir() . '/vizyon-mariadb-prefix-' . bin2hex(random_bytes(6));
mkdir($directory, 0700);
try {
    MigrationFactory::migrate($manager);
    $competitor = EntityManagerFactory::create($settings)->getConnection();
    try {
        NamespaceLock::run($connection, new TablePrefix($prefix), function () use ($competitor, $prefix): void {
            try {
                NamespaceLock::run($competitor, new TablePrefix($prefix), static fn () => throw new RuntimeException('Duplicate namespace lock acquired.'));
                throw new RuntimeException('Competing setup was not rejected.');
            } catch (Vizyon\Shared\Http\ApiException $error) {
                if ($error->errorCode !== 'setup_in_progress') throw $error;
            }
        });
        NamespaceLock::run($competitor, new TablePrefix($prefix), static fn () => true);
    } finally { $competitor->close(); }
    $pepper = new \Vizyon\Feature\Auth\Service\PasswordPepper($directory, fn () => !$manager->getRepository(User::class)->hasPepperedPasswords());
    $passwords = new PasswordHasher($pepper);
    $store = new PrefixStore($directory);
    $accounts = new AccountService($manager, $manager->getRepository(User::class), $passwords,
        new \Vizyon\Feature\Auth\Service\InstallationSchema($manager, $store));
    $setup = new PrefixSetup($accounts, $manager, $store, $settings);
    $body = ['username' => 'prefix-test', 'password' => 'temporary-test-password', 'fullName' => 'Temporary Test', 'tablePrefix' => $prefix];
    $user = $setup->setup(Credentials::fromInput($body, true), $body);
    if (!$user->isAdmin() || $store->read()['prefix'] !== $prefix) throw new RuntimeException('Prefixed setup failed.');
    $text = str_repeat('😀', 500000); $page = new PageDraft('long-text', 'de-DE');
    $page->saveMetadata($text, []); $page->saveSection('hero', ['text' => $text], []);
    $manager->persist($page); $manager->flush();
    (new PasswordChangeService($manager, $passwords))->change($user, (int) $user->getId(),
        PasswordChangeInput::fromInput(['currentPassword' => $body['password'], 'password' => 'rotated-test-password'], true));
    $reader = EntityManagerFactory::create($settings);
    try {
        if (!$reader->getRepository(User::class)->findByUsername('prefix-test')?->isAdmin()) throw new RuntimeException('New read-only connection did not find the prefixed admin.');
        $changedUser = $reader->find(User::class, $user->getId());
        if ($changedUser->credentialVersion() !== 2 || !$passwords->verify('rotated-test-password', $changedUser->getPasswordHash())) throw new RuntimeException('Prefixed MariaDB password change failed.');
        $saved = $reader->find(PageDraft::class, PageDraft::identity('long-text', 'de-DE'));
        if ($saved?->values()['title'] !== $text || $saved->publication()['sections']['hero']['text'] !== $text) throw new RuntimeException('MariaDB truncated long Unicode text.');
    } finally { $reader->getConnection()->close(); }
    MigrationFactory::migrate($manager);
} finally {
    // Drop only actual tables from the collision-checked, randomly allocated test namespace.
    $tables = array_values(array_filter($schema->listTables(), static fn ($table) => str_starts_with($table->getName(), $prefix)));
    $owned = new Doctrine\DBAL\Schema\Schema($tables);
    foreach ($owned->toDropSql($connection->getDatabasePlatform()) as $sql) $connection->executeStatement($sql);
    $connection->close();
    foreach (glob($directory . '/*') ?: [] as $file) unlink($file);
    rmdir($directory);
}
echo "MariaDB migrations, prefixed setup, fresh read-only connection and repeat migration passed; temporary test tables removed.\n";
