<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration as AbstractMigration;

/** Adds a separate live snapshot; existing posts remain private drafts. */
final class Version20261020090000 extends AbstractMigration
{
    /** Describes the additive publication storage. */
    public function getDescription(): string { return 'Add blog publication snapshots without publishing existing drafts.'; }
    /** MariaDB DDL commits implicitly. */
    public function isTransactional(): bool { return false; }
    /** Uses restart-safe automatic schema differences. */
    public function up(Schema $schema): void
    {
        $table = $schema->getTable($this->name('cms_blog_posts'));
        if (!$table->hasColumn('publication')) $table->addColumn('publication', 'json', ['notnull' => false]);
        if (!$table->hasColumn('publishedAt')) $table->addColumn('publishedAt', 'datetime_immutable', ['notnull' => false]);
        if (!$table->hasIndex($this->name('cms_blog_posts_published'))) $table->addIndex(['pageKey', 'topic', 'locale', 'publishedAt'], $this->name('cms_blog_posts_published'));
    }
    /** Explicit rollback keeps all editable drafts. */
    public function down(Schema $schema): void
    {
        $table = $schema->getTable($this->name('cms_blog_posts')); $table->dropIndex($this->name('cms_blog_posts_published'));
        $table->dropColumn('publication'); $table->dropColumn('publishedAt');
    }
}
