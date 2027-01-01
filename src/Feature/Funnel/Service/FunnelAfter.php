<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Download\Model\{DownloadLead, DownloadOffer};
use Vizyon\Feature\Download\Service\{FunnelCounter, SeriesEnd, SeriesPlan};
use Vizyon\Feature\Funnel\Model\{Funnel, FunnelPlan};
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
    public function completed(DownloadLead $lead, DateTimeImmutable $now): void
    {
        $offer = $lead->offer();
        $plan = $offer === null ? FunnelPlan::EMPTY : $this->manager->find(Funnel::class, $offer->id())?->plan() ?? FunnelPlan::EMPTY;
        if ($plan['kind'] === FunnelPlan::NOTHING || !$this->reachable($lead)) return;
        if ($plan['kind'] === FunnelPlan::BROADCAST) { $lead->tagForOngoing($plan['tag']); return; }
        $this->move($lead, $plan['funnel'], $now);
    }

    private function reachable(DownloadLead $lead): bool
    {
        if ($lead->confirmedAt() === null || $this->suppressions->blocked($lead->email())) return false;
        foreach ($this->leads()->findBy(['email' => $lead->email()]) as $other) if ($other->view()['unsubscribedAt'] !== null) return false;
        return $lead->view()['newsletterRequested'];
    }

    private function move(DownloadLead $lead, string $targetId, DateTimeImmutable $now): void
    {
        $target = $this->manager->find(DownloadOffer::class, $targetId);
        if ($target === null || !$target->published() || !$target->requiresEmail()) return;
        $mails = $target->series()['mails'] ?? [];
        if ($mails === [] && !$target->newsletterFollowUp()) return;
        if ($this->leads()->findOneBy(['offer' => $target, 'email' => $lead->email()]) !== null) return;
        $moved = DownloadLead::movedTo($target, $lead, $now);
        // The next series starts a day later at the earliest, never right after the last e-mail of the one before.
        $this->series->start($moved, $target, ($mails[0]['day'] ?? 0) === 0 ? $now->modify('+1 day') : $now);
        $this->manager->persist($moved); $this->manager->flush();
        $this->counter->count($target->id(), '', 'handovers', null, (string) $lead->offer()?->id());
    }

    private function leads(): \Doctrine\ORM\EntityRepository { return $this->manager->getRepository(DownloadLead::class); }
}
