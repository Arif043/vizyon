<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Funnel\Model\{Contact, Funnel, FunnelSetup, FunnelPlan};
use Vizyon\Feature\Mail\Service\Suppressions;

/**
 * "Danach": what a funnel does with a contact that got the whole series. Only confirmed contacts that neither
 * unsubscribed nor bounced; a contact enters each funnel at most once, so funnels never pass it around in circles.
 */
final class FunnelAfter implements SeriesEnd
{
    /** Receives persistence, the series rules, the counters and the list of blocked addresses. */
    public function __construct(private EntityManagerInterface $manager, private SeriesPlan $series, private FunnelCounter $counter, private Suppressions $suppressions) {}

    /** Moves the contact on to the next funnel, or puts it in line for ongoing e-mails. */
    public function completed(Contact $contact, DateTimeImmutable $now): void
    {
        $funnel = $contact->funnel();
        $plan = $funnel === null ? FunnelPlan::EMPTY : $this->manager->find(FunnelSetup::class, $funnel->id())?->plan() ?? FunnelPlan::EMPTY;
        if ($plan['kind'] === FunnelPlan::NOTHING || !$this->reachable($contact)) return;
        if ($plan['kind'] === FunnelPlan::BROADCAST) { $contact->tagForOngoing($plan['tag']); return; }
        $this->move($contact, $plan['funnel'], $now);
    }

    private function reachable(Contact $contact): bool
    {
        if ($contact->confirmedAt() === null || $this->suppressions->blocked($contact->email())) return false;
        foreach ($this->contacts()->findBy(['email' => $contact->email()]) as $other) if ($other->view()['unsubscribedAt'] !== null) return false;
        return $contact->view()['newsletterRequested'];
    }

    private function move(Contact $contact, string $targetId, DateTimeImmutable $now): void
    {
        $target = $this->manager->find(Funnel::class, $targetId);
        if ($target === null || !$target->published() || !$target->requiresEmail()) return;
        $mails = $target->series()['mails'] ?? [];
        if ($mails === [] && !$target->newsletterFollowUp()) return;
        if ($this->contacts()->findOneBy(['funnel' => $target, 'email' => $contact->email()]) !== null) return;
        $moved = Contact::movedTo($target, $contact, $now);
        // The next series starts a day later at the earliest, never right after the last e-mail of the one before.
        $this->series->start($moved, $target, ($mails[0]['day'] ?? 0) === 0 ? $now->modify('+1 day') : $now);
        $this->manager->persist($moved); $this->manager->flush();
        $this->counter->count($target->id(), '', 'handovers', null, (string) $contact->funnel()?->id());
    }

    private function contacts(): \Doctrine\ORM\EntityRepository { return $this->manager->getRepository(Contact::class); }
}
