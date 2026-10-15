<?php

declare(strict_types=1);

use App\Migrations\Version20261027090000;
use Doctrine\DBAL\{DriverManager, Schema\Schema};
use Psr\Log\NullLogger;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
$schema = new Schema();
$users = $schema->createTable('auth_users'); $users->addColumn('id', 'integer', ['unsigned' => true]); $users->setPrimaryKey(['id']);
$migration = new Version20261027090000($connection, new NullLogger()); $migration->up($schema);
$table = $schema->getTable('auth_api_tokens');
authCheck($table->getColumn('user_id')->getUnsigned(), 'Owner key type must match the existing user identifier.');
authCheck($table->hasIndex('api_tokens_owner_created') && $table->getForeignKey('api_tokens_owner')->onDelete() === 'CASCADE', 'Token ownership must be indexed and delete with the account.');
$before = clone $schema; $migration->up($schema);
authCheck($connection->createSchemaManager()->createComparator()->compareSchemas($before, $schema)->isEmpty(), 'Token migration must resume idempotently.');
$migration->down($schema);
authCheck($schema->hasTable('auth_users') && !$schema->hasTable('auth_api_tokens'), 'Rollback must preserve user accounts.');
echo "API token migration: owner key compatibility, cascade, index, resume and isolated rollback passed.\n";
