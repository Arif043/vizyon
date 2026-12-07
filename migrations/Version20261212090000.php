<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration;

/** Adds the newsletter exchange to download offers and remembers which contacts were transferred to Hostinger Reach; follows Version20261211110000. */
final class Version20261212090000 extends PrefixMigration
{
    /** Describes the additive schema change. */
    public function getDescription(): string { return 'Add newsletter exchange offers and track the Hostinger Reach transfer of download contacts.'; }

    /** MariaDB commits DDL implicitly. */
    public function isTransactional(): bool { return false; }

    /** Adds the columns resumably; existing offers stay plain e-mail offers, existing contacts count as not transferred. */
    public function up(Schema $schema): void
    {
        $offers = $schema->getTable($this->name('cms_download_offers'));
        if (!$offers->hasColumn('newsletterExchange')) $offers->addColumn('newsletterExchange', 'boolean', ['default' => false]);
        $table = $schema->getTable($this->name('cms_download_leads'));
        if (!$table->hasColumn('reachSyncedAt')) $table->addColumn('reachSyncedAt', 'datetime_immutable', ['notnull' => false]);
        if (!$table->hasColumn('reachError')) $table->addColumn('reachError', 'string', ['length' => 200, 'default' => '']);
    }

    /** Drops the columns; the contacts in Reach stay. */
    public function down(Schema $schema): void
    {
        $offers = $schema->getTable($this->name('cms_download_offers'));
        if ($offers->hasColumn('newsletterExchange')) $offers->dropColumn('newsletterExchange');
        $table = $schema->getTable($this->name('cms_download_leads'));
        foreach (['reachSyncedAt', 'reachError'] as $column) if ($table->hasColumn($column)) $table->dropColumn($column);
    }
}
