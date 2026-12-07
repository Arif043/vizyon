<?php

declare(strict_types=1);

use App\Migrations\{Version20261207090000, Version20261208090000, Version20261209090000, Version20261210090000, Version20261211100000, Version20261211110000};
use Doctrine\DBAL\{DriverManager, Schema\Schema};
use Doctrine\Migrations\Exception\IrreversibleMigration;
use Doctrine\ORM\Tools\SchemaTool;
use Psr\Log\NullLogger;
use Vizyon\Feature\Appointment\Model\{AppointmentBooking, AppointmentClosure, AppointmentFeed, AppointmentSettings, AppointmentSlot, AppointmentType};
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
$cleanup = new Version20261211100000($connection, new NullLogger()); $cleanup->up($schema);
$plan = new Version20261211110000($connection, new NullLogger()); $plan->up($schema);
foreach (['appointment_staff', 'appointment_staff_type', 'appointment_staff_feed', 'appointment_absence', 'appointment_exception', 'appointment_opening_hours'] as $gone) {
    authCheck(!$schema->hasTable($gone), "The weekly plan replaces {$gone}.");
}
$before = clone $schema; $cleanup->up($schema); $plan->up($schema);
$comparator = $connection->createSchemaManager()->createComparator();
authCheck($comparator->compareSchemas($before, $schema)->isEmpty(), 'The appointment migration must resume safely.');

$manager = EntityManagerFactory::create(['database_url' => 'sqlite:///:memory:', 'table_prefix' => '']);
$classes = [AppointmentBooking::class, AppointmentSettings::class, AppointmentType::class, AppointmentSlot::class, AppointmentClosure::class, AppointmentFeed::class];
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
$booking = $schema->getTable('appointment_booking');
authCheck(count($booking->getForeignKeys()) === 2 && $booking->getIndex('appointment_booking_cancel')->isUnique() && $booking->hasIndex('appointment_booking_slot'), 'Bookings keep type and slot references and unique cancel hashes.');
authCheck($schema->getTable('appointment_slot')->getIndex('appointment_slot_unique')->isUnique() && count($schema->getTable('appointment_closure')->getForeignKeys()) === 1, 'Slots are unique per type and time; blocked slots are constrained.');
authCheck($schema->getTable('appointment_feed')->getIndex('appointment_feed_hash')->isUnique(), 'The feed hash is unique.');
foreach ([$plan, $cleanup] as $step) { try { $step->down($schema); authCheck(false, 'The weekly plan cannot be rolled back.'); } catch (IrreversibleMigration) {} }
foreach (['appointment_slot', 'appointment_closure', 'appointment_booking'] as $name) {
    foreach ($schema->getTable($name)->getIndexes() as $index) authCheck(!str_starts_with($index->getName(), 'IDX_') || !in_array('slot_id', $index->getColumns(), true) && $name !== 'appointment_slot', "{$name} gets no unnamed index for the plan.");
}
echo "Appointment migration: weekly plan, restart safety, mapping match and irreversible removal of staff passed.\n";
