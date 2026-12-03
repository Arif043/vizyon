<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration;

/** Adds an optional Markdown file to existing website settings. */
final class Version20261203090000 extends PrefixMigration
{
    /** Describes the additive schema change. */
    public function getDescription(): string { return 'Add editable website-wide llms.txt.'; }

    /** MariaDB commits DDL implicitly. */
    public function isTransactional(): bool { return false; }

    /** Leaves the file unpublished for every existing installation. */
    public function up(Schema $schema): void
    {
        $table = $schema->getTable($this->name('cms_website_settings'));
        if (!$table->hasColumn('llms_txt')) $table->addColumn('llms_txt', 'text', ['notnull' => false]);
    }

    /** Older code can use the database with the extra column in place. */
    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Keep the llms.txt column when rolling back the application to preserve its contents.');
    }
}
