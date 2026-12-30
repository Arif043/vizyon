<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration;

/**
 * Funnels as diagrams: a table for positions, sources and unconnected steps of each funnel, and the source a
 * visitor came through on contacts and on the daily counters; follows Version20261228090000.
 */
final class Version20261230090000 extends PrefixMigration
{
    private const INDEX = 'cms_download_funnel_day';

    /** Describes the additive schema change. */
    public function getDescription(): string { return 'Add funnel diagrams and count funnel steps per source.'; }

    /** MariaDB commits DDL implicitly. */
    public function isTransactional(): bool { return false; }

    /** Adds the table and the columns resumably; existing counters count as "every other way". */
    public function up(Schema $schema): void
    {
        $this->funnels($schema);
        $leads = $schema->getTable($this->name('cms_download_leads'));
        if (!$leads->hasColumn('originKey')) $leads->addColumn('originKey', 'string', ['length' => 32, 'default' => '']);
        $days = $schema->getTable($this->name('cms_download_funnel_days'));
        if (!$days->hasColumn('origin')) $days->addColumn('origin', 'string', ['length' => 32, 'default' => '']);
        $this->unique($schema, ['offerId', 'day', 'variant', 'origin']);
    }

    /** Drops the diagrams and the sources; counters of several sources of one day cannot be merged, so they are removed. */
    public function down(Schema $schema): void
    {
        if ($schema->hasTable($this->name('cms_funnels'))) $schema->dropTable($this->name('cms_funnels'));
        $leads = $schema->getTable($this->name('cms_download_leads'));
        if ($leads->hasColumn('originKey')) $leads->dropColumn('originKey');
        $days = $schema->getTable($this->name('cms_download_funnel_days'));
        if (!$days->hasColumn('origin')) return;
        $this->addSql('DELETE FROM ' . $this->name('cms_download_funnel_days') . " WHERE origin <> ''");
        $this->unique($schema, ['offerId', 'day', 'variant']);
        $days->dropColumn('origin');
    }

    private function funnels(Schema $schema): void
    {
        $funnels = $schema->hasTable($this->name('cms_funnels')) ? $schema->getTable($this->name('cms_funnels')) : $schema->createTable($this->name('cms_funnels'));
        if (!$funnels->hasColumn('offerId')) $funnels->addColumn('offerId', 'string', ['length' => 32]);
        foreach (['layout', 'sources', 'loose'] as $column) if (!$funnels->hasColumn($column)) $funnels->addColumn($column, 'json');
        if (!$funnels->getPrimaryKey()) $funnels->setPrimaryKey(['offerId']);
    }

    /** Makes the counters unique per the given columns, replacing the index when it covers other columns. */
    private function unique(Schema $schema, array $columns): void
    {
        $days = $schema->getTable($this->name('cms_download_funnel_days')); $name = $this->name(self::INDEX);
        if ($days->hasIndex($name) && $days->getIndex($name)->getColumns() === $columns) return;
        if ($days->hasIndex($name)) $days->dropIndex($name);
        $days->addUniqueIndex($columns, $name);
    }
}
