<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Service;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Download\Model\DownloadLead;
use Vizyon\Feature\Mail\Service\{MailOutbox, MailTask};

/** The download part of `vizyon mail:send`: deletes addresses never confirmed and old confirmation e-mails. */
final class DownloadRetention implements MailTask
{
    /** Contacts deleted per run; the next run continues. */
    private const BATCH = 1000;

    /** @param Closure(): DateTimeImmutable|null $clock */
    public function __construct(private EntityManagerInterface $manager, private MailOutbox $outbox, private ?Closure $clock = null) {}

    /** Runs once and reports the counts. */
    public function run(): string
    {
        $now = $this->clock !== null ? ($this->clock)() : new DateTimeImmutable('now', new DateTimeZone('UTC'));
        // Removed through the unit of work, so contacts loaded elsewhere in this process never point at deleted rows.
        $leads = $this->manager->createQueryBuilder()->select('l')->from(DownloadLead::class, 'l')
            ->where('l.confirmedAt IS NULL')->andWhere('l.purchasedAt IS NULL')->andWhere('l.expiresAt <= :now')->setMaxResults(self::BATCH)
            ->setParameter('now', $now, 'datetime_immutable')->getQuery()->getResult();
        foreach ($leads as $lead) $this->manager->remove($lead);
        $this->manager->flush(); $leads = count($leads);
        $mails = $this->outbox->purge('download.', $now->modify('-' . DownloadLead::LINK_DAYS . ' days'));
        return sprintf('Downloads: %d unconfirmed contacts deleted, %d e-mails purged.', $leads, $mails);
    }
}
