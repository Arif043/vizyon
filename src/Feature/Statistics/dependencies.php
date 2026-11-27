<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use League\Container\Container;
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Statistics\Controller\StatisticsController;
use Vizyon\Feature\Statistics\Service\{StatisticsService, TrackingTokens};
use Vizyon\Shared\Http\JsonResponder;
use Vizyon\Shared\RateLimit\RateLimiter;

return static function (Container $container): void {
    $container->addShared(TrackingTokens::class, fn () => new TrackingTokens($container->get('settings')['project_directory'] . '/var/statistics'));
    $container->addShared(StatisticsService::class)->addArguments([EntityManagerInterface::class, TrackingTokens::class, 'statistics.limiter']);
    $container->addShared('statistics.limiter', fn () => new RateLimiter($container->get('settings')['project_directory'] . '/var/statistics/limits', 120));
    $container->addShared(StatisticsController::class)->addArguments([StatisticsService::class, AuthService::class, JsonResponder::class, TrackingTokens::class,
        'statistics.limiter', \Vizyon\Shared\Http\ClientAddress::class]);
};
