<?php

declare(strict_types=1);

namespace Vizyon\Shared\Persistence;

use Doctrine\Migrations\Configuration\EntityManager\ExistingEntityManager;
use Doctrine\Migrations\Configuration\Migration\ConfigurationArray;
use Doctrine\Migrations\{DependencyFactory, MigratorConfiguration};
use Doctrine\ORM\EntityManagerInterface;

/** Shares migration configuration between CLI upgrades and initial namespaced setup. */
final class MigrationFactory
{
    /** Isolates version bookkeeping as well as application tables. */
    public static function create(EntityManagerInterface $manager): DependencyFactory
    {
        $prefix = new TablePrefix($manager->getConnection()->getParams()['vizyon_table_prefix'] ?? '');
        $configuration = require dirname(__DIR__, 3) . '/config/migrations.php';
        $configuration['table_storage']['table_name'] = $prefix->name('doctrine_migration_versions');
        $connection = $manager->getConnection();
        if ($connection instanceof \Doctrine\DBAL\Connections\PrimaryReadReplicaConnection) $connection->ensureConnectedToPrimary();
        return DependencyFactory::fromEntityManager(new ConfigurationArray($configuration), new ExistingEntityManager($manager));
    }

    /** Runs the normal Doctrine migration history, not SchemaTool, in production. */
    public static function migrate(EntityManagerInterface $manager): void
    {
        $dependencies = self::create($manager);
        $dependencies->getMetadataStorage()->ensureInitialized();
        $version = $dependencies->getVersionAliasResolver()->resolveVersionAlias('latest');
        $plan = $dependencies->getMigrationPlanCalculator()->getPlanUntilVersion($version);
        $dependencies->getMigrator()->migrate($plan, new MigratorConfiguration());
    }
}
