<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration;

/** Keeps per funnel the value of a customer and the recorded advertising costs. */
final class Version20270102120000 extends PrefixMigration
{
    /** Describes the change. */
    public function getDescription(): string { return 'Keep value and costs per funnel.'; }

    /** Adds the column resumably. */
    public function up(Schema $schema): void
    {
        $table = $schema->getTable($this->name('cms_funnels'));
        if (!$table->hasColumn('economics')) $table->addColumn('economics', 'json', ['notnull' => false]);
    }

    /** Drops the column. */
    public function down(Schema $schema): void
    {
        $table = $schema->getTable($this->name('cms_funnels'));
        if ($table->hasColumn('economics')) $table->dropColumn('economics');
    }
}
