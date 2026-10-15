<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use League\Container\Container;
use Vizyon\Feature\Content\Service\ContentCatalog;
use Vizyon\Feature\Blog\Service\PublishedBlog;
use Vizyon\Feature\General\Service\GeneralService;
use Vizyon\Feature\Localization\Service\WebsiteRouterFactory;
use Vizyon\Feature\Website\Service\WebsiteService;
use Vizyon\Feature\Website\Service\WebsiteBlogRouter;
use Website\Feature\Preview\Service\{ElementView, PreviewService};

return static function (Container $container): void {
    $container->addShared(ElementView::class);
    $container->addShared(PreviewService::class)->addArguments([
        EntityManagerInterface::class, ContentCatalog::class, ElementView::class, 'settings', PublishedBlog::class,
    ]);
    $container->extend(WebsiteService::class)->setConcrete(static function () use ($container): WebsiteService {
        $settings = $container->get('settings');
        return new WebsiteService($container->get('website.pages'),
            fn (array $pages) => $container->get(WebsiteRouterFactory::class)->create($pages),
            fn () => $container->get(GeneralService::class)->get()->toArray($settings['base_path']),
            $settings['base_path'], $settings['website_origin'],
            fn (string $key, string $locale, ?array $post = null) => $container->get(PreviewService::class)->page($key, $locale, $post),
            $container->get(WebsiteBlogRouter::class));
    });
};
