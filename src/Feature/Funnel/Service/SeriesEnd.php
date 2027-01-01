<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use DateTimeImmutable;
use Vizyon\Feature\Funnel\Model\Contact;

/** Reacts when a contact got the last e-mail of a follow-up series. */
interface SeriesEnd
{
    /** The contact's series is complete at `$now`. */
    public function completed(Contact $contact, DateTimeImmutable $now): void;
}
