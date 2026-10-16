<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration as AbstractMigration;

/** Adds config-driven post values and durable media references without deleting legacy data. */
final class Version20261018090000 extends AbstractMigration
{
    /** Describes the additive custom-field schema. */
    public function getDescription(): string { return 'Add configured blog elements and reference-safe post media.'; }
    /** MariaDB schema changes commit implicitly. */
    public function isTransactional(): bool { return false; }
    /** Preserves referenced string collations and tolerates a restart after partial DDL. */
    public function up(Schema $schema): void
    {
        $posts = $schema->getTable($this->name('cms_blog_posts'));
        if (!$posts->hasColumn('elements')) $posts->addColumn('elements', 'json', ['notnull' => false]);
        $table = $schema->hasTable($this->name('cms_blog_post_media')) ? $schema->getTable($this->name('cms_blog_post_media')) : $schema->createTable($this->name('cms_blog_post_media'));
        foreach (['post_id' => $this->name('cms_blog_posts'), 'media_id' => $this->name('cms_media')] as $column => $target) {
            $source = $schema->getTable($target)->getColumn('id');
            if (!$table->hasColumn($column)) $table->addColumn($column, 'string', ['length' => $source->getLength()]);
            $table->getColumn($column)->setPlatformOptions($source->getPlatformOptions());
            $existing = array_filter($table->getForeignKeys(), static fn ($key): bool => $key->getLocalColumns() === [$column]);
            if (!$existing) $table->addForeignKeyConstraint($target, [$column], ['id'], $column === 'post_id' ? ['onDelete' => 'CASCADE'] : []);
        }
        if ($table->getPrimaryKey() === null) $table->setPrimaryKey(['post_id', 'media_id']);
    }
    /** Explicit rollback retains editor text and old metadata. */
    public function down(Schema $schema): void { $schema->dropTable($this->name('cms_blog_post_media')); $schema->getTable($this->name('cms_blog_posts'))->dropColumn('elements'); }
}
