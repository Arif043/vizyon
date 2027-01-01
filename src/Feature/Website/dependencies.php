<?php

declare(strict_types=1);

use Vizyon\Api\CmsReader;
use Vizyon\Feature\Localization\Service\WebsiteRouterFactory;
use Vizyon\Feature\Website\Controller\WebsiteController;
use Vizyon\Feature\Website\Service\{WebsitePageView, WebsiteService};
use Vizyon\Feature\Website\Service\{WebsiteBlogRouter, WebsiteDownloadRouter};
use Vizyon\Feature\Download\Service\PublicDownloads;
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Shared\View\PhpRenderer;
use League\Container\Container;

return static function (Container $container): void {
    $container->addShared(WebsiteBlogRouter::class, fn () => new WebsiteBlogRouter($container->get(ContentCatalog::class),
        fn (string $key, string $locale, string $slug) => $container->get(CmsReader::class)->post($key, $locale, $slug)));
    $container->addShared(WebsiteDownloadRouter::class, fn () => new WebsiteDownloadRouter($container->get('download.pages'),
        fn (string $locale, string $path, string $hook) => $container->get(PublicDownloads::class)->page($locale, $path, $hook),
        fn (string $locale) => $container->get(PublicDownloads::class)->pages($locale)));
    $container->addShared('website.pages', function () use ($container): array {
        $file = $container->get('settings')['website_config'];
        return is_file($file) ? require $file : [];
    });
    $container->addShared(WebsiteService::class, function () use ($container): WebsiteService {
        $basePath = $container->get('settings')['base_path'];
        return new WebsiteService($container->get('website.pages'),
            fn (array $pages) => $container->get(WebsiteRouterFactory::class)->create($pages),
            fn () => $container->get(CmsReader::class)->general(), $basePath, $container->get('settings')['website_origin'],
            fn (string $key, string $locale) => $container->get(CmsReader::class)->page($key, $locale) ?? [], $container->get(WebsiteBlogRouter::class),
            fn (string $key, string $locale) => $container->get(CmsReader::class)->posts($key, $locale), $container->get(WebsiteDownloadRouter::class),
            fn (string $key, string $locale, string $hook) => $container->get(\Vizyon\Feature\Funnel\Service\FunnelPages::class)->onPage($key, $locale, $hook));
    });
    $container->addShared(\Vizyon\Feature\Website\Service\SitemapService::class, fn () => new \Vizyon\Feature\Website\Service\SitemapService(
        $container->get(WebsiteService::class), fn () => $container->get(CmsReader::class)->general(),
        fn (string $key, string $locale) => $container->get(CmsReader::class)->page($key, $locale),
        fn (string $key, string $locale, int $offset) => $container->get(CmsReader::class)->posts($key, $locale, $offset, 50),
        $container->get('settings')['website_origin'], $container->get('settings')['base_path']));
    $container->addShared(\Vizyon\Feature\Website\Controller\SitemapController::class)->addArgument(\Vizyon\Feature\Website\Service\SitemapService::class);
    $container->addShared(WebsitePageView::class, fn () => new WebsitePageView($container->get(WebsiteService::class),
        $container->get(PhpRenderer::class), $container->get('settings'), $container->get(\Vizyon\Feature\Statistics\Service\TrackingTokens::class),
        fn (string $locale) => $container->get(CmsReader::class)->generalContent($locale),
        fn (string $pageKey, string $locale) => $container->get(ContentCatalog::class)->read()['popups'] === [] ? null : [
            'endpoint' => $container->get('settings')['base_path'] . '/api/v1/popups?' . http_build_query(['pageKey' => $pageKey, 'locale' => $locale]),
            'basePath' => $container->get('settings')['base_path'],
            'assetsPath' => $container->get('settings')['base_path'] . $container->get('settings')['assets_path'],
        ]));
    $container->addShared(WebsiteController::class, fn () => new WebsiteController($container->get(WebsiteService::class),
        $container->get(WebsitePageView::class), $container->get('settings')));
};
