<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration;

/** Adds isolated page snapshots and a session revocation counter without publishing existing drafts. */
final class Version20261031090000 extends PrefixMigration
{
    /** Describes the additive release migration. */
    public function getDescription(): string { return 'Add page publication snapshots and credential revocation.'; }
    /** MariaDB DDL commits implicitly. */
    public function isTransactional(): bool { return false; }
    /** Existing pages stay unpublished and existing sessions use credential version one. */
    public function up(Schema $schema): void
    {
        $pages = $schema->getTable($this->name('cms_page_drafts'));
        if (!$pages->hasColumn('publication')) $pages->addColumn('publication', 'json', ['notnull' => false]);
        if (!$pages->hasColumn('publishedAt')) $pages->addColumn('publishedAt', 'datetime_immutable', ['notnull' => false]);
        $users = $schema->getTable($this->name('auth_users'));
        if (!$users->hasColumn('credentialVersion')) $users->addColumn('credentialVersion', 'integer', ['default' => 1]);
    }
    /** Release rollback is code-only; schema removal would discard public documents. */
    public function down(Schema $schema): void { $this->throwIrreversibleMigrationException('Restore the release backup instead of deleting publication snapshots.'); }
}
