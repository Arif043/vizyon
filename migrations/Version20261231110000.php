<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration;

/**
 * Newsletter sign-ups without a file, the offer shown right after signing up and its click counter; follows
 * Version20261231100000.
 */
final class Version20261231110000 extends PrefixMigration
{
    /** Describes the additive schema change. */
    public function getDescription(): string { return 'Add newsletter sign-ups without a file and the offer after signing up.'; }

    /** MariaDB commits DDL implicitly. */
    public function isTransactional(): bool { return false; }

    /** Adds the columns resumably. */
    public function up(Schema $schema): void
    {
        $offers = $schema->getTable($this->name('cms_download_offers'));
        if (!$offers->hasColumn('newsletterOnly')) $offers->addColumn('newsletterOnly', 'boolean', ['default' => false]);
        if (!$offers->hasColumn('welcome')) $offers->addColumn('welcome', 'json', ['notnull' => false]);
        $days = $schema->getTable($this->name('cms_download_funnel_days'));
        if (!$days->hasColumn('welcomeClicks')) $days->addColumn('welcomeClicks', 'integer', ['default' => 0]);
    }

    /** Drops the columns; sign-ups without a file become offers with an empty file. */
    public function down(Schema $schema): void
    {
        $offers = $schema->getTable($this->name('cms_download_offers'));
        foreach (['newsletterOnly', 'welcome'] as $column) if ($offers->hasColumn($column)) $offers->dropColumn($column);
        $days = $schema->getTable($this->name('cms_download_funnel_days'));
        if ($days->hasColumn('welcomeClicks')) $days->dropColumn('welcomeClicks');
    }
}
