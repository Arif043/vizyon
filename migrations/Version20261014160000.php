<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration as AbstractMigration;

/** Adds isolated, language-specific metadata drafts without publishing content. */
final class Version20261014160000 extends AbstractMigration
{
    /** Describes the additive table. */
    public function getDescription(): string { return 'Add localized content page metadata drafts.'; }
    /** MySQL/MariaDB DDL commits implicitly. */
    public function isTransactional(): bool { return false; }
    /** Creates only the new feature table through Doctrine schema definitions. */
    public function up(Schema $schema): void
    {
        $definition = new Schema();
        $table = $definition->createTable($this->name('cms_page_drafts'));
        $table->addColumn('id', 'string', ['length' => 96]);
        $table->addColumn('pageKey', 'string', ['length' => 80]);
        $table->addColumn('locale', 'string', ['length' => 12]);
        $table->addColumn('title', 'text');
        $table->addColumn('seo', 'json');
        $table->addColumn('version', 'integer', ['default' => 1]);
        $table->setPrimaryKey(['id']);
        $table->addIndex(['locale'], $this->name('cms_page_drafts_locale'));
        foreach ($this->platform->getCreateTablesSQL($definition->getTables()) as $sql) $this->addSql($sql);
    }
    /** Explicit rollback removes metadata drafts, not configuration or media. */
    public function down(Schema $schema): void { $this->addSql($this->platform->getDropTableSQL($this->name('cms_page_drafts'))); }
}
