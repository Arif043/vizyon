<?php

declare(strict_types=1);

use Vizyon\Api\{CmsReader, PreviewReader};
use Vizyon\Feature\Auth\Service\{AuthService, RequestIdentity, SessionStore};
use Vizyon\Feature\Blog\Service\BlogService;
use Vizyon\Feature\Content\Service\{ContentCatalog, ContentService};
use Vizyon\Feature\General\Service\GeneralContentService;
use Vizyon\Feature\Popup\Service\CampaignService;
use Vizyon\Feature\Preview\Controller\PreviewController;
use Vizyon\Feature\Preview\Service\{GeneralPreview, PageState, PagePreview, PopupPreview, PostPreview, PreviewService, PreviewStore};
use Vizyon\Feature\Visual\Service\VisualPage;
use Vizyon\Feature\Website\Service\{WebsitePageView, WebsiteService};
use Vizyon\Shared\Http\JsonResponder;
use Vizyon\Shared\View\PhpRenderer;
use League\Container\Container;
use Psr\Http\Message\ResponseFactoryInterface;

return static function (Container $container): void {
    $container->addShared(PageState::class, fn () => new PageState($container->get(CmsReader::class), $container->get(PreviewReader::class)));
    $container->addShared(PreviewStore::class)->addArgument(SessionStore::class);
    $container->addShared(PreviewService::class, function () use ($container): PreviewService {
        $website = $container->get(WebsiteService::class);
        $page = new PagePreview($container->get(ContentService::class), $container->get(ContentCatalog::class),
            $container->get(PageState::class), $container->get('settings')['base_path']);
        return new PreviewService(['page' => $page, 'section' => $page, 'post' => new PostPreview($container->get(BlogService::class)),
            'popup' => new PopupPreview($container->get(CampaignService::class), $website),
            'general' => new GeneralPreview($container->get(GeneralContentService::class), $website)],
            $container->get(PreviewStore::class), $website);
    });
    $container->addShared(PreviewController::class, fn () => new PreviewController($container->get(AuthService::class),
        $container->get(RequestIdentity::class), $container->get(PreviewService::class), $container->get(WebsitePageView::class),
        $container->get(PhpRenderer::class), $container->get(ResponseFactoryInterface::class), $container->get(JsonResponder::class),
        $container->get('settings')['base_path'], $container->get(VisualPage::class)));
};
