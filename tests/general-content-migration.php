<?php

declare(strict_types=1);

use App\Migrations\Version20261025090000;
use Doctrine\DBAL\{DriverManager, Schema\Schema};
use Psr\Log\NullLogger;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
$schema = new Schema(); $schema->createTable('cms_media')->addColumn('id', 'string', ['length' => 32, 'platformOptions' => ['collation' => 'utf8mb4_unicode_ci']]);
$schema->createTable('cms_website_settings')->addColumn('id', 'integer');
$migration = new Version20261025090000($connection, new NullLogger()); $migration->up($schema);
authCheck($schema->getTable('cms_general_content')->getColumn('version')->getDefault() === 1, 'General content needs a safe initial concurrency version.');
$join = $schema->getTable('cms_general_content_media');
authCheck($join->getColumn('media_id')->getCollation() === 'utf8mb4_unicode_ci' && count($join->getForeignKeys()) === 2, 'Media references must preserve FK collations and both ownership constraints.');
$before = clone $schema; $migration->up($schema);
authCheck($connection->createSchemaManager()->createComparator()->compareSchemas($before, $schema)->isEmpty(), 'Migration must allow resuming partial DDL.');
$migration->down($schema);
authCheck($schema->hasTable('cms_media') && $schema->hasTable('cms_website_settings') && !$schema->hasTable('cms_general_content'), 'Rollback must preserve fixed settings and media.');
$connection->close(); echo "General content migration: version, FK collation, safe restart and isolated rollback passed.\n";
