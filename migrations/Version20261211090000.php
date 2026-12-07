<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\{Schema, Table};
use Vizyon\Shared\Persistence\PrefixMigration;

/** Adds download offers and the contacts that requested them (double opt-in). */
final class Version20261211090000 extends PrefixMigration
{
    /** Describes the additive schema change. */
    public function getDescription(): string { return 'Add download offers and download contacts.'; }

    /** MariaDB commits DDL implicitly. */
    public function isTransactional(): bool { return false; }

    /** Creates both tables resumably; existing data is untouched. */
    public function up(Schema $schema): void
    {
        $this->offers($this->table($schema, 'cms_download_offers'));
        $this->leads($this->table($schema, 'cms_download_leads'));
    }

    /** Rollback drops all offers and contacts; stored files stay in var/downloads. */
    public function down(Schema $schema): void
    {
        $schema->dropTable($this->name('cms_download_leads'));
        $schema->dropTable($this->name('cms_download_offers'));
    }

    private function offers(Table $table): void
    {
        $this->strings($table, ['id' => 32, 'title' => 120, 'locale' => 12, 'fileName' => 200, 'mimeType' => 120, 'storageName' => 64]);
        foreach (['description', 'consentText', 'newsletterText'] as $column) if (!$table->hasColumn($column)) $table->addColumn($column, 'text');
        foreach (['requiresEmail', 'published'] as $column) if (!$table->hasColumn($column)) $table->addColumn($column, 'boolean');
        foreach (['fileSize', 'downloads'] as $column) if (!$table->hasColumn($column)) $table->addColumn($column, 'integer');
        if (!$table->hasColumn('version')) $table->addColumn('version', 'integer', ['default' => 1]);
        foreach (['createdAt', 'updatedAt'] as $column) if (!$table->hasColumn($column)) $table->addColumn($column, 'datetime_immutable');
        if (!$table->getPrimaryKey()) $table->setPrimaryKey(['id']);
        if (!$table->hasIndex($this->name('cms_download_offer_public'))) $table->addIndex(['locale', 'published'], $this->name('cms_download_offer_public'));
    }

    private function leads(Table $table): void
    {
        if (!$table->hasColumn('id')) $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $this->strings($table, ['offerTitle' => 120, 'email' => 254, 'locale' => 12, 'tokenHash' => 64]);
        if (!$table->hasColumn('offer_id')) $table->addColumn('offer_id', 'string', ['length' => 32, 'notnull' => false]);
        if (!$table->hasColumn('requestId')) $table->addColumn('requestId', 'string', ['length' => 32, 'notnull' => false]);
        foreach (['consentText', 'newsletterText'] as $column) if (!$table->hasColumn($column)) $table->addColumn($column, 'text');
        if (!$table->hasColumn('newsletter')) $table->addColumn('newsletter', 'boolean');
        if (!$table->hasColumn('downloads')) $table->addColumn('downloads', 'integer');
        foreach (['requestedAt' => true, 'expiresAt' => true, 'confirmedAt' => false, 'lastDownloadAt' => false] as $column => $required) {
            if (!$table->hasColumn($column)) $table->addColumn($column, 'datetime_immutable', ['notnull' => $required]);
        }
        if (!$table->getPrimaryKey()) $table->setPrimaryKey(['id']);
        $this->indexes($table);
    }

    private function indexes(Table $table): void
    {
        foreach (['cms_download_lead_token' => 'tokenHash', 'cms_download_lead_request' => 'requestId'] as $index => $column) {
            if (!$table->hasIndex($this->name($index))) $table->addUniqueIndex([$column], $this->name($index));
        }
        foreach (['cms_download_lead_email' => ['email'], 'cms_download_lead_requested' => ['requestedAt'], 'cms_download_lead_offer' => ['offer_id']] as $index => $columns) {
            if (!$table->hasIndex($this->name($index))) $table->addIndex($columns, $this->name($index));
        }
        $foreign = $this->name('cms_download_lead_owner');
        if (!$table->hasForeignKey($foreign)) {
            $table->addForeignKeyConstraint($this->name('cms_download_offers'), ['offer_id'], ['id'], ['onDelete' => 'SET NULL'], $foreign);
        }
    }

    private function strings(Table $table, array $columns): void
    {
        foreach ($columns as $column => $length) if (!$table->hasColumn($column)) $table->addColumn($column, 'string', ['length' => $length]);
    }

    private function table(Schema $schema, string $name): Table
    {
        return $schema->hasTable($this->name($name)) ? $schema->getTable($this->name($name)) : $schema->createTable($this->name($name));
    }
}
