<?php

declare(strict_types=1);

use Vizyon\Feature\General\Service\GeneralService;
use Vizyon\Feature\Localization\Service\WebsiteRouterFactory;
use Vizyon\Feature\Website\Controller\WebsiteController;
use Vizyon\Feature\Website\Service\WebsiteService;
use Vizyon\Shared\View\PhpRenderer;
use League\Container\Container;

return static function (Container $container): void {
    $container->addShared('website.pages', function () use ($container): array {
        $file = $container->get('settings')['website_config'];
        return is_file($file) ? require $file : [];
    });
    $container->addShared(WebsiteService::class, function () use ($container): WebsiteService {
        $basePath = $container->get('settings')['base_path'];
        return new WebsiteService($container->get('website.pages'),
            fn (array $pages) => $container->get(WebsiteRouterFactory::class)->create($pages),
            fn () => $container->get(GeneralService::class)->get()->toArray($basePath), $basePath, $container->get('settings')['website_origin']);
    });
    $container->addShared(WebsiteController::class)->addArguments([WebsiteService::class, PhpRenderer::class, 'settings']);
};
