<?php

declare(strict_types=1);

use Vizyon\Shared\Http\ApiExceptionMiddleware;
use Vizyon\Shared\Http\ClientAddress;
use Vizyon\Shared\Http\JsonResponder;
use Vizyon\Shared\Http\SecurityHeadersMiddleware;
use Vizyon\Shared\Persistence\EntityManagerFactory;
use Vizyon\Shared\View\PhpRenderer;
use Doctrine\ORM\EntityManagerInterface;
use League\Container\Container;
use Psr\Http\Message\ResponseFactoryInterface;
use Slim\Psr7\Factory\ResponseFactory;

$container = new Container();
$settings ??= require __DIR__ . '/settings.php';
$container->addShared('settings', $settings);
$container->addShared(JsonResponder::class);
$container->addShared(PhpRenderer::class, fn () => new PhpRenderer(dirname(__DIR__) . '/templates', $settings['website_templates']));
$container->addShared(ResponseFactoryInterface::class, ResponseFactory::class);
$container->addShared(ApiExceptionMiddleware::class)->addArguments([JsonResponder::class, ResponseFactoryInterface::class]);
$container->addShared(ClientAddress::class, fn () => ClientAddress::fromList($container->get('settings')['trusted_proxies'] ?? ''));
$container->addShared(SecurityHeadersMiddleware::class, function () use ($container): SecurityHeadersMiddleware {
    $settings = $container->get('settings'); 
    $file = $settings['website_security_config'] ?? '';
    $headers = is_file($file) ? require $file : [];
    if (!is_array($headers)) throw new InvalidArgumentException('config/security.php must return an array of headers.');
    return new SecurityHeadersMiddleware($settings['base_path'], $headers);
});
$container->addShared(EntityManagerInterface::class, fn () => EntityManagerFactory::create($container->get('settings')));
(require dirname(__DIR__) . '/src/Feature/Auth/dependencies.php')($container);
(require dirname(__DIR__) . '/src/Feature/ApiAccess/dependencies.php')($container);
(require dirname(__DIR__) . '/src/Feature/System/dependencies.php')($container);
(require dirname(__DIR__) . '/src/Feature/Dashboard/dependencies.php')($container);
(require dirname(__DIR__) . '/src/Feature/Media/dependencies.php')($container);
(require dirname(__DIR__) . '/src/Feature/General/dependencies.php')($container);
(require dirname(__DIR__) . '/src/Feature/Localization/dependencies.php')($container);
(require dirname(__DIR__) . '/src/Feature/Website/dependencies.php')($container);
(require dirname(__DIR__) . '/src/Feature/Content/dependencies.php')($container);
(require dirname(__DIR__) . '/src/Feature/Blog/dependencies.php')($container);
(require dirname(__DIR__) . '/src/Feature/Popup/dependencies.php')($container);
(require dirname(__DIR__) . '/src/Feature/Statistics/dependencies.php')($container);
(require dirname(__DIR__) . '/src/Feature/Preview/dependencies.php')($container);
(require dirname(__DIR__) . '/src/Feature/Visual/dependencies.php')($container);
(require dirname(__DIR__) . '/src/Feature/Mail/dependencies.php')($container);
(require dirname(__DIR__) . '/src/Feature/Appointment/dependencies.php')($container);
(require dirname(__DIR__) . '/src/Feature/Download/dependencies.php')($container);
(require dirname(__DIR__) . '/src/Feature/Funnel/store-dependencies.php')($container);
(require dirname(__DIR__) . '/src/Feature/Funnel/dependencies.php')($container);
(require dirname(__DIR__) . '/src/Feature/Email/dependencies.php')($container);
(require dirname(__DIR__) . '/src/Feature/Application/dependencies.php')($container);
(require dirname(__DIR__) . '/src/Feature/Payment/dependencies.php')($container);
(require dirname(__DIR__) . '/src/Feature/Sale/dependencies.php')($container);

return $container;
