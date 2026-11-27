<?php

declare(strict_types=1);

use Vizyon\Feature\Auth\Controller\AuthController;
use Vizyon\Feature\Auth\Controller\AuthPageController;
use Vizyon\Feature\Auth\Controller\UserController;
use Vizyon\Feature\Auth\Middleware\CsrfMiddleware;
use Vizyon\Feature\Auth\Middleware\RateLimitMiddleware;
use Vizyon\Feature\Auth\Middleware\RequireAdminMiddleware;
use Vizyon\Feature\Auth\Middleware\SessionMiddleware;
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\Auth\Model\UserRepository;
use Vizyon\Feature\Auth\Service\AccountService;
use Vizyon\Feature\Auth\Service\UserManagementService;
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Auth\Service\LoginRateLimiter;
use Vizyon\Feature\Auth\Service\NativeSession;
use Vizyon\Feature\Auth\Service\PasswordHasher;
use Vizyon\Feature\Auth\Service\SessionStore;
use Vizyon\Feature\Auth\Service\RequestIdentity;
use Vizyon\Shared\Http\JsonResponder;
use Vizyon\Shared\View\PhpRenderer;
use Doctrine\ORM\EntityManagerInterface;
use League\Container\Container;

return static function (Container $container): void {
    $container->addShared(AuthPageController::class)->addArguments([PhpRenderer::class, 'settings']);
    $container->addShared(UserRepository::class, fn () => $container->get(EntityManagerInterface::class)->getRepository(User::class));
    $container->addShared(\Vizyon\Feature\Auth\Service\PasswordPepper::class, function () use ($container) {
        $settings = $container->get('settings');
        return new \Vizyon\Feature\Auth\Service\PasswordPepper($settings['auth_pepper_directory'], function () use ($container): bool {
            $connection = $container->get(EntityManagerInterface::class)->getConnection();
            if ($connection instanceof \Doctrine\DBAL\Connections\PrimaryReadReplicaConnection) $connection->ensureConnectedToPrimary();
            return !$container->get(UserRepository::class)->hasPepperedPasswords();
        }, $settings['project_directory'] . '/public');
    });
    $container->addShared(PasswordHasher::class)->addArgument(\Vizyon\Feature\Auth\Service\PasswordPepper::class);
    $container->addShared(\Vizyon\Feature\Auth\Service\PasswordChangeService::class)->addArguments([EntityManagerInterface::class, PasswordHasher::class]);
    $container->addShared(\Vizyon\Feature\Auth\Controller\PasswordController::class)->addArguments([AuthService::class, \Vizyon\Feature\Auth\Service\PasswordChangeService::class, JsonResponder::class]);
    $container->addShared(\Vizyon\Feature\Auth\Middleware\PasswordRateLimitMiddleware::class)->addArguments([AuthService::class, LoginRateLimiter::class]);
    $container->addShared(\Vizyon\Feature\Auth\Service\AdminRecovery::class)->addArguments([EntityManagerInterface::class, PasswordHasher::class]);
    $container->addShared(RequestIdentity::class);
    $container->addShared(SessionStore::class, NativeSession::class)->addArgument('settings');
    $container->addShared(LoginRateLimiter::class, fn () => new LoginRateLimiter($container->get('settings')['auth_limits_directory']));
    $container->addShared(AccountService::class)->addArguments([
        EntityManagerInterface::class, UserRepository::class, PasswordHasher::class, \Vizyon\Feature\Auth\Service\InstallationSchema::class,
    ]);
    $container->addShared(AuthService::class)->addArguments([
        UserRepository::class, PasswordHasher::class, SessionStore::class, EntityManagerInterface::class,
        \Vizyon\Feature\Auth\Service\InstallationSchema::class, RequestIdentity::class,
    ]);
    $container->addShared(\Vizyon\Shared\Persistence\PrefixStore::class, fn () => new \Vizyon\Shared\Persistence\PrefixStore($container->get('settings')['project_directory'] . '/var/database'));
    $container->addShared(\Vizyon\Feature\Auth\Service\InstallationSchema::class)->addArguments([EntityManagerInterface::class, \Vizyon\Shared\Persistence\PrefixStore::class]);
    $container->addShared(\Vizyon\Feature\Auth\Service\PrefixSetup::class)->addArguments([AccountService::class, EntityManagerInterface::class,
        \Vizyon\Shared\Persistence\PrefixStore::class, 'settings']);
    $container->addShared(AuthController::class)->addArguments([AuthService::class, AccountService::class, JsonResponder::class,
        \Vizyon\Feature\Auth\Service\PrefixSetup::class, \Vizyon\Feature\General\Service\GeneralService::class]);
    $container->addShared(UserManagementService::class)->addArguments([EntityManagerInterface::class, UserRepository::class]);
    $container->addShared(UserController::class)->addArguments([
        AccountService::class, AuthService::class, JsonResponder::class, UserManagementService::class,
    ]);
    $container->addShared(SessionMiddleware::class)->addArguments([SessionStore::class, RequestIdentity::class]);
    $container->addShared(CsrfMiddleware::class)->addArguments([AuthService::class, RequestIdentity::class]);
    $container->addShared(RequireAdminMiddleware::class)->addArgument(AuthService::class);
    $container->addShared(RateLimitMiddleware::class)->addArguments([LoginRateLimiter::class, \Vizyon\Shared\Http\ClientAddress::class]);
};
