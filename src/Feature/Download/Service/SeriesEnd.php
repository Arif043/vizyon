<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Service;

use DateTimeImmutable;
use Vizyon\Feature\Download\Model\DownloadLead;

/** Reacts when a contact got the last e-mail of a follow-up series. */
interface SeriesEnd
{
    /** The contact's series is complete at `$now`. */
    public function completed(DownloadLead $lead, DateTimeImmutable $now): void;
}
