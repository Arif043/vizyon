<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration;

/** Records which images and videos the hook contents of a funnel use, so reference-safe deletion keeps them. */
final class Version20270105090000 extends PrefixMigration
{
    /** Describes the relation. */
    public function getDescription(): string { return 'Own the media of funnel hook contents.'; }

    /** MariaDB DDL commits implicitly. */
    public function isTransactional(): bool { return false; }

    /** Preserves the ID collations of offers and media and supports resuming partial DDL. */
    public function up(Schema $schema): void
    {
        $name = $this->name('cms_download_offer_media'); $offers = $this->name('cms_download_offers'); $media = $this->name('cms_media');
        $join = $schema->hasTable($name) ? $schema->getTable($name) : $schema->createTable($name);
        if (!$join->hasColumn('offer_id')) $join->addColumn('offer_id', 'string', ['length' => 32]);
        if (!$join->hasColumn('media_id')) $join->addColumn('media_id', 'string', ['length' => 32]);
        $join->getColumn('offer_id')->setPlatformOptions($schema->getTable($offers)->getColumn('id')->getPlatformOptions());
        $join->getColumn('media_id')->setPlatformOptions($schema->getTable($media)->getColumn('id')->getPlatformOptions());
        if ($join->getPrimaryKey() === null) $join->setPrimaryKey(['offer_id', 'media_id']);
        $owner = $this->name('cms_download_offer_media_owner'); $file = $this->name('cms_download_offer_media_file');
        // The index on media_id comes with its foreign key, under the name the mapping expects.
        if (!$join->hasForeignKey($owner)) $join->addForeignKeyConstraint($offers, ['offer_id'], ['id'], ['onDelete' => 'CASCADE'], $owner);
        if (!$join->hasForeignKey($file)) $join->addForeignKeyConstraint($media, ['media_id'], ['id'], [], $file);
    }

    /** Drops only the relation; media entities and hook contents stay. */
    public function down(Schema $schema): void { $schema->dropTable($this->name('cms_download_offer_media')); }
}
