<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration;

/** Gives download offers an optional page of their own on the website; follows Version20261216090000. */
final class Version20261217090000 extends PrefixMigration
{
    /** Describes the additive schema change. */
    public function getDescription(): string { return 'Add an optional own website page to download offers.'; }

    /** MariaDB commits DDL implicitly. */
    public function isTransactional(): bool { return false; }

    /** Adds the columns and the lookup index resumably; existing offers have no page. */
    public function up(Schema $schema): void
    {
        $offers = $schema->getTable($this->name('cms_download_offers'));
        if (!$offers->hasColumn('pagePath')) $offers->addColumn('pagePath', 'string', ['length' => 160, 'default' => '']);
        if (!$offers->hasColumn('page')) $offers->addColumn('page', 'json', ['notnull' => false]);
        if (!$offers->hasIndex($this->name('cms_download_offer_page'))) $offers->addIndex(['locale', 'pagePath'], $this->name('cms_download_offer_page'));
    }

    /** Drops index and columns; the offers' pages and their texts are gone. */
    public function down(Schema $schema): void
    {
        $offers = $schema->getTable($this->name('cms_download_offers'));
        if ($offers->hasIndex($this->name('cms_download_offer_page'))) $offers->dropIndex($this->name('cms_download_offer_page'));
        foreach (['page', 'pagePath'] as $column) if ($offers->hasColumn($column)) $offers->dropColumn($column);
    }
}
