<?php

declare(strict_types=1);

use App\Migrations\Version20261028090000;
use Doctrine\DBAL\DriverManager;
use Doctrine\Migrations\Exception\IrreversibleMigration;
use Psr\Log\NullLogger;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
$schema = new Doctrine\DBAL\Schema\Schema();
$users = $schema->createTable('auth_users');
$users->addColumn('id', 'integer'); $users->addColumn('email', 'string', ['length' => 254]);
$users->addColumn('passwordHash', 'string'); $users->addColumn('active', 'boolean'); $users->addColumn('userGroup', 'string');
$users->setPrimaryKey(['id']); $users->addUniqueIndex(['email'], 'auth_users_email_unique');
$tokens = $schema->createTable('auth_api_tokens'); $tokens->addColumn('id', 'string'); $tokens->addColumn('user_id', 'integer'); $tokens->setPrimaryKey(['id']);
$tokens->addForeignKeyConstraint('auth_users', ['user_id'], ['id'], ['onDelete' => 'CASCADE']);
foreach ($schema->toSql($connection->getDatabasePlatform()) as $sql) $connection->executeStatement($sql);
$emails = ['TEAM@example.test', 'team@other.test', 'team-2@third.test', 'a@example.test', str_repeat('x', 80) . '@example.test', 'odd+tag@example.test'];
foreach ($emails as $index => $email) $connection->insert('auth_users', ['id' => $index + 1, 'email' => $email, 'passwordHash' => 'unchanged-hash-' . $index, 'active' => 1, 'userGroup' => $index === 0 ? 'administrator' : 'editor']);
$connection->insert('auth_api_tokens', ['id' => 'retained-token', 'user_id' => 1]);
$migration = new Version20261028090000($connection, new NullLogger());
$migration->up($connection->createSchemaManager()->introspectSchema());
foreach ($migration->getSql() as $query) $connection->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
$table = $connection->createSchemaManager()->introspectTable('auth_users');
authCheck(!$table->hasColumn('email') && $table->hasColumn('username') && $table->getColumn('username')->getNotnull(), 'Migration must remove stored email addresses and require a username.');
$rows = $connection->createQueryBuilder()->select('id', 'username', 'passwordHash', 'userGroup')->from('auth_users')->orderBy('id')->executeQuery()->fetchAllAssociative();
authCheck(array_column($rows, 'username') === ['team', 'team-2', 'team-2-3', 'user-4', str_repeat('x', 64), 'odd-tag'], 'Legacy local parts need deterministic bounded collision handling.');
authCheck(count($rows) === 6 && $rows[0]['passwordHash'] === 'unchanged-hash-0' && $rows[0]['userGroup'] === 'administrator', 'IDs, password hashes and groups must survive unchanged.');
authCheck($connection->createQueryBuilder()->select('user_id')->from('auth_api_tokens')->executeQuery()->fetchOne() === 1, 'Existing API token ownership must be preserved.');
$again = new Version20261028090000($connection, new NullLogger()); $again->up($connection->createSchemaManager()->introspectSchema());
authCheck($again->getSql() === [], 'Completed migrations must be safe to rerun.');
try { $migration->down($schema); throw new RuntimeException('Removed emails cannot be reconstructed automatically.'); }
catch (IrreversibleMigration) {}
echo "Username migration: collision handling, removed emails, required unique usernames, preserved accounts/tokens and restart safety passed.\n";
