<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration;

/** Lets a newsletter exchange sign up by the button alone, without a checkbox; follows Version20261214090000. */
final class Version20261215090000 extends PrefixMigration
{
    /** Describes the additive schema change. */
    public function getDescription(): string { return 'Add the sign-up by button to newsletter exchange download offers.'; }

    /** MariaDB commits DDL implicitly. */
    public function isTransactional(): bool { return false; }

    /** Adds the column resumably; existing offers keep their checkbox. */
    public function up(Schema $schema): void
    {
        $offers = $schema->getTable($this->name('cms_download_offers'));
        if (!$offers->hasColumn('signUpByButton')) $offers->addColumn('signUpByButton', 'boolean', ['default' => false]);
    }

    /** Drops the column; offers show the checkbox again. */
    public function down(Schema $schema): void
    {
        $offers = $schema->getTable($this->name('cms_download_offers'));
        if ($offers->hasColumn('signUpByButton')) $offers->dropColumn('signUpByButton');
    }
}
