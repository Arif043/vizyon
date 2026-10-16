<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration as AbstractMigration;

/** Keeps legacy favicon files valid while new uploads publish complete icon families. */
final class Version20261029090000 extends AbstractMigration
{
    /** Describes the additive, backward-compatible media marker. */
    public function getDescription(): string { return 'Distinguish complete generated favicon sets from legacy single icons.'; }
    /** MariaDB DDL commits implicitly. */
    public function isTransactional(): bool { return false; }
    /** Existing rows remain legacy without needing their discarded originals. */
    public function up(Schema $schema): void
    {
        $table = $schema->getTable($this->name('cms_media'));
        if (!$table->hasColumn('faviconSet')) $table->addColumn('faviconSet', 'boolean', ['default' => false]);
    }
    /** Removes only the marker; icon files remain available for explicit recovery. */
    public function down(Schema $schema): void
    {
        if ($schema->getTable($this->name('cms_media'))->hasColumn('faviconSet')) $schema->getTable($this->name('cms_media'))->dropColumn('faviconSet');
    }
}
