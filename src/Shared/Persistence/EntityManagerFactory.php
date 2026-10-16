<?php

declare(strict_types=1);

namespace Vizyon\Shared\Persistence;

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
            throw new RuntimeException('DATABASE_WRITE_URL must be configured.');
        }
        $configuration = new Configuration();
        $configuration->setMetadataDriverImpl(new AttributeDriver(
            glob(dirname(__DIR__, 2) . '/Feature/*/Model') ?: [],
        ));
        $configuration->enableNativeLazyObjects(true);

        $events = new \Doctrine\Common\EventManager();
        $events->addEventListener(['loadClassMetadata'], new PrefixMetadata(new TablePrefix($settings['table_prefix'] ?? '')));
        return new EntityManager(ConnectionFactory::create($settings), $configuration, $events);
    }
}
