<?php

declare(strict_types=1);

namespace Vizyon\Feature\Mail\Service;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Mail\Model\{MailMessage, OutboxMail, OutboxMailRepository};

/** Queues e-mails inside the caller's transaction and delivers them at least once with growing pauses, never more per hour than the provider allows. */
final class MailOutbox
{
    /** Minutes before the next attempt, indexed by the number of failed attempts. */
    private const RETRY_MINUTES = [1 => 1, 2 => 5, 3 => 15, 4 => 60];
    private const STALE_MINUTES = 15;

    /**
     * @param Closure(): DateTimeImmutable|null $clock
     * @param int $hourlyLimit Most e-mails within any 60 minutes; 0 means no limit.
     * @param Suppressions|null $suppressions Addresses that bounced for good get no e-mail.
     */
    public function __construct(
        private readonly EntityManagerInterface $manager,
        private readonly MailTransport $transport,
        private readonly ?Closure $clock = null,
        private readonly int $hourlyLimit = 0,
        private readonly ?Suppressions $suppressions = null,
    ) {}

    /** Persists without flushing; the caller's flush or transaction makes it durable together with its own data. */
    public function queue(MailMessage $message, ?DateTimeImmutable $sendAfter = null): OutboxMail
    {
        $mail = new OutboxMail($message, $this->now(), $sendAfter?->setTimezone(new DateTimeZone('UTC')));
        $this->manager->persist($mail);
        return $mail;
    }

    /** Tries the given e-mails right after commit; failures and e-mails over the hourly limit stay queued and never reach the caller. */
    public function deliverNow(OutboxMail ...$mails): void
    {
        foreach ($mails as $mail) if ($this->room() !== 0) $this->deliver($mail->id());
    }

    /** Sends everything due, up to the limit and the room the hour has left; returns the counts for mail:send, `limited` when the hour is full. */
    public function deliverDue(int $limit = 100): array
    {
        $result = ['sent' => 0, 'retry' => 0, 'failed' => 0, 'recovered' => $this->repository()->recoverStale($this->now()->modify('-' . self::STALE_MINUTES . ' minutes'))];
        if (!$this->transport->configured()) return $result + ['limited' => false];
        $room = $this->room();
        if ($room === 0) return $result + ['limited' => true];
        foreach ($this->repository()->dueIds($this->now(), min($limit, $room ?? $limit)) as $id) {
            $outcome = $this->deliver($id);
            if ($outcome !== null) $result[$outcome]++;
        }
        return $result + ['limited' => $this->room() === 0];
    }

    /** Deletes sent and failed e-mails of a purpose prefix (for example "appointment.") created before a moment, to honour retention periods. */
    public function purge(string $purposePrefix, DateTimeImmutable $createdBefore): int
    {
        return $this->repository()->purge($purposePrefix, $createdBefore->setTimezone(new DateTimeZone('UTC')));
    }

    /** Counts e-mails per state. */
    public function status(): array
    {
        return ['configured' => $this->transport->configured(), 'counts' => $this->repository()->countByStatus(), 'hourlyLimit' => $this->hourlyLimit];
    }

    private function deliver(string $id): ?string
    {
        if (!$this->transport->configured() || !$this->repository()->claim($id, $this->now())) return null;
        $mail = $this->repository()->find($id);
        if ($mail === null) return null;
        $this->manager->refresh($mail);
        if ($this->suppressions?->blocked($mail->message()->recipient) === true) {
            $this->repository()->release($id, 'The address bounced before; nothing was sent.', null);
            return 'failed';
        }
        try {
            $this->transport->send($mail->message());
        } catch (MailTransportFailed | \InvalidArgumentException $error) {
            return $this->fail($mail, $error->getMessage());
        }
        $this->repository()->markSent($id, $this->now());
        return 'sent';
    }

    /** E-mails the last 60 minutes still allow; null without a limit. */
    private function room(): ?int
    {
        if ($this->hourlyLimit < 1) return null;
        return max(0, $this->hourlyLimit - $this->repository()->sentSince($this->now()->modify('-1 hour')));
    }

    private function fail(OutboxMail $mail, string $error): string
    {
        $minutes = self::RETRY_MINUTES[$mail->attempts()] ?? null;
        $retryAt = $mail->attempts() >= OutboxMail::MAX_ATTEMPTS || $minutes === null ? null : $this->now()->modify("+{$minutes} minutes");
        $this->repository()->release($mail->id(), $error, $retryAt);
        return $retryAt === null ? 'failed' : 'retry';
    }

    private function repository(): OutboxMailRepository
    {
        return $this->manager->getRepository(OutboxMail::class);
    }

    private function now(): DateTimeImmutable
    {
        return $this->clock !== null ? ($this->clock)() : new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
}
