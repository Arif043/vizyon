<?php

declare(strict_types=1);

use App\Migrations\{Version20261207090000, Version20261208090000, Version20261209090000, Version20261210090000};
use Doctrine\DBAL\{DriverManager, Schema\Schema};
use Doctrine\ORM\Tools\SchemaTool;
use Psr\Log\NullLogger;
use Vizyon\Feature\Appointment\Model\{AppointmentBooking, AppointmentSettings, AppointmentStaff, AppointmentStaffFeed, AppointmentType, OpeningInterval, OpeningOverride, StaffAbsence};
use Vizyon\Shared\Persistence\EntityManagerFactory;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
$schema = new Schema(); $schema->createTable('auth_users')->addColumn('id', 'integer');
$migration = new Version20261207090000($connection, new NullLogger()); $migration->up($schema);
$bookings = new Version20261208090000($connection, new NullLogger()); $bookings->up($schema);
$rules = new Version20261209090000($connection, new NullLogger()); $rules->up($schema);
$feeds = new Version20261210090000($connection, new NullLogger()); $feeds->up($schema);
authCheck(count($schema->getTable('appointment_staff_type')->getForeignKeys()) === 2 && $schema->getTable('appointment_absence')->hasIndex('appointment_absence_period'), 'Relations and lookups must be indexed and constrained.');
$before = clone $schema; $migration->up($schema); $bookings->up($schema); $rules->up($schema); $feeds->up($schema);
$comparator = $connection->createSchemaManager()->createComparator();
authCheck($comparator->compareSchemas($before, $schema)->isEmpty(), 'The appointment migration must resume safely.');

$manager = EntityManagerFactory::create(['database_url' => 'sqlite:///:memory:', 'table_prefix' => '']);
$classes = [AppointmentBooking::class, AppointmentSettings::class, AppointmentType::class, AppointmentStaff::class, AppointmentStaffFeed::class, OpeningInterval::class, OpeningOverride::class, StaffAbsence::class];
$entity = (new SchemaTool($manager))->getSchemaFromMetadata(array_map($manager->getClassMetadata(...), $classes));
foreach ($entity->getTables() as $table) {
    if ($table->getName() === 'auth_users') continue;
    authCheck($schema->hasTable($table->getName()), 'Missing table ' . $table->getName());
    $migrated = $schema->getTable($table->getName());
    foreach ($table->getColumns() as $column) {
        $name = $column->getName();
        authCheck($migrated->hasColumn($name), "Missing column {$table->getName()}.{$name}");
        $other = $migrated->getColumn($name);
        authCheck($other->getType()::class === $column->getType()::class && $other->getNotnull() === $column->getNotnull()
            && $other->getLength() === $column->getLength() && $other->getAutoincrement() === $column->getAutoincrement(), "Column {$table->getName()}.{$name} must match the mapping.");
    }
    authCheck(count($migrated->getColumns()) === count($table->getColumns()), "Table {$table->getName()} must not have extra columns.");
}
authCheck(count($schema->getTable('appointment_booking')->getForeignKeys()) === 2 && $schema->getTable('appointment_booking')->getIndex('appointment_booking_cancel')->isUnique(), 'Bookings keep their references and unique cancel hashes.');
$feed = $schema->getTable('appointment_staff_feed');
authCheck($feed->getIndex('appointment_staff_feed_hash')->isUnique() && $feed->getIndex('appointment_staff_feed_member')->isUnique() && count($feed->getForeignKeys()) === 1, 'Feeds have unique hashes, one row per staff member and a cascading reference.');
$feeds->down($schema); authCheck(!$schema->hasTable('appointment_staff_feed') && $schema->hasTable('appointment_staff'), 'Rolling back feeds keeps the staff.');
$rules->down($schema); authCheck(!$schema->hasTable('appointment_settings') && !$schema->getTable('appointment_booking')->hasColumn('remindedAt'), 'Rolling back stage 4 keeps the bookings.');
$bookings->down($schema); authCheck(!$schema->hasTable('appointment_booking') && $schema->hasTable('appointment_type'), 'Rolling back bookings keeps the setup.');
$migration->down($schema);
authCheck(!$schema->hasTable('appointment_type') && $schema->hasTable('auth_users'), 'Rollback must drop only appointment tables.');
echo "Appointment migration: relations, restart safety, mapping match and rollback passed.\n";
