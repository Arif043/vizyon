<?php

declare(strict_types=1);

use Vizyon\Core\ApplicationFactory;
use Vizyon\Feature\General\Model\{PresentationSettings, WebsiteSettings};
use Vizyon\Feature\Localization\Service\RoutingSnapshotStore;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;

require dirname(__DIR__) . '/vendor/autoload.php';
require __DIR__ . '/Feature/Auth/helpers.php';
$directory = sys_get_temp_dir() . '/vizyon-routing-cli-' . bin2hex(random_bytes(8));
mkdir($directory, 0700);
$directory = realpath($directory);
mkdir($directory . '/config', 0700);
file_put_contents($directory . '/config/website.php', "<?php return ['home' => ['path' => '/', 'template' => 'website/home']];");
$databaseUrl = 'sqlite:///' . $directory . '/database.sqlite';
putenv('DATABASE_WRITE_URL=' . $databaseUrl);
$container = ApplicationFactory::container($directory);
$manager = $container->get(EntityManagerInterface::class);
(new SchemaTool($manager))->createSchema($manager->getMetadataFactory()->getAllMetadata());
$settings = new WebsiteSettings();
$settings->title('Database-only content');
$settings->setPresentation(PresentationSettings::fromInput(['language' => 'en-GB', 'languages' => ['de-DE', 'en-GB'],
    'timezone' => 'Europe/Berlin', 'dateFormat' => 'iso', 'timeFormat' => '24h']));
$manager->persist($settings);
$manager->flush();
try {
    $pipes = [];
    $process = proc_open([PHP_BINARY, dirname(__DIR__) . '/bin/vizyon', 'routing:publish'],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $directory, [...getenv(), 'DATABASE_WRITE_URL' => $databaseUrl]);
    authCheck(is_resource($process), 'Could not start routing publication CLI.');
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    authCheck(proc_close($process) === 0 && $errors === '', 'CLI must publish from an independently configured website project.');
    authCheck(str_contains($output, 'var/website/routing.json'), 'CLI must report its project-local output path.');
    $store = new RoutingSnapshotStore($directory . '/var/website');
    $snapshot = $store->read();
    authCheck($snapshot->routing['defaultLocale'] === 'en-GB' && $snapshot->router()->url('home') === '/en/', 'CLI must read actual persisted routing preferences through Doctrine.');
    authCheck(!str_contains(file_get_contents($store->file()), 'Database-only content'), 'CLI must not export website contents.');
} finally {
    $manager->getConnection()->close();
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) {
        if ($file->isDir() && !$file->isLink()) rmdir($file->getPathname());
        else unlink($file->getPathname());
    }
    rmdir($directory);
}
echo "Routing publication CLI, independent website configuration and database/content separation passed.\n";
