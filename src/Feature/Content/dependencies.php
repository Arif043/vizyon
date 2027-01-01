<?php

declare(strict_types=1);

use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Content\Controller\ContentController;
use Vizyon\Feature\Content\Service\{ContentCatalog, ContentImport, ContentPrune, ContentService, SectionService, SectionMedia, MediaRules};
use Vizyon\Feature\Media\Service\{MediaService, MediaStorage, MediaCleanup, VideoOptimizer};
use Vizyon\Feature\General\Service\GeneralService;
use Vizyon\Shared\Http\JsonResponder;
use Doctrine\ORM\EntityManagerInterface;
use League\Container\Container;

return static function (Container $container): void {
    $container->addShared(\Vizyon\Feature\Content\Service\CmsReadService::class, fn () => new \Vizyon\Feature\Content\Service\CmsReadService(
        fn () => $container->get(EntityManagerInterface::class), $container->get(ContentCatalog::class), fn () => $container->get(GeneralService::class),
        fn () => $container->get(\Vizyon\Feature\General\Service\GeneralContentService::class), fn () => $container->get(\Vizyon\Feature\Blog\Service\PublishedBlog::class),
        $container->get('settings')['base_path']));
    $container->addShared(\Vizyon\Api\CmsReader::class, fn () => $container->get(\Vizyon\Feature\Content\Service\CmsReadService::class));
    $container->addShared(\Vizyon\Api\PreviewReader::class, fn () => $container->get(\Vizyon\Feature\Content\Service\CmsReadService::class));
    $container->addShared(ContentCatalog::class, fn () => new ContentCatalog($container->get('settings')['content_config']));
    $container->addShared(ContentService::class, fn () => new ContentService($container->get(ContentCatalog::class), $container->get(EntityManagerInterface::class),
        $container->get(GeneralService::class), fn (string $locale): array => $container->get(\Vizyon\Feature\Funnel\Service\FunnelPages::class)->usage($locale)));
    $container->addShared(ContentPrune::class)->addArguments([EntityManagerInterface::class, ContentCatalog::class]);
    $container->addShared(MediaRules::class, fn () => new MediaRules($container->get(MediaStorage::class), $container->get('settings')['ffprobe_binary']));
    $container->addShared(SectionMedia::class)->addArguments([MediaService::class, VideoOptimizer::class, MediaStorage::class, MediaRules::class]);
    $container->addShared(SectionService::class)->addArguments([EntityManagerInterface::class, ContentService::class, ContentCatalog::class, SectionMedia::class, MediaCleanup::class]);
    $container->addShared(ContentImport::class)->addArguments([EntityManagerInterface::class, ContentService::class, SectionService::class]);
    $container->addShared(\Vizyon\Feature\Content\Service\PagePublication::class)->addArguments([EntityManagerInterface::class, ContentService::class, ContentCatalog::class, SectionMedia::class, MediaCleanup::class]);
    $container->addShared(ContentController::class)->addArguments([AuthService::class, ContentService::class, JsonResponder::class, SectionService::class, \Vizyon\Feature\Content\Service\PagePublication::class]);
};
