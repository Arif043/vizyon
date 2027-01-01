<?php

declare(strict_types=1);

use Doctrine\DBAL\{Connection, DriverManager, Schema\Schema};
use Psr\Log\NullLogger;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';

/** Runs every migration before the pages and stores funnels in the former shape. */
function pagesDatabase(string $prefix): Connection
{
    $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true, 'vizyon_table_prefix' => $prefix]);
    $files = glob(dirname(__DIR__) . '/migrations/Version*.php'); sort($files);
    foreach ($files as $file) {
        if (basename($file) >= 'Version20270108090000.php') break;
        $class = 'App\\Migrations\\' . basename($file, '.php');
        $schemas = $connection->createSchemaManager();
        $current = $schemas->introspectSchema(); $next = clone $current;
        $migration = new $class($connection, new NullLogger()); $migration->up($next);
        foreach ($connection->getDatabasePlatform()->getAlterSchemaSQL($schemas->createComparator()->compareSchemas($current, $next)) as $sql) $connection->executeStatement($sql);
        foreach ($migration->getSql() as $query) $connection->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
    }
    $connection->executeStatement('PRAGMA foreign_keys = ON');
    pagesRows($connection, $prefix);
    return $connection;
}

function pagesRows(Connection $connection, string $prefix): void
{
    $hooks = [['id' => 'aaaaaaa1', 'name' => 'Standard', 'heading' => 'Alt', 'intro' => 'Kurz'], ['id' => 'bbbbbbb2', 'name' => 'Zwei', 'heading' => 'Anders', 'intro' => '', 'bridge' => 'post:1']];
    $sale = ['product' => 1, 'upsellProduct' => 2, 'downsellProduct' => 0, 'salesHeading' => 'Kauf', 'salesText' => 'Text', 'upsellHeading' => 'Mehr', 'upsellText' => 'Noch', 'thanksText' => 'Danke'];
    $rows = [
        'f1' => ['title' => 'Checkliste', 'pagePath' => '/checkliste', 'page' => ['enabled' => true, 'eyebrow' => 'Neu', 'contents' => ['A', 'B'], 'title' => 'SEO'], 'hooks' => $hooks],
        'f2' => ['title' => 'Checkliste', 'hooks' => []],
        'f3' => ['title' => 'Verkauf', 'sale' => $sale, 'hooks' => []],
    ];
    foreach ($rows as $id => $row) {
        $values = ['id' => $id, 'locale' => 'de-DE', 'requiresEmail' => 1, 'description' => '', 'pagePath' => '', ...$row];
        foreach (['page', 'hooks', 'sale', 'pages'] as $column) if (isset($values[$column])) $values[$column] = json_encode($values[$column]);
        foreach ($connection->createSchemaManager()->listTableColumns($prefix . 'cms_funnels') as $column) {
            if (!array_key_exists($column->getName(), $values) && $column->getNotnull() && $column->getDefault() === null) $values[$column->getName()] = '1';
        }
        $connection->insert($prefix . 'cms_funnels', $values);
    }
}

function pagesMigrate(Connection $connection, string $direction, int $limit = PHP_INT_MAX): int
{
    $migration = new App\Migrations\Version20270108090000($connection, new NullLogger());
    $migration->$direction(new Schema());
    $statements = $migration->getSql();
    foreach (array_slice($statements, 0, $limit) as $query) $connection->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
    return count($statements);
}

function pagesState(Connection $connection, string $prefix): array
{
    $funnels = $connection->fetchAllAssociative("SELECT * FROM {$prefix}cms_funnels ORDER BY id");
    $exists = $connection->createSchemaManager()->tablesExist([$prefix . 'cms_funnel_pages']);
    $pages = $exists ? $connection->fetchAllAssociative("SELECT * FROM {$prefix}cms_funnel_pages ORDER BY funnel_id, role") : [];
    return [$funnels, $pages];
}

foreach (['', 'web_'] as $prefix) {
    $connection = pagesDatabase($prefix);
    $steps = pagesMigrate($connection, 'up');
    $after = pagesState($connection, $prefix);
    [$funnels, $pages] = $after;
    $page = [];
    foreach ($pages as $row) $page["{$row['funnel_id']} {$row['role']}"] = $row + ['data' => json_decode($row['field_values'], true), 'deviations' => json_decode($row['variants'], true)];
    authCheck(array_keys($page) === ['f1 bridge', 'f1 optin', 'f1 thanks', 'f2 optin', 'f2 thanks', 'f3 sales', 'f3 thanks', 'f3 upsell'], 'Every funnel gets its pages: ' . implode(', ', array_keys($page)));
    authCheck($page['f1 optin']['path'] === '/checkliste' && $page['f1 optin']['seoTitle'] === 'SEO', 'The chosen address and its search texts stay.');
    authCheck($page['f1 optin']['data']['heading'] === 'Alt' && $page['f1 optin']['data']['contents'] === "A\nB" && $page['f1 optin']['deviations']['bbbbbbb2'] === ['heading' => 'Anders'], 'Texts become the page, other hooks deviations.');
    authCheck(count(array_unique(array_column($pages, 'path'))) === count($pages), 'Suggested addresses never collide.');
    authCheck($page['f3 sales']['data']['heading'] === 'Kauf' && $page['f3 upsell']['data']['text'] === 'Noch' && $page['f3 thanks']['data']['text'] === 'Danke', 'Sale texts move to their pages.');
    authCheck(!array_key_exists('pagePath', $funnels[0]) && !array_key_exists('page', $funnels[0]) && !str_contains($funnels[0]['hooks'], 'heading') && !str_contains($funnels[2]['sale'], 'salesText'), 'The former places are gone.');
    authCheck($connection->fetchAllAssociative('PRAGMA foreign_key_check') === [], 'Foreign keys stay intact.');
    authCheck(pagesMigrate($connection, 'up') === 0, 'Repeating the migration changes nothing.');

    pagesMigrate($connection, 'down');
    $restored = $connection->fetchAllAssociative("SELECT * FROM {$prefix}cms_funnels ORDER BY id");
    $hooks = json_decode($restored[0]['hooks'], true);
    authCheck($restored[0]['pagePath'] === '/checkliste' && $hooks[0]['heading'] === 'Alt' && $hooks[1]['heading'] === 'Anders', 'Rolling back restores addresses and hook texts.');
    authCheck(json_decode($restored[2]['sale'], true)['salesText'] === 'Text', 'Rolling back restores the sale texts.');
    authCheck(!$connection->createSchemaManager()->tablesExist([$prefix . 'cms_funnel_pages']), 'The pages table is gone.');

    for ($limit = 1; $limit < $steps; $limit++) {
        $interrupted = pagesDatabase($prefix);
        pagesMigrate($interrupted, 'up', $limit); pagesMigrate($interrupted, 'up');
        authCheck(pagesState($interrupted, $prefix) === $after, "Resumes after $limit of $steps statements.");
    }
}
echo "Funnel pages migration: pages, deviations, addresses, prefix, resume and rollback passed.\n";
