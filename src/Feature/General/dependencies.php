<?php

declare(strict_types=1);

use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\General\Controller\GeneralController;
use Vizyon\Feature\General\Controller\LlmsController;
use Vizyon\Feature\General\Service\GeneralService;
use Vizyon\Feature\General\Service\SeoMediaService;
use Vizyon\Feature\Localization\Service\RoutingPublicationService;
use Vizyon\Feature\Media\Service\{MediaCleanup, MediaService};
use Vizyon\Shared\Http\JsonResponder;
use Doctrine\ORM\EntityManagerInterface;
use League\Container\Container;

return static function (Container $container): void {
    $container->addShared(LlmsController::class)->addArguments([GeneralService::class, AuthService::class, JsonResponder::class, 'settings']);
    $container->addShared(\Vizyon\Feature\General\Service\RobotsService::class, fn () => new \Vizyon\Feature\General\Service\RobotsService(
        $container->get(GeneralService::class), $container->get('settings'), fn () => $container->get(\Vizyon\Feature\Website\Service\SitemapService::class)));
    $container->addShared(\Vizyon\Feature\General\Controller\RobotsController::class)->addArguments([
        \Vizyon\Feature\General\Service\RobotsService::class, AuthService::class, JsonResponder::class]);
    $container->addShared(\Vizyon\Feature\General\Service\GeneralContentService::class)->addArguments([EntityManagerInterface::class,
        \Vizyon\Feature\Content\Service\ContentCatalog::class, GeneralService::class, \Vizyon\Feature\Content\Service\SectionMedia::class, MediaCleanup::class]);
    $container->addShared(\Vizyon\Feature\General\Controller\GeneralContentController::class)->addArguments([\Vizyon\Feature\General\Service\GeneralContentService::class, AuthService::class, JsonResponder::class]);
    $container->addShared(\Vizyon\Feature\General\Service\MailTextService::class)->addArguments([GeneralService::class]);
    $container->addShared(\Vizyon\Feature\General\Controller\MailTextsController::class)->addArguments([
        \Vizyon\Feature\General\Service\MailTextService::class, AuthService::class, JsonResponder::class]);
    $container->addShared(GeneralService::class)->addArguments([EntityManagerInterface::class, MediaService::class, MediaCleanup::class, RoutingPublicationService::class]);
    $container->addShared(SeoMediaService::class)->addArguments([GeneralService::class, MediaService::class, MediaCleanup::class, EntityManagerInterface::class]);
    $container->addShared(GeneralController::class)->addArguments([GeneralService::class, AuthService::class, JsonResponder::class, 'settings', SeoMediaService::class]);
};
