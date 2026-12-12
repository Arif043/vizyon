<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration;

/** Adds editable e-mail texts to the website settings; follows Version20261215090000. */
final class Version20261216090000 extends PrefixMigration
{
    /** Describes the additive schema change. */
    public function getDescription(): string { return 'Add editable e-mail texts to the website settings.'; }

    /** MariaDB commits DDL implicitly. */
    public function isTransactional(): bool { return false; }

    /** Existing installations keep the default texts until someone edits them. */
    public function up(Schema $schema): void
    {
        $table = $schema->getTable($this->name('cms_website_settings'));
        if (!$table->hasColumn('mail_texts')) $table->addColumn('mail_texts', 'json', ['notnull' => false]);
    }

    /** Older code ignores the column; keeping it preserves edited texts. */
    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Keep the mail_texts column when rolling back the application to preserve edited e-mail texts.');
    }
}
