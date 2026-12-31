<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration;

/**
 * Tracked links and the automation of the newsletter service on funnels, their click counters and the fetched
 * numbers of the newsletter service; follows Version20261231090000.
 */
final class Version20261231100000 extends PrefixMigration
{
    /** Describes the additive schema change. */
    public function getDescription(): string { return 'Add tracked funnel links and newsletter reports.'; }

    /** MariaDB commits DDL implicitly. */
    public function isTransactional(): bool { return false; }

    /** Adds the columns and tables resumably. */
    public function up(Schema $schema): void
    {
        $funnels = $schema->getTable($this->name('cms_funnels'));
        foreach (['links', 'reach'] as $column) if (!$funnels->hasColumn($column)) $funnels->addColumn($column, 'json', ['notnull' => false]);
        $this->linkDays($schema);
        $this->reports($schema);
    }

    /** Drops links, automation steps, clicks and fetched numbers. */
    public function down(Schema $schema): void
    {
        foreach (['cms_funnel_link_days', 'cms_newsletter_reports'] as $table) if ($schema->hasTable($this->name($table))) $schema->dropTable($this->name($table));
        $funnels = $schema->getTable($this->name('cms_funnels'));
        foreach (['links', 'reach'] as $column) if ($funnels->hasColumn($column)) $funnels->dropColumn($column);
    }

    private function linkDays(Schema $schema): void
    {
        $name = $this->name('cms_funnel_link_days');
        $table = $schema->hasTable($name) ? $schema->getTable($name) : $schema->createTable($name);
        if (!$table->hasColumn('id')) $table->addColumn('id', 'integer', ['autoincrement' => true]);
        foreach (['offerId' => 32, 'linkId' => 16, 'day' => 10] as $column => $length) {
            if (!$table->hasColumn($column)) $table->addColumn($column, 'string', ['length' => $length]);
        }
        if (!$table->hasColumn('clicks')) $table->addColumn('clicks', 'integer', ['default' => 0]);
        if (!$table->getPrimaryKey()) $table->setPrimaryKey(['id']);
        if (!$table->hasIndex($this->name('cms_funnel_link_day'))) $table->addUniqueIndex(['offerId', 'linkId', 'day'], $this->name('cms_funnel_link_day'));
    }

    private function reports(Schema $schema): void
    {
        $name = $this->name('cms_newsletter_reports');
        $table = $schema->hasTable($name) ? $schema->getTable($name) : $schema->createTable($name);
        foreach (['kind' => 10, 'externalId' => 64, 'name' => 255, 'sentAt' => 40] as $column => $length) {
            if (!$table->hasColumn($column)) $table->addColumn($column, 'string', ['length' => $length]);
        }
        if (!$table->hasColumn('numbers')) $table->addColumn('numbers', 'json');
        if (!$table->hasColumn('fetchedAt')) $table->addColumn('fetchedAt', 'datetime_immutable');
        if (!$table->getPrimaryKey()) $table->setPrimaryKey(['kind', 'externalId']);
    }
}
