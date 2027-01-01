<?php

declare(strict_types=1);

namespace Vizyon\Feature\Mail\Service;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Vizyon\Feature\Mail\Model\{NewsletterReport, NewsletterSnapshot};

/** The reporting part of `vizyon mail:send`: fetches the numbers of the newsletter service and keeps them as a snapshot. */
final class NewsletterReportSync implements MailTask
{
    /** Seconds a snapshot stays fresh; `mail:send` runs far more often. */
    private const FRESH = 900;

    /** @param Closure(): DateTimeImmutable|null $clock */
    public function __construct(private EntityManagerInterface $manager, private NewsletterReports $reports, private ?Closure $clock = null) {}

    /** Replaces the snapshot when it is old; a failing service leaves the old one in place. */
    public function run(): string
    {
        if (!$this->reports->configured()) return 'Reach reports: not configured.';
        $now = $this->clock !== null ? ($this->clock)() : new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $rows = [];
        foreach ($this->manager->getRepository(NewsletterSnapshot::class)->findAll() as $row) $rows[$row->key()] = $row;
        $last = $rows[NewsletterSnapshot::FETCH . ':last'] ?? null;
        if ($last !== null && $now->getTimestamp() - $last->fetchedAt()->getTimestamp() < self::FRESH) return 'Reach reports: up to date.';
        try {
            $automations = $this->automations(); $mails = $this->reports->mails();
        } catch (NewsletterFailed $failure) {
            return 'Reach reports: Paused: ' . $failure->getMessage();
        }
        $fresh = [NewsletterSnapshot::AUTOMATION => $automations, NewsletterSnapshot::MAIL => $mails, NewsletterSnapshot::FETCH => [new NewsletterReport('last', '', [])]];
        $note = $this->tags($rows, $fresh);
        $this->replace($rows, $fresh, $now);
        return sprintf('Reach reports: %d automations, %d e-mails fetched.%s', count($automations), count($mails), $note);
    }

    /** The automations, each with its trigger and e-mails among its numbers. @return list<NewsletterReport> */
    private function automations(): array
    {
        return array_map(fn (NewsletterReport $found) => new NewsletterReport($found->id, $found->name,
            [...$found->numbers, ...$this->reports->flow($found->id)->numbers()], $found->sentAt), $this->reports->automations());
    }

    /** Adds the tags to the fresh state; when only they fail, the stored ones stay and the reason is returned. */
    private function tags(array &$rows, array &$fresh): string
    {
        try {
            $fresh[NewsletterSnapshot::TAG] = $this->reports->tags();
            return '';
        } catch (NewsletterFailed $failure) {
            $rows = array_filter($rows, static fn (NewsletterSnapshot $row) => $row->kind() !== NewsletterSnapshot::TAG);
            return ' Tags not fetched: ' . $failure->getMessage();
        }
    }

    /** Updates known rows, adds new ones and removes what the service no longer reports, in one transaction. */
    private function replace(array $rows, array $fresh, DateTimeImmutable $now): void
    {
        $kept = [];
        foreach ($fresh as $kind => $reports) {
            foreach ($reports as $report) {
                $key = "{$kind}:{$report->id}";
                $row = $rows[$key] ?? new NewsletterSnapshot($kind, $report->id, $now);
                $row->store($report, $now);
                $this->manager->persist($row);
                $kept[$key] = true;
            }
        }
        foreach (array_diff_key($rows, $kept) as $row) $this->manager->remove($row);
        $this->manager->flush();
    }
}
