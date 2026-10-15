<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use League\Container\Container;
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Content\Service\{ContentCatalog, SectionMedia};
use Vizyon\Feature\General\Service\GeneralService;
use Vizyon\Feature\Media\Service\MediaCleanup;
use Vizyon\Feature\Popup\Controller\CampaignController;
use Vizyon\Feature\Popup\Service\{CampaignService, CampaignMedia, PublishedPopups};
use Vizyon\Shared\Http\JsonResponder;

return static function (Container $container): void {
    $container->addShared(\Vizyon\Feature\Popup\Middleware\DeliveryHeaders::class);
    $container->addShared(CampaignMedia::class)->addArguments([EntityManagerInterface::class, MediaCleanup::class]);
    $container->addShared(PublishedPopups::class)->addArguments([EntityManagerInterface::class, ContentCatalog::class, GeneralService::class]);
    $container->addShared(CampaignService::class)->addArguments([EntityManagerInterface::class, ContentCatalog::class, GeneralService::class, SectionMedia::class, CampaignMedia::class]);
    $container->addShared(CampaignController::class)->addArguments([AuthService::class, CampaignService::class, PublishedPopups::class, JsonResponder::class]);
};
