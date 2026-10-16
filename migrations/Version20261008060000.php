<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration as AbstractMigration;

/** Creates authentication tables using Doctrine's portable schema API. */
final class Version20261008060000 extends AbstractMigration
{
    /** Describes this migration for deployment operators. */
    public function getDescription(): string
    {
        return 'Create CMS identities and the permanent first-administrator setup claim.';
    }

    /** Avoids pretending MySQL DDL can be rolled back transactionally. */
    public function isTransactional(): bool
    {
        return false;
    }

    /** Creates portable schema definitions and lets Doctrine generate SQL. */
    public function up(Schema $schema): void
    {
        $definition = new Schema();
        $this->defineUsers($definition);
        $claim = $definition->createTable($this->name('auth_setup_claim'));
        $claim->addColumn('id', 'integer');
        $claim->setPrimaryKey(['id']);
        foreach ($this->platform->getCreateTablesSQL($definition->getTables()) as $sql) {
            $this->addSql($sql);
        }
    }

    private function defineUsers(Schema $definition): void
    {
        $users = $definition->createTable($this->name('auth_users'));
        $users->addColumn('id', 'integer', ['autoincrement' => true]);
        $users->addColumn('email', 'string', ['length' => 254]);
        $users->addColumn('passwordHash', 'string', ['length' => 255]);
        $users->addColumn('admin', 'boolean');
        $users->addColumn('active', 'boolean');
        $users->setPrimaryKey(['id']);
        $users->addUniqueIndex(['email'], $this->name('auth_users_email_unique'));
    }

    /** Removes authentication data only during an explicitly requested rollback. */
    public function down(Schema $schema): void
    {
        $this->addSql($this->platform->getDropTableSQL($this->name('auth_setup_claim')));
        $this->addSql($this->platform->getDropTableSQL($this->name('auth_users')));
    }
}
