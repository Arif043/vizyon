<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/** What a contact who bought keeps: the purchase, so the contact is not removed as unconfirmed. */
trait DownloadLeadSale
{
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $purchasedAt = null;

    /** Notes the first purchase. */
    public function purchased(DateTimeImmutable $now): void { $this->purchasedAt ??= $now; }
}
