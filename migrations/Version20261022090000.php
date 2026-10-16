<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration as AbstractMigration;

/** Adds optional moderated comments; no existing feature is enabled or content published. */
final class Version20261022090000 extends AbstractMigration
{
    /** Describes isolated comment storage. */
    public function getDescription(): string { return 'Add pending visitor comments, moderation versions and idempotent submission keys.'; }
    /** MariaDB DDL commits implicitly. */
    public function isTransactional(): bool { return false; }
    /** Preserves post-ID collations and supports restarting partially applied DDL. */
    public function up(Schema $schema): void
    {
        $table = $schema->hasTable($this->name('cms_blog_comments')) ? $schema->getTable($this->name('cms_blog_comments')) : $schema->createTable($this->name('cms_blog_comments'));
        foreach (['id' => 32, 'post_id' => 32, 'authorName' => 100, 'requestId' => 32, 'status' => 16] as $name => $length) {
            if (!$table->hasColumn($name)) $table->addColumn($name, 'string', ['length' => $length]);
        }
        $table->getColumn('post_id')->setPlatformOptions($schema->getTable($this->name('cms_blog_posts'))->getColumn('id')->getPlatformOptions());
        if (!$table->hasColumn('body')) $table->addColumn('body', 'text');
        foreach (['createdAt', 'updatedAt'] as $name) if (!$table->hasColumn($name)) $table->addColumn($name, 'datetime_immutable');
        if (!$table->hasColumn('version')) $table->addColumn('version', 'integer', ['default' => 1]);
        if ($table->getPrimaryKey() === null) $table->setPrimaryKey(['id']);
        if (!$table->hasIndex($this->name('cms_comments_public'))) $table->addIndex(['post_id', 'status', 'createdAt'], $this->name('cms_comments_public'));
        if (!$table->hasIndex($this->name('cms_comments_request'))) $table->addUniqueIndex(['post_id', 'requestId'], $this->name('cms_comments_request'));
        if (!$table->getForeignKeys()) $table->addForeignKeyConstraint($this->name('cms_blog_posts'), ['post_id'], ['id'], ['onDelete' => 'CASCADE']);
    }
    /** Explicit rollback removes only comment storage. */
    public function down(Schema $schema): void { $schema->dropTable($this->name('cms_blog_comments')); }
}
