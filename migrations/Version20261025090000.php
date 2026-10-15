<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Adds isolated localized general values without changing existing fixed settings. */
final class Version20261025090000 extends AbstractMigration
{
    /** Describes the element document and reference-safe media relation. */
    public function getDescription(): string { return 'Add locale-specific configured general content and media ownership.'; }
    /** MariaDB DDL commits implicitly. */
    public function isTransactional(): bool { return false; }
    /** Preserves media-ID collations and supports resuming partial DDL. */
    public function up(Schema $schema): void
    {
        $table = $schema->hasTable('cms_general_content') ? $schema->getTable('cms_general_content') : $schema->createTable('cms_general_content');
        if (!$table->hasColumn('id')) $table->addColumn('id', 'string', ['length' => 12]);
        if (!$table->hasColumn('elements')) $table->addColumn('elements', 'json');
        if (!$table->hasColumn('version')) $table->addColumn('version', 'integer', ['default' => 1]);
        if ($table->getPrimaryKey() === null) $table->setPrimaryKey(['id']);
        $join = $schema->hasTable('cms_general_content_media') ? $schema->getTable('cms_general_content_media') : $schema->createTable('cms_general_content_media');
        if (!$join->hasColumn('content_id')) $join->addColumn('content_id', 'string', ['length' => 12]);
        if (!$join->hasColumn('media_id')) $join->addColumn('media_id', 'string', ['length' => 32]);
        $join->getColumn('content_id')->setPlatformOptions($table->getColumn('id')->getPlatformOptions());
        $join->getColumn('media_id')->setPlatformOptions($schema->getTable('cms_media')->getColumn('id')->getPlatformOptions());
        if ($join->getPrimaryKey() === null) $join->setPrimaryKey(['content_id', 'media_id']);
        if (!$join->hasIndex('cms_general_content_media_lookup')) $join->addIndex(['media_id'], 'cms_general_content_media_lookup');
        if (!$join->hasForeignKey('cms_general_content_owner')) $join->addForeignKeyConstraint('cms_general_content', ['content_id'], ['id'], ['onDelete' => 'CASCADE'], 'cms_general_content_owner');
        if (!$join->hasForeignKey('cms_general_content_file')) $join->addForeignKeyConstraint('cms_media', ['media_id'], ['id'], [], 'cms_general_content_file');
    }
    /** Explicit rollback preserves all fixed settings and media entities. */
    public function down(Schema $schema): void { $schema->dropTable('cms_general_content_media'); $schema->dropTable('cms_general_content'); }
}
