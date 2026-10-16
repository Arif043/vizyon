<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\{Schema, Table};
use Vizyon\Shared\Persistence\PrefixMigration as AbstractMigration;

/** Adds nullable SEO metadata without modifying existing website defaults. */
final class Version20261008220000 extends AbstractMigration
{
    /** Describes the additive schema change. */
    public function getDescription(): string { return 'Add website-wide SEO head metadata.'; }
    /** MySQL DDL commits implicitly. */
    public function isTransactional(): bool { return false; }

    /** Preserves legacy rows with NULL metadata. */
    public function up(Schema $schema): void
    {
        $before = $schema->getTable($this->name('cms_website_settings'));
        $after = clone $before;
        $after->addColumn('seo', 'json', ['notnull' => false]);
        $this->alter($before, $after);
    }

    /** Explicit rollback removes SEO settings only. */
    public function down(Schema $schema): void
    {
        $before = $schema->getTable($this->name('cms_website_settings'));
        $after = clone $before;
        $after->dropColumn('seo');
        $this->alter($before, $after);
    }

    private function alter(Table $before, Table $after): void
    {
        $diff = $this->connection->createSchemaManager()->createComparator()->compareTables($before, $after);
        foreach ($this->platform->getAlterTableSQL($diff) as $sql) $this->addSql($sql);
    }
}
