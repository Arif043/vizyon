<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\{Schema, Table};
use Vizyon\Shared\Persistence\PrefixMigration;

/** Adds the editable booking rules and the booking columns for reminders, cancel reasons and anonymization. */
final class Version20261209090000 extends PrefixMigration
{
    private const BOOKING_COLUMNS = [
        'cancelSeed' => ['string', ['length' => 32, 'notnull' => false]], 'cancelReason' => ['string', ['length' => 500, 'default' => '']],
        'remindedAt' => ['datetime_immutable', ['notnull' => false]], 'anonymizedAt' => ['datetime_immutable', ['notnull' => false]],
    ];

    /** Describes the additive schema change. */
    public function getDescription(): string { return 'Add appointment settings, reminders, cancel reasons and anonymization.'; }

    /** MariaDB commits DDL implicitly. */
    public function isTransactional(): bool { return false; }

    /** Changes the schema resumably; existing bookings get no reminder seed and keep their data. */
    public function up(Schema $schema): void
    {
        $this->settings($schema);
        $bookings = $schema->getTable($this->name('appointment_booking'));
        foreach (self::BOOKING_COLUMNS as $column => [$type, $options]) if (!$bookings->hasColumn($column)) $bookings->addColumn($column, $type, $options);
        $index = $this->name('appointment_booking_retention');
        if (!$bookings->hasIndex($index)) $bookings->addIndex(['anonymizedAt', 'endsAt'], $index);
    }

    /** Rollback drops the settings and the new booking columns. */
    public function down(Schema $schema): void
    {
        $schema->dropTable($this->name('appointment_settings'));
        $bookings = $schema->getTable($this->name('appointment_booking'));
        $bookings->dropIndex($this->name('appointment_booking_retention'));
        foreach (array_keys(self::BOOKING_COLUMNS) as $column) $bookings->dropColumn($column);
    }

    private function settings(Schema $schema): void
    {
        $name = $this->name('appointment_settings');
        $table = $schema->hasTable($name) ? $schema->getTable($name) : $schema->createTable($name);
        $columns = ['id' => [], 'cancelHours' => [], 'reminderHours' => [], 'retentionMonths' => [], 'openPerEmail' => [], 'version' => ['default' => 1]];
        foreach ($columns as $column => $options) if (!$table->hasColumn($column)) $table->addColumn($column, 'integer', $options);
        if (!$table->hasColumn('updatedAt')) $table->addColumn('updatedAt', 'datetime_immutable');
        if (!$table->getPrimaryKey()) $table->setPrimaryKey(['id']);
    }
}
