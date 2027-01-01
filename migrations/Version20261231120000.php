<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration;

/** Lets the newsletter service send the follow-up e-mails of a funnel; follows Version20261231110000. */
final class Version20261231120000 extends PrefixMigration
{
    /** Describes the additive schema change. */
    public function getDescription(): string { return 'Add the sender of the follow-up e-mails per funnel.'; }

    /** MariaDB commits DDL implicitly. */
    public function isTransactional(): bool { return false; }

    /** Adds the column resumably; existing funnels stay with Vizyon. */
    public function up(Schema $schema): void
    {
        $offers = $schema->getTable($this->name('cms_download_offers'));
        if (!$offers->hasColumn('newsletterFollowUp')) $offers->addColumn('newsletterFollowUp', 'boolean', ['default' => false]);
    }

    /** Drops the column; Vizyon sends the follow-ups of every funnel again. */
    public function down(Schema $schema): void
    {
        $offers = $schema->getTable($this->name('cms_download_offers'));
        if ($offers->hasColumn('newsletterFollowUp')) $offers->dropColumn('newsletterFollowUp');
    }
}
