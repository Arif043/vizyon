<?php

declare(strict_types=1);

use App\Migrations\Version20261024090000;
use Doctrine\DBAL\{DriverManager, Schema\Schema};
use Psr\Log\NullLogger;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
$schema = new Schema(); $schema->createTable('existing_content')->addColumn('id', 'integer');
$migration = new Version20261024090000($connection, new NullLogger()); $migration->up($schema);
$table = $schema->getTable('cms_statistics_views');
authCheck($table->getColumn('version')->getDefault() === 1, 'Statistics migration must initialize optimistic versions.');
authCheck($table->hasIndex('cms_statistics_date') && $table->hasIndex('cms_statistics_visit'), 'Reports need date/path and visit indexes.');
$previous = clone $schema; $migration->up($schema);
authCheck($connection->createSchemaManager()->createComparator()->compareSchemas($previous, $schema)->isEmpty(), 'Migration must be restartable.');
$migration->down($schema); authCheck($schema->hasTable('existing_content') && !$schema->hasTable('cms_statistics_views'), 'Rollback must preserve all existing content.');
$connection->close(); echo "Statistics migration: version, indexes, restart and isolated rollback passed.\n";
