<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration;

/** Adds one secret calendar subscription per staff member. */
final class Version20261210090000 extends PrefixMigration
{
    /** Describes the additive schema change. */
    public function getDescription(): string { return 'Add appointment calendar feeds.'; }

    /** MariaDB commits DDL implicitly. */
    public function isTransactional(): bool { return false; }

    /** Creates the table resumably; no staff member gets an address until someone creates one. */
    public function up(Schema $schema): void
    {
        $name = $this->name('appointment_staff_feed');
        $table = $schema->hasTable($name) ? $schema->getTable($name) : $schema->createTable($name);
        $columns = ['id' => ['integer', ['autoincrement' => true]], 'staff_id' => ['integer', []], 'seed' => ['string', ['length' => 32]],
            'hash' => ['string', ['length' => 64]], 'createdAt' => ['datetime_immutable', []]];
        foreach ($columns as $column => [$type, $options]) if (!$table->hasColumn($column)) $table->addColumn($column, $type, $options);
        if (!$table->getPrimaryKey()) $table->setPrimaryKey(['id']);
        foreach (['appointment_staff_feed_member' => 'staff_id', 'appointment_staff_feed_hash' => 'hash'] as $index => $column) {
            if (!$table->hasIndex($this->name($index))) $table->addUniqueIndex([$column], $this->name($index));
        }
        $foreign = $this->name('appointment_staff_feed_staff');
        if (!$table->hasForeignKey($foreign)) $table->addForeignKeyConstraint($this->name('appointment_staff'), ['staff_id'], ['id'], ['onDelete' => 'CASCADE'], $foreign);
    }

    /** Rollback drops all addresses; subscribed calendars then show an error. */
    public function down(Schema $schema): void
    {
        $schema->dropTable($this->name('appointment_staff_feed'));
    }
}
