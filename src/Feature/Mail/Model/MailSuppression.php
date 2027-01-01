<?php

declare(strict_types=1);

namespace Vizyon\Feature\Mail\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/** One address a sending service reported: its hash and a shortened hint ("an…@example.org"), never the full address. */
#[ORM\Entity]
#[ORM\Table(name: 'cms_mail_suppressions')]
class MailSuppression
{
    #[ORM\Id, ORM\Column(length: 64)]
    private string $addressHash;
    #[ORM\Column(length: 20)]
    private string $kind;
    #[ORM\Column(length: 200)]
    private string $reason;
    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $reportedAt;

    #[ORM\Column(length: 120, options: ['default' => ''])]
    private string $hint = '';

    /** Starts the entry from the first report about an address. */
    public function __construct(DeliveryEvent $event, DateTimeImmutable $now)
    {
        $this->addressHash = self::hash($event->email);
        [$local, $domain] = [...explode('@', mb_strtolower(trim($event->email)), 2), ''];
        $this->hint = mb_substr(mb_substr($local, 0, 2) . '…@' . $domain, 0, 120);
        $this->report($event, $now);
    }

    /** Keeps the latest report; a bounce is never replaced by a weaker one, because it blocks all e-mails. */
    public function report(DeliveryEvent $event, DateTimeImmutable $now): void
    {
        if (isset($this->kind) && $this->kind === DeliveryEvent::BOUNCED && $event->kind !== DeliveryEvent::BOUNCED) return;
        $this->kind = $event->kind; $this->reason = $event->reason; $this->reportedAt = $now;
    }

    /** True when no e-mail at all may go to the address any more. */
    public function blocks(): bool { return $this->kind === DeliveryEvent::BOUNCED; }

    /** Returns the kind of the latest report. */
    public function kind(): string { return $this->kind; }

    /** Entry for the dashboard; older entries have no hint. */
    public function view(): array
    {
        return ['hash' => $this->addressHash, 'hint' => $this->hint, 'kind' => $this->kind, 'reason' => $this->reason, 'reportedAt' => $this->reportedAt->format(DATE_ATOM)];
    }

    /** Hash an address is stored and looked up under. */
    public static function hash(string $email): string { return hash('sha256', mb_strtolower(trim($email))); }
}
