<?php

declare(strict_types=1);

namespace Vizyon\Feature\Mail\Model;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\Mapping as ORM;

/**
 * The last fetched state of the newsletter service: one row per automation, e-mail and tag, plus one row of the kind
 * "fetch" that notes when the last successful fetch happened, also when the service had nothing to report.
 */
#[ORM\Entity]
#[ORM\Table(name: 'cms_newsletter_reports')]
final class NewsletterSnapshot
{
    public const AUTOMATION = 'automation';
    public const MAIL = 'mail';
    public const FETCH = 'fetch';
    public const TAG = 'tag';

    #[ORM\Id, ORM\Column(length: 10)]
    private string $kind;
    #[ORM\Id, ORM\Column(length: 64)]
    private string $externalId;
    #[ORM\Column(length: 255)]
    private string $name = '';
    #[ORM\Column(type: 'json')]
    private array $numbers = [];
    #[ORM\Column(length: 40)]
    private string $sentAt = '';
    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $fetchedAt;

    /** A row is identified by its kind and the id of the service. */
    public function __construct(string $kind, string $externalId, DateTimeImmutable $fetchedAt)
    {
        $this->kind = $kind; $this->externalId = $externalId; $this->fetchedAt = $fetchedAt;
    }

    /** Takes over a fresh report. */
    public function store(NewsletterReport $report, DateTimeImmutable $fetchedAt): void
    {
        $this->name = mb_substr($report->name, 0, 255);
        $this->numbers = $report->numbers;
        $this->sentAt = mb_substr($report->sentAt, 0, 40);
        $this->fetchedAt = $fetchedAt->setTimezone(new DateTimeZone('UTC'));
    }

    /** Returns the key of the row. */
    public function key(): string { return "{$this->kind}:{$this->externalId}"; }
    /** Returns the kind of the row. */
    public function kind(): string { return $this->kind; }
    /** Returns id, name, sending time and numbers. */
    public function view(): array { return ['id' => $this->externalId, 'name' => $this->name, 'sentAt' => $this->sentAt, ...$this->numbers]; }
    /** Returns the time of the fetch; stored in UTC. */
    public function fetchedAt(): DateTimeImmutable { return new DateTimeImmutable($this->fetchedAt->format('Y-m-d H:i:s'), new DateTimeZone('UTC')); }
}
