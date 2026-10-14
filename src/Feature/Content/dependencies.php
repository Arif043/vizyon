<?php

declare(strict_types=1);

use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Content\Controller\ContentController;
use Vizyon\Feature\Content\Service\{ContentCatalog, ContentService};
use Vizyon\Feature\General\Service\GeneralService;
use Vizyon\Shared\Http\JsonResponder;
use Doctrine\ORM\EntityManagerInterface;
use League\Container\Container;

return static function (Container $container): void {
    $container->addShared(ContentCatalog::class, fn () => new ContentCatalog($container->get('settings')['content_config']));
    $container->addShared(ContentService::class)->addArguments([ContentCatalog::class, EntityManagerInterface::class, GeneralService::class]);
    $container->addShared(ContentController::class)->addArguments([AuthService::class, ContentService::class, JsonResponder::class]);
};
