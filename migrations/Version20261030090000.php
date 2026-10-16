<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration as AbstractMigration;

/** Adds optional crawler text without changing existing website settings. */
final class Version20261030090000 extends AbstractMigration
{
    /** Describes the additive settings change. */
    public function getDescription(): string { return 'Add editable website-wide robots.txt settings.'; }
    /** MariaDB schema changes commit implicitly. */
    public function isTransactional(): bool { return false; }
    /** Null preserves generated defaults for existing installations. */
    public function up(Schema $schema): void
    {
        $table = $schema->getTable($this->name('cms_website_settings'));
        if (!$table->hasColumn('robots_txt')) $table->addColumn('robots_txt', 'text', ['notnull' => false]);
    }
    /** Removes only the crawler policy column. */
    public function down(Schema $schema): void
    {
        $table = $schema->getTable($this->name('cms_website_settings'));
        if ($table->hasColumn('robots_txt')) $table->dropColumn('robots_txt');
    }
}
