<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration as AbstractMigration;

/** Adds isolated, language-specific blog drafts without touching existing content. */
final class Version20261016090000 extends AbstractMigration
{
    /** Describes the additive blog schema. */
    public function getDescription(): string { return 'Add page/topic/language-scoped blog post drafts.'; }
    /** MariaDB schema changes commit implicitly. */
    public function isTransactional(): bool { return false; }
    /** Uses automatic Doctrine schema-diff SQL only. */
    public function up(Schema $schema): void
    {
        if ($schema->hasTable($this->name('cms_blog_posts'))) return;
        $table = $schema->createTable($this->name('cms_blog_posts'));
        foreach (['id' => 32, 'pageKey' => 80, 'topic' => 80, 'locale' => 12, 'title' => 200] as $name => $length) $table->addColumn($name, 'string', ['length' => $length]);
        $table->addColumn('excerpt', 'text');
        $table->addColumn('body', 'text', ['length' => 16777215]);
        $table->addColumn('createdAt', 'datetime_immutable');
        $table->addColumn('updatedAt', 'datetime_immutable');
        $table->addColumn('version', 'integer');
        $table->setPrimaryKey(['id']);
        $table->addIndex(['pageKey', 'topic', 'locale'], $this->name('cms_blog_posts_scope'));
    }
    /** Explicit rollback removes only blog drafts. */
    public function down(Schema $schema): void { $schema->dropTable($this->name('cms_blog_posts')); }
}
