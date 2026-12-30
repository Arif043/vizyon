<?php

declare(strict_types=1);

namespace Vizyon\Testing;

use Doctrine\ORM\{EntityManager, EntityManagerInterface};
use Doctrine\ORM\Tools\SchemaTool;
use Vizyon\Shared\Persistence\EntityManagerFactory;

/**
 * A real but throwaway database: SQLite in memory with the schema of all entities. Repositories run their
 * real queries against it, so they are not mocked. Data is gone once the connection closes.
 */
final class MemoryDatabase
{
    /** Creates an entity manager on a new, empty database. */
    public static function create(string $tablePrefix = ''): EntityManager
    {
        $manager = EntityManagerFactory::create(['database_url' => 'sqlite:///:memory:', 'table_prefix' => $tablePrefix]);
        self::createSchema($manager);
        return $manager;
    }

    /** Creates all tables in the database of an existing manager. */
    public static function createSchema(EntityManagerInterface $manager): void
    {
        (new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
    }
}
