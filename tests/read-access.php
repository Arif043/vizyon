<?php

declare(strict_types=1);

use Doctrine\DBAL\Connections\PrimaryReadReplicaConnection;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\Tools\SchemaTool;
use Vizyon\Api\CmsReader;
use Vizyon\Api\PreviewReader;
use Vizyon\Core\ApplicationFactory;
use Vizyon\Feature\General\Model\WebsiteSettings;
use Vizyon\Feature\General\Model\PresentationSettings;
use Vizyon\Feature\Content\Model\PageDraft;
use Vizyon\Shared\Persistence\EntityManagerFactory;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';

$file = tempnam(sys_get_temp_dir(), 'vizyon-read-access-');
$url = 'sqlite:///' . $file;
$settings = ['database_url' => $url, 'database_read_url' => $url];
$seed = EntityManagerFactory::create($settings);
(new SchemaTool($seed))->createSchema($seed->getMetadataFactory()->getAllMetadata());
$record = new WebsiteSettings(); $record->title('CMS reader');
$record->setPresentation(PresentationSettings::fromInput(['language' => 'de-DE', 'languages' => ['de-DE'],
    'timezone' => 'Europe/Berlin', 'dateFormat' => 'iso', 'timeFormat' => '24h']));
$draft = new PageDraft('home', 'de-DE'); $draft->replace('Preview through CMS', []); $seed->persist($draft);
$seed->persist($record); $seed->flush(); $seed->close(); $seed->getConnection()->close();

try {
    $manager = EntityManagerFactory::create($settings); $connection = $manager->getConnection();
    authCheck($connection instanceof PrimaryReadReplicaConnection && !$connection->isConnected(), 'Connections must stay lazy.');
    authCheck($manager->find(WebsiteSettings::class, 1)->toArray()['defaultTitle'] === 'CMS reader', 'ORM reads must work.');
    authCheck(!$connection->isConnectedToPrimary() && (int) $connection->fetchOne('PRAGMA query_only') === 1, 'Reads must use a protected session.');
    try {
        // Deliberately misuse the read API: the database must reject the write.
        $connection->executeQuery("UPDATE cms_website_settings SET defaultTitle = 'Forbidden' WHERE id = 1");
        throw new RuntimeException('Read session accepted an UPDATE.');
    } catch (Exception $error) { authCheck(str_contains(strtolower($error->getMessage()), 'readonly'), 'Database must reject writes on read sessions.'); }
    $manager->wrapInTransaction(function () use ($manager, $connection): void {
        authCheck($connection->isConnectedToPrimary(), 'Transactions must use the writer, including their reads.');
        $record = $manager->find(WebsiteSettings::class, 1); $record->title('Updated');
    });
    $manager->clear();
    authCheck($manager->find(WebsiteSettings::class, 1)->toArray()['defaultTitle'] === 'Updated', 'Read-after-write must see committed values.');
    $connection->close(); $manager->clear();
    authCheck($manager->find(WebsiteSettings::class, 1)->toArray()['defaultTitle'] === 'Updated'
        && !$connection->isConnectedToPrimary(), 'Reconnect must start on the protected reader again.');
    $connection->close();
    putenv('DATABASE_WRITE_URL=' . $url); putenv('DATABASE_READ_URL=' . $url);
    $container = ApplicationFactory::container(dirname(__DIR__));
    $api = $container->get(CmsReader::class);
    authCheck($api->general()['defaultTitle'] === 'Updated', 'Website CMS contract must return plain settings.');
    authCheck($container->get(PreviewReader::class)->previewPage('home', 'de-DE')['title'] === 'Preview through CMS', 'Explicit draft previews must cross the CMS contract.');
    $cmsConnection = $container->get(\Doctrine\ORM\EntityManagerInterface::class)->getConnection();
    authCheck(!$cmsConnection->isConnectedToPrimary(), 'CMS facade must use the reader without write connections.');
    $cmsConnection->close();
    $readOnly = EntityManagerFactory::create([...$settings, 'database_url' => 'sqlite:////unavailable-vizyon/writer.sqlite']);
    authCheck($readOnly->find(WebsiteSettings::class, 1)->toArray()['defaultTitle'] === 'Updated', 'Reads must work without opening the writer.');
    $readOnly->getConnection()->close();
    $invalid = EntityManagerFactory::create([...$settings, 'database_read_url' => 'sqlite:////unavailable-vizyon/db.sqlite']);
    try { $invalid->find(WebsiteSettings::class, 1); throw new RuntimeException('Broken reader silently used writer.'); }
    catch (Exception) { /* Fail closed, never silently use the writer. */ }
    $starter = getenv('VIZYON_STARTER') ?: dirname(__DIR__, 2) . '/vizyon-starter';
    foreach (['bootstrap.php', 'config/website.php'] as $path) {
        authCheck(is_file($starter . '/' . $path), 'Starter checkout missing: clone Arif043/vizyon-starter next to the core or set VIZYON_STARTER.');
        authCheck(!preg_match('/Doctrine\\\\|EntityManager|PageDraft|PDO|PublishedBlog/', file_get_contents($starter . '/' . $path)), 'Website must depend only on CMS API contracts: ' . $path);
    }
    echo "CMS API boundary, read-only ORM sessions, rejected writes, transactions, reconnect and fail-closed routing passed.\n";
} finally {
    $seed->getConnection()->close();
    unlink($file);
}
