<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration;

/** Chains funnels: their step on the value ladder, what follows the series and the contacts moved between them. */
final class Version20270102130000 extends PrefixMigration
{
    private const COLUMNS = [
        'cms_funnels' => ['plan' => ['json', ['notnull' => false]]],
        'cms_download_leads' => ['handedFrom' => ['string', ['length' => 32, 'default' => '']], 'afterTag' => ['string', ['length' => 50, 'default' => '']]],
        'cms_download_funnel_days' => ['handovers' => ['integer', ['default' => 0]]],
    ];

    /** Describes the change. */
    public function getDescription(): string { return 'Chain funnels after the series and on the value ladder.'; }

    /** Adds the columns resumably. */
    public function up(Schema $schema): void
    {
        foreach (self::COLUMNS as $name => $columns) {
            if (!$schema->hasTable($this->name($name))) continue;
            $table = $schema->getTable($this->name($name));
            foreach ($columns as $column => [$type, $options]) if (!$table->hasColumn($column)) $table->addColumn($column, $type, $options);
        }
    }

    /** Drops the columns. */
    public function down(Schema $schema): void
    {
        foreach (self::COLUMNS as $name => $columns) {
            if (!$schema->hasTable($this->name($name))) continue;
            $table = $schema->getTable($this->name($name));
            foreach (array_keys($columns) as $column) if ($table->hasColumn($column)) $table->dropColumn($column);
        }
    }
}
