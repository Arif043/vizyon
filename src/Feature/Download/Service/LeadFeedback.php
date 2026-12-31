<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Service;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Download\Model\DownloadLead;
use Vizyon\Feature\Mail\Model\DeliveryEvent;
use Vizyon\Feature\Mail\Service\DeliveryListener;

/** What a delivery event means for funnel contacts: a dead address ends its series, a complaint or unsubscribe withdraws the consent. */
final class LeadFeedback implements DeliveryListener
{
    /** Receives persistence and the funnel counter for unsubscribes. */
    public function __construct(private EntityManagerInterface $manager, private FunnelCounter $counter) {}

    /** Applies the event to every contact with this address; an address has one contact per offer. */
    public function delivery(DeliveryEvent $event, DateTimeImmutable $now): void
    {
        foreach ($this->manager->getRepository(DownloadLead::class)->findBy(['email' => $event->email]) as $lead) {
            if ($event->kind === DeliveryEvent::BOUNCED) { $lead->endSeries(); continue; }
            $first = $lead->unsubscribe($now);
            if ($first && $lead->offer() !== null) $this->counter->count($lead->offer()->id(), $lead->variant(), 'unsubscribes', null, $lead->originKey());
        }
    }
}
