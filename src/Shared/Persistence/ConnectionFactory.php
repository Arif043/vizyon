<?php

declare(strict_types=1);

namespace Vizyon\Shared\Persistence;

use Doctrine\DBAL\{Configuration, Connection, DriverManager};
use Doctrine\DBAL\Connections\PrimaryReadReplicaConnection;
use Doctrine\DBAL\Tools\DsnParser;

/** Keeps read/write routing exclusively inside CMS persistence. */
final class ConnectionFactory
{
    /** Reads use protected sessions; writes/transactions switch to the primary. */
    public static function create(array $settings): Connection
    {
        $parser = new DsnParser(['mysql' => 'pdo_mysql', 'sqlite' => 'pdo_sqlite']);
        $primary = $parser->parse($settings['database_url']);
        $read = $parser->parse(($settings['database_read_url'] ?? '') ?: $settings['database_url']);
        if ($read['driver'] !== $primary['driver']) throw new \RuntimeException('Read and write database drivers must match.');
        $config = new Configuration();
        $config->setMiddlewares([new ReadOnlyMiddleware()]);
        return DriverManager::getConnection([
            'vizyon_table_prefix' => (new TablePrefix($settings['table_prefix'] ?? ''))->value,
            ...array_intersect_key($primary, ['serverVersion' => true]),
            'driver' => $primary['driver'], 'wrapperClass' => PrimaryReadReplicaConnection::class,
            'primary' => $primary, 'replica' => [[...$read, 'vizyonReadOnly' => true]],
        ], $config);
    }
}
