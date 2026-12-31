<?php

declare(strict_types=1);

namespace Vizyon\Feature\Mail\Model;

use DateTimeImmutable;
use Doctrine\ORM\EntityRepository;

/**
 * State changes of the outbox as single conditional UPDATEs, so a request and mail:send never send one e-mail twice.
 *
 * @extends EntityRepository<OutboxMail>
 */
final class OutboxMailRepository extends EntityRepository
{
    /** Returns ids of pending e-mails whose time has come, oldest first. */
    public function dueIds(DateTimeImmutable $now, int $limit): array
    {
        return $this->createQueryBuilder('m')->select('m.id')
            ->where('m.status = :pending')->andWhere('m.sendAfter <= :now')
            ->setParameter('pending', OutboxMail::PENDING)->setParameter('now', $now)
            ->orderBy('m.sendAfter')->addOrderBy('m.createdAt')->setMaxResults($limit)
            ->getQuery()->getSingleColumnResult();
    }

    /** Claims a due e-mail and counts the attempt; false if another process was faster. */
    public function claim(string $id, DateTimeImmutable $now): bool
    {
        return $this->createQueryBuilder('m')->update()
            ->set('m.status', ':sending')->set('m.claimedAt', ':now')->set('m.attempts', 'm.attempts + 1')
            ->where('m.id = :id')->andWhere('m.status = :pending')->andWhere('m.sendAfter <= :now')
            ->setParameter('sending', OutboxMail::SENDING)->setParameter('pending', OutboxMail::PENDING)
            ->setParameter('now', $now)->setParameter('id', $id)->getQuery()->execute() === 1;
    }

    /** Marks a claimed e-mail as delivered. */
    public function markSent(string $id, DateTimeImmutable $now): void
    {
        $this->createQueryBuilder('m')->update()
            ->set('m.status', ':sent')->set('m.sentAt', ':now')->set('m.lastError', 'NULL')
            ->where('m.id = :id')->andWhere('m.status = :sending')
            ->setParameter('sent', OutboxMail::SENT)->setParameter('sending', OutboxMail::SENDING)
            ->setParameter('now', $now)->setParameter('id', $id)->getQuery()->execute();
    }

    /** Returns a claimed e-mail to the queue at retryAt, or gives up when retryAt is null. */
    public function release(string $id, string $error, ?DateTimeImmutable $retryAt): void
    {
        $query = $this->createQueryBuilder('m')->update()
            ->set('m.status', ':next')->set('m.lastError', ':error')
            ->where('m.id = :id')->andWhere('m.status = :sending')
            ->setParameter('next', $retryAt === null ? OutboxMail::FAILED : OutboxMail::PENDING)
            ->setParameter('error', mb_substr($error, 0, 500))->setParameter('sending', OutboxMail::SENDING)->setParameter('id', $id);
        if ($retryAt !== null) $query->set('m.sendAfter', ':retryAt')->setParameter('retryAt', $retryAt);
        $query->getQuery()->execute();
    }

    /** Puts e-mails back whose sending process stopped before reporting a result. */
    public function recoverStale(DateTimeImmutable $claimedBefore): int
    {
        return $this->createQueryBuilder('m')->update()->set('m.status', ':pending')
            ->where('m.status = :sending')->andWhere('m.claimedAt < :cutoff')
            ->setParameter('pending', OutboxMail::PENDING)->setParameter('sending', OutboxMail::SENDING)
            ->setParameter('cutoff', $claimedBefore)->getQuery()->execute();
    }

    /** Deletes finished (sent or failed) e-mails of a purpose prefix created before a moment; returns how many. */
    public function purge(string $purposePrefix, DateTimeImmutable $createdBefore): int
    {
        if (preg_match('/\A[a-z][a-z.]*\z/', $purposePrefix) !== 1) throw new \InvalidArgumentException('Invalid purpose prefix.');
        return $this->createQueryBuilder('m')->delete()
            ->where('m.purpose LIKE :purpose')->andWhere('m.status IN (:finished)')->andWhere('m.createdAt < :cutoff')
            ->setParameter('purpose', $purposePrefix . '%')->setParameter('finished', [OutboxMail::SENT, OutboxMail::FAILED])
            ->setParameter('cutoff', $createdBefore)->getQuery()->execute();
    }

    /** Counts the e-mails sent since a moment, for the hourly limit. */
    public function sentSince(DateTimeImmutable $since): int
    {
        return (int) $this->createQueryBuilder('m')->select('COUNT(m.id)')->where('m.status = :sent')->andWhere('m.sentAt > :since')
            ->setParameter('sent', OutboxMail::SENT)->setParameter('since', $since)->getQuery()->getSingleScalarResult();
    }

    /** Counts e-mails per state for status output. */
    public function countByStatus(): array
    {
        $rows = $this->createQueryBuilder('m')->select('m.status, COUNT(m.id) AS total')->groupBy('m.status')->getQuery()->getArrayResult();
        $counts = array_fill_keys([OutboxMail::PENDING, OutboxMail::SENDING, OutboxMail::SENT, OutboxMail::FAILED], 0);
        foreach ($rows as $row) $counts[$row['status']] = (int) $row['total'];
        return $counts;
    }
}
