<?php

declare(strict_types=1);

namespace Vizyon\Feature\Mail\Service;

/** Work that `vizyon mail:send` runs after delivering due e-mails, for example reminders; register it with the container tag `mail.tasks`. */
interface MailTask
{
    /** Does the due work once and returns one line for the command output. */
    public function run(): string;
}
