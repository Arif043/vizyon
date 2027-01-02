<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration;

/**
 * Only the first page of a funnel, the application and the bridge page have variants. Removes the stored deviations of
 * all other pages (thank-you page, additional offers). The statement can be repeated after an interrupted run.
 */
final class Version20270109090000 extends PrefixMigration
{
    public function getDescription(): string { return 'Drop hook deviations of pages without variants.'; }

    public function up(Schema $schema): void
    {
        if (!$this->connection->createSchemaManager()->tablesExist([$this->name('cms_funnel_pages')])) return;
        $this->addSql("UPDATE {$this->name('cms_funnel_pages')} SET variants = NULL WHERE role NOT IN ('optin', 'sales', 'apply', 'bridge') AND variants IS NOT NULL");
    }

    /** Nothing to restore: the removed deviations are gone, the schema did not change. */
    public function down(Schema $schema): void
    {
        $this->write('The removed deviations of thank-you and offer pages are not restored.');
    }
}
