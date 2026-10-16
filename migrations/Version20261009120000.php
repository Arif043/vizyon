<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\{Schema, Table};
use Vizyon\Shared\Persistence\PrefixMigration as AbstractMigration;

/** Adds independent nullable settings while preserving all existing website values. */
final class Version20261009120000 extends AbstractMigration
{
    /** Describes the additive change. */
    public function getDescription(): string { return 'Add social profiles and website presentation settings.'; }
    /** MySQL schema changes commit implicitly. */
    public function isTransactional(): bool { return false; }
    /** Adds no invented initial content. */
    public function up(Schema $schema): void
    {
        $before = $schema->getTable($this->name('cms_website_settings'));
        $after = clone $before;
        foreach (['social_profiles', 'presentation'] as $column) $after->addColumn($column, 'json', ['notnull' => false]);
        $this->alter($before, $after);
    }
    /** Explicit rollback removes only the new sections. */
    public function down(Schema $schema): void
    {
        $before = $schema->getTable($this->name('cms_website_settings'));
        $after = clone $before;
        foreach (['social_profiles', 'presentation'] as $column) $after->dropColumn($column);
        $this->alter($before, $after);
    }
    private function alter(Table $before, Table $after): void
    {
        $diff = $this->connection->createSchemaManager()->createComparator()->compareTables($before, $after);
        foreach ($this->platform->getAlterTableSQL($diff) as $sql) $this->addSql($sql);
    }
}
