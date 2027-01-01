<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/** What a contact of an application funnel keeps: the application ends the follow-up e-mails. */
trait DownloadLeadApplication
{
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $appliedAt = null;

    /** Notes the application; a running series ends and none starts later. */
    public function applied(DateTimeImmutable $now): void
    {
        $this->appliedAt ??= $now; $this->seriesNextAt = null;
    }
}
