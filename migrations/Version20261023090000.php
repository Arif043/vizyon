<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration as AbstractMigration;

/** Preserves existing moderated behavior while adding per-post acceptance settings. */
final class Version20261023090000 extends AbstractMigration
{
    /** Describes the backwards-compatible policy column. */
    public function getDescription(): string { return 'Add per-post disabled, moderated or direct comment policy.'; }
    /** MariaDB DDL commits implicitly. */
    public function isTransactional(): bool { return false; }
    /** Existing posts retain the safe moderated default. */
    public function up(Schema $schema): void
    {
        $table = $schema->getTable($this->name('cms_blog_posts'));
        if (!$table->hasColumn('commentMode')) $table->addColumn('commentMode', 'string', ['length' => 16, 'default' => 'moderated']);
    }
    /** Removes only the policy, never stored comments. */
    public function down(Schema $schema): void { $schema->getTable($this->name('cms_blog_posts'))->dropColumn('commentMode'); }
}
