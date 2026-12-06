<?php

declare(strict_types=1);

namespace Vizyon\Feature\Mail\Service;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Mail\Model\{MailMessage, OutboxMail, OutboxMailRepository};

/** Queues e-mails inside the caller's transaction and delivers them at least once with growing pauses. */
final class MailOutbox
{
    /** Minutes before the next attempt, indexed by the number of failed attempts. */
    private const RETRY_MINUTES = [1 => 1, 2 => 5, 3 => 15, 4 => 60];
    private const STALE_MINUTES = 15;

    /** @param Closure(): DateTimeImmutable|null $clock */
    public function __construct(
        private readonly EntityManagerInterface $manager,
        private readonly MailTransport $transport,
        private readonly ?Closure $clock = null,
    ) {}

    /** Persists without flushing; the caller's flush or transaction makes it durable together with its own data. */
    public function queue(MailMessage $message, ?DateTimeImmutable $sendAfter = null): OutboxMail
    {
        $mail = new OutboxMail($message, $this->now(), $sendAfter?->setTimezone(new DateTimeZone('UTC')));
        $this->manager->persist($mail);
        return $mail;
    }

    /** Tries the given e-mails right after commit; failures stay queued and never reach the caller. */
    public function deliverNow(OutboxMail ...$mails): void
    {
        foreach ($mails as $mail) $this->deliver($mail->id());
    }

    /** Sends everything due, up to the limit; returns sent and failed counts for mail:send. */
    public function deliverDue(int $limit = 100): array
    {
        $result = ['sent' => 0, 'retry' => 0, 'failed' => 0, 'recovered' => $this->repository()->recoverStale($this->now()->modify('-' . self::STALE_MINUTES . ' minutes'))];
        if (!$this->transport->configured()) return $result;
        foreach ($this->repository()->dueIds($this->now(), $limit) as $id) {
            $outcome = $this->deliver($id);
            if ($outcome !== null) $result[$outcome]++;
        }
        return $result;
    }

    /** Deletes sent and failed e-mails of a purpose prefix (for example "appointment.") created before a moment, to honour retention periods. */
    public function purge(string $purposePrefix, DateTimeImmutable $createdBefore): int
    {
        return $this->repository()->purge($purposePrefix, $createdBefore->setTimezone(new DateTimeZone('UTC')));
    }

    /** Counts e-mails per state. */
    public function status(): array
    {
        return ['configured' => $this->transport->configured(), 'counts' => $this->repository()->countByStatus()];
    }

    private function deliver(string $id): ?string
    {
        if (!$this->transport->configured() || !$this->repository()->claim($id, $this->now())) return null;
        $mail = $this->repository()->find($id);
        if ($mail === null) return null;
        $this->manager->refresh($mail);
        try {
            $this->transport->send($mail->message());
        } catch (MailTransportFailed | \InvalidArgumentException $error) {
            return $this->fail($mail, $error->getMessage());
        }
        $this->repository()->markSent($id, $this->now());
        return 'sent';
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
