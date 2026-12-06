<?php

declare(strict_types=1);

use App\Migrations\Version20261206090000;
use Doctrine\DBAL\{DriverManager, Schema\Schema};
use Doctrine\ORM\Tools\SchemaTool;
use Psr\Log\NullLogger;
use Vizyon\Feature\Mail\Model\OutboxMail;
use Vizyon\Shared\Persistence\EntityManagerFactory;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
$schema = new Schema();
$migration = new Version20261206090000($connection, new NullLogger()); $migration->up($schema);
authCheck($schema->getTable('cms_mail_outbox')->hasIndex('cms_mail_outbox_due'), 'Due e-mails must be found through an index.');
$before = clone $schema; $migration->up($schema);
$comparator = $connection->createSchemaManager()->createComparator();
authCheck($comparator->compareSchemas($before, $schema)->isEmpty(), 'The outbox migration must resume safely.');
$manager = EntityManagerFactory::create(['database_url' => 'sqlite:///:memory:', 'table_prefix' => '']);
$entity = (new SchemaTool($manager))->getSchemaFromMetadata([$manager->getClassMetadata(OutboxMail::class)]);
$diff = $comparator->compareSchemas($schema, $entity);
authCheck($diff->getAlteredTables() === [] && $diff->getCreatedTables() === [], 'The migration must match the OutboxMail mapping.');
$migration->down($schema); authCheck(!$schema->hasTable('cms_mail_outbox'), 'Rollback must drop the outbox.');
echo "Mail migration: index, restart safety, mapping match and rollback passed.\n";
