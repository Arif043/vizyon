<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Adds nullable, indexed SEO media references without changing saved metadata. */
final class Version20261014120000 extends AbstractMigration
{
    /** Explains the additive change. */
    public function getDescription(): string { return 'Add default SEO preview and publisher logo associations.'; }
    /** MySQL/MariaDB DDL commits implicitly. */
    public function isTransactional(): bool { return false; }
    /** Adds optional associations on existing installations. */
    public function up(Schema $schema): void
    {
        $before = $schema->getTable('cms_website_settings');
        $after = clone $before;
        foreach (['seo_preview_id', 'publisher_logo_id'] as $column) {
            $after->addColumn($column, 'string', ['length' => 32, 'notnull' => false]);
            $after->addIndex([$column], $column . '_idx');
            $after->addForeignKeyConstraint('cms_media', [$column], ['id'], [], $column . '_fk');
        }
        $diff = $this->connection->createSchemaManager()->createComparator()->compareTables($before, $after);
        foreach ($this->platform->getAlterTableSQL($diff) as $sql) $this->addSql($sql);
    }
    /** Requires explicit planning rather than silently deleting live media references. */
    public function down(Schema $schema): void { $this->throwIrreversibleMigrationException('Remove SEO media references explicitly before rollback.'); }
}
