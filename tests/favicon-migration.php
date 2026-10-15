<?php

declare(strict_types=1);

use App\Migrations\Version20261029090000;
use Doctrine\DBAL\{DriverManager, Schema\Schema};
use Psr\Log\NullLogger;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
$schema = new Schema();
$table = $schema->createTable('cms_media'); $table->addColumn('id', 'string', ['length' => 32]); $table->setPrimaryKey(['id']);
foreach ($schema->toSql($connection->getDatabasePlatform()) as $sql) $connection->executeStatement($sql);
$connection->insert('cms_media', ['id' => str_repeat('a', 32)]);
$migration = new Version20261029090000($connection, new NullLogger()); $migration->up($schema);
$before = $connection->createSchemaManager()->introspectSchema();
$diff = $connection->createSchemaManager()->createComparator()->compareSchemas($before, $schema);
foreach ($connection->getDatabasePlatform()->getAlterSchemaSQL($diff) as $sql) $connection->executeStatement($sql);
$row = $connection->createQueryBuilder()->select('faviconSet')->from('cms_media')->executeQuery()->fetchAssociative();
authCheck((int) $row['faviconSet'] === 0, 'Existing media must default to the legacy format without changing files.');
$before = clone $schema; $migration->up($schema);
authCheck($connection->createSchemaManager()->createComparator()->compareSchemas($before, $schema)->isEmpty(), 'Favicon migration must resume safely.');
$migration->down($schema);
authCheck(!$table->hasColumn('faviconSet') && $table->hasColumn('id'), 'Rollback must only remove the icon marker.');
$connection->close();
echo "Favicon migration: legacy default, preservation, restart and isolated rollback passed.\n";
