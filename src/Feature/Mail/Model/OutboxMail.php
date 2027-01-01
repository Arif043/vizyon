<?php

declare(strict_types=1);

namespace Vizyon\Feature\Mail\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

/** One queued e-mail; written in the caller's transaction and delivered after commit or by mail:send. */
#[ORM\Entity(repositoryClass: OutboxMailRepository::class)]
#[ORM\Table(name: 'cms_mail_outbox')]
#[ORM\Index(name: 'cms_mail_outbox_due', columns: ['status', 'sendAfter'])]
class OutboxMail
{
    public const PENDING = 'pending';
    public const SENDING = 'sending';
    public const SENT = 'sent';
    public const FAILED = 'failed';
    public const MAX_ATTEMPTS = 5;

    #[ORM\Id, ORM\Column(length: 32)]
    private string $id;
    #[ORM\Column(length: 60)]
    private string $purpose;
    #[ORM\Column(length: 254)]
    private string $recipient;
    #[ORM\Column(length: 200)]
    private string $recipientName;
    #[ORM\Column(length: 255)]
    private string $subject;
    #[ORM\Column(type: 'text')]
    private string $textBody;
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $htmlBody;
    #[ORM\Column(type: 'json')]
    private array $attachments;
    #[ORM\Column(length: 12)]
    private string $status = self::PENDING;
    #[ORM\Column(type: 'integer')]
    private int $attempts = 0;
    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $sendAfter;
    #[ORM\Column(type: 'datetime_immutable')]
    private DateTimeImmutable $createdAt;
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $claimedAt = null;
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $sentAt = null;
    #[ORM\Column(length: 500, nullable: true)]
    private ?string $lastError = null;

    /** Stores a validated message; times are UTC. */
    public function __construct(MailMessage $message, DateTimeImmutable $now, ?DateTimeImmutable $sendAfter = null)
    {
        $this->id = bin2hex(random_bytes(16));
        $this->purpose = $message->purpose;
        $this->recipient = $message->recipient;
        $this->recipientName = $message->recipientName;
        $this->subject = $message->subject;
        $this->textBody = $message->text;
        $this->htmlBody = $message->html;
        $this->attachments = array_map(fn (MailAttachment $file): array => $file->toArray(), $message->attachments);
        $this->createdAt = $now;
        $this->sendAfter = $sendAfter ?? $now;
    }

    /** Identifies the e-mail for delivery right after commit. */
    public function id(): string { return $this->id; }

    /** Exposes the delivery state for status output and tests. */
    public function status(): string { return $this->status; }

    /** Counts finished delivery attempts. */
    public function attempts(): int { return $this->attempts; }

    /** Earliest time of the next attempt. */
    public function sendAfter(): DateTimeImmutable { return $this->sendAfter; }

    /** Last transport error without credentials. */
    public function lastError(): ?string { return $this->lastError; }

    /** State of the e-mail for the dashboard; no body, no token links. */
    public function overview(): array
    {
        return ['id' => $this->id, 'purpose' => $this->purpose, 'recipient' => $this->recipient, 'subject' => $this->subject, 'status' => $this->status,
            'attempts' => $this->attempts, 'error' => $this->lastError, 'createdAt' => $this->createdAt->format(DATE_ATOM), 'sentAt' => $this->sentAt?->format(DATE_ATOM)];
    }

    /** Rebuilds the validated message for the transport. */
    public function message(): MailMessage
    {
        return new MailMessage($this->purpose, $this->recipient, $this->recipientName, $this->subject, $this->textBody,
            $this->htmlBody, array_map(fn (array $file): MailAttachment => MailAttachment::fromArray($file), $this->attachments));
    }
}
