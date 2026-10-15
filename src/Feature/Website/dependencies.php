<?php

declare(strict_types=1);

use Vizyon\Feature\General\Service\GeneralService;
use Vizyon\Feature\Localization\Service\WebsiteRouterFactory;
use Vizyon\Feature\Website\Controller\WebsiteController;
use Vizyon\Feature\Website\Service\WebsiteService;
use Vizyon\Feature\Website\Service\WebsiteBlogRouter;
use Vizyon\Feature\Blog\Service\PublishedBlog;
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Shared\View\PhpRenderer;
use League\Container\Container;

return static function (Container $container): void {
    $container->addShared(WebsiteBlogRouter::class, fn () => new WebsiteBlogRouter($container->get(ContentCatalog::class),
        fn (string $key, string $locale, string $slug) => $container->get(PublishedBlog::class)->post($key, $locale, $slug)));
    $container->addShared('website.pages', function () use ($container): array {
        $file = $container->get('settings')['website_config'];
        return is_file($file) ? require $file : [];
    });
    $container->addShared(WebsiteService::class, function () use ($container): WebsiteService {
        $basePath = $container->get('settings')['base_path'];
        return new WebsiteService($container->get('website.pages'),
            fn (array $pages) => $container->get(WebsiteRouterFactory::class)->create($pages),
            fn () => $container->get(GeneralService::class)->get()->toArray($basePath), $basePath, $container->get('settings')['website_origin'],
            null, $container->get(WebsiteBlogRouter::class));
    });
    $container->addShared(WebsiteController::class, fn () => new WebsiteController($container->get(WebsiteService::class),
        $container->get(PhpRenderer::class), $container->get('settings'), $container->get(\Vizyon\Feature\Statistics\Service\TrackingTokens::class),
        fn (string $locale) => $container->get(ContentCatalog::class)->read()['general'] === [] ? ['elements' => [], 'media' => []]
            : $container->get(\Vizyon\Feature\General\Service\GeneralContentService::class)->publicValues($locale),
        fn (string $pageKey, string $locale) => $container->get(ContentCatalog::class)->read()['popups'] === [] ? null : [
            'endpoint' => $container->get('settings')['base_path'] . '/api/v1/popups?' . http_build_query(['pageKey' => $pageKey, 'locale' => $locale]),
            'basePath' => $container->get('settings')['base_path'],
            'assetsPath' => $container->get('settings')['base_path'] . $container->get('settings')['assets_path'],
        ]));
};
