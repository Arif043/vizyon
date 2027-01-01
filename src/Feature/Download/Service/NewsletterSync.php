<?php

declare(strict_types=1);

namespace Vizyon\Feature\Download\Service;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Download\Model\DownloadLead;
use Vizyon\Feature\Mail\Service\{MailTask, NewsletterFailed, NewsletterGateway};

/** The newsletter part of `vizyon mail:send`: transfers confirmed contacts with newsletter consent to the newsletter service, when one is set up. */
final class NewsletterSync implements MailTask
{
    /** Contacts per run; the next run continues. */
    private const BATCH = 50;

    /** @param Closure(): DateTimeImmutable|null $clock */
    public function __construct(private EntityManagerInterface $manager, private NewsletterGateway $reach, private ?Closure $clock = null) {}

    /** Transfers due contacts; stops at the first error that affects all of them and retries on the next run. */
    public function run(): string
    {
        if (!$this->reach->configured()) return 'Reach: not configured.';
        $added = 0; $rejected = 0; $paused = '';
        foreach ($this->due() as $lead) {
            try {
                $this->reach->subscribe($lead->email(), ($lead->offer()?->newsletterOnly() ? 'Newsletter: ' : 'Download: ') . $lead->offerTitle(), array_values(array_filter([...$lead->offer()?->reachTags() ?? [], $lead->afterTag()])));
                $lead->reachSynced($this->now()); $added++;
            } catch (NewsletterFailed $failure) {
                if (!$failure->contact) { $paused = ' Paused: ' . $failure->getMessage(); break; }
                $lead->reachRejected($failure->getMessage()); $rejected++;
            }
        }
        $this->manager->flush();
        return sprintf('Reach: %d contacts added, %d rejected.%s', $added, $rejected, $paused);
    }

    /** @return list<DownloadLead> */
    private function due(): array
    {
        return $this->manager->createQueryBuilder()->select('l')->from(DownloadLead::class, 'l')
            ->where('l.newsletter = true')->andWhere('l.confirmedAt IS NOT NULL')->andWhere('l.reachSyncedAt IS NULL')->andWhere("l.reachError = ''")->andWhere('l.unsubscribedAt IS NULL')
            ->orderBy('l.confirmedAt', 'ASC')->setMaxResults(self::BATCH)->getQuery()->getResult();
    }

    private function now(): DateTimeImmutable
    {
        return $this->clock !== null ? ($this->clock)() : new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
}
