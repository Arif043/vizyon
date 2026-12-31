<?php

declare(strict_types=1);

namespace Vizyon\Feature\Mail\Service;

use RuntimeException;

/** A refused transfer to the newsletter service: `contact` is true when only this address was rejected, false when the service is unavailable for all. */
final class NewsletterFailed extends RuntimeException
{
    /** Keeps the reason and whether the next contacts may still be tried. */
    public function __construct(string $message, public readonly bool $contact = false)
    {
        parent::__construct($message);
    }
}
