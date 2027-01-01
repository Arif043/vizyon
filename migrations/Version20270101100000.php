<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration;

/** Drops the split-test variant once Version20270101090000 has mapped it to hooks; counters are unique per hook. */
final class Version20270101100000 extends PrefixMigration
{
    private const STEPS = ['views', 'requests', 'confirmations', 'nextSteps', 'bookings', 'mails', 'unsubscribes', 'welcomeClicks'];

    /** Describes the change. */
    public function getDescription(): string { return 'Count funnel steps per hook instead of split-test variant.'; }

    /** MariaDB commits DDL implicitly. */
    public function isTransactional(): bool { return false; }

    /** Replaces the unique index and drops the variant, resumably. */
    public function up(Schema $schema): void
    {
        $this->swap($schema, 'variant', 'hook');
        $leads = $schema->getTable($this->name('cms_download_leads'));
        if ($leads->hasColumn('variant')) $leads->dropColumn('variant');
    }

    /** Adds up the hooks of each day first, as the old counters know no hooks. */
    public function preDown(Schema $schema): void
    {
        $table = $this->name('cms_download_funnel_days');
        if (!$this->connection->createSchemaManager()->tablesExist([$table])) return;
        $sums = implode(', ', array_map(static fn (string $step) => "SUM({$step}) AS {$step}", self::STEPS));
        $this->connection->transactional(function () use ($table, $sums): void {
            $rows = $this->connection->fetchAllAssociative("SELECT offerId, day, origin, {$sums} FROM {$table} GROUP BY offerId, day, origin");
            $this->connection->executeStatement("DELETE FROM {$table}");
            foreach ($rows as $row) $this->connection->insert($table, [...$row, 'hook' => '']);
        });
    }

    /** Restores the variant column, empty. */
    public function down(Schema $schema): void
    {
        $leads = $schema->getTable($this->name('cms_download_leads'));
        if (!$leads->hasColumn('variant')) $leads->addColumn('variant', 'string', ['length' => 1, 'default' => '']);
        $days = $schema->getTable($this->name('cms_download_funnel_days'));
        if (!$days->hasColumn('variant')) $days->addColumn('variant', 'string', ['length' => 1, 'default' => '']);
        $this->reindex($schema, 'variant');
    }

    private function swap(Schema $schema, string $old, string $new): void
    {
        $days = $schema->getTable($this->name('cms_download_funnel_days'));
        if (!$days->hasColumn($old)) return;
        $this->reindex($schema, $new);
        $days->dropColumn($old);
    }

    private function reindex(Schema $schema, string $column): void
    {
        $days = $schema->getTable($this->name('cms_download_funnel_days')); $name = $this->name('cms_download_funnel_day');
        if ($days->hasIndex($name)) $days->dropIndex($name);
        $days->addUniqueIndex(['offerId', 'day', $column, 'origin'], $name);
    }
}
