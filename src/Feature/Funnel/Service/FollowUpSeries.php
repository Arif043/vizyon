<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Funnel\Model\{Contact, Funnel};
use Vizyon\Feature\Email\Model\Email;
use Vizyon\Feature\Mail\Model\MailMessage;
use Vizyon\Feature\Mail\Service\{MailOutbox, MailTask};

/**
 * The follow-up part of `vizyon mail:send`: sends each contact the next e-mail of its funnel's series when its day
 * has come. A series ends for a contact when the funnel is unpublished or deleted or has no further e-mail.
 */
final class FollowUpSeries implements MailTask
{
    /** E-mails per run; the next run continues. */
    private const BATCH = 50;

    /** @param Closure(): DateTimeImmutable|null $clock */
    public function __construct(private EntityManagerInterface $manager, private SeriesPlan $plan, private SeriesMails $mails, private MailOutbox $outbox,
        private FunnelCounter $counter, private FunnelAccess $access, private ?Closure $clock = null, private ?SeriesEnd $end = null) {}

    /** Queues the due e-mails, sends them and reports the counts. */
    public function run(): string
    {
        if (!$this->access->mailReady()) return 'Follow-up: e-mail is not set up.';
        $queued = []; $ended = 0; $now = $this->clock !== null ? ($this->clock)() : new DateTimeImmutable('now', new DateTimeZone('UTC'));
        foreach ($this->due($now) as $contact) {
            $mail = $this->next($contact, $now);
            if ($mail === null) { $contact->endSeries(); $ended++; continue; }
            $queued[] = $this->outbox->queue($mail);
        }
        $this->manager->flush(); $this->outbox->deliverNow(...$queued);
        return sprintf('Follow-up: %d e-mails queued, %d series ended.', count($queued), $ended);
    }

    /** Ends every scheduled e-mail of a funnel, for good: switching the sender back does not resume them. */
    public function stop(Funnel $funnel): void
    {
        $this->manager->createQueryBuilder()->update(Contact::class, 'l')->set('l.seriesNextAt', 'NULL')
            ->where('l.funnel = :funnel')->andWhere('l.seriesNextAt IS NOT NULL')->setParameter('funnel', $funnel->id())->getQuery()->execute();
    }

    /** Returns the contact's next e-mail and moves it on, or null when its series is over. */
    private function next(Contact $contact, DateTimeImmutable $now): ?MailMessage
    {
        $funnel = $contact->funnel(); $series = $funnel?->published() === true ? $funnel->series() : null;
        $step = $contact->series()['step']; $token = $this->plan->token($contact);
        $email = isset($series['mails'][$step]) ? $this->manager->find(Email::class, $series['mails'][$step]['email']) : null;
        if ($email === null || $token === null) return null;
        $following = $this->plan->next($series, $step + 1, $now); $contact->seriesSent($following);
        $this->counter->count($funnel->id(), $contact->hook(), 'mails', null, $contact->originKey());
        $message = $this->mails->message($contact, $email, $token);
        if ($following === null) $this->end?->completed($contact, $now);
        return $message;
    }

    /** @return list<Contact> */
    private function due(DateTimeImmutable $now): array
    {
        return $this->manager->createQueryBuilder()->select('l')->from(Contact::class, 'l')
            ->where('l.seriesNextAt <= :now')->andWhere('l.unsubscribedAt IS NULL')->orderBy('l.seriesNextAt', 'ASC')->setMaxResults(self::BATCH)
            ->setParameter('now', $now, 'datetime_immutable')->getQuery()->getResult();
    }
}
