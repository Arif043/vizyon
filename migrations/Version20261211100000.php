<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Vizyon\Shared\Persistence\PrefixMigration;

/**
 * First step of the weekly plan: bookings and types forget staff, buffers and the raster. A separate step, because the
 * schema diff drops tables before it drops foreign keys of changed tables, and would read staff_id → slot_id as a rename.
 */
final class Version20261211100000 extends PrefixMigration
{
    /** Describes the change. */
    public function getDescription(): string { return 'Remove staff, buffers and raster from appointment bookings and types.'; }

    /** MariaDB commits DDL implicitly. */
    public function isTransactional(): bool { return false; }

    /** Runs resumably: every step checks whether it already happened. */
    public function up(Schema $schema): void
    {
        $booking = $schema->getTable($this->name('appointment_booking'));
        if ($booking->hasForeignKey($this->name('appointment_booking_staff_member'))) $booking->removeForeignKey($this->name('appointment_booking_staff_member'));
        if ($booking->hasIndex($this->name('appointment_booking_staff'))) $booking->dropIndex($this->name('appointment_booking_staff'));
        foreach (['staff_id', 'staffName', 'blockedFrom', 'blockedUntil'] as $column) if ($booking->hasColumn($column)) $booking->dropColumn($column);
        $type = $schema->getTable($this->name('appointment_type'));
        foreach (['bufferBefore', 'bufferAfter', 'slotInterval'] as $column) if ($type->hasColumn($column)) $type->dropColumn($column);
        $settings = $schema->getTable($this->name('appointment_settings'));
        if (!$settings->hasColumn('notifyEmail')) $settings->addColumn('notifyEmail', 'string', ['length' => 254, 'default' => '']);
    }

    /** Staff assignments and buffers are gone; restore a backup instead. */
    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Staff assignments, buffers and the raster were removed. Restore a database backup to go back.');
    }
}
