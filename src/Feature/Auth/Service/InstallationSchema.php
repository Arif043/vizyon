<?php

declare(strict_types=1);

namespace Vizyon\Feature\Auth\Service;

use Doctrine\DBAL\Connections\PrimaryReadReplicaConnection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Vizyon\Shared\Persistence\{PrefixStore, TablePrefix};

/** Distinguishes an untouched namespace from a damaged or already provisioned installation. */
final readonly class InstallationSchema
{
    /** Receives ORM mappings and the installation's private setup manifest. */
    public function __construct(private EntityManagerInterface $manager, private PrefixStore $store) {}

    /** Reads schema metadata only; never creates tables, migration history or secrets. */
    public function isEmpty(): bool
    {
        if ($this->store->read() !== null) return false;
        $connection = $this->manager->getConnection();
        if ($connection instanceof PrimaryReadReplicaConnection) $connection->ensureConnectedToPrimary();
        $schema = (new SchemaTool($this->manager))->getSchemaFromMetadata($this->manager->getMetadataFactory()->getAllMetadata());
        $owned = array_map(static fn ($table) => strtolower($table->getName()), $schema->getTables());
        $prefix = new TablePrefix($connection->getParams()['vizyon_table_prefix'] ?? '');
        $owned[] = $prefix->name('doctrine_migration_versions');
        $existing = array_map(strtolower(...), $connection->createSchemaManager()->listTableNames());
        return array_intersect($owned, $existing) === [];
    }
}
