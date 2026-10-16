<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration as AbstractMigration;

/** Preserves existing plain-text drafts while adding optional Quill documents. */
final class Version20261017090000 extends AbstractMigration
{
    /** Describes the additive editor storage change. */
    public function getDescription(): string { return 'Add nullable Quill Delta JSON to blog post drafts.'; }
    /** MariaDB DDL commits implicitly. */
    public function isTransactional(): bool { return false; }
    /** Uses automatic Doctrine schema-diff SQL only. */
    public function up(Schema $schema): void
    {
        $table = $schema->getTable($this->name('cms_blog_posts'));
        if (!$table->hasColumn('bodyDelta')) $table->addColumn('bodyDelta', 'json', ['notnull' => false]);
    }
    /** Explicit rollback keeps derived plain text but removes rich formatting. */
    public function down(Schema $schema): void { $schema->getTable($this->name('cms_blog_posts'))->dropColumn('bodyDelta'); }
}
