<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\{Schema, Table};
use Vizyon\Shared\Persistence\PrefixMigration;

/** Replaces opening hours, staff and absences by a weekly plan of fixed slots, blocked dates and one calendar feed; follows Version20261211080000. */
final class Version20261211090000 extends PrefixMigration
{
    private const DROPPED = ['appointment_staff_feed', 'appointment_absence', 'appointment_staff_type', 'appointment_exception', 'appointment_opening_hours'];

    /** Describes the change. */
    public function getDescription(): string { return 'Replace appointment opening hours and staff by weekly slots.'; }

    /** MariaDB commits DDL implicitly. */
    public function isTransactional(): bool { return false; }

    /** Runs resumably: every step checks whether it already happened. */
    public function up(Schema $schema): void
    {
        $this->slots($schema);
        $this->closures($schema);
        $this->feed($schema);
        $this->bookings($schema);
        foreach ([...self::DROPPED, 'appointment_staff'] as $name) if ($schema->hasTable($this->name($name))) $schema->dropTable($this->name($name));
    }

    /** Staff, absences and opening hours are gone; restore a backup instead. */
    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Staff, absences and opening hours were removed. Restore a database backup to go back.');
    }

    private function slots(Schema $schema): void
    {
        $table = $this->table($schema, 'appointment_slot');
        $this->columns($table, ['type_id' => ['integer', []], 'weekday' => ['smallint', []], 'startMinute' => ['integer', []], 'createdAt' => ['datetime_immutable', []]]);
        if (!$table->hasIndex($this->name('appointment_slot_unique'))) $table->addUniqueIndex(['type_id', 'weekday', 'startMinute'], $this->name('appointment_slot_unique'));
        if (!$table->hasIndex($this->name('appointment_slot_day'))) $table->addIndex(['weekday', 'startMinute'], $this->name('appointment_slot_day'));
        if (!$table->hasIndex($this->name('appointment_slot_type_lookup'))) $table->addIndex(['type_id'], $this->name('appointment_slot_type_lookup'));
        $this->foreign($table, 'appointment_type', 'type_id', 'CASCADE', 'appointment_slot_type');
    }

    private function closures(Schema $schema): void
    {
        $table = $this->table($schema, 'appointment_closure');
        $this->columns($table, ['day' => ['date_immutable', []], 'slot_id' => ['integer', ['notnull' => false]], 'note' => ['string', ['length' => 120]]]);
        if (!$table->hasIndex($this->name('appointment_closure_day'))) $table->addIndex(['day'], $this->name('appointment_closure_day'));
        if (!$table->hasIndex($this->name('appointment_closure_slot_lookup'))) $table->addIndex(['slot_id'], $this->name('appointment_closure_slot_lookup'));
        $this->foreign($table, 'appointment_slot', 'slot_id', 'CASCADE', 'appointment_closure_slot');
    }

    private function feed(Schema $schema): void
    {
        $name = $this->name('appointment_feed');
        $table = $schema->hasTable($name) ? $schema->getTable($name) : $schema->createTable($name);
        $this->columns($table, ['id' => ['integer', []], 'seed' => ['string', ['length' => 32]], 'hash' => ['string', ['length' => 64]], 'createdAt' => ['datetime_immutable', []]]);
        if (!$table->getPrimaryKey()) $table->setPrimaryKey(['id']);
        if (!$table->hasIndex($this->name('appointment_feed_hash'))) $table->addUniqueIndex(['hash'], $this->name('appointment_feed_hash'));
    }

    /** Existing bookings keep no slot: they stay valid appointments, but their dates were never part of the plan. */
    private function bookings(Schema $schema): void
    {
        $table = $schema->getTable($this->name('appointment_booking'));
        $this->columns($table, ['slot_id' => ['integer', ['notnull' => false]]]);
        if (!$table->hasIndex($this->name('appointment_booking_slot'))) $table->addIndex(['slot_id'], $this->name('appointment_booking_slot'));
        $this->foreign($table, 'appointment_slot', 'slot_id', 'SET NULL', 'appointment_booking_slot_ref');
    }

    private function table(Schema $schema, string $name): Table
    {
        $table = $schema->hasTable($this->name($name)) ? $schema->getTable($this->name($name)) : $schema->createTable($this->name($name));
        if (!$table->hasColumn('id')) $table->addColumn('id', 'integer', ['autoincrement' => true]);
        if (!$table->getPrimaryKey()) $table->setPrimaryKey(['id']);
        return $table;
    }

    private function columns(Table $table, array $columns): void
    {
        foreach ($columns as $column => [$type, $options]) if (!$table->hasColumn($column)) $table->addColumn($column, $type, $options);
    }

    private function foreign(Table $table, string $target, string $column, string $onDelete, string $name): void
    {
        if (!$table->hasForeignKey($this->name($name))) $table->addForeignKeyConstraint($this->name($target), [$column], ['id'], ['onDelete' => $onDelete], $this->name($name));
    }
}
