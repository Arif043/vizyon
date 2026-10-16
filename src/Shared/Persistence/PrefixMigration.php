<?php

declare(strict_types=1);

namespace Vizyon\Shared\Persistence;

use Doctrine\Migrations\AbstractMigration;

/** Keeps historical migration identities while resolving installation-specific names. */
abstract class PrefixMigration extends AbstractMigration
{
    /** Must be used for schema names and DBAL data migrations, never SQL string replacement. */
    protected function name(string $name): string
    {
        return (new TablePrefix($this->connection->getParams()['vizyon_table_prefix'] ?? ''))->name($name);
    }
}
