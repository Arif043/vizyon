<?php

declare(strict_types=1);

use Doctrine\DBAL\{DriverManager, Schema\Schema};
use Psr\Log\NullLogger;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';

/** Only the first page, the application and the bridge page keep their deviations; others are removed, also with a prefix. */
foreach (['', 'site_'] as $prefix) {
    $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true, 'vizyon_table_prefix' => $prefix]);
    $run = static function (string $direction = 'up') use ($connection): void {
        $migration = new App\Migrations\Version20270109090000($connection, new NullLogger());
        $migration->$direction(new Schema());
        foreach ($migration->getSql() as $query) $connection->executeStatement($query->getStatement());
    };
    $run(); // Without the table there is nothing to do.
    $connection->executeStatement("CREATE TABLE {$prefix}cms_funnel_pages (role VARCHAR(12), variants CLOB)");
    $kept = ['optin', 'sales', 'apply', 'bridge'];
    foreach ([...$kept, 'thanks', 'upsell', 'downsell'] as $role) $connection->insert("{$prefix}cms_funnel_pages", ['role' => $role, 'variants' => '{"a":{}}']);
    $run(); $run(); $run('down');
    $left = $connection->fetchFirstColumn("SELECT role FROM {$prefix}cms_funnel_pages WHERE variants IS NOT NULL");
    sort($left); sort($kept);
    authCheck($left === $kept, 'Only pages with variants keep them: ' . json_encode($left));
}
echo "Funnel variant migration: removal, repetition, down and prefix passed.\n";
