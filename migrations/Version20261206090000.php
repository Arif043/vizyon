<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration;

/** Adds the e-mail outbox used by appointment confirmations and later modules. */
final class Version20261206090000 extends PrefixMigration
{
    /** Describes the additive schema change. */
    public function getDescription(): string { return 'Add the e-mail outbox.'; }

    /** MariaDB commits DDL implicitly. */
    public function isTransactional(): bool { return false; }

    /** Creates the table resumably; existing data is untouched. */
    public function up(Schema $schema): void
    {
        $name = $this->name('cms_mail_outbox');
        $table = $schema->hasTable($name) ? $schema->getTable($name) : $schema->createTable($name);
        $strings = ['id' => 32, 'purpose' => 60, 'recipient' => 254, 'recipientName' => 200, 'subject' => 255, 'status' => 12];
        foreach ($strings as $column => $length) if (!$table->hasColumn($column)) $table->addColumn($column, 'string', ['length' => $length]);
        if (!$table->hasColumn('textBody')) $table->addColumn('textBody', 'text');
        if (!$table->hasColumn('htmlBody')) $table->addColumn('htmlBody', 'text', ['notnull' => false]);
        if (!$table->hasColumn('attachments')) $table->addColumn('attachments', 'json');
        if (!$table->hasColumn('attempts')) $table->addColumn('attempts', 'integer');
        foreach (['sendAfter' => true, 'createdAt' => true, 'claimedAt' => false, 'sentAt' => false] as $column => $required) {
            if (!$table->hasColumn($column)) $table->addColumn($column, 'datetime_immutable', ['notnull' => $required]);
        }
        if (!$table->hasColumn('lastError')) $table->addColumn('lastError', 'string', ['length' => 500, 'notnull' => false]);
        if (!$table->getPrimaryKey()) $table->setPrimaryKey(['id']);
        if (!$table->hasIndex($this->name('cms_mail_outbox_due'))) $table->addIndex(['status', 'sendAfter'], $this->name('cms_mail_outbox_due'));
    }

    /** Rollback drops queued and sent e-mails. */
    public function down(Schema $schema): void
    {
        $schema->dropTable($this->name('cms_mail_outbox'));
    }
}
