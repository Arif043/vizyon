<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\{Schema, Table};
use Vizyon\Shared\Persistence\PrefixMigration;

/** Adds appointment types, staff, opening hours, exceptions and absences. */
final class Version20261207090000 extends PrefixMigration
{
    /** Describes the additive schema change. */
    public function getDescription(): string { return 'Add appointment types, staff, opening hours, exceptions and absences.'; }

    /** MariaDB commits DDL implicitly. */
    public function isTransactional(): bool { return false; }

    /** Creates all tables resumably; existing data is untouched. */
    public function up(Schema $schema): void
    {
        $this->type($schema);
        $this->staff($schema);
        $this->schedule($schema);
    }

    /** Rollback drops all appointment data. */
    public function down(Schema $schema): void
    {
        foreach (['appointment_absence', 'appointment_exception', 'appointment_opening_hours', 'appointment_staff_type', 'appointment_staff', 'appointment_type'] as $name) {
            $schema->dropTable($this->name($name));
        }
    }

    private function type(Schema $schema): void
    {
        $table = $this->table($schema, 'appointment_type');
        if (!$table->hasColumn('texts')) $table->addColumn('texts', 'json');
        foreach (['duration', 'bufferBefore', 'bufferAfter', 'slotInterval', 'leadMinutes', 'windowDays', 'position'] as $column) $this->column($table, $column, 'integer');
        $this->column($table, 'location', 'string', ['length' => 120]);
        $this->column($table, 'active', 'boolean');
        $this->stamp($table);
        if (!$table->hasIndex($this->name('appointment_type_order'))) $table->addIndex(['position'], $this->name('appointment_type_order'));
    }

    private function staff(Schema $schema): void
    {
        $table = $this->table($schema, 'appointment_staff');
        $this->column($table, 'name', 'string', ['length' => 100]);
        $this->column($table, 'email', 'string', ['length' => 254]);
        $this->column($table, 'active', 'boolean');
        $this->column($table, 'user_id', 'integer', ['notnull' => false]);
        $this->column($table, 'dailyLimit', 'integer', ['notnull' => false]);
        $this->stamp($table);
        if (!$table->hasIndex($this->name('appointment_staff_user'))) $table->addIndex(['user_id'], $this->name('appointment_staff_user'));
        $this->foreign($table, 'auth_users', 'user_id', 'SET NULL', 'appointment_staff_account');
        $join = $schema->hasTable($this->name('appointment_staff_type')) ? $schema->getTable($this->name('appointment_staff_type')) : $schema->createTable($this->name('appointment_staff_type'));
        foreach (['staff_id', 'type_id'] as $column) $this->column($join, $column, 'integer');
        if (!$join->getPrimaryKey()) $join->setPrimaryKey(['staff_id', 'type_id']);
        if (!$join->hasIndex($this->name('appointment_staff_type_lookup'))) $join->addIndex(['type_id'], $this->name('appointment_staff_type_lookup'));
        $this->foreign($join, 'appointment_staff', 'staff_id', 'CASCADE', 'appointment_staff_type_staff');
        $this->foreign($join, 'appointment_type', 'type_id', 'CASCADE', 'appointment_staff_type_type');
    }

    private function schedule(Schema $schema): void
    {
        $hours = $this->table($schema, 'appointment_opening_hours');
        $this->column($hours, 'weekday', 'smallint');
        foreach (['startMinute', 'endMinute'] as $column) $this->column($hours, $column, 'integer');
        $exception = $this->table($schema, 'appointment_exception');
        $this->column($exception, 'day', 'date_immutable');
        $this->column($exception, 'kind', 'string', ['length' => 6]);
        foreach (['startMinute', 'endMinute'] as $column) $this->column($exception, $column, 'integer', ['notnull' => false]);
        $this->column($exception, 'note', 'string', ['length' => 120]);
        if (!$exception->hasIndex($this->name('appointment_exception_day'))) $exception->addIndex(['day'], $this->name('appointment_exception_day'));
        $absence = $this->table($schema, 'appointment_absence');
        $this->column($absence, 'staff_id', 'integer');
        foreach (['startsAt', 'endsAt'] as $column) $this->column($absence, $column, 'datetime_immutable');
        $this->column($absence, 'note', 'string', ['length' => 120]);
        if (!$absence->hasIndex($this->name('appointment_absence_period'))) $absence->addIndex(['staff_id', 'startsAt'], $this->name('appointment_absence_period'));
        $this->foreign($absence, 'appointment_staff', 'staff_id', 'CASCADE', 'appointment_absence_staff');
    }

    private function table(Schema $schema, string $name): Table
    {
        $table = $schema->hasTable($this->name($name)) ? $schema->getTable($this->name($name)) : $schema->createTable($this->name($name));
        if (!$table->hasColumn('id')) $table->addColumn('id', 'integer', ['autoincrement' => true]);
        if (!$table->getPrimaryKey()) $table->setPrimaryKey(['id']);
        return $table;
    }

    private function column(Table $table, string $name, string $type, array $options = []): void
    {
        if (!$table->hasColumn($name)) $table->addColumn($name, $type, $options);
    }

    private function stamp(Table $table): void
    {
        $this->column($table, 'updatedAt', 'datetime_immutable');
        $this->column($table, 'version', 'integer', ['default' => 1]);
    }

    private function foreign(Table $table, string $target, string $column, string $onDelete, string $name): void
    {
        if (!$table->hasForeignKey($this->name($name))) $table->addForeignKeyConstraint($this->name($target), [$column], ['id'], ['onDelete' => $onDelete], $this->name($name));
    }
}
