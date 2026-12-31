<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration;

/** The list of addresses a sending service reported (bounce, spam complaint, unsubscribe); follows Version20261230090000. */
final class Version20261231090000 extends PrefixMigration
{
    /** Describes the additive schema change. */
    public function getDescription(): string { return 'Add the list of reported e-mail addresses.'; }

    /** MariaDB commits DDL implicitly. */
    public function isTransactional(): bool { return false; }

    /** Creates the table resumably; only the hash of an address is stored. */
    public function up(Schema $schema): void
    {
        $name = $this->name('cms_mail_suppressions');
        $table = $schema->hasTable($name) ? $schema->getTable($name) : $schema->createTable($name);
        foreach (['addressHash' => 64, 'kind' => 20, 'reason' => 200] as $column => $length) {
            if (!$table->hasColumn($column)) $table->addColumn($column, 'string', ['length' => $length]);
        }
        if (!$table->hasColumn('reportedAt')) $table->addColumn('reportedAt', 'datetime_immutable');
        if (!$table->getPrimaryKey()) $table->setPrimaryKey(['addressHash']);
    }

    /** Drops the list; reported addresses then get e-mails again. */
    public function down(Schema $schema): void
    {
        if ($schema->hasTable($this->name('cms_mail_suppressions'))) $schema->dropTable($this->name('cms_mail_suppressions'));
    }
}
