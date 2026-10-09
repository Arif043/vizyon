<?php

declare(strict_types=1);

use Vizyon\Feature\Localization\Service\{RoutingPublicationService, RoutingSnapshotStore};

require dirname(__DIR__, 3) . '/vendor/autoload.php';
$store = new RoutingSnapshotStore($argv[1]);
$pages = ['home' => ['path' => '/'], 'services' => ['paths' => ['de-DE' => '/leistungen', 'en-GB' => '/services']]];
$publisher = new RoutingPublicationService($store, fn () => $pages);
fwrite(STDOUT, "ready\n");
for ($attempt = 0; !is_file($argv[2]); $attempt++) {
    if ($attempt > 1000) throw new RuntimeException('Concurrent test did not start.');
    usleep(1000);
    clearstatcache(true, $argv[2]);
}
for ($index = 0; $index < 40; $index++) {
    $publisher->save(['language' => 'de-DE', 'languages' => $index % 2 ? ['de-DE'] : ['de-DE', 'en-GB']], static fn () => null);
    usleep(1000);
}
