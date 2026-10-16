<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Vizyon\Shared\Persistence\PrefixMigration as AbstractMigration;

/** Adds complete names without fabricating names for legacy accounts. */
final class Version20261008200000 extends AbstractMigration
{
    /** Describes the backwards-compatible schema extension. */
    public function getDescription(): string
    {
        return 'Add fullName; legacy names remain unknown until supplied by an administrator.';
    }

    /** MySQL DDL commits implicitly. */
    public function isTransactional(): bool
    {
        return false;
    }

    /** Adds the nullable legacy-compatible column through Doctrine schema tools. */
    public function up(Schema $schema): void
    {
        $before = $schema->getTable($this->name('auth_users'));
        $after = clone $before;
        $after->addColumn('fullName', 'string', ['length' => 200, 'notnull' => false]);
        $this->alter($before, $after);
    }

    /** Removes stored names; rolling back loses this profile data. */
    public function down(Schema $schema): void
    {
        $before = $schema->getTable($this->name('auth_users'));
        $after = clone $before;
        $after->dropColumn('fullName');
        $this->alter($before, $after);
    }

    private function alter(Table $before, Table $after): void
    {
        $diff = $this->connection->createSchemaManager()->createComparator()->compareTables($before, $after);
        foreach ($this->platform->getAlterTableSQL($diff) as $sql) {
            $this->addSql($sql);
        }
    }
}
