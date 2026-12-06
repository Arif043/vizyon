<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\{Schema, Table};
use Vizyon\Shared\Persistence\PrefixMigration;

/** Adds booked appointments with UTC times, blocked periods and hashed cancel tokens. */
final class Version20261208090000 extends PrefixMigration
{
    /** Describes the additive schema change. */
    public function getDescription(): string { return 'Add appointment bookings.'; }

    /** MariaDB commits DDL implicitly. */
    public function isTransactional(): bool { return false; }

    /** Creates the table resumably; existing data is untouched. */
    public function up(Schema $schema): void
    {
        $name = $this->name('appointment_booking');
        $table = $schema->hasTable($name) ? $schema->getTable($name) : $schema->createTable($name);
        if (!$table->hasColumn('id')) $table->addColumn('id', 'integer', ['autoincrement' => true]);
        if (!$table->getPrimaryKey()) $table->setPrimaryKey(['id']);
        $this->columns($table);
        $this->indexes($table);
        $this->foreign($table, 'appointment_type', 'type_id', 'appointment_booking_type');
        $this->foreign($table, 'appointment_staff', 'staff_id', 'appointment_booking_staff_member');
    }

    /** Rollback drops all bookings. */
    public function down(Schema $schema): void
    {
        $schema->dropTable($this->name('appointment_booking'));
    }

    private function columns(Table $table): void
    {
        $columns = [
            'type_id' => ['integer', ['notnull' => false]], 'staff_id' => ['integer', ['notnull' => false]],
            'typeName' => ['string', ['length' => 120]], 'location' => ['string', ['length' => 120]], 'staffName' => ['string', ['length' => 100]],
            'startsAt' => ['datetime_immutable', []], 'endsAt' => ['datetime_immutable', []],
            'blockedFrom' => ['datetime_immutable', []], 'blockedUntil' => ['datetime_immutable', []],
            'status' => ['string', ['length' => 24]], 'name' => ['string', ['length' => 100]], 'email' => ['string', ['length' => 254]],
            'phone' => ['string', ['length' => 40]], 'message' => ['text', []], 'locale' => ['string', ['length' => 20]],
            'cancelHash' => ['string', ['length' => 64]], 'requestId' => ['string', ['length' => 32, 'notnull' => false]], 'note' => ['text', []],
            'createdAt' => ['datetime_immutable', []], 'updatedAt' => ['datetime_immutable', []], 'version' => ['integer', ['default' => 1]],
        ];
        foreach ($columns as $column => [$type, $options]) if (!$table->hasColumn($column)) $table->addColumn($column, $type, $options);
    }

    private function indexes(Table $table): void
    {
        $plain = ['appointment_booking_staff' => ['staff_id', 'blockedFrom', 'blockedUntil'], 'appointment_booking_start' => ['startsAt'],
            'appointment_booking_email' => ['email'], 'appointment_booking_type_lookup' => ['type_id']];
        foreach ($plain as $index => $columns) if (!$table->hasIndex($this->name($index))) $table->addIndex($columns, $this->name($index));
        foreach (['appointment_booking_cancel' => 'cancelHash', 'appointment_booking_request' => 'requestId'] as $index => $column) {
            if (!$table->hasIndex($this->name($index))) $table->addUniqueIndex([$column], $this->name($index));
        }
    }

    private function foreign(Table $table, string $target, string $column, string $name): void
    {
        if (!$table->hasForeignKey($this->name($name))) $table->addForeignKeyConstraint($this->name($target), [$column], ['id'], ['onDelete' => 'SET NULL'], $this->name($name));
    }
}
