<?php

declare(strict_types=1);

namespace Vizyon\Feature\Email\Service;

use Vizyon\Feature\Auth\Model\User;

/** Who may manage e-mails and see what was sent; implemented and registered by the feature that sends them. */
interface MailingAccess
{
    /** Throws when the user may not. */
    public function require(User $actor): void;
}
