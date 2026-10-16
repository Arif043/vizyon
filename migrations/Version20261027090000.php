<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration as AbstractMigration;

/** Adds revocable hashed API credentials without altering existing accounts or content. */
final class Version20261027090000 extends AbstractMigration
{
    /** Describes the isolated schema addition. */
    public function getDescription(): string { return 'Add hashed user-bound API tokens with expiry, revocation and last-use metadata.'; }
    /** MariaDB DDL is not transactionally reversible. */
    public function isTransactional(): bool { return false; }
    /** Uses Doctrine's portable schema API and supports safe resumed execution. */
    public function up(Schema $schema): void
    {
        $table = $schema->hasTable($this->name('auth_api_tokens')) ? $schema->getTable($this->name('auth_api_tokens')) : $schema->createTable($this->name('auth_api_tokens'));
        foreach (['id' => 32, 'name' => 100, 'secretHash' => 64] as $key => $length) if (!$table->hasColumn($key)) $table->addColumn($key, 'string', ['length' => $length]);
        if (!$table->hasColumn('user_id')) $table->addColumn('user_id', 'integer', ['unsigned' => $schema->getTable($this->name('auth_users'))->getColumn('id')->getUnsigned()]);
        foreach (['createdAt', 'expiresAt', 'lastUsedAt', 'revokedAt'] as $key) if (!$table->hasColumn($key)) $table->addColumn($key, 'datetime_immutable', ['notnull' => in_array($key, ['createdAt', 'expiresAt'], true)]);
        if (!$table->getPrimaryKey()) $table->setPrimaryKey(['id']);
        if (!$table->hasIndex($this->name('api_tokens_owner_created'))) $table->addIndex(['user_id', 'createdAt'], $this->name('api_tokens_owner_created'));
        if (!$table->hasForeignKey($this->name('api_tokens_owner'))) $table->addForeignKeyConstraint($this->name('auth_users'), ['user_id'], ['id'], ['onDelete' => 'CASCADE'], $this->name('api_tokens_owner'));
    }
    /** An explicit rollback removes credentials only, never users. */
    public function down(Schema $schema): void { $schema->dropTable($this->name('auth_api_tokens')); }
}
