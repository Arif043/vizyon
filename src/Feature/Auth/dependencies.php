<?php

declare(strict_types=1);

use App\Feature\Auth\Controller\AuthController;
use App\Feature\Auth\Controller\AuthPageController;
use App\Feature\Auth\Controller\UserController;
use App\Feature\Auth\Middleware\CsrfMiddleware;
use App\Feature\Auth\Middleware\RateLimitMiddleware;
use App\Feature\Auth\Middleware\RequireAdminMiddleware;
use App\Feature\Auth\Middleware\SessionMiddleware;
use App\Feature\Auth\Model\User;
use App\Feature\Auth\Model\UserRepository;
use App\Feature\Auth\Service\AccountService;
use App\Feature\Auth\Service\UserManagementService;
use App\Feature\Auth\Service\AuthService;
use App\Feature\Auth\Service\LoginRateLimiter;
use App\Feature\Auth\Service\NativeSession;
use App\Feature\Auth\Service\PasswordHasher;
use App\Feature\Auth\Service\SessionStore;
use App\Shared\Http\JsonResponder;
use App\Shared\View\PhpRenderer;
use Doctrine\ORM\EntityManagerInterface;
use League\Container\Container;

return static function (Container $container): void {
    $container->addShared(AuthPageController::class)->addArguments([PhpRenderer::class, 'settings']);
    $container->addShared(UserRepository::class, fn () => $container->get(EntityManagerInterface::class)->getRepository(User::class));
    $container->addShared(PasswordHasher::class);
    $container->addShared(SessionStore::class, NativeSession::class)->addArgument('settings');
    $container->addShared(LoginRateLimiter::class, fn () => new LoginRateLimiter(dirname(__DIR__, 3) . '/var/auth-limits'));
    $container->addShared(AccountService::class)->addArguments([
        EntityManagerInterface::class, UserRepository::class, PasswordHasher::class,
    ]);
    $container->addShared(AuthService::class)->addArguments([
        UserRepository::class, PasswordHasher::class, SessionStore::class, EntityManagerInterface::class,
    ]);
    $container->addShared(AuthController::class)->addArguments([AuthService::class, AccountService::class, JsonResponder::class]);
    $container->addShared(UserManagementService::class)->addArguments([EntityManagerInterface::class, UserRepository::class]);
    $container->addShared(UserController::class)->addArguments([
        AccountService::class, AuthService::class, JsonResponder::class, UserManagementService::class,
    ]);
    $container->addShared(SessionMiddleware::class)->addArgument(SessionStore::class);
    $container->addShared(CsrfMiddleware::class)->addArgument(AuthService::class);
    $container->addShared(RequireAdminMiddleware::class)->addArgument(AuthService::class);
    $container->addShared(RateLimitMiddleware::class)->addArgument(LoginRateLimiter::class);
};
