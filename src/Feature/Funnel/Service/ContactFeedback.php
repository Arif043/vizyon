<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Funnel\Model\Contact;
use Vizyon\Feature\Mail\Model\DeliveryEvent;
use Vizyon\Feature\Mail\Service\DeliveryListener;

/** What a delivery event means for funnel contacts: a dead address ends its series, a complaint or unsubscribe withdraws the consent. */
final class ContactFeedback implements DeliveryListener
{
    /** Receives persistence and the funnel counter for unsubscribes. */
    public function __construct(private EntityManagerInterface $manager, private FunnelCounter $counter) {}

    /** Applies the event to every contact with this address; an address has one contact per funnel. */
    public function delivery(DeliveryEvent $event, DateTimeImmutable $now): void
    {
        foreach ($this->manager->getRepository(Contact::class)->findBy(['email' => $event->email]) as $contact) {
            if ($event->kind === DeliveryEvent::BOUNCED) { $contact->endSeries(); continue; }
            $first = $contact->unsubscribe($now);
            if ($first && $contact->funnel() !== null) $this->counter->count($contact->funnel()->id(), $contact->hook(), 'unsubscribes', null, $contact->originKey());
        }
    }
}
