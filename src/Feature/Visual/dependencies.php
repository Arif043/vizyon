<?php

declare(strict_types=1);

use Vizyon\Feature\Auth\Service\{AuthService, RequestIdentity};
use Vizyon\Feature\Content\Service\ContentService;
use Vizyon\Feature\Preview\Service\PageState;
use Vizyon\Feature\Visual\Controller\VisualController;
use Vizyon\Feature\Visual\Service\{FieldProbe, VisualAnnotator, VisualPage};
use Vizyon\Feature\Website\Service\{WebsitePageView, WebsiteService};
use Vizyon\Shared\View\PhpRenderer;
use League\Container\Container;
use Psr\Http\Message\ResponseFactoryInterface;

return static function (Container $container): void {
    $container->addShared(VisualPage::class, fn () => new VisualPage($container->get(WebsitePageView::class), new VisualAnnotator(), new FieldProbe(),
        $container->get(ResponseFactoryInterface::class)));
    $container->addShared(VisualController::class, fn () => new VisualController($container->get(AuthService::class),
        $container->get(RequestIdentity::class), $container->get(ContentService::class), $container->get(WebsiteService::class),
        $container->get(PageState::class), $container->get(VisualPage::class), $container->get(PhpRenderer::class), $container->get('settings')['base_path']));
};
