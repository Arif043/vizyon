<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Adds scheduled popup snapshots and reference-safe draft/live media ownership. */
final class Version20261026090000 extends AbstractMigration
{
    /** Describes the independent campaign domain. */
    public function getDescription(): string { return 'Add localized popup campaigns, publication windows and retained media.'; }
    /** MariaDB DDL commits implicitly. */
    public function isTransactional(): bool { return false; }
    /** Adds resumable, portable schema changes without changing existing content. */
    public function up(Schema $schema): void
    {
        $table = $schema->hasTable('cms_popup_campaigns') ? $schema->getTable('cms_popup_campaigns') : $schema->createTable('cms_popup_campaigns');
        foreach (['id' => 32, 'locale' => 12, 'template' => 80] as $name => $length) if (!$table->hasColumn($name)) $table->addColumn($name, 'string', ['length' => $length]);
        foreach (['settings', 'elements', 'publication'] as $name) if (!$table->hasColumn($name)) $table->addColumn($name, 'json', ['notnull' => $name !== 'publication']);
        if (!$table->hasColumn('published')) $table->addColumn('published', 'boolean');
        if (!$table->hasColumn('priority')) $table->addColumn('priority', 'integer');
        if (!$table->hasColumn('version')) $table->addColumn('version', 'integer', ['default' => 1]);
        foreach (['startsAt', 'endsAt', 'updatedAt'] as $name) if (!$table->hasColumn($name)) $table->addColumn($name, 'datetime_immutable', ['notnull' => $name === 'updatedAt']);
        if (!$table->getPrimaryKey()) $table->setPrimaryKey(['id']);
        if (!$table->hasIndex('cms_popup_locale')) $table->addIndex(['locale'], 'cms_popup_locale');
        if (!$table->hasIndex('cms_popup_delivery')) $table->addIndex(['locale', 'published', 'startsAt', 'endsAt'], 'cms_popup_delivery');
        $join = $schema->hasTable('cms_popup_campaign_media') ? $schema->getTable('cms_popup_campaign_media') : $schema->createTable('cms_popup_campaign_media');
        foreach (['campaign_id', 'media_id'] as $column) if (!$join->hasColumn($column)) $join->addColumn($column, 'string', ['length' => 32]);
        $join->getColumn('campaign_id')->setPlatformOptions($table->getColumn('id')->getPlatformOptions());
        $join->getColumn('media_id')->setPlatformOptions($schema->getTable('cms_media')->getColumn('id')->getPlatformOptions());
        if (!$join->getPrimaryKey()) $join->setPrimaryKey(['campaign_id', 'media_id']);
        if (!$join->hasIndex('cms_popup_media_lookup')) $join->addIndex(['media_id'], 'cms_popup_media_lookup');
        if (!$join->hasForeignKey('cms_popup_owner')) $join->addForeignKeyConstraint('cms_popup_campaigns', ['campaign_id'], ['id'], ['onDelete' => 'CASCADE'], 'cms_popup_owner');
        if (!$join->hasForeignKey('cms_popup_file')) $join->addForeignKeyConstraint('cms_media', ['media_id'], ['id'], [], 'cms_popup_file');
    }
    /** Explicit rollback removes campaigns, never the shared media table. */
    public function down(Schema $schema): void { $schema->dropTable('cms_popup_campaign_media'); $schema->dropTable('cms_popup_campaigns'); }
}
