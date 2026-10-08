<?php

declare(strict_types=1);

use App\Shared\Http\ApiExceptionMiddleware;
use App\Shared\Http\JsonResponder;
use App\Shared\Persistence\EntityManagerFactory;
use App\Shared\View\PhpRenderer;
use Doctrine\ORM\EntityManagerInterface;
use League\Container\Container;
use Psr\Http\Message\ResponseFactoryInterface;
use Slim\Psr7\Factory\ResponseFactory;

$container = new Container();
$container->addShared('settings', require __DIR__ . '/settings.php');
$container->addShared(JsonResponder::class);
$container->addShared(PhpRenderer::class, fn () => new PhpRenderer(dirname(__DIR__) . '/templates'));
$container->addShared(ResponseFactoryInterface::class, ResponseFactory::class);
$container->addShared(ApiExceptionMiddleware::class)->addArguments([JsonResponder::class, ResponseFactoryInterface::class]);
$container->addShared(EntityManagerInterface::class, fn () => EntityManagerFactory::create($container->get('settings')));
(require dirname(__DIR__) . '/src/Feature/Auth/dependencies.php')($container);
(require dirname(__DIR__) . '/src/Feature/System/dependencies.php')($container);
(require dirname(__DIR__) . '/src/Feature/Dashboard/dependencies.php')($container);
(require dirname(__DIR__) . '/src/Feature/Media/dependencies.php')($container);
(require dirname(__DIR__) . '/src/Feature/General/dependencies.php')($container);

return $container;
