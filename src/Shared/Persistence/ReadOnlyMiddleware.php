<?php

declare(strict_types=1);

namespace Vizyon\Shared\Persistence;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\{Connection, Middleware};
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;

/** Enforces read-only database sessions for the CMS read connection. */
final class ReadOnlyMiddleware implements Middleware
{
    /** Wraps connection creation without inspecting or rewriting application SQL. */
    public function wrap(Driver $driver): Driver
    {
        return new class ($driver) extends AbstractDriverMiddleware {
            /**
             * Enables database-enforced read protection before any application query.
             * @param array<string, mixed> $params Includes the CMS-only vizyonReadOnly flag.
             */
            public function connect(#[\SensitiveParameter] array $params): Connection
            {
                $connection = parent::connect($params);
                if ($params['vizyonReadOnly'] ?? false) {
                    $connection->exec(match ($params['driver']) {
                        'pdo_mysql' => 'SET SESSION TRANSACTION READ ONLY',
                        'pdo_sqlite' => 'PRAGMA query_only = ON',
                        default => throw new \RuntimeException('Unsupported read-only database driver.'),
                    });
                }
                return $connection;
            }
        };
    }
}
