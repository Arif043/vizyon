<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration;

/** Adds Hostinger Reach tags per download offer; follows Version20261212090000. */
final class Version20261213090000 extends PrefixMigration
{
    /** Describes the additive schema change. */
    public function getDescription(): string { return 'Add Hostinger Reach tags per download offer.'; }

    /** MariaDB commits DDL implicitly. */
    public function isTransactional(): bool { return false; }

    /** Adds the column resumably; existing offers have no tags of their own. */
    public function up(Schema $schema): void
    {
        $offers = $schema->getTable($this->name('cms_download_offers'));
        if (!$offers->hasColumn('reachTags')) $offers->addColumn('reachTags', 'string', ['length' => 260, 'default' => '']);
    }

    /** Drops the column; tags already set in Reach stay there. */
    public function down(Schema $schema): void
    {
        $offers = $schema->getTable($this->name('cms_download_offers'));
        if ($offers->hasColumn('reachTags')) $offers->dropColumn('reachTags');
    }
}
