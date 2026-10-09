<?php

declare(strict_types=1);

use Vizyon\Feature\Localization\Service\RoutingPublicationService;
use Vizyon\Feature\Localization\Service\RoutingSnapshotStore;
use Vizyon\Feature\Localization\Service\WebsiteRouterFactory;
use League\Container\Container;

return static function (Container $container): void {
    $container->addShared(RoutingSnapshotStore::class, fn () => new RoutingSnapshotStore($container->get('settings')['routing_directory']));
    $container->addShared(RoutingPublicationService::class, fn () => new RoutingPublicationService(
        $container->get(RoutingSnapshotStore::class), fn () => $container->get('website.pages')));
    $container->addShared(WebsiteRouterFactory::class)->addArgument(RoutingSnapshotStore::class);
};
