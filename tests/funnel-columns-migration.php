<?php

declare(strict_types=1);

use Doctrine\DBAL\{Connection, DriverManager, Schema\Schema};
use Doctrine\ORM\Tools\SchemaTool;
use Psr\Log\NullLogger;
use Vizyon\Feature\Funnel\Model\{Contact, Funnel, FunnelDay, FunnelLinkDay, FunnelSetup};
use Vizyon\Shared\Persistence\EntityManagerFactory;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';

const TABLES = ['cms_funnels', 'cms_funnel_setups', 'cms_funnel_contacts', 'cms_funnel_days', 'cms_funnel_link_days', 'cms_funnel_media',
    'cms_applications', 'cms_orders', 'cms_products', 'cms_mail_outbox', 'cms_website_settings'];

/** Runs every migration before the new one and adds one row to each affected table. */
function columnsDatabase(string $prefix): Connection
{
    $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true, 'vizyon_table_prefix' => $prefix]);
    $files = glob(dirname(__DIR__) . '/migrations/Version*.php'); sort($files);
    foreach ($files as $file) {
        if (basename($file) >= 'Version20270107090000.php') break;
        $class = 'App\\Migrations\\' . basename($file, '.php');
        $schemas = $connection->createSchemaManager();
        $current = $schemas->introspectSchema(); $next = clone $current;
        $migration = new $class($connection, new NullLogger()); $migration->up($next);
        foreach ($connection->getDatabasePlatform()->getAlterSchemaSQL($schemas->createComparator()->compareSchemas($current, $next)) as $sql) $connection->executeStatement($sql);
        foreach ($migration->getSql() as $query) $connection->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
    }
    $connection->executeStatement('PRAGMA foreign_keys = ON');
    columnsRows($connection, $prefix);
    return $connection;
}

function columnsRows(Connection $connection, string $prefix): void
{
    $texts = json_encode(['de' => ['download.confirm' => ['subject' => 'Hallo'], 'download.followup' => ['footer' => 'Fuss']]]);
    $rows = ['cms_media' => ['id' => 'm'], 'cms_funnels' => ['id' => 'f', 'preview_id' => 'm'], 'cms_funnel_setups' => ['offerId' => 'f'],
        'cms_funnel_contacts' => ['id' => 7, 'offer_id' => 'f', 'offerTitle' => 'Checkliste'], 'cms_funnel_days' => ['id' => 3, 'offerId' => 'f'],
        'cms_funnel_link_days' => ['id' => 4, 'offerId' => 'f'], 'cms_funnel_media' => ['offer_id' => 'f', 'media_id' => 'm'],
        'cms_applications' => ['id' => 5, 'offerId' => 'f'], 'cms_orders' => ['id' => 6, 'offerId' => 'f'], 'cms_products' => ['id' => 8, 'fileOffer' => 'f'],
        'cms_mail_outbox' => ['id' => 'o', 'purpose' => 'download.followup'], 'cms_website_settings' => ['mail_texts' => $texts]];
    foreach ($rows as $table => $values) {
        foreach ($connection->createSchemaManager()->listTableColumns($prefix . $table) as $column) {
            $name = $column->getName();
            if (array_key_exists($name, $values) || !$column->getNotnull() || $column->getDefault() !== null) continue;
            $values[$name] = '1';
        }
        if ($table === 'cms_website_settings' && $connection->fetchOne("SELECT COUNT(*) FROM {$prefix}{$table}") > 0) $connection->update($prefix . $table, ['mail_texts' => $texts], [1 => 1]);
        else $connection->insert($prefix . $table, $values);
    }
}

function columnsMigrate(Connection $connection, string $direction, int $limit = PHP_INT_MAX): int
{
    $migration = new App\Migrations\Version20270107090000($connection, new NullLogger());
    $migration->$direction(new Schema());
    $statements = $migration->getSql();
    foreach (array_slice($statements, 0, $limit) as $query) $connection->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
    return count($statements);
}

/** Columns, rows, index names and foreign key names of every affected table. */
function columnsState(Connection $connection, string $prefix): array
{
    $schemas = $connection->createSchemaManager(); $state = [];
    foreach (TABLES as $table) {
        $indexes = array_map(static fn ($index) => $index->getName(), array_values($schemas->listTableIndexes($prefix . $table)));
        $keys = array_map(static fn ($key) => $key->getName(), array_values($schemas->listTableForeignKeys($prefix . $table)));
        sort($indexes); sort($keys);
        $state[$table] = [$connection->fetchAllAssociative("SELECT * FROM {$prefix}{$table}"), $indexes, $keys];
    }
    return $state;
}

function columnsValues(array $state): array
{
    return array_map(static fn (array $table): array => array_map(array_values(...), $table[0]), array_diff_key($state, ['cms_mail_outbox' => 1, 'cms_website_settings' => 1]));
}

foreach (['', 'web_'] as $prefix) {
    $connection = columnsDatabase($prefix);
    $before = columnsState($connection, $prefix);
    $steps = columnsMigrate($connection, 'up');
    $after = columnsState($connection, $prefix);
    authCheck(columnsValues($after) === columnsValues($before), 'Every row stays with its values.');
    authCheck(!preg_match('/offer|lead|download\./i', json_encode(array_map(static fn (array $t) => [array_keys($t[0][0] ?? []), $t[1], $t[2]], $after))) , 'No former column, index or key name is left: ' . json_encode($after));
    authCheck($after['cms_mail_outbox'][0][0]['purpose'] === 'funnel.followup', 'Queued mails keep their kind under the new name.');
    authCheck(array_keys(json_decode($after['cms_website_settings'][0][0]['mail_texts'], true)['de']) === ['funnel.confirm', 'funnel.followup'], 'Edited mail texts move along.');
    authCheck($connection->fetchAllAssociative('PRAGMA foreign_key_check') === [], 'Foreign keys stay intact.');
    authCheck(columnsMigrate($connection, 'up') === 0, 'Repeating the migration changes nothing.');

    $manager = EntityManagerFactory::create(['database_url' => 'sqlite:///:memory:', 'table_prefix' => $prefix]);
    $classes = [Funnel::class, Contact::class, FunnelDay::class, FunnelLinkDay::class, FunnelSetup::class, \Vizyon\Feature\Application\Model\Application::class,
        \Vizyon\Feature\Sale\Model\Product::class, \Vizyon\Feature\Sale\Model\Order::class];
    $mapped = (new SchemaTool($manager))->getSchemaFromMetadata(array_map($manager->getClassMetadata(...), [...$classes, \Vizyon\Feature\Funnel\Model\FunnelPage::class]));
    $later = columnsDatabase($prefix); columnsMigrate($later, 'up');
    $pages = new App\Migrations\Version20270108090000($later, new NullLogger()); $pages->up(new Schema());
    foreach ($pages->getSql() as $query) $later->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
    $schemas = $later->createSchemaManager();
    $current = $schemas->introspectSchema(); $next = clone $current;
    (new App\Migrations\Version20270110090000($later, new NullLogger()))->up($next);
    foreach ($later->getDatabasePlatform()->getAlterSchemaSQL($schemas->createComparator()->compareSchemas($current, $next)) as $sql) $later->executeStatement($sql);
    $diff = $schemas->createComparator()->compareSchemas($schemas->introspectSchema(), $mapped);
    authCheck($diff->getAlteredTables() === [] && $diff->getCreatedTables() === [], 'The renamed tables match the mapping.');

    columnsMigrate($connection, 'down');
    $restored = columnsState($connection, $prefix);
    authCheck(columnsValues($restored) === columnsValues($before) && array_column($restored, 1) === array_column($before, 1) && array_column($restored, 2) === array_column($before, 2), 'Rolling back restores names, keys and rows.');
    authCheck(columnsMigrate($connection, 'down') === 0, 'Repeating the rollback changes nothing.');

    for ($limit = 1; $limit < $steps; $limit++) {
        foreach (['up' => $after, 'down' => $restored] as $direction => $expected) {
            columnsMigrate($connection, $direction, $limit); columnsMigrate($connection, $direction);
            authCheck(columnsState($connection, $prefix) === $expected, "Resumes $direction after $limit statements.");
        }
    }
}
echo "Funnel column migration: rows, names, keys, mail identifiers, mapping, prefix, resume and rollback passed.\n";
