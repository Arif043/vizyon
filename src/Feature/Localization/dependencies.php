<?php

declare(strict_types=1);

use Vizyon\Feature\General\Service\GeneralService;
use Vizyon\Feature\Localization\Service\WebsiteRouterFactory;
use League\Container\Container;

return static function (Container $container): void {
    $container->addShared(WebsiteRouterFactory::class)->addArgument(GeneralService::class);
};
