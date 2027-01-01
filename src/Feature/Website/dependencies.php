<?php

declare(strict_types=1);

use Vizyon\Api\CmsReader;
use Vizyon\Feature\Localization\Service\WebsiteRouterFactory;
use Vizyon\Feature\Website\Controller\WebsiteController;
use Vizyon\Feature\Website\Service\{WebsitePageView, WebsiteService};
use Vizyon\Feature\Website\Service\{FunnelTemplateData, WebsiteBlogRouter, WebsiteFunnelRouter};
use Vizyon\Feature\Funnel\Service\PublicPages;
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Shared\View\PhpRenderer;
use League\Container\Container;

return static function (Container $container): void {
    $container->addShared(WebsiteBlogRouter::class, fn () => new WebsiteBlogRouter($container->get(ContentCatalog::class),
        fn (string $key, string $locale, string $slug) => $container->get(CmsReader::class)->post($key, $locale, $slug)));
    $container->addShared(WebsiteFunnelRouter::class, fn () => new WebsiteFunnelRouter(
        // Without a database an unknown path stays a 404 instead of failing.
        function (string $locale, string $path, string $hook) use ($container): ?array {
            try { return $container->get(PublicPages::class)->page($locale, $path, $hook); }
            catch (\Throwable $error) { error_log('Funnel pages unavailable: ' . $error->getMessage()); return null; }
        },
        fn (string $locale) => $container->get(PublicPages::class)->pages($locale)));
    // Sales stations need the order form and the order; the sale feature supplies them.
    $container->addShared(FunnelTemplateData::class, fn () => new FunnelTemplateData(
        [$container->get('settings')['website_templates'], dirname(__DIR__, 3) . '/templates'],
        $container->get('settings')['assets_path'],
        fn (array $page, array $query) => in_array($page['role'], ['sales', 'thanks', 'upsell', 'downsell'], true) && $page['funnel']['sale']
            ? $container->get(\Vizyon\Feature\Sale\Service\SaleStations::class)->data($page['funnelId'], $page['role'], $query) : []));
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
            fn (string $key, string $locale) => $container->get(CmsReader::class)->posts($key, $locale), $container->get(WebsiteFunnelRouter::class),
            $container->get(FunnelTemplateData::class));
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
