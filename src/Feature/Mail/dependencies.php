<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use League\Container\Container;
use Vizyon\Feature\Mail\Controller\{MailFeedbackController, MailSendCommand};
use Vizyon\Feature\Mail\Model\MailSettings;
use Vizyon\Shared\Http\JsonResponder;
use Vizyon\Feature\Mail\Service\{DeliveryFeedback, HostingerReach, HostingerReachReports, NewsletterReportBook, NewsletterReports, NewsletterReportSync, MailjetFeedback, MailOutbox, MailTransport, NewsletterGateway, SmtpTransport, Suppressions};

return static function (Container $container): void {
    $container->addShared(MailSettings::class, fn () => MailSettings::fromArray($container->get('settings')['mail'] ?? []));
    $container->addShared(MailTransport::class, fn () => new SmtpTransport($container->get(MailSettings::class)));
    // The newsletter provider: the only place that names it.
    $container->addShared(NewsletterGateway::class, function () use ($container): NewsletterGateway {
        $reach = $container->get('settings')['reach'];
        return new HostingerReach($reach['token'], $reach['profile'], $reach['tags']);
    });
    $container->addShared(NewsletterReports::class, function () use ($container): NewsletterReports {
        $reach = $container->get('settings')['reach'];
        return new HostingerReachReports($reach['token'], $reach['profile']);
    });
    $container->addShared(NewsletterReportBook::class)->addArguments([EntityManagerInterface::class, NewsletterReports::class]);
    $container->addShared(NewsletterReportSync::class)->addArguments([EntityManagerInterface::class, NewsletterReports::class])->addTag('mail.tasks');
    $container->addShared(MailOutbox::class, fn () => new MailOutbox($container->get(EntityManagerInterface::class),
        $container->get(MailTransport::class), null, $container->get(MailSettings::class)->hourlyLimit, $container->get(Suppressions::class)));
    // The sending service that reports back: the only place that names it.
    $container->addShared(DeliveryFeedback::class, fn (): DeliveryFeedback => match ($container->get('settings')['mail']['feedback_provider'] ?? 'mailjet') {
        'mailjet' => new MailjetFeedback(),
        default => throw new InvalidArgumentException('MAIL_FEEDBACK_PROVIDER must be mailjet.'),
    });
    $container->addShared(Suppressions::class, fn () => new Suppressions($container->get(EntityManagerInterface::class),
        $container->has('mail.feedback') ? $container->get('mail.feedback') : []));
    $container->addShared(MailFeedbackController::class, fn () => new MailFeedbackController($container->get(DeliveryFeedback::class),
        $container->get(Suppressions::class), $container->get(JsonResponder::class), (string) ($container->get('settings')['mail']['feedback_token'] ?? '')));
    $container->addShared(MailSendCommand::class, fn () => new MailSendCommand(
        $container->get(MailOutbox::class), $container->get('settings')['project_directory'] . '/var/mail',
        $container->has('mail.tasks') ? $container->get('mail.tasks') : []));
};
