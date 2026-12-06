<?php

declare(strict_types=1);

use Doctrine\ORM\EntityManagerInterface;
use League\Container\Container;
use Vizyon\Feature\Mail\Controller\MailSendCommand;
use Vizyon\Feature\Mail\Model\MailSettings;
use Vizyon\Feature\Mail\Service\{MailOutbox, MailTransport, SmtpTransport};

return static function (Container $container): void {
    $container->addShared(MailSettings::class, fn () => MailSettings::fromArray($container->get('settings')['mail'] ?? []));
    $container->addShared(MailTransport::class, fn () => new SmtpTransport($container->get(MailSettings::class)));
    $container->addShared(MailOutbox::class)->addArguments([EntityManagerInterface::class, MailTransport::class]);
    $container->addShared(MailSendCommand::class, fn () => new MailSendCommand(
        $container->get(MailOutbox::class), $container->get('settings')['project_directory'] . '/var/mail',
        $container->has('mail.tasks') ? $container->get('mail.tasks') : []));
};
