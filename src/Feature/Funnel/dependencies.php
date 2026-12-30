<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use League\Container\Container;
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Download\Service\DownloadAccess;
use Vizyon\Feature\Funnel\Controller\FunnelAdminController;
use Vizyon\Feature\Funnel\Service\{FunnelGraph, FunnelService, FunnelSources, FunnelStats, FunnelWriter};
use Vizyon\Shared\Http\JsonResponder;

return static function (Container $container): void {
    $container->addShared(FunnelGraph::class);
    $container->addShared(FunnelWriter::class);
    $container->addShared(FunnelSources::class)->addArguments([EntityManagerInterface::class]);
    $container->addShared(FunnelStats::class)->addArguments([EntityManagerInterface::class]);
    $container->addShared(FunnelService::class)->addArguments([EntityManagerInterface::class, DownloadAccess::class, FunnelGraph::class, FunnelWriter::class, FunnelStats::class]);
    $container->addShared(FunnelAdminController::class)->addArguments([AuthService::class, FunnelService::class, JsonResponder::class]);
};
