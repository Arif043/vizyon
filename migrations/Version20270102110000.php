<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration;

/** Counters for the bridge page of a hook. The hook settings themselves live in the offer's JSON column. */
final class Version20270102110000 extends PrefixMigration
{
    private const COLUMNS = ['bridgeViews', 'bridgeClicks'];

    /** Describes the change. */
    public function getDescription(): string { return 'Count views and clicks of bridge pages.'; }

    /** Adds the columns resumably. */
    public function up(Schema $schema): void
    {
        $table = $schema->getTable($this->name('cms_download_funnel_days'));
        foreach (self::COLUMNS as $column) if (!$table->hasColumn($column)) $table->addColumn($column, 'integer', ['default' => 0]);
    }

    /** Drops the columns. */
    public function down(Schema $schema): void
    {
        $table = $schema->getTable($this->name('cms_download_funnel_days'));
        foreach (self::COLUMNS as $column) if ($table->hasColumn($column)) $table->dropColumn($column);
    }
}
