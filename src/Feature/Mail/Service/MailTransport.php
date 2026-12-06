<?php

declare(strict_types=1);

namespace Vizyon\Feature\Mail\Service;

use Vizyon\Feature\Mail\Model\MailMessage;

/** Delivers one message; throws MailTransportFailed with a message free of credentials. */
interface MailTransport
{
    /** False when no transport is configured; queued e-mails then wait without using attempts. */
    public function configured(): bool;

    /** Sends synchronously or throws MailTransportFailed. */
    public function send(MailMessage $message): void;
}
