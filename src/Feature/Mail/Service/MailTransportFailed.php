<?php

declare(strict_types=1);

namespace Vizyon\Feature\Mail\Service;

use RuntimeException;

/** A delivery attempt failed; the message is safe to store and show to administrators. */
final class MailTransportFailed extends RuntimeException
{
}
