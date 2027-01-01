<?php

declare(strict_types=1);

use App\Migrations\Version20270102090000;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Psr\Log\NullLogger;

/** The migration to reusable e-mails: series and drafts keep their texts as e-mails, resumably and reversibly. */
require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';

$connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
$connection->executeStatement('CREATE TABLE cms_download_offers (id VARCHAR(32) PRIMARY KEY, title VARCHAR(120), series CLOB)');
$connection->executeStatement('CREATE TABLE cms_funnels (offerId VARCHAR(32) PRIMARY KEY, loose CLOB)');
$connection->executeStatement('CREATE TABLE cms_download_funnel_days (id INTEGER PRIMARY KEY)');
$series = ['enabled' => true, 'stopOnBooking' => false, 'mails' => [['day' => 0, 'subject' => 'Eins {title}', 'body' => 'Hallo.'], ['day' => 3, 'subject' => 'Zwei', 'body' => 'Weiter.']]];
$loose = ['mails' => [['day' => 5, 'subject' => '', 'body' => 'Halb fertig.'], ['day' => 0, 'subject' => '', 'body' => '']], 'goal' => true, 'goalTitle' => 'Termin'];
$connection->insert('cms_download_offers', ['id' => 'a', 'title' => 'Checkliste', 'series' => json_encode($series)]);
$connection->insert('cms_funnels', ['offerId' => 'a', 'loose' => json_encode($loose)]);

$migrate = static function (string $method) use ($connection): void {
    $current = $connection->createSchemaManager()->introspectSchema(); $target = clone $current;
    $migration = new Version20270102090000($connection, new NullLogger());
    if ($method === 'down') $migration->preDown($current);
    $migration->$method($target);
    $comparator = $connection->createSchemaManager()->createComparator();
    foreach ($connection->getDatabasePlatform()->getAlterSchemaSQL($comparator->compareSchemas($current, $target)) as $sql) $connection->executeStatement($sql);
    if ($method === 'up') $migration->postUp($target);
};
$read = static fn (string $table, string $column): array => json_decode((string) $connection->fetchOne("SELECT {$column} FROM {$table}"), true);
$emails = static fn (): array => array_column($connection->fetchAllAssociative('SELECT * FROM cms_emails'), null, 'id');

$migrate('up');
$moved = $read('cms_download_offers', 'series'); $stored = $emails();
authCheck(count($stored) === 3 && $moved['enabled'] && $moved['stopOnBooking'] === false && array_column($moved['mails'], 'day') === [0, 3], 'Series keeps its settings and days.');
authCheck(array_map(static fn (array $mail) => [$stored[$mail['email']]['subject'], $stored[$mail['email']]['body']], $moved['mails']) === [['Eins {title}', 'Hallo.'], ['Zwei', 'Weiter.']], 'The series refers to e-mails with the former texts.');
authCheck($stored[$moved['mails'][0]['email']]['name'] === 'Checkliste: Eins {title}', 'E-mails are named after their funnel.');
$drafts = $read('cms_funnels', 'loose');
authCheck(count($drafts['mails']) === 1 && $drafts['mails'][0]['day'] === 5 && $stored[$drafts['mails'][0]['email']]['body'] === 'Halb fertig.' && $drafts['goalTitle'] === 'Termin', 'Drafts move too, empty ones vanish.');
$migrate('up');
authCheck(count($emails()) === 3 && $read('cms_download_offers', 'series') === $moved, 'Repeating the migration changes nothing.');
$migrate('down');
authCheck($read('cms_download_offers', 'series') === $series && !$connection->createSchemaManager()->tablesExist(['cms_emails']), 'Rolling back restores the texts.');
echo "E-mail migration: series and drafts become e-mails, resumably and reversibly.\n";
