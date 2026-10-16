<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration as AbstractMigration;

/** Adds isolated, bounded per-page measurements without modifying existing content. */
final class Version20261024090000 extends AbstractMigration
{
    /** Explains the dedicated analytics table. */
    public function getDescription(): string { return 'Add first-party statistics page views, visit keys, active duration and scroll depth.'; }
    /** MariaDB DDL commits implicitly. */
    public function isTransactional(): bool { return false; }
    /** Matches ORM metadata and supports safely restarting partial DDL. */
    public function up(Schema $schema): void
    {
        $table = $schema->hasTable($this->name('cms_statistics_views')) ? $schema->getTable($this->name('cms_statistics_views')) : $schema->createTable($this->name('cms_statistics_views'));
        foreach (['id' => 32, 'visitKey' => 64, 'path' => 512, 'day' => 10] as $name => $length) if (!$table->hasColumn($name)) $table->addColumn($name, 'string', ['length' => $length]);
        if (!$table->hasColumn('createdAt')) $table->addColumn('createdAt', 'datetime_immutable');
        foreach (['activeMs', 'scrollDepth', 'version'] as $name) if (!$table->hasColumn($name)) $table->addColumn($name, 'integer', $name === 'version' ? ['default' => 1] : []);
        if ($table->getPrimaryKey() === null) $table->setPrimaryKey(['id']);
        if (!$table->hasIndex($this->name('cms_statistics_date'))) $table->addIndex(['day', 'path'], $this->name('cms_statistics_date'));
        if (!$table->hasIndex($this->name('cms_statistics_visit'))) $table->addIndex(['visitKey'], $this->name('cms_statistics_visit'));
    }
    /** Explicit rollback removes only measurements. */
    public function down(Schema $schema): void { $schema->dropTable($this->name('cms_statistics_views')); }
}
