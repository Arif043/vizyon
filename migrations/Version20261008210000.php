<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration as AbstractMigration;

/** Adds private media processing and website-wide settings. */
final class Version20261008210000 extends AbstractMigration
{
    /** Describes this additive migration. */
    public function getDescription(): string { return 'Add website defaults, favicon references and media jobs.'; }
    /** MySQL DDL commits implicitly. */
    public function isTransactional(): bool { return false; }

    /** Generates schema SQL through Doctrine, including the media foreign key. */
    public function up(Schema $schema): void
    {
        $definition = new Schema();
        $media = $definition->createTable($this->name('cms_media'));
        $media->addColumn('id', 'string', ['length' => 32]);
        $media->addColumn('kind', 'string', ['length' => 16]);
        $media->addColumn('status', 'string', ['length' => 16]);
        $media->addColumn('favicon', 'boolean');
        $media->addColumn('attempts', 'integer');
        $media->setPrimaryKey(['id']);
        $media->addIndex(['status'], $this->name('cms_media_status'));
        $this->settings($definition);
        foreach ($this->platform->getCreateTablesSQL($definition->getTables()) as $sql) $this->addSql($sql);
    }

    private function settings(Schema $definition): void
    {
        $settings = $definition->createTable($this->name('cms_website_settings'));
        $settings->addColumn('id', 'integer');
        $settings->addColumn('defaultTitle', 'string', ['length' => 200]);
        $settings->addColumn('favicon_id', 'string', ['length' => 32, 'notnull' => false]);
        $settings->setPrimaryKey(['id']);
        $settings->addForeignKeyConstraint($this->name('cms_media'), ['favicon_id'], ['id']);
    }

    /** Explicit rollback removes settings and media metadata, not stored files. */
    public function down(Schema $schema): void
    {
        $this->addSql($this->platform->getDropTableSQL($this->name('cms_website_settings')));
        $this->addSql($this->platform->getDropTableSQL($this->name('cms_media')));
    }
}
