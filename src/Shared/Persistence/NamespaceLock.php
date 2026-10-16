<?php

declare(strict_types=1);

namespace Vizyon\Shared\Persistence;

use Closure;
use Doctrine\DBAL\{Connection, Connections\PrimaryReadReplicaConnection, Platforms\AbstractMySQLPlatform};
use Vizyon\Shared\Http\ApiException;

/** Serializes namespace allocation across separate projects sharing one MariaDB server. */
final class NamespaceLock
{
    /** MariaDB advisory locks require native DBAL SQL; they are not application data queries. */
    public static function run(Connection $connection, TablePrefix $prefix, Closure $operation): mixed
    {
        if ($connection instanceof PrimaryReadReplicaConnection) $connection->ensureConnectedToPrimary();
        if (!$connection->getDatabasePlatform() instanceof AbstractMySQLPlatform) return $operation();
        $key = 'vizyon-prefix-' . substr(hash('sha256', $connection->getDatabase() . ':' . $prefix->value), 0, 48);
        if ((int) $connection->fetchOne('SELECT GET_LOCK(?, 0)', [$key]) !== 1) {
            throw new ApiException(409, 'setup_in_progress', 'Diese Tabellen werden gerade eingerichtet. Bitte kurz warten und erneut versuchen.');
        }
        try { return $operation(); }
        finally { $connection->fetchOne('SELECT RELEASE_LOCK(?)', [$key]); }
    }
}
