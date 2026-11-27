<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use League\Container\Container;
use Psr\Http\Message\ResponseFactoryInterface;
use Vizyon\Feature\ApiAccess\{Controller\TokenController, Middleware\BearerAuthentication, Service\TokenService};
use Vizyon\Feature\Auth\Service\{AuthService, RequestIdentity};
use Vizyon\Shared\Http\JsonResponder;

return static function (Container $container): void {
    $container->addShared(\Vizyon\Feature\ApiAccess\Middleware\RequireBearerToken::class)->addArguments([RequestIdentity::class, JsonResponder::class, ResponseFactoryInterface::class]);
    $container->addShared(\Vizyon\Feature\Blog\Model\BlogPostRepository::class,
        fn () => $container->get(EntityManagerInterface::class)->getRepository(\Vizyon\Feature\Blog\Model\BlogPost::class));
    $container->addShared(\Vizyon\Feature\ApiAccess\Service\IntegrationBlogService::class)->addArguments([
        \Vizyon\Feature\Blog\Service\BlogService::class, \Vizyon\Feature\Blog\Service\CommentService::class,
        \Vizyon\Feature\Content\Service\ContentService::class, \Vizyon\Feature\Blog\Model\BlogPostRepository::class,
    ]);
    $container->addShared(\Vizyon\Feature\ApiAccess\Controller\IntegrationBlogController::class)->addArguments([
        AuthService::class, \Vizyon\Feature\ApiAccess\Service\IntegrationBlogService::class, JsonResponder::class,
        \Vizyon\Shared\Http\ClientAddress::class]);
    $container->addShared(TokenService::class)->addArgument(EntityManagerInterface::class);
    $container->addShared(TokenController::class)->addArguments([TokenService::class, AuthService::class, JsonResponder::class]);
    $container->addShared(BearerAuthentication::class, fn () => new BearerAuthentication(
        fn () => $container->get(TokenService::class), $container->get(RequestIdentity::class),
        $container->get(JsonResponder::class), $container->get(ResponseFactoryInterface::class), $container->get('settings')));
};
