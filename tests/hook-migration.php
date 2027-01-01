<?php

declare(strict_types=1);

use App\Migrations\{Version20261211090000, Version20261212090000, Version20261213090000, Version20261214090000, Version20261215090000, Version20261217090000,
    Version20261228090000, Version20261230090000, Version20261231100000, Version20261231110000, Version20261231120000, Version20270101090000, Version20270101100000};
use Doctrine\DBAL\{Connection, DriverManager, Schema\Schema};
use Psr\Log\NullLogger;

/** The move from split-test variants to hooks on a real database with data of the old version. */
require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';

$connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
$old = new Schema();
foreach ([Version20261211090000::class, Version20261212090000::class, Version20261213090000::class, Version20261214090000::class, Version20261215090000::class, Version20261217090000::class,
    Version20261228090000::class, Version20261230090000::class, Version20261231100000::class, Version20261231110000::class, Version20261231120000::class] as $class) {
    (new $class($connection, new NullLogger()))->up($old);
}
foreach ($old->toSql($connection->getDatabasePlatform()) as $sql) $connection->executeStatement($sql);

/** Inserts a row, filling every other required column. */
$insert = static function (string $table, array $values) use ($connection): void {
    foreach ($connection->createSchemaManager()->listTableColumns($table) as $column) {
        $name = $column->getName();
        if (array_key_exists($name, $values) || $column->getAutoincrement() || !$column->getNotnull() || $column->getDefault() !== null) continue;
        $values[$name] = str_contains($column->getType()::class, 'Date') ? '2026-12-01 00:00:00' : (str_contains($column->getType()::class, 'String') || str_contains($column->getType()::class, 'Text') ? 'x' : 1);
    }
    $connection->insert($table, $values);
};
$page = static fn (array $more) => json_encode(['enabled' => true, 'path' => '/c', 'heading' => 'Frage', 'intro' => 'Text', ...$more]);
$insert('cms_download_offers', ['id' => 'tested', 'page' => $page(['headingB' => 'Andere Frage', 'introB' => '', 'testSince' => '2026-12-01']), 'storageName' => 'a']);
$insert('cms_download_offers', ['id' => 'plain', 'page' => null, 'storageName' => 'b']);
$day = static fn (string $offer, string $variant, int $views, int $requests) => $insert('cms_download_funnel_days',
    ['offerId' => $offer, 'day' => '2026-12-02', 'variant' => $variant, 'origin' => '', 'views' => $views, 'requests' => $requests]);
$day('tested', '', 10, 1); $day('tested', 'a', 5, 2); $day('tested', 'b', 7, 3); $day('plain', '', 4, 0); $day('plain', 'b', 1, 1); $day('gone', 'a', 2, 0); $day('gone', 'b', 3, 0);
foreach (['a@x.de' => 'a', 'b@x.de' => 'b', 'c@x.de' => ''] as $email => $variant) $insert('cms_download_leads', ['offer_id' => 'tested', 'email' => $email, 'variant' => $variant, 'tokenHash' => $email, 'requestId' => null]);

$run = static function (Connection $connection, $migration, string $direction = 'up'): void {
    $manager = $connection->createSchemaManager(); $before = $manager->introspectSchema(); $after = clone $before;
    if ($direction === 'down') $migration->preDown($before);
    $migration->$direction($after);
    foreach ($connection->getDatabasePlatform()->getAlterSchemaSQL($manager->createComparator()->compareSchemas($before, $after)) as $sql) $connection->executeStatement($sql);
    if ($direction === 'up') $migration->postUp($after);
};
$first = new Version20270101090000($connection, new NullLogger());
$run($connection, $first);
$offers = $connection->fetchAllAssociativeIndexed('SELECT id, hooks, hookRandom, page FROM cms_download_offers');
[$standard, $variant] = json_decode($offers['tested']['hooks'], true);
$plain = json_decode($offers['plain']['hooks'], true);
authCheck($standard['name'] === 'Standard' && $standard['heading'] === 'Frage' && $standard['intro'] === 'Text' && $variant['name'] === 'Variante B' && $variant['heading'] === 'Andere Frage' && (int) $offers['tested']['hookRandom'] === 1, 'Variant B becomes the hook "Variante B" and stays distributed.');
authCheck(count($plain) === 1 && (int) $offers['plain']['hookRandom'] === 0 && !str_contains($offers['tested']['page'], 'headingB') && !str_contains($offers['tested']['page'], 'testSince'), 'Without variant B there is one hook; the old page keys are gone.');
$run($connection, $first); // A second run changes nothing.
$run($connection, new Version20270101100000($connection, new NullLogger()));
$rows = [];
foreach ($connection->fetchAllAssociative('SELECT * FROM cms_download_funnel_days') as $row) $rows[$row['offerId']][$row['hook']] = [(int) $row['views'], (int) $row['requests']];
authCheck($rows['tested'] === [$standard['id'] => [15, 3], $variant['id'] => [7, 3]], 'Variant A and untested views count for the standard hook, B for its own: ' . json_encode($rows));
authCheck($rows['plain'] === [$plain[0]['id'] => [5, 1]] && $rows['gone'] === ['-' => [5, 0]], 'Leftover B numbers and numbers of deleted offers are added up: ' . json_encode($rows));
$leads = $connection->fetchAllKeyValue('SELECT email, hook FROM cms_download_leads ORDER BY email');
authCheck($leads === ['a@x.de' => $standard['id'], 'b@x.de' => $variant['id'], 'c@x.de' => $standard['id']], 'Contacts keep their variant as hook.');
authCheck(!$connection->createSchemaManager()->introspectSchema()->getTable('cms_download_funnel_days')->hasColumn('variant'), 'The variant is gone.');

$run($connection, new Version20270101100000($connection, new NullLogger()), 'down');
authCheck((int) $connection->fetchOne("SELECT SUM(views) FROM cms_download_funnel_days WHERE offerId = 'tested'") === 22
    && (int) $connection->fetchOne('SELECT COUNT(*) FROM cms_download_funnel_days') === 3, 'Rollback keeps the sums.');
echo "Hook migration: variant B to hook, distribution, counters and contacts, restart safety and rollback passed.\n";
