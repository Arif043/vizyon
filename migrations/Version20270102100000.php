<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration;

/** A shortened, readable hint for blocked addresses, so the dashboard can show the list. Older entries keep only the hash. */
final class Version20270102100000 extends PrefixMigration
{
    /** Describes the change. */
    public function getDescription(): string { return 'Add a readable hint to the suppression list.'; }

    /** Adds the column resumably. */
    public function up(Schema $schema): void
    {
        $table = $schema->getTable($this->name('cms_mail_suppressions'));
        if (!$table->hasColumn('hint')) $table->addColumn('hint', 'string', ['length' => 120, 'default' => '']);
    }

    /** Drops the column. */
    public function down(Schema $schema): void
    {
        $table = $schema->getTable($this->name('cms_mail_suppressions'));
        if ($table->hasColumn('hint')) $table->dropColumn('hint');
    }
}
