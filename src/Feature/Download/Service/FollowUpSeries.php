<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Service;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Download\Model\{DownloadLead, DownloadOffer};
use Vizyon\Feature\Mail\Model\MailMessage;
use Vizyon\Feature\Mail\Service\{MailOutbox, MailTask};

/**
 * The follow-up part of `vizyon mail:send`: sends each contact the next e-mail of its offer's series when its day
 * has come. A series ends for a contact when the offer is unpublished or deleted or has no further e-mail.
 */
final class FollowUpSeries implements MailTask
{
    /** E-mails per run; the next run continues. */
    private const BATCH = 50;

    /** @param Closure(): DateTimeImmutable|null $clock */
    public function __construct(private EntityManagerInterface $manager, private SeriesPlan $plan, private SeriesMails $mails, private MailOutbox $outbox,
        private FunnelCounter $counter, private DownloadAccess $access, private ?Closure $clock = null) {}

    /** Queues the due e-mails, sends them and reports the counts. */
    public function run(): string
    {
        if (!$this->access->mailReady()) return 'Follow-up: e-mail is not set up.';
        $queued = []; $ended = 0; $now = $this->clock !== null ? ($this->clock)() : new DateTimeImmutable('now', new DateTimeZone('UTC'));
        foreach ($this->due($now) as $lead) {
            $mail = $this->next($lead, $now);
            if ($mail === null) { $lead->endSeries(); $ended++; continue; }
            $queued[] = $this->outbox->queue($mail);
        }
        $this->manager->flush(); $this->outbox->deliverNow(...$queued);
        return sprintf('Follow-up: %d e-mails queued, %d series ended.', count($queued), $ended);
    }

    /** Ends every scheduled e-mail of an offer, for good: switching the sender back does not resume them. */
    public function stop(DownloadOffer $offer): void
    {
        $this->manager->createQueryBuilder()->update(DownloadLead::class, 'l')->set('l.seriesNextAt', 'NULL')
            ->where('l.offer = :offer')->andWhere('l.seriesNextAt IS NOT NULL')->setParameter('offer', $offer->id())->getQuery()->execute();
    }

    /** Returns the contact's next e-mail and moves it on, or null when its series is over. */
    private function next(DownloadLead $lead, DateTimeImmutable $now): ?MailMessage
    {
        $offer = $lead->offer(); $series = $offer?->published() === true ? $offer->series() : null;
        $step = $lead->series()['step']; $token = $this->plan->token($lead);
        if ($series === null || $token === null || !isset($series['mails'][$step])) return null;
        $lead->seriesSent($this->plan->next($series, $step + 1, $now));
        $this->counter->count($offer->id(), $lead->variant(), 'mails', null, $lead->originKey());
        return $this->mails->message($lead, $series['mails'][$step], $token);
    }

    /** @return list<DownloadLead> */
    private function due(DateTimeImmutable $now): array
    {
        return $this->manager->createQueryBuilder()->select('l')->from(DownloadLead::class, 'l')
            ->where('l.seriesNextAt <= :now')->andWhere('l.unsubscribedAt IS NULL')->orderBy('l.seriesNextAt', 'ASC')->setMaxResults(self::BATCH)
            ->setParameter('now', $now, 'datetime_immutable')->getQuery()->getResult();
    }
}
