<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration;

/** Adds an optional preview image to download offers; follows Version20261213090000. */
final class Version20261214090000 extends PrefixMigration
{
    /** Describes the additive schema change. */
    public function getDescription(): string { return 'Add a preview image to download offers.'; }

    /** MariaDB commits DDL implicitly. */
    public function isTransactional(): bool { return false; }

    /** Adds the columns, index and media reference resumably; existing offers have no preview. */
    public function up(Schema $schema): void
    {
        $offers = $schema->getTable($this->name('cms_download_offers'));
        if (!$offers->hasColumn('preview_id')) $offers->addColumn('preview_id', 'string', ['length' => 32, 'notnull' => false]);
        if (!$offers->hasColumn('previewAlt')) $offers->addColumn('previewAlt', 'string', ['length' => 200, 'default' => '']);
        foreach (['previewWidth', 'previewHeight'] as $column) if (!$offers->hasColumn($column)) $offers->addColumn($column, 'integer', ['default' => 0]);
        if (!$offers->hasIndex($this->name('cms_download_offer_preview'))) $offers->addIndex(['preview_id'], $this->name('cms_download_offer_preview'));
        $foreign = $this->name('cms_download_offer_preview_media');
        if (!$offers->hasForeignKey($foreign)) $offers->addForeignKeyConstraint($this->name('cms_media'), ['preview_id'], ['id'], ['onDelete' => 'SET NULL'], $foreign);
    }

    /** Drops the reference and columns; the preview images stay as unreferenced media. */
    public function down(Schema $schema): void
    {
        $offers = $schema->getTable($this->name('cms_download_offers'));
        $foreign = $this->name('cms_download_offer_preview_media');
        if ($offers->hasForeignKey($foreign)) $offers->removeForeignKey($foreign);
        if ($offers->hasIndex($this->name('cms_download_offer_preview'))) $offers->dropIndex($this->name('cms_download_offer_preview'));
        foreach (['preview_id', 'previewAlt', 'previewWidth', 'previewHeight'] as $column) if ($offers->hasColumn($column)) $offers->dropColumn($column);
    }
}
