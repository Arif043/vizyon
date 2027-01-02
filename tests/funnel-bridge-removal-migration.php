<?php

declare(strict_types=1);

use Doctrine\DBAL\{Connection, DriverManager};
use Psr\Log\NullLogger;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';

/** Runs one migration; `$limit` stops after that many statements, as an interrupted run would. Returns how many change data. */
function bridgeMigrate(Connection $connection, string $class, string $direction = 'up', int $limit = PHP_INT_MAX): int
{
    $schemas = $connection->createSchemaManager();
    $current = $schemas->introspectSchema(); $next = clone $current;
    $migration = new $class($connection, new NullLogger()); $migration->$direction($next);
    $data = count($migration->getSql());
    $statements = array_map(static fn ($query): array => [$query->getStatement(), $query->getParameters(), $query->getTypes()], $migration->getSql());
    foreach ($connection->getDatabasePlatform()->getAlterSchemaSQL($schemas->createComparator()->compareSchemas($current, $next)) as $sql) $statements[] = [$sql, [], []];
    foreach (array_slice($statements, 0, $limit) as $statement) $connection->executeStatement(...$statement);
    return $data;
}

/** A funnel with a bridge page: one image of its own, one it shares with the landing page. */
function bridgeDatabase(string $prefix): Connection
{
    $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true, 'vizyon_table_prefix' => $prefix]);
    $files = glob(dirname(__DIR__) . '/migrations/Version*.php'); sort($files);
    foreach ($files as $file) {
        if (basename($file) >= 'Version20270110090000.php') break;
        bridgeMigrate($connection, 'App\\Migrations\\' . basename($file, '.php'));
    }
    $insert = static function (string $table, array $row) use ($connection, $prefix): void {
        foreach ($connection->createSchemaManager()->listTableColumns($prefix . $table) as $column) {
            $name = $column->getName();
            if (!array_key_exists($name, $row) && $column->getNotnull() && $column->getDefault() === null && !$column->getAutoincrement()) $row[$name] = '';
        }
        $connection->insert($prefix . $table, $row);
    };
    $hooks = [['id' => 'aaaaaaa1', 'name' => 'Standard', 'bridge' => false], ['id' => 'bbbbbbb2', 'name' => 'Über die Brücke', 'temperature' => 'cold', 'bridge' => true]];
    $insert('cms_funnels', ['id' => 'f1', 'hooks' => json_encode($hooks, JSON_UNESCAPED_UNICODE)]);
    foreach (['own', 'shared'] as $media) {
        $insert('cms_media', ['id' => $media, 'status' => 'ready']);
        $insert('cms_funnel_media', ['funnel_id' => 'f1', 'media_id' => $media]);
    }
    $image = static fn (string $id): string => json_encode(['image' => ['mediaId' => $id]]);
    $insert('cms_funnel_pages', ['id' => 'p1', 'funnel_id' => 'f1', 'role' => 'optin', 'path' => '/a', 'field_values' => $image('shared')]);
    $insert('cms_funnel_pages', ['id' => 'p2', 'funnel_id' => 'f1', 'role' => 'bridge', 'path' => '/a-weiter', 'field_values' => $image('shared'),
        'variants' => json_encode(['bbbbbbb2' => ['image' => ['mediaId' => 'own']]])]);
    $insert('cms_funnel_days', ['funnelId' => 'f1', 'day' => '2027-01-01', 'hook' => 'bbbbbbb2', 'origin' => '', 'views' => 3, 'bridgeViews' => 5]);
    return $connection;
}

function bridgeState(Connection $connection, string $prefix): array
{
    return [
        'pages' => $connection->fetchFirstColumn("SELECT role FROM {$prefix}cms_funnel_pages"),
        'media' => $connection->fetchAllKeyValue("SELECT id, status FROM {$prefix}cms_media ORDER BY id"),
        'linked' => $connection->fetchFirstColumn("SELECT media_id FROM {$prefix}cms_funnel_media"),
        'hooks' => $connection->fetchOne("SELECT hooks FROM {$prefix}cms_funnels"),
        'day' => array_keys($connection->fetchAssociative("SELECT * FROM {$prefix}cms_funnel_days")),
        'views' => (int) $connection->fetchOne("SELECT views FROM {$prefix}cms_funnel_days"),
    ];
}

$class = 'App\\Migrations\\Version20270110090000';
foreach (['', 'site_'] as $prefix) {
    $connection = bridgeDatabase($prefix);
    $data = bridgeMigrate($connection, $class);
    $after = bridgeState($connection, $prefix);
    authCheck($after['pages'] === ['optin'], 'Bridge pages are removed.');
    authCheck($after['media'] === ['own' => 'deleting', 'shared' => 'ready'] && $after['linked'] === ['shared'], 'Only media of the bridge page are released: ' . json_encode($after));
    authCheck(!str_contains($after['hooks'], '"bridge"') && str_contains($after['hooks'], 'Über die Brücke') && str_contains($after['hooks'], 'cold'), 'The hooks keep everything else.');
    authCheck(!in_array('bridgeViews', $after['day'], true) && !in_array('bridgeClicks', $after['day'], true) && $after['views'] === 3, 'Only the bridge counters are dropped.');
    authCheck(bridgeMigrate($connection, $class) === 0, 'Repeating the migration changes nothing.');
    bridgeMigrate($connection, $class, 'down'); bridgeMigrate($connection, $class, 'down');
    authCheck((int) $connection->fetchOne("SELECT bridgeViews + bridgeClicks FROM {$prefix}cms_funnel_days") === 0, 'Rolling back restores empty columns.');
    // The data statements are repeatable one by one; SQLite rebuilds the counter table inside the transaction.
    for ($limit = 1; $limit <= $data; $limit++) {
        $interrupted = bridgeDatabase($prefix);
        bridgeMigrate($interrupted, $class, 'up', $limit); bridgeMigrate($interrupted, $class);
        $resumed = bridgeState($interrupted, $prefix); sort($resumed['day']); $expected = $after; sort($expected['day']);
        authCheck($resumed === $expected, "Resumes after $limit of $data statements: " . json_encode($resumed));
    }
}
echo "Funnel bridge removal migration: pages, media, hooks, counters, prefix, resume and rollback passed.\n";
