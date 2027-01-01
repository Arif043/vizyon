<?php

declare(strict_types=1);

use Doctrine\DBAL\{Connection, DriverManager, Schema\Schema};
use Psr\Log\NullLogger;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';

const VERSIONS = ['20261211090000', '20261212090000', '20261213090000', '20261214090000', '20261215090000', '20261217090000', '20261228090000',
    '20261230090000', '20261231100000', '20261231110000', '20261231120000', '20270101090000', '20270101100000', '20270102090000',
    '20270102110000', '20270102120000', '20270102130000', '20270103090000', '20270104090000', '20270105090000'];
const RENAMED = ['cms_funnels' => 'cms_funnel_setups', 'cms_download_offers' => 'cms_funnels', 'cms_download_leads' => 'cms_funnel_contacts',
    'cms_download_funnel_days' => 'cms_funnel_days', 'cms_download_offer_media' => 'cms_funnel_media'];

/** The database as it was before the renaming, with one row in each of the five tables. */
function funnelRenameDatabase(string $prefix): Connection
{
    $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true, 'vizyon_table_prefix' => $prefix]);
    $schema = new Schema();
    $media = $schema->createTable($prefix . 'cms_media'); $media->addColumn('id', 'string', ['length' => 32]); $media->setPrimaryKey(['id']);
    foreach (VERSIONS as $version) { $class = "App\\Migrations\\Version$version"; (new $class($connection, new NullLogger()))->up($schema); }
    foreach ($schema->toSql($connection->getDatabasePlatform()) as $sql) $connection->executeStatement($sql);
    $connection->executeStatement('PRAGMA foreign_keys = ON');
    $connection->insert($prefix . 'cms_media', ['id' => 'm']);
    funnelRenameRow($connection, $prefix . 'cms_download_offers', ['id' => 'f', 'title' => 'Checkliste', 'preview_id' => 'm']);
    funnelRenameRow($connection, $prefix . 'cms_funnels', ['offerId' => 'f', 'layout' => '{"a":1}']);
    funnelRenameRow($connection, $prefix . 'cms_download_leads', ['id' => 7, 'offer_id' => 'f', 'email' => 'a@example.org']);
    funnelRenameRow($connection, $prefix . 'cms_download_funnel_days', ['id' => 3, 'offerId' => 'f', 'views' => 5]);
    funnelRenameRow($connection, $prefix . 'cms_download_offer_media', ['offer_id' => 'f', 'media_id' => 'm']);
    return $connection;
}

/** Fills every required column the caller does not care about. */
function funnelRenameRow(Connection $connection, string $table, array $values): void
{
    foreach ($connection->createSchemaManager()->listTableColumns($table) as $column) {
        $name = $column->getName();
        if (array_key_exists($name, $values) || !$column->getNotnull() || $column->getDefault() !== null) continue;
        $values[$name] = '1';
    }
    $connection->insert($table, $values);
}

/** Runs the new migration in one direction; `$limit` stops after that many statements, like an interrupted run. */
function funnelRename(Connection $connection, string $direction, int $limit = PHP_INT_MAX): int
{
    $migration = new App\Migrations\Version20270106090000($connection, new NullLogger());
    $migration->$direction(new Schema());
    $statements = $migration->getSql();
    foreach (array_slice($statements, 0, $limit) as $query) $connection->executeStatement($query->getStatement());
    return count($statements);
}

/** Every row of the five tables and every index name, independent of the table names. */
function funnelRenameState(Connection $connection, string $prefix, array $tables): array
{
    $state = [];
    foreach ($tables as $table) {
        $indexes = array_keys($connection->createSchemaManager()->listTableIndexes($prefix . $table)); sort($indexes);
        $state[] = [$connection->fetchAllAssociative("SELECT * FROM {$prefix}{$table}"), $indexes];
    }
    return $state;
}

foreach (['', 'web_'] as $prefix) {
    $connection = funnelRenameDatabase($prefix);
    $before = funnelRenameState($connection, $prefix, array_keys(RENAMED));
    $steps = funnelRename($connection, 'up');
    $after = funnelRenameState($connection, $prefix, array_values(RENAMED));
    authCheck(array_column($after, 0) === array_column($before, 0), 'Every row of the five tables stays.');
    authCheck(funnelRename($connection, 'up') === 0, 'Repeating the migration changes nothing.');
    funnelRename($connection, 'down');
    authCheck(funnelRenameState($connection, $prefix, array_keys(RENAMED)) === $before, 'Rolling back restores names, indexes and rows.');
    authCheck(funnelRename($connection, 'down') === 0, 'Repeating the rollback changes nothing.');

    for ($limit = 1; $limit < $steps; $limit++) {
        foreach (['up', 'down'] as $direction) {
            funnelRename($connection, $direction, $limit); funnelRename($connection, $direction);
            $names = $direction === 'up' ? array_values(RENAMED) : array_keys(RENAMED);
            authCheck(funnelRenameState($connection, $prefix, $names) === ($direction === 'up' ? $after : $before), "Resumes $direction after $limit statements.");
        }
    }
}
echo "Funnel rename migration: rows, indexes, prefix, resume and rollback passed.\n";
