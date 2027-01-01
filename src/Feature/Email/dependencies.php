<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use League\Container\Container;
use Vizyon\Feature\Auth\Service\AuthService;
use Vizyon\Feature\Email\Controller\EmailAdminController;
use Vizyon\Feature\Email\Service\{EmailPreview, EmailService, EmailUsage, MailingAccess, SendingService};
use Vizyon\Feature\Mail\Service\{NewsletterGateway, NewsletterReportBook, Suppressions};
use Vizyon\Shared\Http\JsonResponder;

return static function (Container $container): void {
    $container->addShared(EmailService::class)->addArguments([EntityManagerInterface::class, MailingAccess::class, EmailUsage::class,
        EmailPreview::class, NewsletterReportBook::class, NewsletterGateway::class]);
    $container->addShared(SendingService::class)->addArguments([EntityManagerInterface::class, MailingAccess::class, Suppressions::class]);
    $container->addShared(EmailAdminController::class)->addArguments([AuthService::class, EmailService::class, SendingService::class, JsonResponder::class]);
};
