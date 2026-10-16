<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration as AbstractMigration;

/** Extends existing drafts without changing stored metadata. */
final class Version20261015090000 extends AbstractMigration
{
    /** Describes this additive migration. */
    public function getDescription(): string { return 'Add section draft values and reference-safe media associations.'; }
    /** MariaDB DDL commits implicitly. */
    public function isTransactional(): bool { return false; }
    /** Uses Doctrine schema diffs and definitions for portable DDL. */
    public function up(Schema $schema): void
    {
        if (!$schema->getTable($this->name('cms_page_drafts'))->hasColumn('sections')) $schema->getTable($this->name('cms_page_drafts'))->addColumn('sections', 'json', ['notnull' => false]);
        $table = $schema->hasTable($this->name('cms_page_draft_media')) ? $schema->getTable($this->name('cms_page_draft_media')) : $schema->createTable($this->name('cms_page_draft_media'));
        foreach (['draft_id' => $this->name('cms_page_drafts'), 'media_id' => $this->name('cms_media')] as $column => $target) {
            $source = $schema->getTable($target)->getColumn('id');
            if (!$table->hasColumn($column)) $table->addColumn($column, 'string', ['length' => $source->getLength()]);
            $table->getColumn($column)->setPlatformOptions($source->getPlatformOptions());
            $existing = array_filter($table->getForeignKeys(), static fn ($key): bool => $key->getLocalColumns() === [$column]);
            if (!$existing) $table->addForeignKeyConstraint($target, [$column], ['id'], $column === 'draft_id' ? ['onDelete' => 'CASCADE'] : []);
        }
        if ($table->getPrimaryKey() === null) $table->setPrimaryKey(['draft_id', 'media_id']);
    }
    /** Explicit rollback deletes only the newly added section values and references. */
    public function down(Schema $schema): void
    {
        $schema->dropTable($this->name('cms_page_draft_media')); $schema->getTable($this->name('cms_page_drafts'))->dropColumn('sections');
    }
}
