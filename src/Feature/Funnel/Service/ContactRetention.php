<?php

declare(strict_types=1);

namespace Vizyon\Feature\Funnel\Service;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Funnel\Model\Contact;
use Vizyon\Feature\Mail\Service\{MailOutbox, MailTask};

/** The funnel part of `vizyon mail:send`: deletes addresses never confirmed and old confirmation e-mails. */
final class ContactRetention implements MailTask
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
        $contacts = $this->manager->createQueryBuilder()->select('l')->from(Contact::class, 'l')
            ->where('l.confirmedAt IS NULL')->andWhere('l.purchasedAt IS NULL')->andWhere('l.expiresAt <= :now')->setMaxResults(self::BATCH)
            ->setParameter('now', $now, 'datetime_immutable')->getQuery()->getResult();
        foreach ($contacts as $contact) $this->manager->remove($contact);
        $this->manager->flush(); $contacts = count($contacts);
        $mails = $this->outbox->purge('funnel.', $now->modify('-' . Contact::LINK_DAYS . ' days'));
        return sprintf('Funnels: %d unconfirmed contacts deleted, %d e-mails purged.', $contacts, $mails);
    }
}
