<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use League\Container\Container;
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Download\Service\{DownloadAccess, SeriesMails};
use Vizyon\Feature\Email\Controller\EmailAdminController;
use Vizyon\Feature\Email\Service\{EmailService, EmailUsage, SendingService};
use Vizyon\Feature\Mail\Service\{NewsletterGateway, NewsletterReportBook, Suppressions};
use Vizyon\Shared\Http\JsonResponder;

return static function (Container $container): void {
    $container->addShared(EmailUsage::class)->addArguments([EntityManagerInterface::class]);
    $container->addShared(EmailService::class)->addArguments([EntityManagerInterface::class, DownloadAccess::class, EmailUsage::class,
        SeriesMails::class, NewsletterReportBook::class, NewsletterGateway::class]);
    $container->addShared(SendingService::class)->addArguments([EntityManagerInterface::class, DownloadAccess::class, Suppressions::class]);
    $container->addShared(EmailAdminController::class)->addArguments([AuthService::class, EmailService::class, SendingService::class, JsonResponder::class]);
};
