<?php

declare(strict_types=1);

namespace Vizyon\Feature\Auth\Service;

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Auth\Model\{Credentials, User};
use Vizyon\Shared\Http\ApiException;
use Vizyon\Shared\Persistence\{EntityManagerFactory, MigrationFactory, NamespaceLock, PrefixStore, TablePrefix};

/** Coordinates one-time namespace provisioning independently of account/password logic. */
final class PrefixSetup
{
    /** Receives the active installation and private publication store. */
    public function __construct(private AccountService $accounts, private EntityManagerInterface $manager,
        private PrefixStore $store, private array $settings) {}

    /** Adds installation choices to the first-registration status only. */
    public function status(): array
    {
        $saved = $this->store->read();
        return ['tablePrefix' => $saved['prefix'] ?? $this->settings['table_prefix'],
            'tablePrefixLocked' => $saved !== null || getenv('DATABASE_TABLE_PREFIX') !== false];
    }

    /** Legacy clients without this optional field keep their existing setup behavior. */
    public function setup(Credentials $credentials, mixed $body): User
    {
        $explicit = is_array($body) && array_key_exists('tablePrefix', $body);
        $value = $explicit ? $body['tablePrefix'] : $this->settings['table_prefix'];
        if (!is_string($value)) throw new ApiException(422, 'invalid_table_prefix', 'Bitte einen gültigen Tabellenpräfix eingeben.', ['tablePrefix' => 'Bitte Text eingeben.']);
        $prefix = new TablePrefix($value);
        return $this->store->locked(fn () => $this->provision($credentials, $prefix, $explicit));
    }

    private function provision(Credentials $credentials, TablePrefix $prefix, bool $explicit): User
    {
        $saved = $this->store->read();
        if (($saved['state'] ?? null) === 'ready' && $saved['prefix'] !== $this->settings['table_prefix']) $this->completed();
        $connection = $this->manager->getConnection();
        if ($connection instanceof \Doctrine\DBAL\Connections\PrimaryReadReplicaConnection) $connection->ensureConnectedToPrimary();
        if (!$this->accounts->registrationStatus()['setupAvailable']) $this->completed();
        if (($saved !== null && $saved['prefix'] !== $prefix->value)
            || (getenv('DATABASE_TABLE_PREFIX') !== false && getenv('DATABASE_TABLE_PREFIX') !== $prefix->value)) {
            throw new ApiException(409, 'table_prefix_locked', 'Der Tabellenpräfix wurde bereits festgelegt. Bitte die Seite neu laden.');
        }
        if ($prefix->value === $this->settings['table_prefix']) {
            if ((new InstallationSchema($this->manager, $this->store))->isEmpty()) return $this->createNamespace($credentials, $prefix, false);
            if ($explicit) $this->store->write($prefix, 'ready');
            return $this->accounts->setup($credentials);
        }
        return $this->createNamespace($credentials, $prefix, $saved !== null);
    }

    private function createNamespace(Credentials $credentials, TablePrefix $prefix, bool $resuming): User
    {
        $manager = EntityManagerFactory::create([...$this->settings, 'table_prefix' => $prefix->value]);
        try {
            return NamespaceLock::run($manager->getConnection(), $prefix, function () use ($manager, $prefix, $resuming, $credentials): User {
                $this->checkTables($manager, $prefix, $resuming);
                $this->store->write($prefix, 'pending');
                MigrationFactory::migrate($manager);
                // Activate before account creation so failed account transactions can be retried normally.
                $this->store->write($prefix, 'ready');
                return $this->namespaceAccounts($manager)->setup($credentials);
            });
        } finally { $manager->getConnection()->close(); }
    }

    private function namespaceAccounts(EntityManagerInterface $manager): AccountService
    {
        $users = $manager->getRepository(User::class);
        $pepper = new PasswordPepper($this->settings['auth_pepper_directory'], fn () => !$users->hasPepperedPasswords(),
            $this->settings['project_directory'] . '/public');
        return new AccountService($manager, $users, new PasswordHasher($pepper), new InstallationSchema($manager, $this->store));
    }

    private function checkTables(EntityManagerInterface $manager, TablePrefix $prefix, bool $resuming): void
    {
        $connection = $manager->getConnection();
        if ($connection instanceof \Doctrine\DBAL\Connections\PrimaryReadReplicaConnection) $connection->ensureConnectedToPrimary();
        if ($resuming) return;
        $schema = (new \Doctrine\ORM\Tools\SchemaTool($manager))->getSchemaFromMetadata($manager->getMetadataFactory()->getAllMetadata());
        $owned = array_map(static fn ($table) => strtolower($table->getName()), $schema->getTables());
        $owned[] = $prefix->name('doctrine_migration_versions');
        foreach ($connection->createSchemaManager()->listTableNames() as $name) {
            if (in_array(strtolower($name), $owned, true)) {
                throw new ApiException(409, 'table_prefix_in_use', 'Dieser Tabellenpräfix wird bereits verwendet. Bitte einen anderen wählen.', ['tablePrefix' => 'Der Präfix ist bereits belegt.']);
            }
        }
    }

    private function completed(): never
    {
        throw new ApiException(409, 'setup_completed', 'Die Ersteinrichtung ist bereits abgeschlossen.');
    }
}
