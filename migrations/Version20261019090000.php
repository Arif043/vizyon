<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration as AbstractMigration;

/** Repairs migrated MariaDB tables: Doctrine initializes version columns through a DB default. */
final class Version20261019090000 extends AbstractMigration
{
    /** Explains the existing-post-safe repair. */
    public function getDescription(): string { return 'Set the required initial optimistic-lock version default for blog posts.'; }
    /** MariaDB DDL commits implicitly. */
    public function isTransactional(): bool { return false; }
    /** Does not change existing versions or content. */
    public function up(Schema $schema): void { $schema->getTable($this->name('cms_blog_posts'))->getColumn('version')->setDefault(1); }
    /** Reverts only the column default. */
    public function down(Schema $schema): void { $schema->getTable($this->name('cms_blog_posts'))->getColumn('version')->setDefault(null); }
}
