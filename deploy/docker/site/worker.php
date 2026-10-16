<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Core\ApplicationFactory;
use Vizyon\Shared\Persistence\{PrefixStore, TablePrefix};

require_once '/opt/vizyon/vendor/autoload.php';
// Do not provision schema or accounts: the first administrator completes setup in the browser.
fwrite(STDOUT, "Waiting for first registration before processing media.\n");
while (true) {
    $container = ApplicationFactory::container(__DIR__);
    $connection = $container->get(EntityManagerInterface::class)->getConnection();
    $prefix = new TablePrefix($container->get('settings')['table_prefix']);
    $state = (new PrefixStore(__DIR__ . '/var/database'))->read();
    $ready = ($state['state'] ?? null) === 'ready'
        && $connection->createSchemaManager()->tablesExist([$prefix->name('cms_media')]);
    $connection->close();
    if ($ready) break;
    sleep(2);
}
require '/opt/vizyon/bin/media-worker.php';
