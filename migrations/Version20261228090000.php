<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\{Schema, Table};
use Vizyon\Shared\Persistence\PrefixMigration;

/**
 * Funnels for download offers: the next step after the download, a follow-up series with its unsubscribe link,
 * where contacts came from, split-test variants and daily counters per step; follows Version20261217090000.
 */
final class Version20261228090000 extends PrefixMigration
{
    private const COUNTERS = ['views', 'requests', 'confirmations', 'nextSteps', 'bookings', 'mails', 'unsubscribes'];
    private const LEAD_TEXTS = ['source' => 60, 'campaign' => 80, 'entryPath' => 200, 'variant' => 1];
    private const LEAD_DATES = ['nextStepAt', 'bookedAt', 'seriesNextAt', 'unsubscribedAt'];

    /** Describes the additive schema change. */
    public function getDescription(): string { return 'Add funnels to download offers: next step, follow-up series, origins, split test and step counters.'; }

    /** MariaDB commits DDL implicitly. */
    public function isTransactional(): bool { return false; }

    /** Adds columns and the counter table resumably; existing offers and contacts stay as they are. */
    public function up(Schema $schema): void
    {
        $offers = $schema->getTable($this->name('cms_download_offers'));
        foreach (['nextStep', 'series'] as $column) if (!$offers->hasColumn($column)) $offers->addColumn($column, 'json', ['notnull' => false]);
        $this->leads($schema->getTable($this->name('cms_download_leads')));
        $this->days($schema->hasTable($this->name('cms_download_funnel_days')) ? $schema->getTable($this->name('cms_download_funnel_days')) : $schema->createTable($this->name('cms_download_funnel_days')));
    }

    /** Drops the counters and columns; next steps, series, origins and unsubscribe states are gone. */
    public function down(Schema $schema): void
    {
        if ($schema->hasTable($this->name('cms_download_funnel_days'))) $schema->dropTable($this->name('cms_download_funnel_days'));
        $leads = $schema->getTable($this->name('cms_download_leads'));
        foreach (['cms_download_lead_series', 'cms_download_lead_unsubscribe'] as $index) if ($leads->hasIndex($this->name($index))) $leads->dropIndex($this->name($index));
        foreach ([...array_keys(self::LEAD_TEXTS), ...self::LEAD_DATES, 'seriesStep', 'consentRenewed', 'unsubscribeSeed', 'unsubscribeHash'] as $column) if ($leads->hasColumn($column)) $leads->dropColumn($column);
        $offers = $schema->getTable($this->name('cms_download_offers'));
        foreach (['nextStep', 'series'] as $column) if ($offers->hasColumn($column)) $offers->dropColumn($column);
    }

    private function leads(Table $leads): void
    {
        foreach (self::LEAD_TEXTS as $column => $length) if (!$leads->hasColumn($column)) $leads->addColumn($column, 'string', ['length' => $length, 'default' => '']);
        foreach (self::LEAD_DATES as $column) if (!$leads->hasColumn($column)) $leads->addColumn($column, 'datetime_immutable', ['notnull' => false]);
        if (!$leads->hasColumn('seriesStep')) $leads->addColumn('seriesStep', 'integer', ['default' => 0]);
        if (!$leads->hasColumn('consentRenewed')) $leads->addColumn('consentRenewed', 'boolean', ['default' => false]);
        foreach (['unsubscribeSeed' => 32, 'unsubscribeHash' => 64] as $column => $length) if (!$leads->hasColumn($column)) $leads->addColumn($column, 'string', ['length' => $length, 'notnull' => false]);
        if (!$leads->hasIndex($this->name('cms_download_lead_series'))) $leads->addIndex(['seriesNextAt'], $this->name('cms_download_lead_series'));
        if (!$leads->hasIndex($this->name('cms_download_lead_unsubscribe'))) $leads->addUniqueIndex(['unsubscribeHash'], $this->name('cms_download_lead_unsubscribe'));
    }

    private function days(Table $days): void
    {
        if (!$days->hasColumn('id')) $days->addColumn('id', 'integer', ['autoincrement' => true]);
        foreach (['offerId' => 32, 'day' => 10, 'variant' => 1] as $column => $length) if (!$days->hasColumn($column)) $days->addColumn($column, 'string', ['length' => $length]);
        foreach (self::COUNTERS as $column) if (!$days->hasColumn($column)) $days->addColumn($column, 'integer', ['default' => 0]);
        if (!$days->getPrimaryKey()) $days->setPrimaryKey(['id']);
        if (!$days->hasIndex($this->name('cms_download_funnel_day'))) $days->addUniqueIndex(['offerId', 'day', 'variant'], $this->name('cms_download_funnel_day'));
    }
}
