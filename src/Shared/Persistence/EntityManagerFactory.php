<?php

declare(strict_types=1);

namespace Vizyon\Shared\Persistence;

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use RuntimeException;

/** Configures Doctrine ORM with feature-local attribute mappings. */
final class EntityManagerFactory
{
    /** Creates an ORM manager; database access stays lazy until the first query. */
    public static function create(array $settings): EntityManager
    {
        if ($settings['database_url'] === '') {
            throw new RuntimeException('DATABASE_URL must be configured.');
        }
        $parser = new DsnParser(['mysql' => 'pdo_mysql', 'sqlite' => 'pdo_sqlite']);
        $parameters = $parser->parse($settings['database_url']);
        $configuration = new Configuration();
        $configuration->setMetadataDriverImpl(new AttributeDriver(
            glob(dirname(__DIR__, 2) . '/Feature/*/Model') ?: [],
        ));
        $configuration->enableNativeLazyObjects(true);

        return new EntityManager(DriverManager::getConnection($parameters), $configuration);
    }
}
