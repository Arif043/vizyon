<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\Migrations\AbstractMigration;

/** Replaces the legacy administrator flag with a single persisted group. */
final class Version20261008100000 extends AbstractMigration
{
    /** Describes the data-preserving group conversion. */
    public function getDescription(): string
    {
        return 'Preserve administrators and assign existing regular users to the editor group.';
    }

    /** MySQL schema changes do not support transactional rollback. */
    public function isTransactional(): bool
    {
        return false;
    }

    /** Generates DDL through Doctrine; SQL is necessary only for legacy data backfill. */
    public function up(Schema $schema): void
    {
        $before = $schema->getTable('auth_users');
        $withGroup = clone $before;
        $withGroup->addColumn('userGroup', 'string', ['length' => 32, 'default' => 'editor']);
        $withGroup->addIndex(['userGroup', 'active'], 'auth_users_group_active');
        $this->alter($before, $withGroup);
        $this->addSql("UPDATE auth_users SET userGroup = CASE WHEN admin = 1 THEN 'administrator' ELSE 'editor' END");
        $final = clone $withGroup;
        $final->dropColumn('admin');
        $final->getColumn('userGroup')->setDefault(null);
        $this->alter($withGroup, $final);
    }

    /** Converts back to legacy permissions; moderator/editor distinctions are lost. */
    public function down(Schema $schema): void
    {
        $before = $schema->getTable('auth_users');
        $withAdmin = clone $before;
        $withAdmin->addColumn('admin', 'boolean', ['default' => false]);
        $this->alter($before, $withAdmin);
        $this->addSql("UPDATE auth_users SET admin = CASE WHEN userGroup = 'administrator' THEN 1 ELSE 0 END");
        $final = clone $withAdmin;
        $final->dropIndex('auth_users_group_active');
        $final->dropColumn('userGroup');
        $final->getColumn('admin')->setDefault(null);
        $this->alter($withAdmin, $final);
    }

    private function alter(Table $before, Table $after): void
    {
        $diff = $this->connection->createSchemaManager()->createComparator()->compareTables($before, $after);
        foreach ($this->platform->getAlterTableSQL($diff) as $sql) {
            $this->addSql($sql);
        }
    }
}
